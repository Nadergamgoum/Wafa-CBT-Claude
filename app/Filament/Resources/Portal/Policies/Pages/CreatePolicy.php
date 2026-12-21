<?php

namespace App\Filament\Resources\Portal\Policies\Pages;

use App\Filament\Resources\Portal\Policies\PolicyResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePolicy extends CreateRecord
{
    protected static string $resource = PolicyResource::class;
}
