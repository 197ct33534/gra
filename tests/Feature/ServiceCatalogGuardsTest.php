<?php

namespace Tests\Feature;

use App\Filament\Resources\ServicePackages\Pages\CreateServicePackage;
use App\Filament\Resources\ServicePackages\Pages\EditServicePackage;
use App\Filament\Resources\ServicePackages\Pages\ListServicePackages;
use App\Filament\Resources\Services\Pages\EditService;
use App\Filament\Resources\Services\Pages\ListServices;
use App\Models\Part;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\User;
use App\Models\WorkOrder;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bảng giá công và gói dịch vụ: mục đang dùng không mất, gói lưu được thì phải dùng được.
 */
class ServiceCatalogGuardsTest extends TestCase
{
    use RefreshDatabase;

    private const BLOCKED = 'Không xóa được vì đã có dữ liệu liên quan';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@gara.vn')->firstOrFail());
    }

    public function test_service_in_an_order_or_a_package_is_not_deleted(): void
    {
        $inOrder = $this->service('QA-S1');
        WorkOrder::query()->firstOrFail()->items()->create(['item_type' => 'service', 'item_id' => $inOrder->id, 'quantity' => 1, 'unit_price' => 100000]);
        $inPackage = $this->service('QA-S2');
        ServicePackage::query()->firstOrFail()->items()->create(['item_type' => 'service', 'item_id' => $inPackage->id, 'quantity' => 1]);
        $unused = $this->service('QA-S3');

        foreach ([$inOrder, $inPackage] as $service) {
            Livewire::test(EditService::class, ['record' => $service->id])->callAction('delete')->assertNotified(self::BLOCKED);
            $this->assertModelExists($service);
        }

        Livewire::test(EditService::class, ['record' => $unused->id])->callAction('delete');
        $this->assertModelMissing($unused);
    }

    public function test_maintenance_codes_are_locked_but_their_price_is_not(): void
    {
        $service = Service::query()->where('code', 'BD-5K')->firstOrFail();

        Livewire::test(EditService::class, ['record' => $service->id])->assertFormFieldDisabled('code')
            ->fillForm(['code' => 'BAO-DUONG', 'labor_cost' => 170000])->call('save')->assertHasNoFormErrors();
        $this->assertSame('BD-5K', $service->fresh()->code);
        $this->assertEqualsWithDelta(170000, (float) $service->fresh()->labor_cost, 0.001);

        Livewire::test(EditService::class, ['record' => $this->service('QA-FREE')->id])->assertFormFieldEnabled('code');
    }

    public function test_technician_payout_above_labor_price_warns(): void
    {
        $service = $this->service('QA-PAYOUT');

        Livewire::test(EditService::class, ['record' => $service->id])->fillForm(['technician_payout' => 60000])->call('save')->assertNotNotified('Khoán thợ cao hơn tiền công');
        Livewire::test(EditService::class, ['record' => $service->id])->fillForm(['technician_payout' => 150000])->call('save')->assertNotified('Khoán thợ cao hơn tiền công');
        $this->assertEqualsWithDelta(150000, (float) $service->fresh()->technician_payout, 0.001);
    }

    public function test_service_time_must_be_whole_minutes(): void
    {
        Livewire::test(EditService::class, ['record' => $this->service('QA-TIME')->id])->fillForm(['standard_time_minutes' => '30.5'])->call('save')->assertHasFormErrors(['standard_time_minutes']);
    }

    public function test_search_ignores_accents(): void
    {
        $service = $this->service('QA-SEARCH');
        $service->update(['name' => 'Đánh bóng đèn pha']);
        $package = ServicePackage::query()->create(['code' => 'QA-GOI', 'name' => 'Đánh bóng toàn xe', 'vehicle_hint' => 'Ford Everest', 'is_active' => true, 'sort_order' => 1]);

        foreach (['đánh bóng', 'danh bong den', 'qa-search'] as $search) {
            Livewire::test(ListServices::class)->searchTable($search)->assertCanSeeTableRecords([$service]);
        }
        foreach (['đánh bóng', 'danh bong', 'everest', 'qa-goi'] as $search) {
            Livewire::test(ListServicePackages::class)->searchTable($search)->assertCanSeeTableRecords([$package]);
        }
    }

    public function test_package_with_a_used_code_or_blank_order_never_crashes(): void
    {
        ServicePackage::query()->create(['code' => 'QA-GOI-1', 'name' => 'Gói 1', 'is_active' => true, 'sort_order' => 1]);

        $this->createPackage('qa-goi-1', [$this->row('service', $this->service('QA-P1')->id)])->assertHasFormErrors(['code']);
        $this->createPackage('qa-goi-2', [$this->row('service', $this->service('QA-P2')->id)], ['sort_order' => null])->assertHasNoFormErrors();
        $this->assertSame(0, ServicePackage::query()->where('code', 'QA-GOI-2')->firstOrFail()->sort_order);
        $this->createPackage('qa-goi-3', [$this->row('service', $this->service('QA-P3')->id)], ['sort_order' => -1])->assertHasFormErrors(['sort_order']);
    }

    public function test_package_refuses_fractional_parts_and_repeated_lines(): void
    {
        $part = Part::query()->firstOrFail();
        $service = $this->service('QA-HALF');

        // Kho chỉ xuất số nguyên: gói 1,5 cái thì tới lúc duyệt báo giá mới bị chặn.
        $this->createPackage('QA-F1', [$this->row('part', $part->id, 1.5)])->assertHasFormErrors(['items.0.quantity']);
        $this->createPackage('QA-F2', [$this->row('service', $service->id, 1.5)])->assertHasNoFormErrors();
        $this->createPackage('QA-F3', [$this->row('part', $part->id), $this->row('part', $part->id)])->assertHasFormErrors(['items.1.item_id']);

        // Phụ tùng và dịch vụ có cùng số thứ tự thì không phải là trùng.
        $sameId = Service::query()->find($part->id) ?? $this->fail('Cần một dịch vụ cùng id');
        $this->createPackage('QA-F4', [$this->row('part', $part->id, 2), $this->row('service', $sameId->id)])->assertHasNoFormErrors();
        $this->assertSame(2, ServicePackage::query()->where('code', 'QA-F4')->firstOrFail()->items()->count());
    }

    public function test_existing_package_can_be_edited_and_saved(): void
    {
        $package = ServicePackage::query()->with('items')->firstOrFail();

        Livewire::test(EditServicePackage::class, ['record' => $package->id])->fillForm(['name' => 'Tên mới'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Tên mới', $package->fresh()->name);
        $this->assertSame($package->items->count(), $package->items()->count());
    }

    private function createPackage(string $code, array $items, array $data = []): Testable
    {
        $undo = Repeater::fake();
        $page = Livewire::test(CreateServicePackage::class)->fillForm(['code' => $code, 'name' => $code, 'items' => $items, ...$data])->call('create');
        $undo();

        return $page;
    }

    /** @return array{item_type: string, item_id: int, quantity: float|int} */
    private function row(string $type, int $id, float|int $quantity = 1): array
    {
        return ['item_type' => $type, 'item_id' => $id, 'quantity' => $quantity];
    }

    private function service(string $code): Service
    {
        return Service::query()->create(['code' => $code, 'name' => $code, 'labor_cost' => 100000, 'standard_time_minutes' => 30]);
    }
}
