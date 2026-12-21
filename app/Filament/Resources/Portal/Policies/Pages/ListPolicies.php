<?php

namespace App\Filament\Resources\Portal\Policies\Pages;

use App\Filament\Resources\Portal\Policies\PolicyResource;
use App\Portal\Features;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPolicies extends ListRecords
{
    protected static string $resource = PolicyResource::class;

    public function getSubheading(): ?string
    {
        return 'Policy overviews, benefits by plan and documents for the client Policies & Benefits page. Client Policy & Benefits Content is '
            .(Features::on('policies') ? 'ON.' : 'OFF (Feature switches): clients see a preview only.');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
