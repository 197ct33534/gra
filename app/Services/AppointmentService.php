<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Enums\WorkOrderStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AppointmentService
{
    public function __construct(private readonly QuickReceptionService $reception) {}

    public function nextCode(): string
    {
        return DB::transaction(function (): string {
            $prefix = 'LH-'.now()->format('Ymd').'-';

            $last = Appointment::query()
                ->where('code', 'like', $prefix.'%')
                ->lockForUpdate()
                ->orderByDesc('code')
                ->value('code');

            $sequence = 1;

            if (is_string($last) && preg_match('/^'.preg_quote($prefix, '/').'(\d{4})$/', $last, $m) === 1) {
                $sequence = ((int) $m[1]) + 1;
            }

            if ($sequence > 9999) {
                throw new DomainException('Đã hết mã lịch hẹn trong ngày.');
            }

            return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, int $userId): Appointment
    {
        return DB::transaction(fn (): Appointment => Appointment::query()->create([
            ...$this->attributes($data, $userId),
            'code' => $this->nextCode(),
            'branch_id' => $data['branch_id'] ?? Appointment::defaultBranchIdForCurrentUser(),
            'estimated_services' => $data['estimated_services'] ?? null,
            'status' => AppointmentStatus::Scheduled,
            'created_by' => $userId,
        ]));
    }

    /**
     * Sửa hoặc dời lịch. Đổi giờ thì bỏ tin nhắc giờ cũ và cho nhắc lại theo giờ mới.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Appointment $appointment, array $data, int $userId): Appointment
    {
        return DB::transaction(function () use ($appointment, $data, $userId): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== AppointmentStatus::Scheduled) {
                throw new DomainException('Lịch không còn ở trạng thái Đã hẹn.');
            }

            $attributes = $this->attributes($data, $userId, $locked->id);

            if (! $attributes['scheduled_start']->equalTo($locked->scheduled_start)) {
                $this->dropPendingReminder($locked);
                $locked->reminder_sent_at = null;
            }

            $locked->fill($attributes)->save();

            return $locked;
        });
    }

    /**
     * Kiểm tra và chuẩn hóa dữ liệu nhập, dùng chung cho đặt mới và sửa.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, int $userId, ?int $ignoreId = null): array
    {
        $text = fn (string $key): ?string => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;
        $start = Carbon::parse($data['scheduled_start']);
        $end = filled($data['scheduled_end'] ?? null)
            ? Carbon::parse($data['scheduled_end'])
            : $start->copy()->addMinutes((int) config('garage.appointments.default_duration_minutes', 60));

        if ($end->lte($start)) {
            throw new DomainException('Giờ kết thúc phải sau giờ bắt đầu.');
        }

        $bay = $text('lift_bay');
        $this->assertBayAvailable($bay, $start, $end, $ignoreId);

        $customerId = $data['customer_id'] ?? null;
        $vehicle = filled($data['vehicle_id'] ?? null) ? Vehicle::query()->with('customer')->find($data['vehicle_id']) : null;

        if ($vehicle instanceof Vehicle) {
            if (filled($customerId) && (int) $customerId !== (int) $vehicle->customer_id) {
                throw new DomainException('Xe '.$vehicle->license_plate.' là của khách '.$vehicle->customer?->name.'. Chọn lại khách hoặc xe; xe đã đổi chủ thì sửa ở hồ sơ xe trước.');
            }

            $customerId = $vehicle->customer_id;
        }

        return [
            'customer_id' => $customerId,
            'vehicle_id' => $vehicle?->id,
            'walk_in_name' => $text('walk_in_name'),
            'walk_in_phone' => $text('walk_in_phone'),
            'walk_in_plate' => $text('walk_in_plate'),
            'scheduled_start' => $start,
            'scheduled_end' => $end,
            'lift_bay' => $bay,
            // Để trống có chủ ý (khách đặt trên website): ai tiếp nhận thì người đó phụ trách.
            'service_advisor_id' => array_key_exists('service_advisor_id', $data) ? $data['service_advisor_id'] : $userId,
            'customer_request' => $text('customer_request'),
        ];
    }

    public function assertBayAvailable(?string $bay, Carbon $start, Carbon $end, ?int $ignoreId = null): void
    {
        if ($bay === null || $bay === '') {
            return;
        }

        $buffer = (int) config('garage.appointments.bay_buffer_minutes', 15);
        $windowStart = $start->copy()->subMinutes($buffer);
        $windowEnd = $end->copy()->addMinutes($buffer);

        $conflict = Appointment::query()
            ->blockingBay()
            ->where('lift_bay', $bay)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get()
            ->first(function (Appointment $other) use ($windowStart, $windowEnd): bool {
                $otherStart = $other->scheduled_start;
                $otherEnd = $other->endsAt();

                return $otherStart->lt($windowEnd) && $otherEnd->gt($windowStart);
            });

        if ($conflict instanceof Appointment) {
            throw new DomainException(
                "Cầu \"{$bay}\" trùng lịch {$conflict->code} ("
                .$conflict->scheduled_start->timezone((string) config('garage.timezone'))->format('d/m H:i')
                .'–'.$conflict->endsAt()->timezone((string) config('garage.timezone'))->format('H:i').').'
            );
        }

        // Xe đang nằm trên cầu: giữ cầu tới giờ hẹn giao, quá hẹn thì coi như còn bận tới lúc này.
        $parked = WorkOrder::query()
            ->with('vehicle')
            ->where('lift_bay', $bay)
            ->where('status', '!=', WorkOrderStatus::Delivered)
            ->get()
            ->first(fn (WorkOrder $order): bool => $order->created_at?->lt($windowEnd)
                && now()->max($order->promised_at ?? now())->gt($windowStart));

        if ($parked instanceof WorkOrder) {
            throw new DomainException(
                "Cầu \"{$bay}\" đang có xe {$parked->vehicle?->license_plate} (lệnh {$parked->code}"
                .($parked->promised_at?->isFuture() ? ', hẹn giao '.$parked->promised_at->timezone((string) config('garage.timezone'))->format('H:i d/m') : '').').'
            );
        }
    }

    /**
     * Tin nhắc đã xếp hàng mà chưa gửi thì bỏ, để khách không nhận giờ cũ hoặc lịch đã hủy.
     */
    private function dropPendingReminder(Appointment $appointment): void
    {
        $customerId = $appointment->customer_id ?? $appointment->vehicle?->customer_id;

        if ($customerId === null || $appointment->reminder_sent_at === null) {
            return;
        }

        CustomerMessage::query()
            ->where('type', CustomerMessageType::AppointmentReminder)
            ->where('status', CustomerMessageStatus::Pending)
            ->where('customer_id', $customerId)
            ->where('body', 'like', '%'.$appointment->scheduled_start->timezone((string) config('garage.timezone'))->format('d/m/Y H:i').'%')
            ->update(['status' => CustomerMessageStatus::Skipped, 'error' => 'Lịch hẹn đã dời, đã hủy hoặc xe đã tới.']);
    }

    public function cancel(Appointment $appointment, ?string $reason = null): Appointment
    {
        return DB::transaction(function () use ($appointment, $reason): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== AppointmentStatus::Scheduled) {
                throw new DomainException('Chỉ hủy được lịch đang ở trạng thái Đã hẹn.');
            }

            $this->dropPendingReminder($locked);
            $locked->status = AppointmentStatus::Canceled;
            $locked->canceled_reason = filled($reason) ? trim($reason) : null;
            $locked->save();

            return $locked;
        });
    }

    public function markNoShow(Appointment $appointment): Appointment
    {
        return DB::transaction(function () use ($appointment): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== AppointmentStatus::Scheduled) {
                throw new DomainException('Chỉ đánh dấu không đến với lịch Đã hẹn.');
            }

            if ($locked->scheduled_start->isFuture()) {
                throw new DomainException('Chưa tới giờ hẹn nên chưa thể ghi là khách không đến.');
            }

            $this->dropPendingReminder($locked);
            $locked->status = AppointmentStatus::NoShow;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Mở lại lịch bấm nhầm "Không đến" / "Hủy lịch", hoặc khách tới trễ sau khi đã ghi không đến.
     * Cầu đã có người khác đặt thì vẫn mở lại, nhưng bỏ cầu để chọn lại sau.
     */
    public function reopen(Appointment $appointment): Appointment
    {
        return DB::transaction(function () use ($appointment): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [AppointmentStatus::NoShow, AppointmentStatus::Canceled], true)) {
                throw new DomainException('Chỉ mở lại được lịch đã hủy hoặc không đến.');
            }

            try {
                $this->assertBayAvailable($locked->lift_bay, $locked->scheduled_start, $locked->endsAt(), $locked->id);
            } catch (DomainException) {
                $locked->lift_bay = null;
            }

            $locked->status = AppointmentStatus::Scheduled;
            $locked->canceled_reason = null;
            $locked->reminder_sent_at = null;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Xe đã tới: tạo lệnh tiếp nhận và gắn vào lịch.
     */
    public function checkIn(Appointment $appointment, int $userId, int|string|null $receptionOdo = null): WorkOrder
    {
        return DB::transaction(function () use ($appointment, $userId, $receptionOdo): WorkOrder {
            /** @var Appointment $locked */
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== AppointmentStatus::Scheduled) {
                throw new DomainException('Lịch không còn ở trạng thái Đã hẹn.');
            }

            if ($locked->work_order_id) {
                throw new DomainException('Lịch đã gắn lệnh '.$locked->workOrder?->code.'.');
            }

            $plate = $locked->displayPlate();

            if (! filled($plate)) {
                throw new DomainException('Lịch hẹn chưa có biển số xe.');
            }

            $vehicle = $locked->vehicle;
            $odo = $receptionOdo !== null
                ? (int) $receptionOdo
                : (int) ($vehicle?->current_odo ?? 0);

            if ($odo <= 0 && $vehicle instanceof Vehicle) {
                $odo = max(1, (int) $vehicle->current_odo);
            }

            if ($odo <= 0) {
                throw new DomainException('Cần nhập ODO tiếp nhận khi check-in.');
            }

            $order = $this->reception->receive([
                'license_plate' => $plate,
                'phone' => $locked->displayPhone(),
                'customer_name' => $locked->displayName(),
                'brand' => $vehicle?->brand,
                'model' => $vehicle?->model,
                'reception_odo' => $odo,
                'customer_request' => $locked->customer_request,
                'promised_at' => $this->promisedAt($locked),
                'lift_bay' => $locked->lift_bay,
                'package_ids' => collect($locked->estimated_services ?? [])
                    ->pluck('service_package_id')
                    ->filter()
                    ->values()
                    ->all(),
            ], $locked->service_advisor_id ?? $userId);

            $this->dropPendingReminder($locked);
            $locked->work_order_id = $order->id;
            $locked->status = AppointmentStatus::CheckedIn;
            $locked->customer_id ??= $order->customer_id;
            $locked->vehicle_id ??= $order->vehicle_id;
            $locked->save();

            return $order;
        });
    }

    /**
     * Khách tới trễ hơn giờ dự kiến xong thì tính lại từ lúc xe vào, giữ nguyên thời lượng đã hẹn.
     */
    private function promisedAt(Appointment $appointment): Carbon
    {
        $end = $appointment->endsAt();

        return $end->isFuture() ? $end : now()->addMinutes((int) $appointment->scheduled_start->diffInMinutes($end));
    }

    /**
     * Queue tin nhắc cho lịch sắp tới (trong cửa sổ remind_before_hours).
     *
     * @return array{queued: int, skipped: int}
     */
    public function queueUpcomingReminders(): array
    {
        $hours = (int) config('garage.appointments.remind_before_hours', 24);
        $from = now();
        $to = now()->addHours($hours);
        $result = ['queued' => 0, 'skipped' => 0];

        $appointments = Appointment::query()
            ->with(['customer', 'vehicle.customer'])
            ->where('status', AppointmentStatus::Scheduled)
            ->whereNull('reminder_sent_at')
            ->whereBetween('scheduled_start', [$from, $to])
            ->get();

        foreach ($appointments as $appointment) {
            try {
                $this->queueReminder($appointment);
                $result['queued']++;
            } catch (DomainException) {
                $result['skipped']++;
            }
        }

        return $result;
    }

    public function queueReminder(Appointment $appointment): CustomerMessage
    {
        $appointment->loadMissing(['customer', 'vehicle.customer']);

        if ($appointment->status !== AppointmentStatus::Scheduled) {
            throw new DomainException('Chỉ nhắc lịch đang Đã hẹn.');
        }

        if ($appointment->reminder_sent_at !== null) {
            throw new DomainException('Lịch '.$appointment->code.' đã nhắc rồi.');
        }

        $customer = $appointment->customer ?? $appointment->vehicle?->customer;
        $phone = MessagingService::normalizePhone($appointment->displayPhone() ?? $customer?->phone);

        if ($phone === null) {
            throw new DomainException('Lịch '.$appointment->code.' thiếu SĐT hợp lệ.');
        }

        if ($customer instanceof Customer && $customer->reminder_opt_out) {
            throw new DomainException('Khách từ chối nhận tin nhắc.');
        }

        if ($customer instanceof Customer && ! MessagingService::mayReceiveServiceMessages($customer)) {
            throw new DomainException('Khách chưa đồng ý nhận tin.');
        }

        // Tạo customer tạm nếu chỉ có walk-in phone — cần customer_id FK.
        if (! $customer instanceof Customer) {
            throw new DomainException('Lịch walk-in chưa gắn khách — bổ sung SĐT khách trong danh mục trước khi nhắc tự động.');
        }

        $tz = (string) config('garage.timezone');
        $when = $appointment->scheduled_start->timezone($tz)->format('d/m/Y H:i');
        $plate = $appointment->displayPlate() ?? 'xe';
        $body = config('garage.name').' nhắc lịch hẹn '.$when
            .' ('.$plate.'). '
            .(filled($appointment->lift_bay) ? 'Cầu: '.$appointment->lift_bay.'. ' : '')
            .'Hotline: '.config('garage.hotline').'.';

        return DB::transaction(function () use ($appointment, $customer, $phone, $body): CustomerMessage {
            $message = CustomerMessage::query()->create([
                'customer_id' => $customer->id,
                'vehicle_id' => $appointment->vehicle_id,
                'type' => CustomerMessageType::AppointmentReminder,
                'channel' => (string) config('garage.messaging.channel', 'zalo'),
                'phone' => $phone,
                'body' => $body,
                'status' => CustomerMessageStatus::Pending,
                'scheduled_at' => now(),
                'created_by' => null,
            ]);

            $appointment->reminder_sent_at = now();
            $appointment->save();

            return $message;
        });
    }
}
