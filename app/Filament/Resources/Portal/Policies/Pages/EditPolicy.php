<?php

namespace App\Filament\Resources\Portal\Policies\Pages;

use App\Filament\Resources\Portal\Policies\PolicyResource;
use Filament\Resources\Pages\EditRecord;

class EditPolicy extends EditRecord
{
    protected static string $resource = PolicyResource::class;
}
