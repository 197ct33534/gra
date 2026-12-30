<?php

namespace Tests\Feature;

use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Filament\Pages\CustomerCare;
use App\Filament\Resources\CustomerMessages\Pages\ListCustomerMessages;
use App\Messaging\MessageDeliveryException;
use App\Messaging\MessageGateway;
use App\Messaging\ZaloZnsGateway;
use App\Models\CustomerMessage;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\MessagingService;
use App\Services\QuickReceptionService;
use DomainException;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Chăm sóc khách và Tin nhắn khách: nhắc đúng xe, không gửi trùng, không gửi khi khách từ chối.
 */
class CustomerMessagingGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $advisor;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-29 16:00:00', 'Asia/Ho_Chi_Minh'));
        $this->seed();
        CustomerMessage::query()->delete();
        $this->advisor = User::query()->where('email', 'sa@gara.vn')->firstOrFail();
        $this->actingAs($this->advisor);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Mỗi lần vào xưởng: [cách đây mấy ngày, ODO, có thay nhớt]. */
    private function vehicle(int $number, array $visits = [[100, 10000, true]]): Vehicle
    {
        foreach ($visits as [$days, $odo, $oil]) {
            $order = app(QuickReceptionService::class)->receive(['license_plate' => '90P-001.0'.$number, 'phone' => '091330130'.$number, 'customer_name' => 'PCL Chăm sóc '.$number, 'brand' => 'Toyota', 'model' => 'Vios', 'reception_odo' => $odo], $this->advisor->id);
            if ($oil) {
                $order->items()->create(['item_type' => 'service', 'item_id' => Service::query()->whereIn('code', Vehicle::MAINTENANCE_SERVICE_CODES)->value('id'), 'quantity' => 1, 'unit_price' => 450000]);
            }
            DB::table('work_orders')->where('id', $order->id)->update(['status' => 'delivered', 'created_at' => now()->subDays($days), 'delivered_at' => now()->subDays($days)]);
            $order->vehicle->update(['current_odo' => $odo]);
        }
        $vehicle = Vehicle::query()->where('license_plate', '90P-001.0'.$number)->firstOrFail();
        $vehicle->customer->update(['messaging_opt_in' => true]);
        CustomerMessage::query()->delete();

        return $vehicle->fresh();
    }

    private function message(Vehicle $vehicle, array $data = []): CustomerMessage
    {
        return CustomerMessage::query()->create($data + [
            'customer_id' => $vehicle->customer_id, 'vehicle_id' => $vehicle->id, 'type' => CustomerMessageType::StatusUpdate,
            'channel' => 'zalo', 'phone' => $vehicle->customer->phone, 'body' => 'PCL nội dung tin', 'status' => CustomerMessageStatus::Pending, 'scheduled_at' => now()->subMinute(),
        ])->refresh();
    }

    private function row(Vehicle $vehicle): ?array
    {
        return app(MessagingService::class)->dueVehicles()->first(fn (array $row): bool => $row['vehicle']->is($vehicle));
    }

    public function test_reminder_with_a_past_date_says_the_service_is_due(): void
    {
        // Chạy khoảng 133 km/ngày: dự kiến tới hạn cách đây một tuần, chưa đủ 3 tháng.
        $vehicle = $this->vehicle(6, [[75, 10000, false], [45, 14000, true]]);
        $this->assertSame('soon', $vehicle->reminderStatus());
        $this->assertTrue($vehicle->predictedServiceDate()->isPast());

        $this->assertSame('Tới hạn theo dự kiến', $this->row($vehicle)['label']);
        $body = app(MessagingService::class)->queueMaintenanceReminder($vehicle)->body;
        $this->assertStringContainsString('đã đến hạn bảo dưỡng', $body);
        $this->assertStringNotContainsString('sắp đến hạn', $body);
    }

    public function test_no_reminder_for_a_car_that_just_arrived_or_was_just_serviced(): void
    {
        $messaging = app(MessagingService::class);
        $vehicle = $this->vehicle(1);
        $this->assertSame('Quá hạn', $this->row($vehicle)['label']);

        app(QuickReceptionService::class)->receive(['license_plate' => '90P-001.01', 'reception_odo' => 10200], $this->advisor->id);
        $this->assertNull($this->row($vehicle));
        Livewire::test(CustomerCare::class)->call('queueReminder', $vehicle->id)->assertNotified('Không tạo tin nhắc');
        $this->assertSame(0, CustomerMessage::query()->where('type', CustomerMessageType::MaintenanceReminder)->count());

        $serviced = $this->vehicle(2, [[2, 10000, true]]);
        $this->expectExceptionMessage('chưa tới hạn bảo dưỡng');
        $messaging->queueMaintenanceReminder($serviced);
    }

    public function test_waiting_messages_are_skipped_when_they_no_longer_make_sense(): void
    {
        $messaging = app(MessagingService::class);
        [$first, $second, $third, $fourth] = array_map(fn (int $number): Vehicle => $this->vehicle($number), [1, 2, 3, 4]);
        $refused = $messaging->queueMaintenanceReminder($first)->refresh();
        $sold = $messaging->queueMaintenanceReminder($second)->refresh();
        $withdrawn = $this->message($third);
        $receipt = $this->message($third, ['type' => CustomerMessageType::PaymentReceipt]);
        $rated = $this->message($fourth, ['type' => CustomerMessageType::FeedbackRequest, 'work_order_id' => $fourth->latestVisit()->id]);

        $first->customer->update(['reminder_opt_out' => true]);
        $second->update(['customer_id' => $fourth->customer_id]);
        $third->customer->update(['messaging_opt_in' => false]);
        WorkOrder::query()->whereKey($fourth->latestVisit()->id)->update(['feedback_at' => now(), 'feedback_score' => 5]);

        $this->assertSame(['sent' => 1, 'failed' => 0, 'skipped' => 4], $messaging->sendPending());
        $this->assertSame(CustomerMessageStatus::Sent, $receipt->fresh()->status);
        foreach ([[$refused, 'từ chối'], [$sold, 'đổi chủ'], [$withdrawn, 'đồng ý'], [$rated, 'đã đánh giá']] as [$message, $reason]) {
            $this->assertSame(CustomerMessageStatus::Skipped, $message->fresh()->status);
            $this->assertStringContainsString($reason, $message->fresh()->error);
            $this->assertSame(0, $message->fresh()->attempts);
        }
    }

    public function test_one_message_is_never_sent_twice(): void
    {
        $message = $this->message($this->vehicle(1));
        // Trong lúc cổng tin chưa trả lời, người khác bấm gửi đúng tin đó.
        $gateway = new class implements MessageGateway
        {
            public int $calls = 0;

            public ?string $second = null;

            public function send(CustomerMessage $message): string
            {
                if (++$this->calls === 1) {
                    try {
                        app(MessagingService::class)->retry(CustomerMessage::query()->findOrFail($message->id));
                    } catch (DomainException $exception) {
                        $this->second = $exception->getMessage();
                    }
                }

                return 'ok';
            }
        };
        $this->app->instance(MessageGateway::class, $gateway);
        $this->app->forgetInstance(MessagingService::class);

        $this->assertTrue(app(MessagingService::class)->deliver($message));
        $this->assertSame([1, 'Tin này đang được gửi, chờ một phút rồi xem lại.'], [$gateway->calls, $gateway->second]);

        Livewire::test(CustomerCare::class)->call('retry', $message->id)->assertNotified('Tin này đã gửi rồi.');
        $this->assertSame([1, 1], [$gateway->calls, $message->fresh()->attempts]);
    }

    public function test_failed_message_can_be_retried_right_away_and_uses_the_corrected_phone(): void
    {
        $vehicle = $this->vehicle(8);
        $message = $this->message($vehicle, ['phone' => '0913301399']);
        $gateway = new class implements MessageGateway
        {
            public function send(CustomerMessage $message): string
            {
                return $message->phone === '0913301308' ? 'ok' : throw new MessageDeliveryException('Số không dùng Zalo.');
            }
        };
        $this->app->instance(MessageGateway::class, $gateway);
        $this->app->forgetInstance(MessagingService::class);

        app(MessagingService::class)->sendPending();
        $this->assertSame([CustomerMessageStatus::Pending, 'Số không dùng Zalo.'], [$message->fresh()->status, $message->fresh()->error]);

        Livewire::test(CustomerCare::class)->call('retry', $message->id)->assertNotified('Đã gửi tin');
        $this->assertSame([CustomerMessageStatus::Sent, '0913301308', null], [$message->fresh()->status, $message->fresh()->phone, $message->fresh()->error]);
    }

    public function test_care_page_counts_every_status_searches_plates_and_never_shows_an_empty_page(): void
    {
        $vehicle = $this->vehicle(1);
        foreach (range(1, 26) as $number) {
            $this->message($vehicle, ['status' => CustomerMessageStatus::Failed, 'body' => 'PCL lỗi '.$number]);
        }
        $this->message($vehicle, ['status' => CustomerMessageStatus::Skipped, 'body' => 'PCL bỏ qua']);

        $page = Livewire::test(CustomerCare::class)->assertSee('Tất cả (27)')->assertSee('Bỏ qua (1)')
            ->call('setStatusFilter', 'skipped')->assertSee('PCL bỏ qua')->assertDontSee('PCL lỗi 9')
            ->call('setStatusFilter', 'failed')->call('gotoMessagePage', 2)->assertSee('PCL lỗi 1');
        $page->call('retry', CustomerMessage::query()->where('body', 'PCL lỗi 1')->value('id'));
        $this->assertSame([1, 25], [$page->instance()->getMessages()->currentPage(), $page->instance()->getMessages()->count()]);
        $page->assertDontSee('Không có tin nhắn phù hợp bộ lọc.');

        foreach (['90P-001.01', '90p00101', '0913 301 301', 'Chăm sóc 1'] as $search) {
            $this->assertSame(27, Livewire::test(CustomerCare::class)->set('search', $search)->instance()->getMessages()->total(), $search);
        }
        $this->assertSame(0, Livewire::test(CustomerCare::class)->set('search', '90p00199')->instance()->getMessages()->total());
    }

    public function test_bulk_reminder_explains_who_was_skipped(): void
    {
        $this->vehicle(1);
        $this->vehicle(2)->customer->update(['reminder_opt_out' => true]);
        $this->vehicle(3)->customer->update(['messaging_opt_in' => false]);
        Livewire::test(CustomerCare::class)->assertSee('không nhận tin')->assertSee('chưa đồng ý nhận tin')->callAction('queueAll')
            ->assertNotified(Notification::make()->success()
                ->title('Đã tạo 2 tin nhắc, bỏ qua 2 xe')
                ->body('Khách PCL Chăm sóc 2 đã từ chối nhận tin nhắc.<br>Khách PCL Chăm sóc 3 chưa đồng ý nhận tin.'));
    }

    public function test_message_list_shows_content_finds_plates_and_reports_a_message_sent_elsewhere(): void
    {
        [$vehicle, $otherVehicle] = [$this->vehicle(5), $this->vehicle(6)];
        $other = $this->message($otherVehicle);
        $message = $this->message($vehicle, ['status' => CustomerMessageStatus::Failed, 'error' => 'PCL lỗi']);

        foreach (['90P-001.05', '90p00105', '0913 301 305', 'PCL Chăm sóc 5'] as $search) {
            Livewire::test(ListCustomerMessages::class)->searchTable($search)->assertCanSeeTableRecords([$message])->assertCanNotSeeTableRecords([$other]);
        }

        $list = Livewire::test(ListCustomerMessages::class)->assertSee('PCL nội dung tin')->mountTableAction('retry', $message);
        app(MessagingService::class)->retry($message->fresh());
        $list->callMountedTableAction()->assertNotified('Tin này đã gửi rồi.');
        $this->assertSame(1, $message->fresh()->attempts);
        $list->assertTableActionHidden('retry', $message->fresh());
    }

    public function test_status_message_uses_the_default_zalo_template(): void
    {
        config(['services.zalo.oa_id' => 'oa-1', 'services.zalo.access_token' => 'token-1', 'services.zalo.default_template_id' => 'tpl-1']);
        Http::fake(['*' => Http::response(['error' => 0, 'data' => ['msg_id' => 'zns-1']])]);

        // template_code của tin tiến độ là bước của lệnh (dùng để chống trùng), không phải mã mẫu tin bên Zalo.
        app(ZaloZnsGateway::class)->send($this->message($this->vehicle(1), ['template_code' => 'in_progress']));
        Http::assertSent(fn (Request $request): bool => $request['template_id'] === 'tpl-1');
    }
}
