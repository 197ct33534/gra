<?php

namespace App\Services;

use App\Enums\WorkOrderStatus;
use App\Models\Part;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * Bảng điều phối xưởng: gom lệnh theo cột và chuyển cột theo đúng quy tắc giữ kho.
 */
class WorkshopBoardService
{
    public const DIAGNOSING = 'diagnosing';

    public const QUOTED = 'quoted';

    public const IN_PROGRESS = 'in_progress';

    public const WAITING_PARTS = 'waiting_parts';

    public const QC = 'qc';

    public function __construct(private readonly WorkOrderService $workOrders) {}

    /**
     * @return array<string, string>
     */
    public static function columns(): array
    {
        return [
            self::DIAGNOSING => 'Chờ chẩn đoán',
            self::QUOTED => 'Chờ khách duyệt',
            self::IN_PROGRESS => 'Đang sửa chữa',
            self::WAITING_PARTS => 'Chờ phụ tùng / Cần mua ngoài',
            self::QC => 'KCS & Chờ giao xe',
        ];
    }

    public static function columnFor(WorkOrder $order): ?string
    {
        return match ($order->status) {
            WorkOrderStatus::Reception, WorkOrderStatus::Diagnosing => self::DIAGNOSING,
            WorkOrderStatus::Quoted => self::QUOTED,
            WorkOrderStatus::CustomerApproved, WorkOrderStatus::InProgress => $order->needs_restock ? self::WAITING_PARTS : self::IN_PROGRESS,
            WorkOrderStatus::Qc, WorkOrderStatus::Completed => self::QC,
            WorkOrderStatus::Delivered => null,
        };
    }

    /**
     * @return array<string, Collection<int, WorkOrder>>
     */
    public function board(): array
    {
        $orders = WorkOrder::query()
            ->where('status', '!=', WorkOrderStatus::Delivered)
            ->with(['customer', 'vehicle', 'serviceAdvisor', 'items.service', 'items.technician', 'openTimeLogs.technician'])
            ->withCount(['items as approved_items_count' => fn ($query) => $query->where('is_approved', true)])
            ->orderByRaw('promised_at is null')
            ->orderBy('promised_at')
            ->orderBy('created_at')
            ->get();

        $board = [];

        foreach (array_keys(self::columns()) as $column) {
            $board[$column] = $orders
                ->filter(fn (WorkOrder $order): bool => self::columnFor($order) === $column)
                ->values();
        }

        return $board;
    }

    /**
     * Xe đang ở từng cầu nâng, đủ mọi cầu kể cả cầu trống. Hơn một xe trong một cầu nghĩa là xếp trùng.
     *
     * @param  array<string, Collection<int, WorkOrder>>  $board
     * @return array<string, SupportCollection<int, WorkOrder>>
     */
    public static function liftMap(array $board): array
    {
        $byBay = collect($board)->flatMap(fn (Collection $orders): array => $orders->all())
            ->filter(fn (WorkOrder $order): bool => filled($order->lift_bay))
            ->groupBy('lift_bay');

        return collect(config('garage.lift_bays', []))
            ->mapWithKeys(fn (string $bay): array => [$bay => $byBay->get($bay, collect())])
            ->all();
    }

    /**
     * Chuyển lệnh sang cột khác. Kéo lệnh chưa duyệt sang cột sửa chữa nghĩa là khách đã đồng ý: duyệt và giữ kho.
     * Kéo lệnh đã duyệt về cột chẩn đoán/báo giá: hủy duyệt, nhả kho (không cho phép khi đã lập hóa đơn).
     *
     * @return list<string> Cảnh báo thiếu hàng nếu vừa duyệt.
     */
    public function move(WorkOrder $workOrder, string $column, int $userId): array
    {
        if (! array_key_exists($column, self::columns())) {
            throw new DomainException('Cột không hợp lệ.');
        }

        $warnings = DB::transaction(function () use ($workOrder, $column, $userId): array {
            $locked = WorkOrder::query()->whereKey($workOrder->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === WorkOrderStatus::Delivered) {
                throw new DomainException('Xe đã bàn giao, không chuyển trạng thái được.');
            }

            if (self::columnFor($locked) === $column) {
                return [];
            }

            $this->assertCanMove(User::query()->find($userId), $locked, $column);

            $warnings = [];
            $justApproved = false;
            $preApproval = in_array($column, [self::DIAGNOSING, self::QUOTED], true);

            if ($preApproval && $locked->status->stockIsCommitted()) {
                if ($locked->invoices()->exists()) {
                    throw new DomainException('Lệnh đã lập hóa đơn, không đưa về bước báo giá được.');
                }

                $this->workOrders->cancelApproval($locked, $userId);
                $locked->refresh();
            }

            if (! $preApproval && ! $locked->status->stockIsCommitted()) {
                $warnings = $this->workOrders->approveWorkOrder($locked, $userId);
                $justApproved = true;
                $locked->refresh();
            }

            match ($column) {
                self::DIAGNOSING => $locked->status = WorkOrderStatus::Diagnosing,
                self::QUOTED => $locked->status = WorkOrderStatus::Quoted,
                self::IN_PROGRESS => $this->toInProgress($locked, $justApproved && $warnings !== []),
                self::WAITING_PARTS => $this->toWaitingParts($locked),
                self::QC => $this->toQc($locked),
            };

            $locked->save();

            return $warnings;
        });

        $workOrder->refresh();

        return $warnings;
    }

