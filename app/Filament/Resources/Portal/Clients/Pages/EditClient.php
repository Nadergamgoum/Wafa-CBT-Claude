<?php

namespace App\Filament\Resources\Portal\Clients\Pages;

use App\Filament\Resources\Portal\Clients\ClientResource;
use App\Portal\Catalog;
use Filament\Resources\Pages\EditRecord;

class EditClient extends EditRecord
{
    protected static string $resource = ClientResource::class;

    protected function afterSave(): void
    {
        // Derived plan / region fields follow the (possibly edited) catalog. Amounts and source values never change.
        Catalog::refresh($this->record->id, 'catalog edited', auth()->id());
    }
}
