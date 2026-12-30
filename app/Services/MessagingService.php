<?php

namespace App\Services;

use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Enums\InvoicePayer;
use App\Enums\WorkOrderStatus;
use App\Messaging\MessageDeliveryException;
use App\Messaging\MessageGateway;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\Invoice;
use App\Models\Vehicle;
use App\Models\VehicleRecommendation;
use App\Models\WorkOrder;
use App\Support\VietnameseMoney;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Giữ khách: nhắc bảo dưỡng đúng hạn từng xe và báo khách khi gara nhận được tiền.
 */
class MessagingService
{
    public function __construct(private readonly MessageGateway $gateway) {}

    /**
     * Xe đã đến hạn hoặc sắp đến hạn, không tính xe đang nằm xưởng.
     *
     * @return Collection<int, array{vehicle: Vehicle, status: string, label: string, due: ?string, last_reminder: ?CustomerMessage}>
     */
    public function dueVehicles(): Collection
    {
        $withinDays = (int) config('garage.maintenance.remind_before_days', 14);
        $timezone = (string) config('garage.timezone');
        $lastReminders = CustomerMessage::query()
            ->whereIn('id', CustomerMessage::query()
                ->selectRaw('max(id)')
                ->where('type', CustomerMessageType::MaintenanceReminder)
                ->groupBy('vehicle_id'))
            ->get()
            ->keyBy('vehicle_id');

        return Vehicle::query()
            ->with(['customer', 'workOrders.items'])
            ->whereDoesntHave('workOrders', fn (Builder $query): Builder => $query->where('status', '!=', WorkOrderStatus::Delivered))
            ->get()
            ->map(function (Vehicle $vehicle) use ($withinDays, $timezone, $lastReminders): ?array {
                $status = $vehicle->reminderStatus($withinDays);

                if ($status === null) {
                    return null;
                }

                return [
                    'vehicle' => $vehicle,
                    'status' => $status,
                    'label' => match (true) {
                        $status === 'overdue' => 'Quá hạn',
                        self::expectedDatePassed($vehicle) => 'Tới hạn theo dự kiến',
                        default => 'Sắp đến hạn',
                    },
                    'due' => $vehicle->predictedServiceDate()?->timezone($timezone)->format('d/m/Y'),
                    'last_reminder' => $lastReminders->get($vehicle->id),
                ];
            })
            ->filter()
            ->sortBy(fn (array $row): string => ($row['status'] === 'overdue' ? '0' : '1').$row['vehicle']->license_plate)
            ->values();
    }

    public function queueMaintenanceReminder(Vehicle $vehicle, ?int $userId = null): CustomerMessage
    {
        $vehicle->loadMissing('customer');
        $customer = $vehicle->customer;

        if (! $customer instanceof Customer) {
            throw new DomainException("Xe {$vehicle->license_plate} chưa có chủ xe.");
        }

        if ($customer->reminder_opt_out) {
            throw new DomainException("Khách {$customer->name} đã từ chối nhận tin nhắc.");
        }

        if (! $customer->messaging_opt_in) {
            throw new DomainException("Khách {$customer->name} chưa đồng ý nhận tin.");
        }

        $phone = self::normalizePhone($customer->phone);

        if ($phone === null) {
            throw new DomainException("Số điện thoại của {$customer->name} không hợp lệ.");
        }

        // Danh sách mở từ sáng, xe đã vào xưởng hoặc vừa bảo dưỡng xong thì thôi nhắc.
        if (($reason = $this->reminderNotNeeded($vehicle)) !== null) {
            throw new DomainException("Xe {$vehicle->license_plate} {$reason}.");
        }

        $againAfter = (int) config('garage.maintenance.remind_again_after_days', 30);
        $recent = CustomerMessage::query()
            ->where('vehicle_id', $vehicle->id)
            ->where('type', CustomerMessageType::MaintenanceReminder)
            ->whereIn('status', [CustomerMessageStatus::Pending, CustomerMessageStatus::Sent])
            ->where('created_at', '>=', now()->subDays($againAfter))
            ->exists();

        if ($recent) {
            throw new DomainException("Xe {$vehicle->license_plate} đã được nhắc trong {$againAfter} ngày gần đây.");
        }

        return CustomerMessage::query()->create([
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'type' => CustomerMessageType::MaintenanceReminder,
            'channel' => (string) config('garage.messaging.channel', 'zalo'),
            'phone' => $phone,
            'body' => $this->reminderBody($vehicle),
            'status' => CustomerMessageStatus::Pending,
            'scheduled_at' => now(),
            'created_by' => $userId,
        ]);
    }

