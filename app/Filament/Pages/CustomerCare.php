<?php

namespace App\Filament\Pages;

use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Models\CustomerMessage;
use App\Models\Vehicle;
use App\Services\MessagingService;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use UnitEnum;

/**
 * Chăm sóc khách: xe đến hạn bảo dưỡng và toàn bộ danh sách tin nhắn gửi khách.
 */
class CustomerCare extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Tiếp nhận';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Chăm sóc khách';

    protected static ?string $title = 'Chăm sóc khách hàng';

    protected static ?string $slug = 'customer-care';

    protected string $view = 'filament.pages.customer-care';

    public string $statusFilter = 'all';

    public string $typeFilter = '';

    public string $search = '';

    public int $messagePage = 1;

    public int $perPage = 25;

    public static function canAccess(): bool
    {
        return WorkOrderResource::isOfficeUser();
    }

    public static function isSimulated(): bool
    {
        return config('garage.messaging.driver') === 'log';
    }

    public function updatedStatusFilter(): void
    {
        $this->messagePage = 1;
    }

    public function updatedTypeFilter(): void
    {
        $this->messagePage = 1;
    }

    public function updatedSearch(): void
    {
        $this->messagePage = 1;
    }

    public function setStatusFilter(string $status): void
    {
        $this->statusFilter = in_array($status, ['all', 'pending', 'sent', 'failed'], true) ? $status : 'all';
        $this->messagePage = 1;
    }

    public function gotoMessagePage(int $page): void
    {
        $this->messagePage = max(1, $page);
    }

    /**
     * @return SupportCollection<int, array<string, mixed>>
     */
    public function getDueVehicles(): SupportCollection
    {
        return app(MessagingService::class)->dueVehicles();
    }

    /**
     * Giữ tương thích nếu nơi khác gọi; trả về toàn bộ trang đầu của bộ lọc hiện tại.
     *
     * @return Collection<int, CustomerMessage>
     */
    public function getRecentMessages(): Collection
    {
        return $this->messageBaseQuery()->limit(30)->get();
    }

    public function getMessages(): LengthAwarePaginator
    {
        return $this->messageBaseQuery()->paginate($this->perPage, ['*'], 'messagePage', $this->messagePage);
    }

    /**
     * @return array{all: int, pending: int, sent: int, failed: int}
     */
    public function getMessageCounts(): array
    {
        $rows = CustomerMessage::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pending = (int) ($rows[CustomerMessageStatus::Pending->value] ?? 0);
        $sent = (int) ($rows[CustomerMessageStatus::Sent->value] ?? 0);
        $failed = (int) ($rows[CustomerMessageStatus::Failed->value] ?? 0);

        return [
            'all' => (int) $rows->sum(),
            'pending' => $pending,
            'sent' => $sent,
            'failed' => $failed,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function typeOptions(): array
    {
        $options = ['' => 'Tất cả loại tin'];
        foreach (CustomerMessageType::cases() as $type) {
            $options[$type->value] = $type->getLabel();
        }

        return $options;
    }

    public function pendingCount(): int
    {
        return min(50, CustomerMessage::query()->where('status', CustomerMessageStatus::Pending)
            ->where('scheduled_at', '<=', now())->count());
    }

    public static function displayBody(CustomerMessage $message): \Illuminate\Support\HtmlString
    {
        $body = e((string) $message->body);
        if (config('garage.preview')) {
            $body = preg_replace_callback(
                '~https?://(?:localhost|127\.0\.0\.1)(?::\d+)?/(status|feedback)/([a-zA-Z0-9_-]+)~i',
                static function (array $match): string {
                    $label = $match[1] === 'status' ? 'Xem tiến độ xe' : 'Mở phiếu đánh giá';

                    return '<a style="text-decoration:underline" target="_blank" rel="noopener noreferrer" href="/'
                        .$match[1].'/'.$match[2].'">'.$label.'</a>';
                },
                $body,
            ) ?? $body;
        }

        return new \Illuminate\Support\HtmlString($body);
    }

    public static function displayError(?string $error): ?string
    {
        if (blank($error)) {
            return null;
        }

        if (config('garage.preview') && preg_match('/GARAGE_|ZALO_OA|SEPAY_|\.env/i', $error) === 1) {
            return 'Chưa cấu hình kênh gửi tin thực tế.';
        }

        return $error;
    }

    public function queueReminder(int $vehicleId): void
    {
        $vehicle = Vehicle::query()->find($vehicleId);

        if (! $vehicle instanceof Vehicle) {
            return;
        }

        try {
            app(MessagingService::class)->queueMaintenanceReminder($vehicle, WorkOrderResource::actorId());
            Notification::make()->title('Đã tạo tin nhắc cho xe '.$vehicle->license_plate)->success()->send();
        } catch (DomainException $exception) {
            Notification::make()->title('Không tạo tin nhắc')->body($exception->getMessage())->warning()->send();
        }
    }

    public function retry(int $messageId): void
    {
        $message = CustomerMessage::query()->find($messageId);

        if (! $message instanceof CustomerMessage || ! in_array($message->status, [
            CustomerMessageStatus::Failed,
            CustomerMessageStatus::Pending,
        ], true)) {
            return;
        }

        $ok = app(MessagingService::class)->deliver($message);
        Notification::make()
            ->title($ok ? 'Đã gửi tin' : 'Gửi lại vẫn lỗi')
            ->body($ok ? null : self::displayError($message->error))
            ->{$ok ? 'success' : 'warning'}()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('queueAll')
                ->label('Tạo tin cho tất cả xe đến hạn')
                ->icon(Heroicon::OutlinedBellAlert)
                ->requiresConfirmation()
                ->modalDescription('Chỉ tạo tin cho xe chưa được nhắc gần đây và khách không từ chối nhận tin.')
                ->action(function (): void {
                    $queued = 0;
                    $skipped = 0;

                    foreach (app(MessagingService::class)->dueVehicles() as $row) {
                        try {
                            app(MessagingService::class)->queueMaintenanceReminder($row['vehicle'], WorkOrderResource::actorId());
                            $queued++;
                        } catch (DomainException) {
                            $skipped++;
                        }
                    }

                    Notification::make()->title("Đã tạo {$queued} tin nhắc, bỏ qua {$skipped} xe")->success()->send();
                }),
            Action::make('sendPending')
                ->label(fn (): string => 'Gửi tin đến giờ ('.$this->pendingCount().')')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('success')
                ->disabled(fn (): bool => $this->pendingCount() === 0)
                ->action(function (): void {
                    $result = app(MessagingService::class)->sendPending();
                    Notification::make()
                        ->title("Đã gửi {$result['sent']} tin".($result['failed'] > 0 ? ", lỗi {$result['failed']} tin" : ''))
                        ->{$result['failed'] > 0 ? 'warning' : 'success'}()
                        ->send();
                }),
        ];
    }

    private function messageBaseQuery(): Builder
    {
        $search = trim($this->search);

        return CustomerMessage::query()
            ->with(['customer', 'vehicle'])
            ->when($this->statusFilter !== 'all', fn (Builder $query): Builder => $query->where('status', $this->statusFilter))
            ->when($this->typeFilter !== '', fn (Builder $query): Builder => $query->where('type', $this->typeFilter))
            ->when($search !== '', function (Builder $query) use ($search): Builder {
                return $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('phone', 'like', "%{$search}%")
                        ->orWhere('body', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn (Builder $c): Builder => $c->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('vehicle', fn (Builder $v): Builder => $v->where('license_plate', 'like', "%{$search}%"));
                });
            })
            ->latest('id');
    }
}
