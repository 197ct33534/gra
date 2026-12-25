<?php

namespace App\Services\Demo;

use App\Enums\AppointmentStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Appointment;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\AppointmentService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GarageActivity
{
    public function __construct(private DemoCatalog $catalog, private DemoVisit $visits, private AppointmentService $appointments) {}

    public function run(): bool
    {
        $now = now(config('garage.timezone'));
        $today = $now->copy()->startOfDay();

        // Lưu mốc chạy cùng giao dịch với dữ liệu. Hai scheduler không thể nạp trùng.
        return DB::transaction(function () use ($now, $today) {
            $state = DB::table('demo_activity_state');
            $state->insertOrIgnore(['id' => 1]);
            $row = $state->where('id', 1)->lockForUpdate()->first();
            $first = $row->last_day === null;
            $data = $first ? $this->bootstrap($today) : json_decode($row->data, true, flags: JSON_THROW_ON_ERROR);
            $next = $first ? $today->copy() : Carbon::parse($row->last_day, $today->timezone)->addDay();
            // Sau khi máy chủ tắt dài ngày, chỉ bù tối đa hai tuần.
            $next = $next->max($today->copy()->subDays(13));
            for (; $next->lte($today); $next->addDay()) {
                $this->advanceDay($data, $next);
            }

            $this->finishAppointments($data, $now);
            $this->fillBoard($data, $now);
            $state->update([
                'last_day' => max((string) $row->last_day, $today->toDateString()),
                'data' => json_encode($data, JSON_THROW_ON_ERROR),
            ]);

            return $first;
        });
    }

    private function bootstrap(Carbon $today): array
    {
        $staff = $this->catalog->staff();
        $start = $today->copy()->subDays(365)->setTime(7, 0);
        $data = Carbon::withTestNow($start->copy()->utc(), fn () => $this->catalog->create());
        $data += ['staff' => $staff, 'pending' => [], 'sequence' => 0, 'day' => 365];

        for ($i = 0; $i < 365; $i++) {
            $day = $start->copy()->addDays($i);
            if ($i % 9 === 0 && $i < 351) {
                Carbon::withTestNow($day->copy()->utc(), fn () => $this->catalog->buy($data, $staff['admin'], intdiv($i, 9), $i < 325));
            }
            if ($i % 4 === 0) {
                Carbon::withTestNow($day->copy()->utc(), fn () => $this->catalog->expense($day, $staff['admin'], intdiv($i, 4)));
            }
            foreach ($i % 3 === 0 ? [8, 14] : [9 + $i % 6] as $hour) {
                $n = $data['sequence']++;
                $vehicle = Vehicle::findOrFail($data['vehicles'][$n % count($data['vehicles'])]);
                $at = $day->copy()->setTime($hour, $n * 7 % 30);
                Carbon::withTestNow($at->copy()->utc(), fn () => $this->visits->create($data, $vehicle, $at, $n, WorkOrderStatus::Delivered));
            }
        }

        return $data;
    }

    private function advanceDay(array &$data, Carbon $day): void
    {
        $index = $data['day']++;
        $admin = $data['staff']['admin'];
        Carbon::withTestNow($day->copy()->utc(), function () use ($day, $index, $admin, $data) {
            if ($index % 4 === 0) {
                $this->catalog->expense($day, $admin, intdiv($index, 4));
            }
            if ($index % 9 === 0) {
                $this->catalog->buy($data, $admin, intdiv($index, 9), true);
            }
        });

        // Lần đầu tạo cả lịch hôm nay và 14 ngày tới, các lần sau chỉ thêm ngày mới.
        $from = isset($data['booked_until']) ? Carbon::parse($data['booked_until'], $day->timezone)->addDay() : $day->copy();
        $until = $day->copy()->addDays(14);
        for ($date = $from->max($day); $date->lte($until); $date->addDay()) {
            foreach ([8, 10, 13, 15] as $hour) {
                $firstSequence = $data['sequence'];
                do {
                    $n = $data['sequence']++;
                    $vehicle = Vehicle::whereKey($data['vehicles'][$n % count($data['vehicles'])])
                        ->whereDoesntHave('workOrders', fn ($q) => $q->where('status', '!=', WorkOrderStatus::Delivered))->first();
                } while (! $vehicle && count($data['vehicles']) > $data['sequence'] - $firstSequence);
                if (! $vehicle) {
                    return;
                }
                $slot = $date->copy()->setTime($hour, 0)->utc();
                $appointment = $this->appointments->create([
                    'vehicle_id' => $vehicle->id, 'customer_id' => $vehicle->customer_id,
                    'scheduled_start' => $slot, 'scheduled_end' => $slot->copy()->addMinutes(90),
                    'customer_request' => DemoVisit::request($n),
                ], $data['staff']['sa'.(1 + $n % 2)]);
                $data['pending'][$appointment->id] = [$n, $slot->timestamp, $appointment->customer_id];
            }
        }
        $data['booked_until'] = $until->toDateString();
    }

    private function finishAppointments(array &$data, Carbon $now): void
    {
        foreach ($data['pending'] as $id => [$n, $timestamp, $customerId]) {
            if ($timestamp + 90 * 60 > $now->timestamp) {
                continue;
            }
            unset($data['pending'][$id]);
            // Không tự xử lý lịch khách đã đổi, hủy hoặc tiếp nhận thủ công.
            $appointment = Appointment::lockForUpdate()->find($id);
            if (! $appointment || $appointment->status !== AppointmentStatus::Scheduled || $appointment->work_order_id
                || $appointment->scheduled_start->timestamp !== $timestamp || $appointment->updated_at->ne($appointment->created_at)
                || $appointment->customer_id !== $customerId || $appointment->endsAt()->timestamp !== $timestamp + 90 * 60
                || $appointment->vehicle_id !== $data['vehicles'][$n % count($data['vehicles'])]
                || $appointment->customer_request !== DemoVisit::request($n)) {
                continue;
            }
            $vehicle = $appointment->vehicle;
            if (! $vehicle || $vehicle->customer_id !== $customerId || $vehicle->workOrders()->where('status', '!=', WorkOrderStatus::Delivered)->exists()) {
                continue;
            }
            $at = $appointment->scheduled_start;
            Carbon::withTestNow($at, fn () => $this->visits->create($data, $vehicle, $at, $n, WorkOrderStatus::Delivered, $appointment));
        }
    }

    private function fillBoard(array $data, Carbon $now): void
    {
        $remaining = 20 - WorkOrder::where('status', '!=', WorkOrderStatus::Delivered)->count();
        if ($remaining <= 0) {
            return;
        }
        $vehicles = Vehicle::whereIn('id', $data['vehicles'])
            ->whereDoesntHave('workOrders', fn ($q) => $q->where('status', '!=', WorkOrderStatus::Delivered))
            ->whereNotIn('id', Appointment::select('vehicle_id')->whereNotNull('vehicle_id')->where('status', AppointmentStatus::Scheduled))
            ->orderByDesc('id')->limit($remaining)->get();
        $states = [WorkOrderStatus::Diagnosing, WorkOrderStatus::Quoted, WorkOrderStatus::InProgress, WorkOrderStatus::Qc];
        foreach ($vehicles as $i => $vehicle) {
            $order = $this->visits->create($data, $vehicle, $now, $vehicle->id, $states[$i % 4]);
            $order->update([
                'promised_at' => $now->copy()->addDay()->setTime(9 + $i % 8, 30)->utc(),
                'needs_restock' => $order->needs_restock || $i % 8 === 6,
            ]);
        }
    }
}
