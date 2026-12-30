<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\WorkOrderItemSource;
use App\Enums\WorkOrderItemType;
use App\Enums\WorkOrderStatus;
use App\Enums\WorkOrderType;
use App\Models\Service;
use App\Models\TechnicianPayAdjustment;
use App\Models\TechnicianTimeLog;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Lương khoán thợ: hưởng theo hạng mục công mình được gán trên các xe đã bàn giao.
 *
 * Thứ tự ưu tiên: khoán cố định theo dịch vụ → % riêng của thợ → % mặc định của gara.
 * Không tính khoán: phụ tùng, gia công ngoài, hạng mục khách từ chối, lệnh bảo hành làm lại.
 */
class PayrollService
{
    public static function defaultRate(): float
    {
        return (float) config('garage.default_commission_percent', 30);
    }

    public static function rateFor(?User $technician): float
    {
        return $technician?->commission_rate !== null ? (float) $technician->commission_rate : self::defaultRate();
    }

    public function payoutFor(WorkOrderItem $item, WorkOrder $order, ?Service $service = null, ?User $technician = null): float
    {
        if ($item->item_type !== WorkOrderItemType::Service
            || $item->technician_id === null
            || $item->is_approved === false
            || $item->source() === WorkOrderItemSource::Subcontract
            || $order->order_type === WorkOrderType::WarrantyRedo) {
            return 0.0;
        }

        $service ??= Service::query()->find($item->item_id);

        if ($service instanceof Service && $service->technician_payout !== null) {
            return round((float) $service->technician_payout * (float) $item->quantity, 2);
        }

        $technician ??= User::query()->find($item->technician_id);

        return round((float) $item->subtotal * self::rateFor($technician) / 100, 2);
    }

    /**
     * Chốt tiền khoán từng dòng lúc bàn giao xe.
     */
    public function snapshot(WorkOrder $order): void
    {
        $items = $order->items()->get();
        $services = Service::query()->whereIn('id', $items->where('item_type', WorkOrderItemType::Service)->pluck('item_id'))->get()->keyBy('id');
        $technicians = User::query()->whereIn('id', $items->pluck('technician_id')->filter())->get()->keyBy('id');

        foreach ($items as $item) {
            $item->technician_payout = $this->payoutFor($item, $order, $services->get($item->item_id), $technicians->get($item->technician_id));
            $item->saveQuietly();
        }
    }

    /**
     * @return array{start: Carbon, end: Carbon}
     */
    public static function monthRange(string $month): array
    {
        $timezone = (string) config('garage.timezone');
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01', $timezone)->startOfMonth();

        return ['start' => $start->copy()->utc(), 'end' => $start->copy()->endOfMonth()->utc()];
    }

    /**
     * Hạng mục công đã bàn giao trong tháng có gán thợ.
     *
     * @return Collection<int, WorkOrderItem>
     */
    public function deliveredLaborItems(string $month, ?int $technicianId = null): Collection
    {
        ['start' => $start, 'end' => $end] = self::monthRange($month);

        return WorkOrderItem::query()
            ->where('item_type', WorkOrderItemType::Service)
            ->whereNotNull('technician_id')
            ->where('is_approved', true)
            ->when($technicianId !== null, fn (Builder $query): Builder => $query->where('technician_id', $technicianId))
            ->whereHas('workOrder', fn (Builder $query): Builder => $query
                ->where('status', WorkOrderStatus::Delivered)
                ->whereBetween('delivered_at', [$start, $end]))
            ->with(['workOrder.vehicle', 'technician', 'service'])
            ->orderBy('work_order_id')
            ->get();
    }

    /**
     * Tiền khoán của dòng: số đã chốt, hoặc tính lại theo mức hiện hành cho lệnh bàn giao trước khi có tính năng này.
     */
    public function itemPayout(WorkOrderItem $item): float
    {
        return $item->technician_payout !== null
            ? (float) $item->technician_payout
            : $this->payoutFor($item, $item->workOrder, $item->service, $item->technician);
    }

