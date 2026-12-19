<?php

namespace App\Filament\Resources\Portal\Periods\Pages;

use App\Filament\Resources\Portal\Periods\PeriodResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class CreatePeriod extends CreateRecord
{
    protected static string $resource = PeriodResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return parent::handleRecordCreation($data);
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title($e->getMessage())->persistent()->send();
            $this->halt();
        }
    }
}
