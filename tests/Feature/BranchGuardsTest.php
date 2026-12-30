<?php

namespace Tests\Feature;

use App\Enums\StockTransferStatus;
use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Branch;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Chi nhánh: mã trùng, chi nhánh mặc định, xóa chi nhánh đang dùng (PCL CNH-C01, C02, C03, C05, C06, C07, C08).
 */
class BranchGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->main = Branch::query()->where('code', 'CN-HCM')->firstOrFail();
        $this->actingAs($this->admin);
    }

    private function branch(string $code, bool $active = true): Branch
    {
        return Branch::query()->create(['code' => $code, 'name' => 'PCL chi nhánh', 'is_active' => $active, 'is_default' => false]);
    }

    private function defaults(): array
    {
        return Branch::query()->where('is_default', true)->pluck('code')->all();
    }

    public function test_code_is_saved_in_upper_case_and_duplicates_are_blocked_in_any_case(): void
    {
        Livewire::test(CreateBranch::class)->fillForm(['code' => ' pcl-a ', 'name' => 'PCL A'])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('branches', ['code' => 'PCL-A']);
        Livewire::test(CreateBranch::class)->fillForm(['code' => 'pcl-a', 'name' => 'PCL trùng'])->call('create')->assertHasFormErrors(['code']);
        Livewire::test(EditBranch::class, ['record' => Branch::query()->where('code', 'PCL-A')->value('id')])->fillForm(['name' => 'PCL A mới'])->call('save')->assertHasNoFormErrors();
    }

    public function test_list_is_searchable_by_code(): void
    {
        $branch = $this->branch('PCL-B');
        Livewire::test(ListBranches::class)->searchTable('pcl-b')->assertCanSeeTableRecords([$branch])->assertCanNotSeeTableRecords([$this->main]);
    }

    public function test_default_branch_cannot_be_switched_off(): void
    {
        Livewire::test(EditBranch::class, ['record' => $this->main->id])
            ->assertFormFieldDisabled('is_default')
            ->assertFormFieldDisabled('is_active')
            ->set('data.is_default', false)
            ->set('data.is_active', false)
            ->call('save');
        $this->assertSame(['CN-HCM'], $this->defaults());
        $this->assertTrue($this->main->refresh()->is_active);
    }

    public function test_default_branch_must_be_active(): void
    {
        Livewire::test(CreateBranch::class)
            ->fillForm(['code' => 'PCL-F', 'name' => 'PCL F', 'is_active' => false, 'is_default' => true])
            ->call('create')
            ->assertHasFormErrors(['is_default']);
        $this->assertSame(['CN-HCM'], $this->defaults());
    }

    public function test_moving_the_default_leaves_exactly_one_even_when_an_old_tab_saves_later(): void
    {
        $other = $this->branch('PCL-D');
        $oldTab = Livewire::test(EditBranch::class, ['record' => $other->id]);

        Livewire::test(EditBranch::class, ['record' => $other->id])->fillForm(['is_default' => true])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['PCL-D'], $this->defaults());

        $oldTab->fillForm(['address' => 'Số 1'])->call('save');
        $this->assertSame(['PCL-D'], $this->defaults());
        $this->assertSame('Số 1', $other->refresh()->address);
    }

    public function test_branch_in_use_is_not_deleted_and_the_reason_is_shown(): void
    {
        $used = $this->branch('PCL-B');
        $order = WorkOrder::query()->firstOrFail();
        $order->update(['branch_id' => $used->id]);
        User::query()->where('email', 'sa@gara.vn')->firstOrFail()->update(['branch_id' => $used->id]);

        Livewire::test(EditBranch::class, ['record' => $used->id])->callAction('delete')->assertNotified('Không xóa được chi nhánh đang dùng');
        $this->assertModelExists($used);
        $this->assertSame($used->id, $order->refresh()->branch_id);

        $free = $this->branch('PCL-A');
        Livewire::test(EditBranch::class, ['record' => $free->id])->callAction('delete');
        $this->assertModelMissing($free);
    }

    public function test_branch_named_only_on_a_stock_transfer_cannot_be_deleted(): void
    {
        $destination = $this->branch('PCL-D');
        StockTransfer::query()->create([
            'code' => 'CK-PCL-1', 'from_branch_id' => $this->main->id, 'to_branch_id' => $destination->id,
            'status' => StockTransferStatus::Canceled, 'created_by' => $this->admin->id,
        ]);

        Livewire::test(EditBranch::class, ['record' => $destination->id])->callAction('delete')->assertNotified('Không xóa được chi nhánh đang dùng');
        $this->assertModelExists($destination);
    }

    public function test_closed_branch_is_not_offered_but_staff_already_there_can_still_be_edited(): void
    {
        $closed = $this->branch('PCL-C', false);
        $staff = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $options = fn (): array => Livewire::test(EditUser::class, ['record' => $staff->id])->instance()->form->getFlatFields()['branch_id']->getOptions();
        $this->assertArrayNotHasKey($closed->id, $options());

        $staff->update(['branch_id' => $closed->id]);
        $this->assertArrayHasKey($closed->id, $options());
        Livewire::test(EditUser::class, ['record' => $staff->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame($closed->id, $staff->refresh()->branch_id);
    }
}