    /**
     * @return list<array{
     *     technician: User,
     *     jobs: int,
     *     cars: int,
     *     labor: float,
     *     payout: float,
     *     base_salary: float,
     *     allowances: float,
     *     deductions: float,
     *     total_pay: float,
     *     minutes: int,
     *     actual_minutes: int,
     *     redo: int,
     *     rate: float
     * }>
     */
    public function technicianSummary(string $month): array
    {
        ['start' => $start, 'end' => $end] = self::monthRange($month);
        $items = $this->deliveredLaborItems($month);
        $adjustments = TechnicianPayAdjustment::query()
            ->where('month', $month)
            ->get()
            ->keyBy('technician_id');
        $redo = $this->redoCounts($items, $start, $end);
        // Thợ đã chuyển sang việc khác vẫn còn dòng ở tháng họ có tiền khoán hoặc lương, nếu không gara trả thiếu.
        $technicians = User::query()
            ->where(fn (Builder $query): Builder => $query->active()->where('role', UserRole::Technician))
            ->orWhereIn('id', $items->pluck('technician_id')->merge($adjustments->keys())->merge(array_keys($redo))->unique())
            ->orderBy('name')
            ->get();

        $orderLevelLogs = TechnicianTimeLog::query()
            ->whereNull('work_order_item_id')
            ->whereNotNull('minutes')
            ->whereHas('workOrder', fn (Builder $query): Builder => $query
                ->where('status', WorkOrderStatus::Delivered)
                ->whereBetween('delivered_at', [$start, $end]))
            ->get()
            ->groupBy('technician_id');

        $rows = [];

        foreach ($technicians as $technician) {
            $own = $items->where('technician_id', $technician->id);
            $adjustment = $adjustments->get($technician->id);

            $payout = round((float) $own->sum(fn (WorkOrderItem $item): float => $this->itemPayout($item)), 2);
            $baseSalary = round((float) ($adjustment?->base_salary ?? 0), 2);
            $allowances = round((float) ($adjustment?->allowances ?? 0), 2);
            $deductions = round((float) ($adjustment?->deductions ?? 0), 2);
            $itemActual = (int) $own->sum(fn (WorkOrderItem $item): int => (int) ($item->actual_minutes ?? 0));
            $orderActual = (int) ($orderLevelLogs->get($technician->id)?->sum('minutes') ?? 0);

            $rows[] = [
                'technician' => $technician,
                'jobs' => $own->count(),
                'cars' => $own->pluck('work_order_id')->unique()->count(),
                'labor' => round((float) $own->sum(fn (WorkOrderItem $item): float => (float) $item->subtotal), 2),
                'payout' => $payout,
                'base_salary' => $baseSalary,
                'allowances' => $allowances,
                'deductions' => $deductions,
                'total_pay' => round($baseSalary + $allowances + $payout - $deductions, 2),
                'minutes' => (int) $own->sum(fn (WorkOrderItem $item): float => (float) $item->quantity * (int) ($item->service?->standard_time_minutes ?? 0)),
                'actual_minutes' => $itemActual + $orderActual,
                'redo' => $redo[$technician->id] ?? 0,
                'rate' => self::rateFor($technician),
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['total_pay'] <=> $a['total_pay'] ?: $b['payout'] <=> $a['payout']);

        return $rows;
    }

    /**
     * Số việc phải làm lại trong tháng: ghi cho người làm lần đầu, hoặc người sửa lại nếu gara chọn vậy.
     *
     * @param  Collection<int, WorkOrderItem>  $items
     * @return array<int, int> id thợ => số việc
     */
    private function redoCounts(Collection $items, Carbon $start, Carbon $end): array
    {
        if (config('garage.policies.redo_counts_for') === 'redo') {
            return $items
                ->filter(fn (WorkOrderItem $item): bool => $item->workOrder?->order_type === WorkOrderType::WarrantyRedo)
                ->countBy('technician_id')
                ->all();
        }

        return WorkOrder::query()
            ->where('order_type', WorkOrderType::WarrantyRedo)
            ->where('status', WorkOrderStatus::Delivered)
            ->whereBetween('delivered_at', [$start, $end])
            ->with('warrantyCard.workOrderItem')
            ->get()
            ->map(fn (WorkOrder $order): ?int => $order->warrantyCard?->workOrderItem?->technician_id)
            ->filter()
            ->countBy()
            ->all();
    }

    public function upsertAdjustment(
        int $technicianId,
        string $month,
        float $baseSalary,
        float $allowances,
        float $deductions,
        int $updatedBy,
    ): TechnicianPayAdjustment {
        return TechnicianPayAdjustment::query()->updateOrCreate(
            ['technician_id' => $technicianId, 'month' => $month],
            [
                'base_salary' => max(0, round($baseSalary, 2)),
                'allowances' => max(0, round($allowances, 2)),
                'deductions' => max(0, round($deductions, 2)),
                'updated_by' => $updatedBy,
            ],
        );
    }

    public function totalPayrollCost(string $month): float
    {
        return round((float) collect($this->technicianSummary($month))->sum('total_pay'), 2);
    }

    /**
     * Năng suất cầu nâng: số xe, tiền công, thời gian xe nằm trên cầu trung bình.
     *
     * @return list<array{lift: string, cars: int, labor: float, parts: float, avg_hours: float}>
     */
    public function liftSummary(string $month): array
    {
        ['start' => $start, 'end' => $end] = self::monthRange($month);
        $orders = WorkOrder::query()
            ->where('status', WorkOrderStatus::Delivered)
            ->whereBetween('delivered_at', [$start, $end])
            ->get(['id', 'lift_bay', 'total_labor_amount', 'total_parts_amount', 'created_at', 'delivered_at']);
        $rows = [];

        foreach ($orders->groupBy(fn (WorkOrder $order): string => $order->lift_bay ?: 'Chưa xếp cầu') as $lift => $group) {
            $hours = $group->map(fn (WorkOrder $order): float => $order->created_at !== null && $order->delivered_at !== null
                ? $order->created_at->diffInMinutes($order->delivered_at) / 60
                : 0.0);

            $rows[] = [
                'lift' => (string) $lift,
                'cars' => $group->count(),
                'labor' => round((float) $group->sum('total_labor_amount'), 2),
                'parts' => round((float) $group->sum('total_parts_amount'), 2),
                'avg_hours' => round((float) $hours->avg(), 1),
            ];
        }

        usort($rows, fn (array $a, array $b): int => strnatcmp($a['lift'], $b['lift']));

        return $rows;
    }

    public function monthlyPayoutFor(User $technician, string $month): float
    {
        return round((float) $this->deliveredLaborItems($month, $technician->id)->sum(fn (WorkOrderItem $item): float => $this->itemPayout($item)), 2);
    }

    public static function currentMonth(): string
    {
        return Carbon::now((string) config('garage.timezone'))->format('Y-m');
    }
}