    public function queueStatusUpdate(WorkOrder $order): ?CustomerMessage
    {
        if (! (bool) config('garage.status_notify.enabled', true)) {
            return null;
        }

        $notifyable = [
            WorkOrderStatus::Quoted,
            WorkOrderStatus::CustomerApproved,
            WorkOrderStatus::InProgress,
            WorkOrderStatus::Qc,
            WorkOrderStatus::Completed,
            WorkOrderStatus::Delivered,
        ];

        if (! in_array($order->status, $notifyable, true)) {
            return null;
        }

        $order->loadMissing('customer', 'vehicle');
        $customer = $order->customer;
        $phone = self::normalizePhone($customer?->phone);

        if (! $customer instanceof Customer || $phone === null || ! $customer->messaging_opt_in) {
            return null;
        }

        $already = CustomerMessage::query()
            ->where('work_order_id', $order->id)
            ->where('type', CustomerMessageType::StatusUpdate)
            ->where('template_code', $order->status->value)
            ->where(function (Builder $query): void {
                $query->where('status', CustomerMessageStatus::Pending)
                    ->orWhere(function (Builder $sent): void {
                        $sent->where('status', CustomerMessageStatus::Sent)
                            ->where('created_at', '>=', now()->subMinutes(15));
                    });
            })
            ->exists();

        if ($already) {
            return null;
        }

        $statusUrl = app(CustomerPortalService::class)->statusUrl($order);
        $body = config('garage.name').': xe '.$order->vehicle?->license_plate
            .' ('.$order->code.') đang ở bước «'.$order->status->getLabel().'».'
            .' Theo dõi: '.$statusUrl;

        return CustomerMessage::query()->create([
            'customer_id' => $customer->id,
            'vehicle_id' => $order->vehicle_id,
            'work_order_id' => $order->id,
            'type' => CustomerMessageType::StatusUpdate,
            'channel' => (string) config('garage.messaging.channel', 'zalo'),
            'phone' => $phone,
            'body' => $body,
            'status' => CustomerMessageStatus::Pending,
            'template_code' => $order->status->value,
            'scheduled_at' => now(),
        ]);
    }

    public function queueFeedbackRequest(WorkOrder $order): ?CustomerMessage
    {
        $order->loadMissing('customer', 'vehicle');
        $customer = $order->customer;
        $phone = self::normalizePhone($customer?->phone);

        if (! $customer instanceof Customer || $phone === null || ! $customer->messaging_opt_in) {
            return null;
        }

        if ($order->delivered_at === null || $order->feedback_at !== null) {
            return null;
        }

        $exists = CustomerMessage::query()
            ->where('work_order_id', $order->id)
            ->where('type', CustomerMessageType::FeedbackRequest)
            ->exists();

        if ($exists) {
            return null;
        }

        $url = app(CustomerPortalService::class)->feedbackUrl($order);
        $body = config('garage.name').' cảm ơn quý khách đã tin tưởng (xe '
            .($order->vehicle?->license_plate ?? '').'). '
            .'Cho gara xin 30 giây đánh giá: '.$url;

        return CustomerMessage::query()->create([
            'customer_id' => $customer->id,
            'vehicle_id' => $order->vehicle_id,
            'work_order_id' => $order->id,
            'type' => CustomerMessageType::FeedbackRequest,
            'channel' => (string) config('garage.messaging.channel', 'zalo'),
            'phone' => $phone,
            'body' => $body,
            'status' => CustomerMessageStatus::Pending,
            'scheduled_at' => now(),
        ]);
    }

    /**
     * Tin nhắc lịch, đã nhận tiền, hóa đơn điện tử là việc của chính khách nên mặc định vẫn gửi khi khách chưa đồng ý nhận tin.
     */
    public static function mayReceiveServiceMessages(?Customer $customer): bool
    {
        return ! config('garage.policies.service_messages_need_consent') || (bool) $customer?->messaging_opt_in;
    }

