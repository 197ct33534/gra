<?php

namespace App\Filament;

use App\Filament\Pages\QuickReception;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use Filament\Actions\Action;
use Filament\Pages\Dashboard;

class GarageDashboard extends Dashboard
{
    protected static ?string $slug = 'dashboard';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('receive')->label('Tiếp nhận nhanh')->icon('heroicon-o-bolt')
                ->visible(fn () => QuickReception::canAccess())->url(fn () => QuickReception::getUrl()),
            Action::make('newOrder')->label('Tạo lệnh sửa chữa')->color('gray')
                ->visible(fn () => WorkOrderResource::canCreate())->url(fn () => WorkOrderResource::getUrl('create')),
            Action::make('collect')->label('Thu tiền')->color('gray')
                ->visible(fn () => InvoiceResource::canViewAny())->url(fn () => InvoiceResource::getUrl('index', ['filters' => ['outstanding' => ['isActive' => true]]])),
        ];
    }
}
