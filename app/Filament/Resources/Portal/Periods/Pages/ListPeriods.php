<?php

namespace App\Filament\Resources\Portal\Periods\Pages;

use App\Filament\Resources\Portal\Periods\PeriodResource;
use Filament\Resources\Pages\ListRecords;

class ListPeriods extends ListRecords
{
    protected static string $resource = PeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()];
    }
}
