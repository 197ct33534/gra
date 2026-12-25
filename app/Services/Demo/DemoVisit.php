<?php

namespace App\Services\Demo;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\WorkOrderItemSource;
use App\Enums\WorkOrderItemStatus;
use App\Enums\WorkOrderItemType;
use App\Enums\WorkOrderStatus;
use App\Enums\WorkOrderType;
use App\Models\Appointment;
use App\Models\Part;
use App\Models\Service;
use App\Models\TechnicianTimeLog;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\QuoteApprovalService;
use App\Services\WorkOrderService;
use Illuminate\Support\Carbon;

class DemoVisit
{
    // Mã dịch vụ, yêu cầu của khách và vị trí phụ tùng tương ứng trong DemoCatalog.
    private const JOBS = [
        ['BD-5K', 'Bảo dưỡng định kỳ và thay lọc dầu', 0],
        ['TH-PHANH', 'Phanh trước kêu khi giảm tốc', 1],
        ['VS-DANGIA', 'Điều hòa có mùi, kiểm tra lọc gió', 2],
        ['THAY-ROTUYN', 'Gầm xe kêu khi qua đường xấu', 3],
        ['THAY-AC-QUY', 'Xe khó khởi động vào buổi sáng', 4],
        ['BD-20K', 'Bảo dưỡng và thay lọc gió động cơ', 5],
        ['THAY-CANG-A', 'Kiểm tra càng A bên trái và cân chỉnh lái', 6],
        ['SCAN-LOI', 'Kiểm tra đèn báo lỗi động cơ', null],
        ['KT-TIENGKEU', 'Kiểm tra tiếng kêu khi khởi động', null],
    ];

    public function __construct(private WorkOrderService $orders) {}

    public static function request(int $sequence): string
    {
        return self::JOBS[$sequence % count(self::JOBS)][1];
    }

    public function create(array $data, Vehicle $vehicle, Carbon $start, int $sequence, WorkOrderStatus $status, ?Appointment $appointment = null): WorkOrder
    {
        [$code, $request, $partIndex] = self::JOBS[$sequence % count(self::JOBS)];
        $service = Service::where('code', $code)->firstOrFail();
        $advisor = $data['staff']['sa'.(1 + $sequence % 2)];
        $technician = $data['staff']['tech'.(1 + $sequence % 4)];
        $order = WorkOrder::create([
            'code' => $this->orders->nextCode(), 'vehicle_id' => $vehicle->id,
            'order_type' => WorkOrderType::Standard, 'service_advisor_id' => $advisor,
            'reception_odo' => $vehicle->current_odo + 1200 + $sequence * 73 % 4400,
            'customer_request' => $request, 'status' => WorkOrderStatus::Reception,
            'promised_at' => $start->copy()->addMinutes(90)->utc(), 'vat_rate' => 8, 'discount_amount' => 0,
        ]);
        if ($appointment) {
            $appointment->update(['status' => AppointmentStatus::CheckedIn, 'work_order_id' => $order->id]);
        }
        $details = [
            'item_source' => WorkOrderItemSource::Stock, 'quantity' => 1, 'technician_id' => $technician,
            'revision_no' => 1, 'is_approved' => true,
        ];
        $labor = $order->items()->create($details + [
            'item_type' => WorkOrderItemType::Service, 'item_id' => $service->id,
            'unit_price' => $service->labor_cost, 'cost_price' => 0,
        ]);
        if ($partIndex !== null && isset($data['parts'][$vehicle->model])) {
            $part = Part::find($data['parts'][$vehicle->model][$partIndex]);
            if ($part && $part->availableQuantity() > 0) {
                $order->items()->create($details + [
                    'item_type' => WorkOrderItemType::Part, 'item_id' => $part->id,
                    'unit_price' => $part->selling_price, 'cost_price' => $part->cost_price,
                ]);
            }
        }

        $this->orders->recalculateTotals($order);
        if ($status->stockIsCommitted()) {
            $this->orders->approveWorkOrder($order, $advisor);
        }
        if ($status !== WorkOrderStatus::Delivered) {
            $order->update(['status' => $status]);
            if ($status === WorkOrderStatus::Quoted) {
                app(QuoteApprovalService::class)->ensureToken($order);
            }

            return $order;
        }

        $order->update(['status' => WorkOrderStatus::InProgress]);
        $minutes = $service->standard_time_minutes + $sequence % 11 - 5;
        $end = $start->copy()->addMinutes(10 + $minutes)->utc();
        Carbon::withTestNow($end, function () use ($order, $labor, $technician, $minutes, $end, $sequence, $advisor) {
            TechnicianTimeLog::create([
                'technician_id' => $technician, 'work_order_id' => $order->id, 'work_order_item_id' => $labor->id,
                'started_at' => $end->copy()->subMinutes($minutes), 'ended_at' => $end, 'minutes' => $minutes,
            ]);
            $labor->update(['actual_minutes' => $minutes, 'status' => WorkOrderItemStatus::Done]);
            $method = $sequence % 3 === 0 ? PaymentMethod::Card : PaymentMethod::BankTransfer;
            $paid = $sequence % 23 === 0 ? round($order->final_amount / 2) : $order->final_amount;
            $this->orders->issueInvoice($order, $method, $paid, 'Demo');
            $this->orders->completeDelivery($order, $advisor);
            if ($sequence % 3 !== 0) {
                $order->update(['feedback_score' => [5, 4, 5, 3, 5][$sequence % 5], 'feedback_at' => $end]);
            }
        });

        return $order;
    }
}
