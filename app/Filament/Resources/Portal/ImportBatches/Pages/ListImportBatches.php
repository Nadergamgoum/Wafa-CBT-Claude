<?php

namespace App\Filament\Resources\Portal\ImportBatches\Pages;

use App\Filament\Resources\Portal\ImportBatches\ImportBatchResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListImportBatches extends ListRecords
{
    protected static string $resource = ImportBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Upload data')];
    }
}
