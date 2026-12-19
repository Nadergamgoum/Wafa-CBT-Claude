<?php

namespace App\Filament\Resources\Portal\ImportBatches\Pages;

use App\Filament\Resources\Portal\ImportBatches\ImportBatchResource;
use App\Portal\Import\Fields;
use App\Portal\Import\Importer;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use RuntimeException;

class ViewImportBatch extends ViewRecord
{
    protected static string $resource = ImportBatchResource::class;

    public function getTitle(): string
    {
        return "Data import #{$this->record->id}";
    }

    protected function getHeaderActions(): array
    {
        $b = fn () => $this->record;

        return [
            Action::make('remap')->label('Adjust column mapping')->icon('heroicon-o-adjustments-horizontal')->color('gray')
                ->visible(fn () => $b()->status === 'staged' && $b()->headers)
                ->fillForm(fn () => array_map('strval', $b()->column_map ?? []))
                ->schema(fn () => collect(Fields::for($b()->type))->map(fn ($f, $key) => Select::make($key)->label($f[0].($f[2] ? ' *' : ''))
                    ->options(collect($b()->headers)->mapWithKeys(fn ($h, $i) => [(string) $i => $h !== '' ? $h : 'Column '.($i + 1)])->all())
                    ->placeholder('— not in this file —')->native(false))->values()->all())
                ->modalWidth('3xl')
                ->action(function (array $data) use ($b) {
                    Importer::stage($b(), $data);
                    Notification::make()->success()->title('Mapping applied and data re-validated')->send();
                    $this->refreshFormData([]);
                }),
            Action::make('publish')->label('Approve & publish')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn () => $b()->status === 'staged' && ($b()->stats['rows_valid'] ?? 0) > 0)
                ->requiresConfirmation()
                ->modalDescription(fn () => $b()->type === 'members'
                    ? 'This replaces the client\'s current active-members list. The previous list is kept in history.'
                    : 'Valid rows become visible on the client dashboard. Rows already published by another import are skipped, so nothing is counted twice.')
                ->action(fn () => $this->run(fn () => Importer::publish($b(), auth()->id()), 'Published to the client portal')),
            Action::make('rollback')->label('Roll back')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                ->visible(fn () => $b()->status === 'published')->requiresConfirmation()
                ->modalDescription('Removes this import\'s rows from the client portal. The uploaded file and the history entry are kept.')
                ->action(fn () => $this->run(fn () => Importer::rollback($b()), 'Import rolled back')),
            Action::make('discard')->label('Discard')->icon('heroicon-o-trash')->color('gray')
                ->visible(fn () => in_array($b()->status, ['staged', 'failed'], true))->requiresConfirmation()
                ->action(fn () => $this->run(fn () => Importer::discard($b()), 'Import discarded')),
        ];
    }

    protected function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->success()->title($ok)->send();
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
        $this->record->refresh();
    }
}
