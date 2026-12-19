<?php

namespace App\Filament\Resources\Portal\OfflineAdjustments\Pages;

use App\Filament\Resources\Portal\OfflineAdjustments\OfflineAdjustmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOfflineAdjustments extends ListRecords
{
    protected static string $resource = OfflineAdjustmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New offline adjustment')];
    }
}
