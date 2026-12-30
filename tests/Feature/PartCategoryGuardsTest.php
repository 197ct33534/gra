<?php

namespace Tests\Feature;

use App\Filament\Resources\PartCategories\Pages\CreatePartCategory;
use App\Filament\Resources\PartCategories\Pages\EditPartCategory;
use App\Filament\Resources\PartCategories\Pages\ListPartCategories;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\User;
use App\Models\Vehicle;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PartCategoryGuardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@gara.vn')->firstOrFail());
    }

    public function test_same_name_is_refused_even_with_other_case_or_spaces(): void
    {
        $group = PartCategory::query()->create(['name' => 'Đèn & Còi']);

        Livewire::test(CreatePartCategory::class)->fillForm(['name' => '  đèn  &  còi '])->call('create')->assertHasFormErrors(['name']);
        $this->assertSame(1, PartCategory::query()->whereIn('name', ['Đèn & Còi', 'đèn & còi', '  đèn  &  còi '])->count());

        Livewire::test(CreatePartCategory::class)->fillForm(['name' => '  Kính   xe '])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('part_categories', ['name' => 'Kính xe']);

        // Lưu lại chính nhóm đó thì không bị coi là trùng.
        Livewire::test(EditPartCategory::class, ['record' => $group->id])->fillForm(['name' => 'ĐÈN & CÒI'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('ĐÈN & CÒI', $group->fresh()->name);
    }

    public function test_group_cannot_be_put_under_itself_or_its_own_child(): void
    {
        $top = PartCategory::query()->create(['name' => 'Cấp 1']);
        $middle = PartCategory::query()->create(['name' => 'Cấp 2', 'parent_id' => $top->id]);
        $bottom = PartCategory::query()->create(['name' => 'Cấp 3', 'parent_id' => $middle->id]);

        foreach ([$top, $middle, $bottom] as $wrong) {
            Livewire::test(EditPartCategory::class, ['record' => $top->id])->fillForm(['parent_id' => $wrong->id])->call('save')->assertHasFormErrors(['parent_id']);
        }
        $this->assertNull($top->fresh()->parent_id);

        Livewire::test(EditPartCategory::class, ['record' => $bottom->id])->fillForm(['parent_id' => $top->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame($top->id, $bottom->fresh()->parent_id);
    }

    public function test_group_in_use_is_not_deleted(): void
    {
        $used = Part::query()->firstOrFail()->category;
        $parent = PartCategory::query()->create(['name' => 'Nhóm cha']);
        PartCategory::query()->create(['name' => 'Nhóm con', 'parent_id' => $parent->id]);
        $empty = PartCategory::query()->create(['name' => 'Nhóm trống']);
        $count = $used->parts()->count();

        foreach ([$used, $parent] as $group) {
            Livewire::test(EditPartCategory::class, ['record' => $group->id])->callAction('delete')->assertNotified('Không xóa được vì đã có dữ liệu liên quan');
            $this->assertModelExists($group);
        }

        Livewire::test(ListPartCategories::class)->selectTableRecords([$used->id, $parent->id, $empty->id])->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk());
        $this->assertModelExists($used);
        $this->assertModelExists($parent);
        $this->assertModelMissing($empty);
        $this->assertSame($count, $used->parts()->count());
    }

    public function test_oil_group_name_is_locked_because_reminders_depend_on_it(): void
    {
        $oil = PartCategory::query()->where('name', Vehicle::OIL_CATEGORY_NAME)->firstOrFail();
        $other = PartCategory::query()->where('name', '!=', Vehicle::OIL_CATEGORY_NAME)->firstOrFail();

        Livewire::test(EditPartCategory::class, ['record' => $oil->id])->assertFormFieldDisabled('name')->fillForm(['name' => 'Dầu nhớt'])->call('save');
        $this->assertSame(Vehicle::OIL_CATEGORY_NAME, $oil->fresh()->name);

        Livewire::test(EditPartCategory::class, ['record' => $other->id])->assertFormFieldEnabled('name');
    }

    public function test_search_ignores_accents_and_case(): void
    {
        $group = PartCategory::query()->create(['name' => 'Đèn xe']);

        foreach (['đèn', 'ĐÈN XE', 'den xe'] as $search) {
            Livewire::test(ListPartCategories::class)->searchTable($search)->assertCanSeeTableRecords([$group]);
        }
        Livewire::test(ListPartCategories::class)->searchTable('den oto')->assertCanNotSeeTableRecords([$group]);
    }
}