    public function queuePaymentReceipt(Invoice $invoice, float $received): ?CustomerMessage
    {
        $invoice->loadMissing('workOrder.customer', 'workOrder.vehicle');
        $customer = $invoice->workOrder?->customer;
        $phone = self::normalizePhone($customer?->phone);

        if (! $customer instanceof Customer || $phone === null || $invoice->payer_type === InvoicePayer::Insurance || ! self::mayReceiveServiceMessages($customer)) {
            return null;
        }

        $outstanding = $invoice->outstandingAmount();
        $body = config('garage.name').' đã nhận '.VietnameseMoney::format($received)
            .' cho hóa đơn '.$invoice->invoice_number.' (xe '.$invoice->workOrder?->vehicle?->license_plate.'). '
            .($outstanding > 0 ? 'Còn lại: '.VietnameseMoney::format($outstanding).'.' : 'Đã thanh toán đủ.')
            .' Cảm ơn quý khách!';

        return CustomerMessage::query()->create([
            'customer_id' => $customer->id,
            'vehicle_id' => $invoice->workOrder?->vehicle_id,
            'invoice_id' => $invoice->id,
            'type' => CustomerMessageType::PaymentReceipt,
            'channel' => (string) config('garage.messaging.channel', 'zalo'),
            'phone' => $phone,
            'body' => $body,
            'status' => CustomerMessageStatus::Pending,
            'scheduled_at' => now(),
        ]);
    }

    /**
     * Gửi các tin đến giờ; lỗi một tin không chặn các tin khác.
     *
     * @return array{sent: int, failed: int, skipped: int}
     */
    public function sendPending(int $limit = 50): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        $messages = CustomerMessage::query()
            ->where('status', CustomerMessageStatus::Pending)
            ->where('scheduled_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($messages as $message) {
            try {
                $this->deliver($message);
            } catch (DomainException) {
                continue; // Người khác vừa bấm gửi tin này.
            }

            $result[match ($message->status) {
                CustomerMessageStatus::Sent => 'sent',
                CustomerMessageStatus::Skipped => 'skipped',
                default => 'failed',
            }]++;
        }

