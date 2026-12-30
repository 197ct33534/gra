<?php

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Widgets\ActiveVehiclesInWorkshopWidget;
use App\Filament\Widgets\ExpiringVehicleDocsWidget;
use App\Filament\Widgets\ExpiringWarrantiesWidget;
use App\Filament\Widgets\GarageStatsOverviewWidget;
use App\Filament\Widgets\ProfitLeakageWidget;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WarrantyCard;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\ActivityLogger;
use App\Services\GarageAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bảng điều khiển: giấy tờ xe, bảo hành sắp hết hạn, bấm ô thất thoát ra đúng nhật ký (PCL BDK-C02, C04, C05, C06, C08).
 */
class DashboardGuardsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Ho_Chi_Minh';

    protected function setUp(): void
    {
        parent::setUp();
        // 05:00 sáng giờ Việt Nam: theo UTC vẫn là ngày hôm trước.
        Carbon::setTestNow(Carbon::parse('2026-12-29 05:00:00', self::TZ));
        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@gara.vn')->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, string> $dates */
    private function vehicle(string $plate, array $dates): Vehicle
    {
        return Customer::query()->create(['name' => 'Khách '.$plate, 'phone' => '09'.random_int(10000000, 99999999), 'customer_type' => 'individual'])
            ->vehicles()->create(['license_plate' => $plate, 'brand' => 'Toyota', 'model' => 'Vios', 'current_odo' => 1000] + $dates);
    }

    public function test_expiring_documents_are_sorted_by_the_nearest_date_and_use_the_local_day(): void
    {
        $late = $this->vehicle('88P-900.01', ['inspection_expires_at' => '2027-01-28']);
        $soon = $this->vehicle('88P-900.02', ['registration_expires_at' => '2028-12-01', 'inspection_expires_at' => '2027-01-01']);
        $expired = $this->vehicle('88P-900.03', ['insurance_expires_at' => '2026-12-28']);
        $far = $this->vehicle('88P-900.04', ['registration_expires_at' => '2027-01-29']);

        Livewire::test(ExpiringVehicleDocsWidget::class)
            ->assertCanSeeTableRecords([$expired, $soon, $late], inOrder: true)
            ->assertCanNotSeeTableRecords([$far]);
        $this->assertEqualsCanonicalizing([$expired->id, $soon->id, $late->id], app(GarageAlertService::class)->expiringVehicleDocuments()->pluck('id')->all());
    }

    public function test_warranties_ending_on_the_thirtieth_day_are_listed(): void
    {
        $vehicle = $this->vehicle('88P-900.05', []);
        $card = fn (string $code, string $ends): WarrantyCard => WarrantyCard::query()->create([
            'code' => $code, 'work_order_item_id' => WorkOrderItem::query()->value('id'), 'work_order_id' => WorkOrder::query()->value('id'), 'vehicle_id' => $vehicle->id, 'customer_id' => $vehicle->customer_id,
            'item_type' => 'part', 'item_id' => 1, 'item_name' => 'Má phanh', 'starts_at' => '2026-07-01', 'ends_at' => $ends, 'status' => 'active',
        ]);
        $last = $card('BH-30', '2027-01-28');
        $today = $card('BH-0', '2026-12-29');
        $gone = $card('BH-QUA', '2026-12-28');

        Livewire::test(ExpiringWarrantiesWidget::class)
            ->assertCanSeeTableRecords([$today, $last], inOrder: true)
            ->assertCanNotSeeTableRecords([$gone]);
    }

    public function test_leakage_numbers_open_the_log_with_the_same_rows(): void
    {
        ActivityLog::query()->delete();
        $order = WorkOrder::query()->firstOrFail();
        // 00:30 ngày đầu tháng giờ Việt Nam, theo UTC là ngày cuối tháng trước.
        $first = ActivityLogger::log(ActivityEvent::BelowCatalog, $order, 'Đầu tháng');
        $first->forceFill(['created_at' => Carbon::parse('2026-12-01 00:30:00', self::TZ)->utc()])->save();
        $old = ActivityLogger::log(ActivityEvent::BelowCatalog, $order, 'Tháng trước');
        $old->forceFill(['created_at' => Carbon::parse('2026-11-30 23:30:00', self::TZ)->utc()])->save();
        $other = ActivityLogger::log(ActivityEvent::StatusChanged, $order, 'Việc khác');

        $stats = (new \ReflectionMethod(ProfitLeakageWidget::class, 'getStats'))->invoke(new ProfitLeakageWidget);
        $stat = collect($stats)->first(fn ($stat): bool => $stat->getLabel() === 'Bán dưới bảng giá');
        $this->assertSame('1', $stat->getValue());
        parse_str((string) parse_url((string) $stat->getUrl(), PHP_URL_QUERY), $query);

        Livewire::withQueryParams($query)->test(ListActivityLogs::class)
            ->assertCanSeeTableRecords([$first])
            ->assertCanNotSeeTableRecords([$old, $other]);
    }

    public function test_labels_say_what_is_counted(): void
    {
        Livewire::test(GarageStatsOverviewWidget::class)
            ->assertSee('Tiền thu trên hóa đơn hôm nay')
            ->assertSee('Tiền thu trên hóa đơn trong tháng');
        config(['garage.policies.revenue_date' => 'invoice']);
        Livewire::test(GarageStatsOverviewWidget::class)->assertSee('Đã thu trên hóa đơn lập hôm nay');
        Livewire::test(ActiveVehiclesInWorkshopWidget::class)->assertSee('Mọi xe chưa xong');
    }
}
