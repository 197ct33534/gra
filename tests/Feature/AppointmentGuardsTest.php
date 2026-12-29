<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Appointments\Pages\CreateAppointment;
use App\Filament\Resources\Appointments\Pages\EditAppointment;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Resources\Appointments\Pages\ViewAppointment;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AppointmentService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lịch hẹn: đặt, dời, hủy, nhắc khách, xe tới (PCL LH-C02, C03, C05, C06, C08 đến C15, C17).
 */
class AppointmentGuardsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Ho_Chi_Minh';

    private User $admin;

    private User $advisor;

    private AppointmentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-29 16:00:00', self::TZ));
        $this->seed();
        Appointment::query()->delete();
        $this->admin = User::query()->where('email', 'admin@gara.vn')->firstOrFail();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->service = app(AppointmentService::class);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function vehicle(int $number): Vehicle
    {
        return Customer::query()->create(['name' => 'PCL Hẹn'.$number, 'phone' => '091288010'.$number, 'customer_type' => 'individual'])
            ->vehicles()->create(['license_plate' => '88P-001.0'.$number, 'brand' => 'Toyota', 'model' => 'Vios', 'current_odo' => 10000]);
    }

    private function book(int $number, string $start, array $data = []): Appointment
    {
        $vehicle = $this->vehicle($number);

        return $this->service->create($data + ['vehicle_id' => $vehicle->id, 'customer_id' => $vehicle->customer_id, 'scheduled_start' => $this->at($start), 'service_advisor_id' => $this->advisor->id], $this->admin->id);
    }

    private function at(string $local): Carbon
    {
        return Carbon::parse($local, self::TZ)->utc();
    }

    private function reminders(Appointment $appointment): array
    {
        return CustomerMessage::query()->where('vehicle_id', $appointment->vehicle_id)->orderBy('id')->get()
            ->map(fn (CustomerMessage $message): string => $message->status->value.' '.(preg_match('/\d\d:\d\d/', $message->body, $time) ? $time[0] : ''))->all();
    }

    public function test_booking_needs_a_reachable_customer_and_a_future_time(): void
    {
        $guest = ['walk_in_name' => 'Khách mới', 'walk_in_phone' => '0912 880 199', 'scheduled_start' => '2026-12-31 09:00:00'];

        foreach ([[['walk_in_name' => null], 'walk_in_name'], [['walk_in_phone' => null], 'walk_in_phone'], [['walk_in_phone' => '0123'], 'walk_in_phone'], [['scheduled_start' => '2026-12-28 09:00:00'], 'scheduled_start']] as [$change, $field]) {
            Livewire::test(CreateAppointment::class)->fillForm($change + $guest)->call('create')->assertHasFormErrors([$field]);
        }
        $this->assertSame(0, Appointment::query()->count());

        Livewire::test(CreateAppointment::class)->fillForm($guest)->call('create')->assertHasNoFormErrors();
        $this->assertSame('0912880199', Appointment::query()->sole()->walk_in_phone);
    }

    public function test_customer_and_car_must_belong_together(): void
    {
        $car = $this->vehicle(1);
        $other = $this->vehicle(2);

        $page = Livewire::test(CreateAppointment::class);
        $page->fillForm(['vehicle_id' => $car->id])->assertSchemaStateSet(['customer_id' => $car->customer_id]);
        $page->fillForm(['customer_id' => $other->customer_id])->assertSchemaStateSet(['vehicle_id' => null]);

        $this->assertSame($car->customer_id, $this->service->create(['vehicle_id' => $car->id, 'scheduled_start' => $this->at('2026-12-30 09:00')], $this->admin->id)->customer_id);
        $this->expectException(DomainException::class);
        $this->service->create(['vehicle_id' => $car->id, 'customer_id' => $other->customer_id, 'scheduled_start' => $this->at('2026-12-30 09:00')], $this->admin->id);
    }

    public function test_moving_an_appointment_checks_the_time_and_reminds_again(): void
    {
        $appointment = $this->book(1, '2026-12-30 10:00');
        $this->service->queueUpcomingReminders();
        $this->assertSame(['pending 10:00'], $this->reminders($appointment));

        Livewire::test(EditAppointment::class, ['record' => $appointment->id])
            ->fillForm(['scheduled_start' => '2026-12-30 08:00:00', 'scheduled_end' => '2026-12-30 07:00:00'])->call('save')->assertNotified('Giờ kết thúc phải sau giờ bắt đầu.');
        $this->assertTrue($appointment->refresh()->scheduled_start->equalTo($this->at('2026-12-30 10:00')));

        // Sửa thứ khác thì không nhắc lại.
        Livewire::test(EditAppointment::class, ['record' => $appointment->id])->fillForm(['customer_request' => 'Thay lốp'])->call('save')->assertHasNoFormErrors();
        $this->service->queueUpcomingReminders();
        $this->assertSame(['pending 10:00'], $this->reminders($appointment));

        Livewire::test(EditAppointment::class, ['record' => $appointment->id])
            ->fillForm(['scheduled_start' => '2026-12-30 13:00:00', 'scheduled_end' => '2026-12-30 14:00:00'])->call('save')->assertHasNoFormErrors();
        $this->service->queueUpcomingReminders();
        $this->assertSame(['skipped 10:00', 'pending 13:00'], $this->reminders($appointment));
    }

    public function test_canceling_stops_the_reminder_and_keeps_the_reason_visible(): void
    {
        $appointment = $this->book(1, '2026-12-30 10:00');
        $keep = $this->book(2, '2026-12-30 11:00');
        $this->service->queueUpcomingReminders();
        $this->service->cancel($appointment, 'Khách bận đột xuất');

        $this->assertSame(['skipped 10:00'], $this->reminders($appointment));
        $this->assertSame(['pending 11:00'], $this->reminders($keep));
        Livewire::test(ViewAppointment::class, ['record' => $appointment->id])->assertSee(['Khách bận đột xuất', $this->advisor->name]);
    }

    public function test_no_show_only_after_the_time_and_can_be_reopened(): void
    {
        $appointment = $this->book(1, '2026-12-31 16:00', ['lift_bay' => 'Cầu 4']);
        Livewire::test(ViewAppointment::class, ['record' => $appointment->id])->assertActionHidden('noShow')->assertActionHidden('reopen');
        try {
            $this->service->markNoShow($appointment);
            $this->fail('Chưa tới giờ hẹn.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Chưa tới giờ hẹn', $exception->getMessage());
        }

        Carbon::setTestNow(Carbon::parse('2026-12-31 17:00:00', self::TZ));
        Livewire::test(ViewAppointment::class, ['record' => $appointment->id])->callAction('noShow')->assertNotified()->assertActionVisible('reopen')->callAction('reopen')->assertNotified();
        $this->assertSame([AppointmentStatus::Scheduled, 'Cầu 4'], [$appointment->refresh()->status, $appointment->lift_bay]);

        // Cầu đã có người khác đặt thì vẫn mở lại, chỉ bỏ cầu.
        $this->service->cancel($appointment, 'Nhầm');
        $this->book(2, '2026-12-31 16:30', ['lift_bay' => 'Cầu 4']);
        $this->assertNull($this->service->reopen($appointment)->lift_bay);
        $this->assertNull($appointment->refresh()->canceled_reason);
    }

    public function test_late_arrival_gets_a_future_promise_and_the_booked_advisor(): void
    {
        $late = $this->book(1, '2026-12-29 08:00', ['scheduled_end' => $this->at('2026-12-29 10:00')]);
        $order = $this->service->checkIn($late, $this->admin->id);
        $this->assertTrue($order->promised_at->equalTo(now()->addHours(2)));
        $this->assertSame($this->advisor->id, $order->service_advisor_id);

        $onTime = $this->book(2, '2026-12-29 17:00');
        $this->assertTrue($this->service->checkIn($onTime, $this->admin->id)->promised_at->equalTo($this->at('2026-12-29 18:00')));

        // Khách đặt trên website chưa có cố vấn: người tiếp nhận phụ trách.
        $web = $this->book(3, '2026-12-29 17:00', ['service_advisor_id' => null]);
        $this->assertNull($web->service_advisor_id);
        $this->assertSame($this->advisor->id, $this->service->checkIn($web, $this->advisor->id)->service_advisor_id);
    }

    public function test_bay_with_a_car_on_it_cannot_be_booked_until_promised_time(): void
    {
        $order = $this->service->checkIn($this->book(1, '2026-12-29 17:00', ['scheduled_end' => $this->at('2026-12-29 19:00'), 'lift_bay' => 'Cầu 5']), $this->admin->id);

        try {
            $this->book(2, '2026-12-29 17:30', ['lift_bay' => 'Cầu 5']);
            $this->fail('Cầu đang có xe.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('đang có xe 88P-001.01', $exception->getMessage());
        }
        $this->assertNotNull($this->book(3, '2026-12-29 19:15', ['lift_bay' => 'Cầu 5'])->id);

        $order->update(['status' => 'delivered']);
        $this->assertNotNull($this->book(4, '2026-12-29 17:30', ['lift_bay' => 'Cầu 5'])->id);
    }

    public function test_list_opens_on_upcoming_and_finds_guests(): void
    {
        $past = $this->book(1, '2026-12-20 09:00');
        $older = $this->book(2, '2026-12-10 09:00');
        $tomorrow = $this->book(3, '2026-12-30 09:00', ['lift_bay' => 'Cầu 6']);
        $today = $this->book(4, '2026-12-29 09:00');
        $guest = $this->service->create(['walk_in_name' => 'Vãng Lai', 'walk_in_phone' => '0912880177', 'walk_in_plate' => '88P-001.77', 'scheduled_start' => $this->at('2027-01-05 09:00')], $this->admin->id);

        Livewire::test(ListAppointments::class)->assertCanSeeTableRecords([$today, $tomorrow, $guest, $past, $older], inOrder: true)->assertDontSee('Cầu Cầu');
        foreach (['Vãng Lai', '0912880177', '0912 880 177', '88p00177', $guest->code] as $search) {
            Livewire::test(ListAppointments::class)->searchTable($search)->assertCanSeeTableRecords([$guest])->assertCanNotSeeTableRecords([$today]);
        }
        Livewire::test(ListAppointments::class)->searchTable('PCL Hẹn3')->assertCanSeeTableRecords([$tomorrow])->assertCanNotSeeTableRecords([$guest]);
    }

    public function test_a_stale_tab_is_told_the_appointment_changed(): void
    {
        $appointment = $this->book(1, '2026-12-30 15:00');
        $checkIn = Livewire::test(ViewAppointment::class, ['record' => $appointment->id])->mountAction('checkIn');
        $cancel = Livewire::test(ViewAppointment::class, ['record' => $appointment->id])->mountAction('cancelAppointment');
        $this->service->cancel($appointment, 'Khách báo');

        $checkIn->callMountedAction()->assertNotified('Lịch không còn ở trạng thái Đã hẹn.');
        $cancel->callMountedAction()->assertNotified();
        $this->assertNull($appointment->refresh()->work_order_id);
    }
}
