<?php

namespace App\Filament\Resources\Portal\ClientUsers\Pages;

use App\Filament\Resources\Portal\ClientUsers\ClientUserResource;
use Filament\Resources\Pages\ListRecords;

class ListClientUsers extends ListRecords
{
    protected static string $resource = ClientUserResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()];
    }
}
