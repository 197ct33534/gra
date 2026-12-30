<?php

namespace App\Http\Controllers;

use App\Enums\WorkOrderItemType;
use App\Enums\WorkOrderStatus;
use App\Services\CustomerPortalService;
use App\Support\VietnameseMoney;
use DomainException;
use Illuminate\View\View;

class PublicStatusController extends Controller
{
    public function journey(string $screen): View
    {
        abort_unless(config('garage.preview'), 404);

        $now = now(config('garage.timezone') ?: 'Asia/Ho_Chi_Minh');
        $return = $now->copy()->addDay()->setTime(10, 30);
        if ($return->isSunday()) {
            $return->addDay();
        }
        $items = collect([
            [WorkOrderItemType::Part, 'Dầu máy và lọc dầu', 350000],
            [WorkOrderItemType::Service, 'Công thay dầu, kiểm tra phanh và các mức dung dịch', 100000],
        ])->map(fn ($row) => (object) [
            'item_type' => $row[0], 'demoName' => $row[1], 'quantity' => 1,
            'unit_price' => $row[2], 'subtotal' => $row[2], 'is_approved' => true,
        ]);
        $order = (object) [
            'code' => 'DEMO-01',
            'vehicle' => (object) ['brand' => 'Toyota', 'model' => 'Vios', 'year' => 2022,
                'license_plate' => 'XE MẪU'],
            'customer' => null, 'created_at' => $now, 'promised_at' => $return,
            'status' => WorkOrderStatus::InProgress, 'items' => $items,
            'vat_rate' => 10, 'final_amount' => $items->sum('subtotal') * 1.1,
            'body_inspection' => null, 'delivered_at' => null,
        ];

        return view('public.'.$screen, [
            'journeyDemo' => true, 'garage' => config('garage'), 'order' => $order,
            'money' => fn ($value) => VietnameseMoney::format($value),
            'showMoney' => true,
            'timeline' => collect(['Tiếp nhận', 'Kiểm tra', 'Duyệt báo giá', 'Đang sửa chữa', 'Giao xe'])
                ->map(fn ($label, $i) => ['label' => $label, 'done' => $i < 3, 'current' => $i === 3])->all(),
        ]);
    }

    public function show(string $token, CustomerPortalService $portal): View
    {
        try {
            $order = $portal->findByStatusToken($token);
        } catch (DomainException $e) {
            abort(response()->view('public.link-invalid', ['message' => $e->getMessage()], 404));
        }

        $showMoney = in_array($order->status, [
            WorkOrderStatus::Quoted,
            WorkOrderStatus::CustomerApproved,
            WorkOrderStatus::InProgress,
            WorkOrderStatus::Qc,
            WorkOrderStatus::Completed,
            WorkOrderStatus::Delivered,
        ], true);

        return view('public.status', [
            'order' => $order,
            'token' => $token,
            'garage' => config('garage'),
            'showMoney' => $showMoney,
            'split' => $order->isInsuranceClaim() ? $order->paymentSplit() : null,
            'timeline' => $this->timeline($order->status),
        ]);
    }

    /**
     * @return list<array{key: string, label: string, done: bool, current: bool, note: string}>
     */
    private function timeline(WorkOrderStatus $status): array
    {
        $steps = [
            WorkOrderStatus::Reception->value => 'Tiếp nhận',
            WorkOrderStatus::Diagnosing->value => 'Chẩn đoán',
            WorkOrderStatus::Quoted->value => 'Báo giá',
            WorkOrderStatus::CustomerApproved->value => 'Đã duyệt',
            WorkOrderStatus::InProgress->value => 'Đang sửa',
            WorkOrderStatus::Qc->value => 'Kiểm tra',
            WorkOrderStatus::Completed->value => 'Hoàn thành',
            WorkOrderStatus::Delivered->value => 'Bàn giao',
        ];

        // Bước hiện tại đang chờ ai làm gì. Các bước khác là thợ đang làm.
        $note = match ($status) {
            WorkOrderStatus::Quoted => 'Chờ bạn duyệt',
            WorkOrderStatus::CustomerApproved => 'Chờ thợ nhận xe',
            WorkOrderStatus::Completed => 'Mời bạn tới nhận xe',
            default => 'Đang thực hiện',
        };

        $order = array_keys($steps);
        $currentIdx = array_search($status->value, $order, true);
        if ($currentIdx === false) {
            $currentIdx = 0;
        }

        $out = [];
        foreach ($steps as $key => $label) {
            $idx = array_search($key, $order, true);
            $out[] = [
                'key' => $key,
                'label' => $label,
                'done' => $idx !== false && $idx < $currentIdx,
                'current' => $key === $status->value,
                'note' => $note,
            ];
        }

        return $out;
    }
}
