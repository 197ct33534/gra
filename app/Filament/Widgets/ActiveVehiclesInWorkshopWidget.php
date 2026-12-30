<?php

namespace App\Filament\Widgets;

use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Filament\Support\PhoneTable;
use App\Models\User;
use App\Models\WorkOrder;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Contracts\Support\Htmlable;

class ActiveVehiclesInWorkshopWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Tiến độ xe đang sửa chữa tại xưởng')
            // Nhiều hơn ô 'Xe đang tại xưởng' (chỉ đếm xe đang chẩn đoán, sửa, kiểm tra), nên phải nói rõ.
            ->description('Mọi xe chưa xong, gồm cả xe mới tiếp nhận và xe chờ khách duyệt giá.')
            ->query(
                WorkOrder::query()
                    ->with(['customer', 'vehicle', 'serviceAdvisor', 'items.technician'])
                    ->whereNotIn('status', [WorkOrderStatus::Completed, WorkOrderStatus::Delivered]),
            )
            ->columns([
                TextColumn::make('vehicle.license_plate')
                    ->label('Biển số')
                    ->badge()
                    ->color('primary')
                    // Điện thoại: các cột phụ bị ẩn nên ghi gọn dưới biển số (CSS ẩn dòng này từ 768px).
                    ->description(fn (WorkOrder $record): Htmlable => PhoneTable::summary([
                        $record->customer?->name ?? '—',
                        User::currentCanSeeCustomerPhone() ? $record->customer?->phone : null,
                        'Thợ: '.$record->leadTechnicianName(),
                        $record->created_at !== null
                            ? 'Nhận '.$record->created_at->timezone((string) config('garage.timezone'))->format('H:i d/m/Y')
                            : null,
                    ])),
                TextColumn::make('customer.name')
                    ->label('Khách hàng')
                    ->visibleFrom('md')
                    ->description(fn (WorkOrder $record): string => User::currentCanSeeCustomerPhone() ? (string) $record->customer?->phone : ''),
                TextColumn::make('serviceAdvisor.name')
                    ->label('Cố vấn phụ trách')
                    ->visibleFrom('md'),
                TextColumn::make('created_at')
                    ->label('Tiếp nhận')
                    ->visibleFrom('md')
                    ->dateTime('d/m/Y H:i'),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(fn (WorkOrderStatus $state): string => $state->getLabel())
                    ->color(fn (WorkOrderStatus $state): string => $state->getColor()),
                TextColumn::make('lead_technician')
                    ->label('Thợ chính')
                    ->visibleFrom('md')
                    ->state(fn (WorkOrder $record): string => $record->leadTechnicianName()),
            ])
            ->recordUrl(fn (WorkOrder $record): string => WorkOrderResource::getUrl('view', ['record' => $record]))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Không có xe đang ở xưởng');
    }
}
