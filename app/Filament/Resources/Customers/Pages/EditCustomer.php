<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CustomerResource::depositWalletAction(),
            ViewAction::make(),
            DeleteAction::make()->modalDescription(function (Customer $record): string {
                $plates = $record->vehicles()->pluck('license_plate');

                return $plates->isEmpty()
                    ? 'Khách này chưa có xe. Xóa rồi không lấy lại được.'
                    : $plates->count().' xe của khách ('.$plates->implode(', ').') cũng bị xóa theo. Xóa rồi không lấy lại được.';
            }),
        ];
    }
}
