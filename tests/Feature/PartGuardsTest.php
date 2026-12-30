<?php

namespace Tests\Feature;

use App\Filament\Resources\Parts\Pages\CreatePart;
use App\Filament\Resources\Parts\Pages\EditPart;
use App\Filament\Resources\Parts\Pages\ListParts;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\ServicePackage;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\CatalogImportService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class PartGuardsTest extends TestCase
{
    use RefreshDatabase;

    private const BLOCKED = 'Không xóa được vì đã có dữ liệu liên quan';

    private User $admin;

    private User $advisor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_sku_is_unique_regardless_of_case_and_spaces(): void
    {
        $part = $this->part('QA-PAD-01');
        $form = ['name' => 'Má phanh khác', 'unit' => 'Bộ', 'category_id' => $part->category_id, 'cost_price' => 1000, 'selling_price' => 2000, 'stock_quantity' => 0, 'min_stock_alert' => 1];

        Livewire::test(CreatePart::class)->fillForm([...$form, 'sku' => ' qa-pad-01 '])->call('create')->assertHasFormErrors(['sku']);
        Livewire::test(CreatePart::class)->fillForm([...$form, 'sku' => ' QA-PAD-02 '])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('parts', ['sku' => 'QA-PAD-02']);

        Livewire::test(EditPart::class, ['record' => $part->id])->call('save')->assertHasNoFormErrors();
    }

    public function test_quantities_must_be_whole_numbers(): void
    {
        $part = $this->part('QA-WHOLE', 5);

        foreach (['stock_quantity' => '2.5', 'min_stock_alert' => '1.5', 'warranty_months' => '0.5'] as $field => $value) {
            Livewire::test(EditPart::class, ['record' => $part->id])->fillForm([$field => $value])->call('save')->assertHasFormErrors([$field]);
        }
        Livewire::test(EditPart::class, ['record' => $part->id])->fillForm(['stock_quantity' => '99999999999999999999'])->call('save')->assertHasFormErrors(['stock_quantity']);
        $this->assertSame(5, $part->fresh()->stock_quantity);
    }

    public function test_saving_an_old_form_does_not_bring_back_old_stock_and_cost(): void
    {
        $part = $this->part('QA-STALE', 10);
        $page = Livewire::test(EditPart::class, ['record' => $part->id]);

        // Trong lúc trang đang mở: người khác xuất 4 cái, nhập hàng làm giá vốn đổi.
        app(InventoryService::class)->adjustStock($part->fresh(), 6, $this->admin->id, 'Xuất cho xe khác');
        $part->fresh()->update(['cost_price' => 57500.5]);
        $lines = StockTransaction::query()->where('part_id', $part->id)->count();

        $page->fillForm(['selling_price' => 99000])->call('save')->assertHasNoFormErrors();
        $part->refresh();
        $this->assertSame(6, $part->stock_quantity);
        $this->assertEqualsWithDelta(57500.5, (float) $part->cost_price, 0.001);
        $this->assertEqualsWithDelta(99000, (float) $part->selling_price, 0.001);
        $this->assertSame($lines, StockTransaction::query()->where('part_id', $part->id)->count());

        // Lưu xong trang có số mới, sửa tồn tiếp được bình thường.
        $page->assertSchemaStateSet(['stock_quantity' => 6])->fillForm(['stock_quantity' => 7, 'cost_price' => 60000])->call('save');
        $this->assertSame(7, $part->fresh()->stock_quantity);
        $this->assertEqualsWithDelta(60000, (float) $part->fresh()->cost_price, 0.001);
    }

    public function test_typing_new_stock_over_an_outdated_number_is_refused(): void
    {
        $part = $this->part('QA-RACE', 10);
        $page = Livewire::test(EditPart::class, ['record' => $part->id]);
        app(InventoryService::class)->adjustStock($part->fresh(), 6, $this->admin->id);

        $page->fillForm(['stock_quantity' => 9])->call('save')->assertNotified('Tồn kho vừa đổi từ 10 thành 6')->assertSchemaStateSet(['stock_quantity' => 6]);
        $this->assertSame(6, $part->fresh()->stock_quantity);

        $page->fillForm(['stock_quantity' => 5])->call('save');
        $this->assertSame(5, $part->fresh()->stock_quantity);
    }

    public function test_selling_below_cost_warns_but_still_saves(): void
    {
        $part = $this->part('QA-LOSS');

        Livewire::test(EditPart::class, ['record' => $part->id])->fillForm(['selling_price' => 40000])->call('save')->assertNotified('Giá bán thấp hơn giá vốn');
        $this->assertEqualsWithDelta(40000, (float) $part->fresh()->selling_price, 0.001);

        // Cố vấn không được biết giá vốn qua câu cảnh báo (kể cả khi gara cho cố vấn sửa giá bán).
        $this->actingAs($this->advisor);
        config(['garage.policies.advisor_edits_selling_price' => true]);
        Livewire::test(EditPart::class, ['record' => $part->id])->fillForm(['selling_price' => 30000])->call('save')->assertNotNotified('Giá bán thấp hơn giá vốn');
        $this->assertSame([30000, 50000], [(int) $part->fresh()->selling_price, (int) $part->fresh()->cost_price]);
    }

    public function test_advisor_page_never_contains_the_cost(): void
    {
        $part = $this->part('QA-SECRET');
        $part->update(['cost_price' => 51237]);
        $this->actingAs($this->advisor);

        $this->get('/admin/parts/'.$part->id.'/edit')->assertOk()->assertDontSee('51237')->assertDontSee('51.237');
    }

    public function test_part_in_an_order_or_a_package_is_not_deleted(): void
    {
        $inOrder = $this->part('QA-IN-ORDER');
        WorkOrder::query()->firstOrFail()->items()->create(['item_type' => 'part', 'item_id' => $inOrder->id, 'quantity' => 1, 'unit_price' => 80000]);
        $inPackage = $this->part('QA-IN-PACKAGE');
        ServicePackage::query()->firstOrFail()->items()->create(['item_type' => 'part', 'item_id' => $inPackage->id, 'quantity' => 1]);

        foreach ([$inOrder, $inPackage] as $part) {
            Livewire::test(EditPart::class, ['record' => $part->id])->callAction('delete')->assertNotified(self::BLOCKED);
            $this->assertModelExists($part);
        }
    }

    public function test_search_by_oem_shelf_and_without_accents(): void
    {
        $part = $this->part('QA-FIND');
        $part->update(['name' => 'Đĩa phanh sau', 'oem_code' => 'OEM-778899', 'shelf_location' => 'KE-Z9']);

        foreach (['qa-find', 'OEM-7788', 'ke-z9', 'đĩa phanh', 'ĐĨA', 'dia phanh'] as $search) {
            Livewire::test(ListParts::class)->searchTable($search)->assertCanSeeTableRecords([$part]);
        }
        Livewire::test(ListParts::class)->searchTable('dia thang')->assertCanNotSeeTableRecords([$part]);
    }

    public function test_import_keeps_what_the_file_does_not_mention(): void
    {
        $part = $this->part('QA-KEEP', 8);
        $part->update(['oem_code' => 'OEM-1', 'shelf_location' => 'A1', 'min_stock_alert' => 2, 'unit' => 'Bộ', 'warranty_months' => 12]);
        $before = $part->fresh()->only(['name', 'category_id', 'unit', 'cost_price', 'oem_code', 'shelf_location', 'min_stock_alert', 'warranty_months', 'stock_quantity']);

        $this->import("sku,selling_price\nqa-keep,95000\n", updated: 1);
        $this->import("sku,name,category,unit,cost_price,selling_price,min_stock_alert,oem_code,shelf_location\nQA-KEEP,,,,,96000,,,\n", updated: 1);

        $this->assertSame($before, $part->fresh()->only(array_keys($before)));
        $this->assertEqualsWithDelta(96000, (float) $part->fresh()->selling_price, 0.001);
        $this->assertSame(1, Part::query()->whereRaw('lower(sku) = ?', ['qa-keep'])->count());
    }

    public function test_import_reads_vietnamese_headers_and_numbers(): void
    {
        $groups = PartCategory::query()->count();
        $this->import("Mã SKU;Tên phụ tùng;Nhóm phụ tùng;Đơn vị tính;Giá vốn;Giá bán;Tồn kho;Ngưỡng cảnh báo tồn;Vị trí kệ kho;BH (tháng)\nQA-VN;Bơm trợ lực;gầm & PHANH;Cái;1.200.000,00;1,500,000 đ;1.000;3;B2;6\n", created: 1);

        $part = Part::query()->where('sku', 'QA-VN')->firstOrFail();
        $this->assertSame([1200000, 1500000, 1000, 3, 'B2', 6, 'Cái', 'Gầm & Phanh'], [(int) $part->cost_price, (int) $part->selling_price, $part->stock_quantity, $part->min_stock_alert, $part->shelf_location, $part->warranty_months, $part->unit, $part->category->name]);
        $this->assertSame($groups, PartCategory::query()->count());
    }

    public function test_import_refuses_bad_rows_instead_of_guessing(): void
    {
        $groups = PartCategory::query()->count();
        $header = "sku,name,category,cost_price,selling_price,stock_quantity\n";
        $result = $this->import($header
            ."QA-B1,A,Nhóm lạ,-5000,9000,1\nQA-B2,B,Nhóm lạ,5000,liên hệ,1\nQA-B3,C,Nhóm lạ,5000,9000,mười\nQA-B4,D,Nhóm lạ,5000,9000,\"2,5\"\nQA-B5,E,,5000,9000,1\nQA-OK,F,Gầm & Phanh,5000,9000,4\nqa-ok,F,Gầm & Phanh,5000,9000,6\n", created: 1, skipped: 6);

        $this->assertSame(0, Part::query()->where('sku', 'like', 'QA-B%')->count());
        $this->assertSame(4, Part::query()->where('sku', 'QA-OK')->firstOrFail()->stock_quantity);
        $this->assertSame($groups, PartCategory::query()->count());
        $this->assertStringContainsString('đã có ở dòng 7', implode(' ', $result['errors']));
    }

    public function test_import_of_a_broken_file_is_explained(): void
    {
        $latin = UploadedFile::fake()->createWithContent('phu-tung.csv', mb_convert_encoding("sku,name\nQA-X,Lò xo thép\n", 'Windows-1252', 'UTF-8'));
        Livewire::test(ListParts::class)->callAction('importParts', ['file' => $latin])->assertNotified('Không nhập được file');

        $empty = UploadedFile::fake()->createWithContent('phu-tung.csv', ",,\n1,2,3\n");
        Livewire::test(ListParts::class)->callAction('importParts', ['file' => $empty])->assertNotified('Không nhập được file');
        $this->assertDatabaseMissing('parts', ['sku' => 'QA-X']);
    }

    public function test_only_people_who_manage_cost_and_stock_can_import(): void
    {
        Livewire::test(ListParts::class)->assertActionVisible('importParts');
        $this->actingAs($this->advisor);
        Livewire::test(ListParts::class)->assertActionHidden('importParts')->assertActionHidden('downloadPartTemplate')->assertActionVisible('create');
    }

    /** @return array{created: int, updated: int, skipped: int, errors: list<string>} */
    private function import(string $csv, int $created = 0, int $updated = 0, int $skipped = 0): array
    {
        $path = tempnam(sys_get_temp_dir(), 'qa-parts-');
        file_put_contents($path, "\xEF\xBB\xBF".$csv);
        $result = app(CatalogImportService::class)->importParts($path);
        unlink($path);
        $this->assertSame([$created, $updated, $skipped], [$result['created'], $result['updated'], $result['skipped']], implode(' ', $result['errors']));

        return $result;
    }

    private function part(string $sku, int $stock = 0): Part
    {
        return app(InventoryService::class)->createPart([
            'sku' => $sku, 'name' => $sku, 'unit' => 'Cái', 'category_id' => Part::query()->firstOrFail()->category_id,
            'cost_price' => 50000, 'selling_price' => 80000, 'stock_quantity' => $stock, 'min_stock_alert' => 1,
        ], $this->admin->id)->fresh();
    }
}
