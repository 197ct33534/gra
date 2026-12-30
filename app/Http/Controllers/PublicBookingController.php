<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Helpers\LicensePlateHelper;
use App\Jobs\NotifyPublicBooking;
use App\Models\Appointment;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AppointmentService;
use App\Services\QuickReceptionService;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicBookingController extends Controller
{
    public function create(): View
    {
        return view('public.booking', [
            'garage' => config('garage'),
        ]);
    }

    public function store(Request $request, AppointmentService $appointments): RedirectResponse
    {
        // Khách hay gõ "0933 222 111" / "0933.222.111": bỏ dấu trước khi kiểm tra định dạng.
        if (is_string($request->input('phone'))) {
            $request->merge(['phone' => preg_replace('/[\s.\-()]/', '', $request->input('phone'))]);
        }

        $timezone = (string) config('garage.timezone');
        $opens = (string) config('garage.appointments.booking_from');
        $closes = (string) config('garage.appointments.booking_to');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^(0|\+?84)(3|5|7|8|9)\d{8}$/'],
            'license_plate' => ['bail', 'required', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail): void {
                if (LicensePlateHelper::clean($value) === '') {
                    $fail('Biển số phải có chữ hoặc số.');
                }
            }],
            // Khách nhập giờ Việt Nam, máy chủ chạy giờ UTC nên không dùng được luật after:now.
            'scheduled_start' => ['bail', 'required', 'string', 'date', function (string $attribute, mixed $value, Closure $fail) use ($timezone, $opens, $closes): void {
                $start = Carbon::parse($value, $timezone)->timezone($timezone);

                if ($start->isPast()) {
                    $fail('Giờ hẹn phải ở tương lai.');
                } elseif ($start->format('H:i') < $opens || $start->format('H:i') > $closes) {
                    $fail("Gara nhận xe từ {$opens} đến {$closes}. Vui lòng chọn giờ khác.");
                }
            }],
            'customer_request' => ['nullable', 'string', 'max:1000'],
            'service' => ['nullable', Rule::in(array_keys(config('garage.public_services')))],
        ], [
            'phone.regex' => 'Số điện thoại phải là di động Việt Nam.',
        ]);

        // Khách gõ "+84..." hoặc có dấu cách; DB lưu "0...". Biển số trong DB có dấu chấm/gạch.
        $phone = QuickReceptionService::cleanPhone($data['phone']);
        $plate = LicensePlateHelper::clean($data['license_plate']);

        $customer = QuickReceptionService::findCustomer($phone);
        $vehicle = QuickReceptionService::findVehicle($data['license_plate']);

        if ($vehicle instanceof Vehicle && (int) $vehicle->customer_id !== (int) $customer?->id) {
            // Biển số thuộc khách khác, hoặc chủ xe dùng số mới: gắn vào hồ sơ cũ thì gara gọi nhầm số cũ.
            // Vẫn nhận như khách vãng lai, để cố vấn xử lý.
            $vehicle = null;
        }

        $actorId = (int) (User::query()->where('role', 'admin')->value('id') ?: User::query()->value('id'));
        if ($actorId < 1) {
            return back()->withInput()->with('error', 'Hệ thống chưa sẵn sàng nhận lịch. Vui lòng gọi hotline.');
        }

        try {
            $start = Carbon::parse($data['scheduled_start'], $timezone)->utc();

            $requestText = empty($data['service'])
                ? ($data['customer_request'] ?? null)
                : trim(config('garage.public_services.'.$data['service'])."\n".($data['customer_request'] ?? ''));

            $booking = [
                'customer_id' => $customer?->id,
                'vehicle_id' => $vehicle?->id,
                'walk_in_name' => $customer ? null : trim($data['name']),
                'walk_in_phone' => $customer ? null : $phone,
                'walk_in_plate' => $vehicle ? null : $plate,
                'scheduled_start' => $start,
                'customer_request' => config('garage.preview') ? trim('Website · '.$requestText) : $requestText,
            ];

            // Mạng chậm, khách bấm hai lần: trả lại đúng lịch vừa tạo thay vì tạo lịch thứ hai.
            $appt = Cache::lock('dat-lich:'.$phone.':'.$plate, 15)->block(10, fn (): Appointment => Appointment::query()
                ->where('status', AppointmentStatus::Scheduled)
                ->where($booking)
                ->first()
                ?? $appointments->create([...$booking, 'lift_bay' => null, 'service_advisor_id' => null], $actorId));
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($appt->wasRecentlyCreated && config('services.telegram_booking.token') && config('services.telegram_booking.chat_id')) {
            try {
                NotifyPublicBooking::dispatch($appt->code, $start->copy()->timezone(config('garage.timezone'))->format('H:i d/m/Y'));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return redirect()
            ->route('public.booking.create')
            ->with('success', 'Đã gửi lịch hẹn '.$appt->code.'. Gara sẽ gọi xác nhận sớm.');
    }
}