        return $result;
    }

    public function deliver(CustomerMessage $message): bool
    {
        $message->refresh();

        if ($message->status === CustomerMessageStatus::Sent) {
            throw new DomainException('Tin này đã gửi rồi.');
        }

        if ($message->status === CustomerMessageStatus::Skipped) {
            throw new DomainException('Tin này đã bỏ qua, không gửi lại.');
        }

        if (($reason = $this->skipReason($message)) !== null) {
            $message->update(['status' => CustomerMessageStatus::Skipped, 'error' => $reason]);

            return false;
        }

        $this->claim($message);
        $maxAttempts = max(1, (int) config('garage.messaging_retry.max_attempts', 3));

        try {
            $message->provider_message_id = $this->gateway->send($message);
            $message->status = CustomerMessageStatus::Sent;
            $message->sent_at = now();
            $message->error = null;
            $message->save();

            return true;
        } catch (MessageDeliveryException $exception) {
            $message->error = mb_substr($exception->getMessage(), 0, 250);

            if ($message->attempts >= $maxAttempts) {
                $message->status = CustomerMessageStatus::Failed;
            } else {
                // Giữ pending để lần schedule sau thử lại.
                $message->status = CustomerMessageStatus::Pending;
                $message->scheduled_at = now()->addMinutes(5 * $message->attempts);
            }

            $message->save();

            return false;
        }
    }

    /**
     * Nhân viên bấm gửi ngay / gửi lại một tin. Kết quả nằm ở status và error của tin trả về.
     */
    public function retry(CustomerMessage $message): CustomerMessage
    {
        $message->refresh();

        if (in_array($message->status, [CustomerMessageStatus::Pending, CustomerMessageStatus::Failed], true)) {
            $message->update(['phone' => self::currentPhone($message)]);
        }

        $this->deliver($message);

        return $message;
    }

    /**
     * Số đang ghi trong hồ sơ khách: số cũ gõ sai đã sửa thì gửi lại phải tới số mới.
     */
    public static function currentPhone(CustomerMessage $message): string
    {
        return self::normalizePhone($message->customer?->phone) ?? $message->phone;
    }

    /**
     * Giành quyền gửi tin: máy tự gửi mỗi 5 phút và nhân viên bấm cùng lúc thì chỉ một bên gửi.
     * Đang gửi = vừa thử trong một phút qua và chưa có lỗi trả về.
     */
    private function claim(CustomerMessage $message): void
    {
        $claimed = CustomerMessage::query()
            ->whereKey($message->id)
            ->whereIn('status', [CustomerMessageStatus::Pending, CustomerMessageStatus::Failed])
            ->where('attempts', $message->attempts)
            ->where(fn (Builder $query): Builder => $query
                ->whereNotNull('error')
                ->orWhereNull('last_attempt_at')
                ->orWhere('last_attempt_at', '<=', now()->subMinute()))
            ->update(['attempts' => $message->attempts + 1, 'last_attempt_at' => now(), 'error' => null]);

        if ($claimed !== 1) {
            throw new DomainException('Tin này đang được gửi, chờ một phút rồi xem lại.');
        }

        $message->refresh();
    }

    /**
     * Từ lúc tạo tin tới lúc gửi, khách có thể đã từ chối, bán xe hoặc đưa xe vào xưởng.
     */
    private function skipReason(CustomerMessage $message): ?string
    {
        $customer = $message->customer;
        $vehicle = $message->vehicle;
        $isReminder = $message->type === CustomerMessageType::MaintenanceReminder;

        return match (true) {
            $customer?->reminder_opt_out && ($isReminder || $message->type === CustomerMessageType::AppointmentReminder) => 'Khách đã từ chối nhận tin nhắc.',
            ! $customer?->messaging_opt_in && ($isReminder || in_array($message->type, [CustomerMessageType::StatusUpdate, CustomerMessageType::FeedbackRequest], true)) => 'Khách không còn đồng ý nhận tin.',
            in_array($message->type, [CustomerMessageType::AppointmentReminder, CustomerMessageType::PaymentReceipt, CustomerMessageType::EInvoiceLink], true) && ! self::mayReceiveServiceMessages($customer) => 'Khách không đồng ý nhận tin.',
            $isReminder && $vehicle !== null && $vehicle->customer_id !== $message->customer_id => 'Xe đã đổi chủ.',
            $isReminder && $vehicle !== null && ($reason = $this->reminderNotNeeded($vehicle)) !== null => 'Xe '.$reason.'.',
            $message->type === CustomerMessageType::FeedbackRequest && $message->workOrder?->feedback_at !== null => 'Khách đã đánh giá rồi.',
            default => null,
        };
    }

    private function reminderNotNeeded(Vehicle $vehicle): ?string
    {
        if ($vehicle->workOrders()->where('status', '!=', WorkOrderStatus::Delivered)->exists()) {
            return 'đang nằm trong xưởng';
        }

        return $vehicle->reminderStatus((int) config('garage.maintenance.remind_before_days', 14)) === null
            ? 'chưa tới hạn bảo dưỡng'
            : null;
    }

    private static function expectedDatePassed(Vehicle $vehicle): bool
    {
        $timezone = (string) config('garage.timezone');

        return (bool) $vehicle->predictedServiceDate()?->timezone($timezone)->lt(now($timezone)->startOfDay());
    }

    public function reminderBody(Vehicle $vehicle): string
    {
        $timezone = (string) config('garage.timezone');
        $customer = $vehicle->customer;
        $due = $vehicle->predictedServiceDate();
        $nextOdo = $vehicle->next_service_odo;
        $name = Vehicle::nameOf($vehicle, false);
        $car = $vehicle->license_plate.($name !== '' ? ' ('.$name.')' : '');
        $when = $vehicle->isMaintenanceDue() || self::expectedDatePassed($vehicle) ? 'đã đến hạn bảo dưỡng' : 'sắp đến hạn bảo dưỡng';
        $milestones = collect([
            $nextOdo !== null ? 'mốc '.number_format($nextOdo, 0, ',', '.').' km' : null,
            $due !== null ? 'khoảng ngày '.$due->timezone($timezone)->format('d/m/Y') : null,
        ])->filter()->implode(' hoặc ');
        $declined = $vehicle->recommendations()->open()->latest('declined_at')->limit(3)->get()
            ->map(fn (VehicleRecommendation $item): string => $item->item_name)
            ->implode(', ');

        return config('garage.name').' kính chào '.($customer?->name ?? 'quý khách').'. Xe '.$car.' '.$when
            .($milestones !== '' ? ' ('.$milestones.')' : '').'.'
            .($declined !== '' ? ' Lần trước gara khuyến nghị: '.$declined.'.' : '')
            .' Đặt lịch: '.config('garage.hotline').'.';
    }

    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '84')) {
            $digits = '0'.substr($digits, 2);
        }

        return preg_match('/^0\d{9}$/', $digits) === 1 ? $digits : null;
    }
}
