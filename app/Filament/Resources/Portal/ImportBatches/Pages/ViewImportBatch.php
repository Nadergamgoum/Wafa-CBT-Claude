<?php

namespace App\Filament\Resources\Portal\ImportBatches\Pages;

use App\Filament\Resources\Portal\ImportBatches\ImportBatchResource;
use App\Portal\Import\Fields;
use App\Portal\Import\Importer;
use Filament\Actions\Action;
use App\Models\Portal\AuditLog;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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
        $tz = config('portal.timezone');
        $consumption = fn () => $b()->type === 'consumption';
        $blocking = fn () => Importer::dateChecks($b())['blocking'];
        $internal = fn () => $b()->type === 'offline';
        $dupes = fn () => (int) ($b()->stats['ambiguous_duplicates']['groups'] ?? 0);

        return [
            Action::make('original')->label('Download original file')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => ! $internal() && $b()->stored_path && \Illuminate\Support\Facades\Storage::disk(Importer::DISK)->exists($b()->stored_path))
                ->action(function () use ($b) {
                    AuditLog::record('import.original_downloaded', $b()->client_id, ['batch' => $b()->id]);

                    return \Illuminate\Support\Facades\Storage::disk(Importer::DISK)->download($b()->stored_path, $b()->original_name ?: 'import-'.$b()->id.'.xlsx');
                }),
            Action::make('remap')->label('Adjust column mapping')->icon('heroicon-o-adjustments-horizontal')->color('gray')
                ->visible(fn () => ! $internal() && $b()->status === 'staged' && $b()->headers)
                ->fillForm(fn () => array_map('strval', $b()->column_map ?? []))
                ->schema(fn () => collect(Fields::for($b()->type))->map(fn ($f, $key) => Select::make($key)->label($f[0].($f[2] ? ' *' : ''))
                    ->options(collect($b()->headers)->mapWithKeys(fn ($h, $i) => [(string) $i => $h !== '' ? $h : 'Column '.($i + 1)])->all())
                    ->placeholder('— not in this file —')->native(false))->values()->all())
                ->modalWidth('3xl')
                ->action(function (array $data) use ($b) {
                    Importer::stage($b(), $data);
                    Notification::make()->success()->title('Mapping applied and data re-validated')->send();
                    $this->record->refresh();
                }),
            Action::make('dates')->label(fn () => 'Edit reporting dates')->icon('heroicon-o-calendar-days')->color('gray')
                ->visible(fn () => ! $internal() && in_array($b()->status, ['staged', 'published'], true))
                ->modalDescription('Every change is recorded in the audit log with its reason. A published batch cannot be given inconsistent dates.')
                ->fillForm(fn () => [
                    'reporting_start' => $b()->reporting_start?->toDateString(), 'reporting_end' => $b()->reporting_end?->toDateString(),
                    'data_through' => $b()->data_through?->toDateString(), 'as_of' => $b()->as_of?->toDateString(),
                    'source_uploaded_at' => $b()->source_uploaded_at, 'published_at' => $b()->published_at, 'notes' => $b()->notes,
                ])
                ->schema(fn () => array_values(array_filter([
                    $consumption() ? DatePicker::make('reporting_start')->label('Reporting period start')->required()->native(false)->displayFormat('d M Y') : null,
                    $consumption() ? DatePicker::make('reporting_end')->label('Reporting period end')->required()->native(false)->displayFormat('d M Y')->afterOrEqual('reporting_start') : null,
                    $consumption() ? DatePicker::make('data_through')->label('Consumption data through')->required()->native(false)->displayFormat('d M Y')->maxDate(now($tz)->toDateString()) : null,
                    ! $consumption() ? DatePicker::make('as_of')->label('Members list as of')->required()->native(false)->displayFormat('d M Y')->maxDate(now($tz)->toDateString()) : null,
                    DateTimePicker::make('source_uploaded_at')->label('File received / uploaded at')->timezone($tz)->seconds(false)->required(),
                    $b()->status === 'published' ? DateTimePicker::make('published_at')->label('Published at')->timezone($tz)->seconds(false)->required() : null,
                    Textarea::make('notes')->label('Internal notes')->rows(2)->maxLength(2000),
                    Textarea::make('reason')->label('Reason for the change')->required()->rows(2)->maxLength(500),
                ])))
                ->action(function (array $data) use ($b) {
                    $reason = $data['reason'] ?? '';
                    unset($data['reason']);
                    $this->run(fn () => Importer::updateDates($b(), $data, $reason, auth()->id()), 'Dates updated (audited)');
                }),
            Action::make('publish')->label('Approve & publish')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn () => $b()->status === 'staged' && ($b()->stats['rows_valid'] ?? 0) > 0)
                ->disabled(fn () => (bool) $blocking())
                ->tooltip(fn () => $blocking() ? 'Blocked: '.implode(' ', $blocking()) : null)
                ->modalHeading('Approve and publish to the client portal?')
                ->modalDescription(fn () => ($b()->type === 'members'
                    ? 'This replaces the client\'s current active-members list. The previous list is kept and is restored if you roll this one back.'
                    : ($b()->isMonthBased()
                        ? ($b()->import_mode === 'replace'
                            ? 'REPLACE Month '.implode(', ', $b()->monthList()).': everything currently published for these months (actual and offline estimates) is superseded by this file in one atomic step. Other months are not touched. Reversible by rolling back.'
                            : 'ADD Month '.implode(', ', $b()->monthList()).': the valid lines of these months become visible to the client. Other published months are not touched.')
                    : ($b()->import_mode === 'replace'
                        ? 'REPLACEMENT: published claims of this policy dated '.$b()->reporting_start?->format('d M Y').' – '.$b()->reporting_end?->format('d M Y').' are replaced by this file (reversible by rolling back).'
                        : 'Valid rows become visible on the client dashboard. Rows already published are skipped, so nothing is counted twice.')))
                    .(($w = Importer::dateChecks($b())['warnings']) ? ' Warnings: '.implode(' ', $w) : ''))
                ->schema(fn () => array_values(array_filter([
                    DateTimePicker::make('published_at')->label('Publication date and time (admin record only)')->default(fn () => now($tz))->timezone($tz)->seconds(false)->required(),
                    $b()->isMonthBased() && $dupes() ? Checkbox::make('duplicates_reviewed')->accepted()
                        ->label('I reviewed the '.$dupes().' group(s) of identical-looking lines and confirm they are kept as separate claims.') : null,
                ])))
                ->action(fn (array $data) => $this->run(fn () => Importer::publish($b(), auth()->id(), $data['published_at'] ?? null, (bool) ($data['duplicates_reviewed'] ?? false)), 'Published to the client portal')),
            Action::make('rollback')->label('Roll back')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                ->visible(fn () => ! $internal() && $b()->status === 'published')->requiresConfirmation()
                ->modalDescription(fn () => $b()->type === 'members'
                    ? 'Removes this members list from the portal and restores the previous list (if any). The file and history are kept.'
                    : 'Removes this import\'s rows from the client portal and restores any claims it had replaced. The file and history are kept.')
                ->action(fn () => $this->run(fn () => Importer::rollback($b(), auth()->id()), 'Import rolled back')),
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
            Notification::make()->danger()->title($e->getMessage())->persistent()->send();
        }
        $this->record->refresh();
    }
}
