<?php

namespace App\Filament\Resources\Portal\Periods\Pages;

use App\Filament\Resources\Portal\Periods\PeriodResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class EditPeriod extends EditRecord
{
    protected static string $resource = PeriodResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return parent::handleRecordUpdate($record, $data);
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title($e->getMessage())->persistent()->send();
            $this->halt();
        }
    }
}
