<?php

namespace App\Filament\Resources\Portal\ValueMappings\Pages;

use App\Filament\Resources\Portal\ValueMappings\ValueMappingResource;
use App\Models\Portal\Client;
use App\Portal\Catalog;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListValueMappings extends ListRecords
{
    protected static string $resource = ValueMappingResource::class;

    public function getSubheading(): ?string
    {
        return 'Raw plan, region (Active Members reference) and medical-service values found in the published data, and the canonical value each one maps to. Only Approved mappings are applied; values needing review stay unmapped and are reported.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')->label('Sync values & rebuild')->icon('heroicon-o-arrow-path')
                ->schema([Select::make('client_id')->label('Client')->options(Client::query()->orderBy('name')->pluck('name', 'id'))->required()->native(false)])
                ->action(function (array $data) {
                    $s = Catalog::refresh((int) $data['client_id'], 'manual sync', auth()->id());
                    $s === null
                        ? Notification::make()->warning()->title('This client has no catalog yet (edit the client → Catalog).')->send()
                        : Notification::make()->success()->title('Rebuilt. Plan mapped: '.number_format($s['claims']['plan_mapped']).' / '.number_format($s['claims']['lines'])
                            .' lines; region linked: '.number_format($s['claims']['region_member'] + $s['claims']['region_family']).' lines; needing review: '
                            .array_sum($s['review']).' value(s).')->persistent()->send();
                }),
        ];
    }
}
