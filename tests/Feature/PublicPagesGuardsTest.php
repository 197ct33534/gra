<?php

namespace Tests\Feature;

use App\Enums\WorkOrderStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\CustomerPortalService;
use App\Services\QuickReceptionService;
use App\Services\QuoteApprovalService;
use App\Services\WorkOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Bốn trang khách tự mở: đặt lịch, báo giá, theo dõi sửa xe, đánh giá.
 */
class PublicPagesGuardsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $data
     */
    private function book(array $data = []): TestResponse
    {
        return $this->from(route('public.booking.create'))->post(route('public.booking.store'), [
            'name' => 'Khách thử',
            'phone' => '0912881099',
            'license_plate' => '89P-009.99',
            'scheduled_start' => now('Asia/Ho_Chi_Minh')->addDays(2)->format('Y-m-d').'T09:00',
            ...$data,
        ]);
    }

    private function customerWithCar(string $phone, string $plate): Customer
    {
        $customer = Customer::create(['name' => 'Chủ xe', 'phone' => $phone, 'customer_type' => 'individual']);
        $customer->vehicles()->create(['license_plate' => $plate, 'brand' => 'Toyota', 'model' => 'Vios', 'current_odo' => 1000]);

        return $customer;
    }

    public function test_booking_rejects_hours_already_past_in_vietnam(): void
    {
        User::factory()->create(['role' => 'admin']);
        // 14:00 giờ Việt Nam. 10:00 cùng ngày đã qua, dù số giờ vẫn lớn hơn 07:00 UTC của máy chủ.
        $this->travelTo('2026-12-29 07:00:00');

        $this->book(['scheduled_start' => '2026-12-29T10:00'])->assertSessionHasErrors(['scheduled_start' => 'Giờ hẹn phải ở tương lai.']);
        $this->assertSame(0, Appointment::query()->count());

        $this->book(['scheduled_start' => '2026-12-29T15:00'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-29 08:00:00', Appointment::query()->sole()->scheduled_start->format('Y-m-d H:i:s'));
    }

    public function test_booking_only_accepts_opening_hours(): void
    {
        User::factory()->create(['role' => 'admin']);
        $day = now('Asia/Ho_Chi_Minh')->addDays(2)->format('Y-m-d');

        foreach (['T07:00', 'T18:00', 'T22:00'] as $time) {
            $this->book(['scheduled_start' => $day.$time])
                ->assertSessionHasErrors(['scheduled_start' => 'Gara nhận xe từ 07:30 đến 17:30. Vui lòng chọn giờ khác.']);
        }

        $this->book(['scheduled_start' => $day.'T07:30'])->assertSessionHasNoErrors();
        $this->book(['scheduled_start' => $day.'T17:30'])->assertSessionHasNoErrors();
        $this->assertSame(2, Appointment::query()->count());
    }

    public function test_booking_finds_old_customer_saved_with_country_code(): void
    {
        User::factory()->create(['role' => 'admin']);
        $customer = $this->customerWithCar('0912881001', '89P-001.01');
        DB::table('customers')->where('id', $customer->id)->update(['phone' => '+84912881001']);

        $this->book(['phone' => '0912 881 001', 'license_plate' => '89p00101'])->assertSessionHasNoErrors();
        $appointment = Appointment::query()->sole();
        $this->assertSame($customer->id, $appointment->customer_id);
        $this->assertNotNull($appointment->vehicle_id);
        $this->assertNull($appointment->walk_in_phone);
    }

    public function test_booking_with_a_new_number_is_not_filed_under_the_known_owner(): void
    {
        User::factory()->create(['role' => 'admin']);
        $this->customerWithCar('0912881002', '89P-001.02');

        $this->book(['name' => 'Người mượn xe', 'phone' => '84912881014', 'license_plate' => '89P-001.02'])->assertSessionHasNoErrors();
        $appointment = Appointment::query()->sole();
        $this->assertNull($appointment->customer_id);
        $this->assertNull($appointment->vehicle_id);
        $this->assertSame(['Người mượn xe', '0912881014', '89P00102'], [$appointment->displayName(), $appointment->displayPhone(), $appointment->displayPlate()]);
    }

    public function test_sending_the_same_booking_twice_keeps_one_appointment(): void
    {
        User::factory()->create(['role' => 'admin']);

        foreach (['', 'Thay nhớt'] as $index => $note) {
            $first = $this->book(['service' => 'repair', 'customer_request' => $note])->assertSessionHasNoErrors()->getSession()->get('success');
            $this->assertSame($first, $this->book(['service' => 'repair', 'customer_request' => $note])->getSession()->get('success'));
            $this->assertSame($index + 1, Appointment::query()->count());
        }

        // Lịch cũ đã hủy thì khách đặt lại được.
        Appointment::query()->update(['status' => 'canceled']);
        $this->book(['service' => 'repair'])->assertSessionHasNoErrors();
        $this->assertSame(3, Appointment::query()->count());
    }

    public function test_booking_rejects_unreadable_plate_and_malformed_fields(): void
    {
        User::factory()->create(['role' => 'admin']);

        $this->book(['license_plate' => '---'])->assertSessionHasErrors(['license_plate' => 'Biển số phải có chữ hoặc số.']);
        $this->book(['phone' => ['0912881099'], 'scheduled_start' => ['x'], 'license_plate' => ['y']])
            ->assertSessionHasErrors(['phone', 'scheduled_start', 'license_plate']);
        $this->assertSame(0, Appointment::query()->count());
    }

    public function test_too_many_requests_returns_to_the_form_with_a_vietnamese_message(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->book(['name' => '']);
        }

        $this->book()->assertRedirect(route('public.booking.create'))
            ->assertSessionHas('error', 'Bạn gửi quá nhiều lần. Vui lòng đợi một phút rồi gửi lại.')
            ->assertSessionHasInput('name', 'Khách thử');
    }

    public function test_expired_page_returns_to_the_form_and_keeps_what_was_typed(): void
    {
        // PHPUnit bỏ qua kiểm tra CSRF nên ném thẳng lỗi mà middleware đó ném ra.
        Route::post('/thu-het-phien', fn () => throw new TokenMismatchException)->middleware('web')->name('public.test');
        Route::getRoutes()->refreshNameLookups();

        $this->from('/dat-lich')->post('/thu-het-phien', ['name' => 'Khách thử'])->assertRedirect('/dat-lich')
            ->assertSessionHas('error', 'Trang đã mở quá lâu nên chưa gửi được. Vui lòng bấm gửi lại lần nữa.')
            ->assertSessionHasInput('name', 'Khách thử');
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $attributes
     */
    private function quotedOrder(array $items, array $attributes = []): WorkOrder
    {
        $advisor = User::factory()->create(['role' => 'service_advisor']);
        $service = Service::query()->create(['code' => 'PCL-CONG', 'name' => 'Công thử', 'labor_cost' => 100000]);
        $order = app(QuickReceptionService::class)->receive([
            'license_plate' => '89P-008.88', 'phone' => '0912881088', 'customer_name' => 'Khách báo giá', 'reception_odo' => 1000,
        ], $advisor->id);

        foreach ($items as $item) {
            $order->items()->create(['item_type' => 'service', 'item_id' => $service->id, 'quantity' => 1, ...$item]);
        }

        $order->update($attributes);
        app(WorkOrderService::class)->recalculateTotals($order);
        $order->update(['status' => WorkOrderStatus::Quoted]);
        app(QuoteApprovalService::class)->ensureToken($order);
        app(CustomerPortalService::class)->ensureStatusToken($order);
        app(CustomerPortalService::class)->ensureFeedbackToken($order);

        return $order->refresh();
    }

    private function seenOnPage(WorkOrder $order): string
    {
        $html = (string) $this->get(route('public.quote.show', $order->quote_approval_token))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="seen" value="([^"]+)"/', $html, $match));

        return $match[1];
    }

    public function test_customer_cannot_approve_or_reject_a_quote_changed_after_the_page_was_opened(): void
    {
        $order = $this->quotedOrder([['unit_price' => 100000]]);
        $seen = $this->seenOnPage($order);

        $order->items()->first()->update(['unit_price' => 900000]);
        app(WorkOrderService::class)->recalculateTotals($order);
        $message = 'Gara vừa sửa báo giá này sau khi bạn mở trang. Vui lòng xem lại số tiền rồi bấm lại.';

        $this->post(route('public.quote.approve', $order->quote_approval_token), ['seen' => $seen])->assertSessionHas('error', $message);
        $this->post(route('public.quote.reject', $order->quote_approval_token), ['seen' => $seen])->assertSessionHas('error', $message);
        $this->assertSame(WorkOrderStatus::Quoted, $order->refresh()->status);

        $this->post(route('public.quote.approve', $order->quote_approval_token), ['seen' => $this->seenOnPage($order)])->assertSessionHas('success');
        $this->assertSame(WorkOrderStatus::CustomerApproved, $order->refresh()->status);
    }

    public function test_pressing_approve_or_reject_twice_is_not_an_error(): void
    {
        $order = $this->quotedOrder([['unit_price' => 100000]]);
        $token = $order->quote_approval_token;

        foreach ([1, 2] as $time) {
            $this->post(route('public.quote.reject', $token), ['reason' => 'Lần '.$time])->assertSessionHas('success')->assertSessionMissing('error');
        }
        $this->assertSame('Lần 1', $order->refresh()->quote_reject_reason);

        $order->update(['status' => WorkOrderStatus::Quoted]);
        $this->post(route('public.quote.approve', $token))->assertSessionHas('success');
        $approvedAt = $order->refresh()->quote_approved_at;
        $this->travel(5)->minutes();
        $this->post(route('public.quote.approve', $token))->assertSessionHas('success')->assertSessionMissing('error');
        $this->assertEquals($approvedAt, $order->refresh()->quote_approved_at);

        $this->post(route('public.quote.reject', $token))->assertSessionHas('error', 'Báo giá không còn chờ duyệt (trạng thái: Khách đã duyệt).');
    }

    public function test_reject_reason_is_limited_and_shown_to_the_garage(): void
    {
        $order = $this->quotedOrder([['unit_price' => 100000]]);
        $url = route('public.quote.reject', $order->quote_approval_token);

        $this->post($url, ['reason' => str_repeat('a', 1001)])->assertSessionHasErrors(['reason' => 'Lý do không được dài quá 1000 ký tự.']);
        $this->post($url, ['reason' => ['x']])->assertSessionHasErrors('reason');
        $this->assertSame(WorkOrderStatus::Quoted, $order->refresh()->status);

        $this->post($url, ['reason' => 'Giá cao quá']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/admin/work-orders/'.$order->id)->assertOk()->assertSee('Khách đã từ chối')->assertSee('Lý do: Giá cao quá');
    }

    public function test_old_customer_approval_is_dropped_when_the_garage_cancels_it(): void
    {
        $order = $this->quotedOrder([['unit_price' => 100000]]);
        $this->post(route('public.quote.approve', $order->quote_approval_token));
        $this->assertNotNull($order->refresh()->quote_approved_at);

        app(WorkOrderService::class)->cancelApproval($order, $order->service_advisor_id);
        app(WorkOrderService::class)->approveWorkOrder($order, $order->service_advisor_id);
        $this->assertNull($order->refresh()->quote_approved_at);
        $this->assertNull($order->quote_approved_via);
        $this->get(route('public.quote.show', $order->quote_approval_token))->assertSee('Khách đã duyệt')->assertDontSee('Đã xác nhận lúc');
    }

    public function test_insurance_customer_sees_what_they_pay_and_what_the_insurer_pays(): void
    {
        $order = $this->quotedOrder([
            ['unit_price' => 900000],
            ['unit_price' => 450000, 'is_outside_insurance' => true],
        ], ['order_type' => 'insurance', 'insurance_deductible' => 500000]);

        foreach (['quote' => $order->quote_approval_token, 'status' => $order->status_token] as $page => $token) {
            $this->get("/{$page}/{$token}")->assertOk()->assertSee('1.458.000 đ')
                ->assertSeeText('trả 986.000 đ, bảo hiểm trả 472.000 đ')->assertDontSee('0912881088');
        }
    }

    public function test_quote_marks_addendum_awaiting_customer_and_hides_buttons_when_empty(): void
    {
        $order = $this->quotedOrder([]);
        $this->get(route('public.quote.show', $order->quote_approval_token))->assertSee('Báo giá chưa có hạng mục nào')->assertDontSee('Đồng ý sửa chữa');

        $item = ['item_type' => 'service', 'item_id' => Service::query()->value('id'), 'quantity' => 1.5, 'unit_price' => 100000];
        $order->items()->create($item);
        app(WorkOrderService::class)->approveWorkOrder($order, $order->service_advisor_id);
        $this->get(route('public.quote.show', $order->quote_approval_token))->assertSee('SL 1,5')->assertDontSee('chờ bạn đồng ý');

        $order->items()->create([...$item, 'revision_no' => $order->refresh()->nextAddendumRevision()]);
        $this->get(route('public.quote.show', $order->quote_approval_token))->assertSee('Phát sinh đợt 1 · chờ bạn đồng ý');
        app(WorkOrderService::class)->approveAddendum($order, $order->service_advisor_id);
        $this->get(route('public.quote.show', $order->quote_approval_token))->assertDontSee('chờ bạn đồng ý');
    }

    public function test_status_page_says_who_is_waiting_and_when_the_car_was_delivered(): void
    {
        $order = $this->quotedOrder([['unit_price' => 100000]], ['promised_at' => now()->addDay()]);
        $page = fn () => $this->get(route('public.status.show', $order->status_token))->assertOk();
        $page()->assertSee('Chờ bạn duyệt')->assertDontSee('Đang thực hiện');

        $order->refresh();
        app(WorkOrderService::class)->approveWorkOrder($order, $order->service_advisor_id);
        $page()->assertSee('Chờ thợ nhận xe');
        $order->update(['status' => WorkOrderStatus::InProgress]);
        $page()->assertSee('Đang thực hiện');
        $order->update(['status' => WorkOrderStatus::Completed]);
        $page()->assertSee('Mời bạn tới nhận xe')->assertDontSee('Đang thực hiện')->assertSee('Hẹn trả xe');

        $this->travelTo('2026-12-29 18:30:00');
        app(WorkOrderService::class)->completeDelivery($order, $order->service_advisor_id);
        $page()->assertSee('Đã giao xe lúc')->assertSee('01:30 · 30/12/2026')->assertSee('Tổng chi phí sửa chữa')
            ->assertDontSee('Đang thực hiện')->assertDontSee('Hẹn trả xe')->assertDontSee('ước tính');
    }

    public function test_feedback_is_only_open_after_delivery_and_explains_what_is_wrong(): void
    {
        $order = $this->quotedOrder([['unit_price' => 100000]]);
        $url = route('public.feedback.show', $order->feedback_token);
        $this->get($url)->assertOk()->assertSee('Xe chưa bàn giao')->assertDontSee('Gửi đánh giá');

        app(WorkOrderService::class)->approveWorkOrder($order, $order->service_advisor_id);
        app(WorkOrderService::class)->completeDelivery($order, $order->service_advisor_id);

        foreach (['0', '6', 'abc', '4.5'] as $score) {
            $this->from($url)->post($url, ['score' => $score])->assertSessionHasErrors(['score' => 'Điểm đánh giá phải từ 1 đến 5.']);
        }
        $this->from($url)->followingRedirects()->post($url, ['score' => 3, 'comment' => str_repeat('a', 1001)])
            ->assertSee('Góp ý không được dài quá 1000 ký tự.');
        $this->assertNull($order->refresh()->feedback_at);

        $this->post($url, ['score' => 4])->assertSessionHas('success');
        $this->post($url, ['score' => 1])->assertSessionHas('error');
        $this->assertSame(4, $order->refresh()->feedback_score);
    }

    public function test_broken_link_shows_a_vietnamese_page_with_the_garage_phone(): void
    {
        config(['showroom.phone' => null, 'garage.hotline' => '0901 234 567']);
        $order = $this->quotedOrder([['unit_price' => 100000]]);

        foreach (['quote' => 'Link báo giá không hợp lệ hoặc đã hết hạn.', 'status' => 'Link theo dõi không hợp lệ.', 'feedback' => 'Link đánh giá không hợp lệ.'] as $page => $message) {
            $this->get("/{$page}/sai-token")->assertNotFound()->assertSee($message)->assertSee('Gọi gara 0901 234 567')->assertSee('tel:0901234567', false);
        }

        // Mã của trang này không mở được trang kia.
        $this->get('/quote/'.$order->status_token)->assertNotFound();
        $this->get('/status/'.$order->quote_approval_token)->assertNotFound();
    }
}
