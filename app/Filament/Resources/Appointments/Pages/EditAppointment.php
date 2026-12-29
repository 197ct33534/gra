<?php

namespace App\Filament\Resources\Appointments\Pages;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Appointment;
use App\Services\AppointmentService;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAppointment extends EditRecord
{
    protected static string $resource = AppointmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AppointmentResource::checkInAction(),
            AppointmentResource::cancelAction(),
            AppointmentResource::noShowAction(),
        ];
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();
        /** @var Appointment $record */
        $record = $this->getRecord();
        abort_unless($record->status === AppointmentStatus::Scheduled, 403);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Appointment $record */
        try {
            return app(AppointmentService::class)->update($record, $data, (int) auth()->id());
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            $this->halt();
        }
    }
}