    /**
     * Kéo sang cột này có làm khách "đã duyệt" hoặc "hủy duyệt" báo giá không: true = duyệt, false = hủy, null = không đụng tới.
     */
    public static function quoteChange(WorkOrder $order, string $column): ?bool
    {
        $toApproved = in_array($column, self::workshopColumns(), true);

        return $toApproved === $order->status->stockIsCommitted() ? null : $toApproved;
    }

    /**
     * Phụ tùng kho của lệnh đã duyệt mà tồn thật không đủ để lắp.
     *
     * @return list<string>
     */
    public static function shortages(WorkOrder $order): array
    {
        if (! config('garage.policies.board_warn_shortage') || ! $order->status->stockIsCommitted() || $order->stock_exported_at !== null) {
            return [];
        }

        return $order->items()
            ->where('is_approved', true)
            ->where('revision_no', '<=', max(1, (int) $order->approved_revision))
            ->with('part')
            ->get()
            ->filter(fn (WorkOrderItem $item): bool => $item->isStockPart() && $item->part instanceof Part)
            ->groupBy('item_id')
            ->filter(fn (SupportCollection $lines): bool => $lines->sum(fn (WorkOrderItem $item): float => (float) $item->quantity) > $lines->first()->part->stock_quantity)
            ->map(fn (SupportCollection $lines): string => $lines->first()->part->name.': cần '.(float) $lines->sum(fn (WorkOrderItem $item): float => (float) $item->quantity).', kho còn '.$lines->first()->part->stock_quantity)
            ->values()
            ->all();
    }

    /**
     * Bắt đầu làm lệnh khách vừa duyệt. Trên bảng hai trạng thái này chung một cột nên move() không đổi gì.
     */
    public function start(WorkOrder $workOrder, int $userId): void
    {
        DB::transaction(function () use ($workOrder, $userId): void {
            $locked = WorkOrder::query()->whereKey($workOrder->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== WorkOrderStatus::CustomerApproved) {
                throw new DomainException('Chỉ bắt đầu sửa lệnh khách vừa duyệt.');
            }

            $this->assertCanMove(User::query()->find($userId), $locked, self::IN_PROGRESS);
            $this->toInProgress($locked, false);
            $locked->save();
        });

        $workOrder->refresh();
    }

    /**
     * Cầu đang có xe vẫn xếp được (thực tế có lúc đang đổi xe), nhưng trả về biển số các xe đó để cảnh báo.
     *
     * @return list<string>
     */
    public function assignLift(WorkOrder $workOrder, ?string $liftBay): array
    {
        $bay = filled($liftBay) ? trim((string) $liftBay) : null;
        $validBays = config('garage.lift_bays', []);

        if ($bay !== null && ! in_array($bay, $validBays, true)) {
            throw new DomainException('Cầu nâng không hợp lệ.');
        }

        $others = DB::transaction(function () use ($workOrder, $bay): array {
            $locked = WorkOrder::query()->whereKey($workOrder->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === WorkOrderStatus::Delivered) {
                throw new DomainException('Xe đã bàn giao, không đổi cầu nâng được.');
            }

            $locked->lift_bay = $bay;
            $locked->save();

            return $bay === null ? [] : WorkOrder::query()
                ->with('vehicle')
                ->where('lift_bay', $bay)
                ->where('status', '!=', WorkOrderStatus::Delivered)
                ->whereKeyNot($locked->getKey())
                ->get()
                ->map(fn (WorkOrder $order): string => $order->vehicle?->license_plate ?? $order->code)
                ->values()
                ->all();
        });

        $workOrder->refresh();

        return $others;
    }

    /**
     * Cột thợ được tự chuyển: chỉ trong khâu sửa chữa. Duyệt / hủy duyệt là việc của cố vấn với khách.
     *
     * @return list<string>
     */
    public static function workshopColumns(): array
    {
        return [self::IN_PROGRESS, self::WAITING_PARTS, self::QC];
    }

    public static function canMoveTo(?User $user, WorkOrder $order, string $column): bool
    {
        if (! $user instanceof User || ! $user->isTechnician()) {
            return true;
        }

        return in_array($column, self::workshopColumns(), true)
            && in_array(self::columnFor($order), self::workshopColumns(), true);
    }

    private function assertCanMove(?User $user, WorkOrder $order, string $column): void
    {
        if (! self::canMoveTo($user, $order, $column)) {
            throw new DomainException('Kỹ thuật viên chỉ chuyển xe giữa Đang sửa, Chờ phụ tùng và KCS. Duyệt báo giá do cố vấn dịch vụ làm.');
        }
    }

    private function toInProgress(WorkOrder $order, bool $stillShort): void
    {
        $order->status = WorkOrderStatus::InProgress;
        // Kéo về "Đang sửa" = hàng đã về; riêng lần vừa duyệt mà kho thiếu thì vẫn giữ cờ chờ đồ.
        $order->needs_restock = $stillShort;
    }

    private function toWaitingParts(WorkOrder $order): void
    {
        if (in_array($order->status, [WorkOrderStatus::Qc, WorkOrderStatus::Completed], true)) {
            $order->status = WorkOrderStatus::InProgress;
        }

        $order->needs_restock = true;
    }

    private function toQc(WorkOrder $order): void
    {
        if ($order->status !== WorkOrderStatus::Completed) {
            $order->status = WorkOrderStatus::Qc;
        }

        $order->needs_restock = false;
    }
}
