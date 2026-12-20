<?php

namespace App\Filament\Resources\Portal\Periods\Pages;

use App\Filament\Resources\Portal\ImportBatches\ImportBatchResource;
use App\Filament\Resources\Portal\OfflineAdjustments\OfflineAdjustmentResource;
use App\Filament\Resources\Portal\Periods\PeriodResource;
use App\Models\Portal\AdminExport;
use App\Models\Portal\AuditLog;
use App\Models\Portal\ImportBatch;
use App\Portal\AdjustedWorkbook;
use App\Portal\ExceptionPool;
use App\Portal\Import\Importer;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use RuntimeException;

/**
 * Operational hub of one insurance policy: its insurance months with their published state (actual + offline estimates,
 * source imports), quick links to add / replace a month or draft an offline adjustment, and the ADMIN-ONLY adjusted
 * consumption workbook (prepare → reconciliation preview → download).
 */
class PolicyMonths extends Page
{
    use InteractsWithRecord;

    protected static string $resource = PeriodResource::class;

    protected string $view = 'filament.portal.policy-months';

    public ?int $preparedId = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return $this->record->client?->name.' — '.$this->record->name.' · insurance months';
    }

    protected function getViewData(): array
    {
        $p = $this->record;
        $pool = ExceptionPool::report($p);
        $state = Importer::publishedMonths($p->client_id, $p->id);
        $today = now(config('portal.timezone'))->toDateString();
        $staged = ImportBatch::query()->where('period_id', $p->id)->where('type', 'consumption')->where('status', 'staged')->get();
        $months = collect($p->months())->map(function ($m) use ($state, $today, $p, $staged) {
            $s = $state[$m['index']] ?? null;
            $published = $s && $s['actual_lines'] > 0;

            return $m + [
                'state' => $s, 'published' => $published, 'started' => $m['start'] <= $today, 'complete' => $m['end'] < $today,
                'staged' => $staged->filter(fn ($b) => in_array($m['index'], $b->monthList(), true))->pluck('id')->all(),
                'add_url' => ImportBatchResource::getUrl('create').'?'.http_build_query(['client' => $p->client_id, 'policy' => $p->id, 'mode' => 'incremental', 'months' => $m['index']]),
                'replace_url' => ImportBatchResource::getUrl('create').'?'.http_build_query(['client' => $p->client_id, 'policy' => $p->id, 'mode' => 'replace', 'months' => $m['index']]),
                'offline_url' => OfflineAdjustmentResource::getUrl('create').'?'.http_build_query(['policy' => $p->id, 'months' => $m['index']]),
            ];
        });

        return [
            'policy' => $p,
            'months' => $months, 'pool' => $pool,
            'exports' => AdminExport::query()->forClient($p->client_id)->where('period_id', $p->id)->latest('id')->limit(10)->get(),
            'prepared' => $this->preparedId ? AdminExport::query()->find($this->preparedId) : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        $p = fn () => $this->record;

        return [
            Action::make('addMonths')->label('Add month(s)')->icon('heroicon-o-plus')
                ->url(fn () => ImportBatchResource::getUrl('create').'?'.http_build_query(['client' => $p()->client_id, 'policy' => $p()->id, 'mode' => 'incremental'])),
            Action::make('offline')->label('Configure offline')->icon('heroicon-o-adjustments-vertical')->color('gray')
                ->url(fn () => OfflineAdjustmentResource::getUrl('create').'?'.http_build_query(['policy' => $p()->id])),
            Action::make('prepareWorkbook')->label('Prepare adjusted workbook')->icon('heroicon-o-table-cells')->color('gray')
                ->modalHeading('Prepare the admin-only adjusted consumption workbook')
                ->modalDescription('Built from the original insurer files (same columns, column order and row order) for the selected months, with approved published offline estimates added. You will see the reconciliation before downloading. Never available to client users.')
                ->schema([CheckboxList::make('months')->label('Insurance month(s)')->required()->columns(2)->bulkToggleable()
                    ->options(fn () => collect(Importer::publishedMonths($p()->client_id, $p()->id))->filter(fn ($s) => $s['actual_lines'] || $s['estimate_lines'])
                        ->mapWithKeys(fn ($s, $i) => [$i => 'Month '.$i.' · '.number_format($s['actual_lines']).' lines'.($s['estimate_lines'] ? ' + estimates' : '')])->all())])
                ->action(function (array $data) use ($p) {
                    try {
                        $e = AdjustedWorkbook::prepare($p()->client_id, $p()->id, $data['months'] ?? [], auth()->id());
                        $this->preparedId = $e->id;
                        Notification::make()->{$e->reconciles ? 'success' : 'warning'}()
                            ->title('Workbook v'.$e->version.' prepared — '.($e->reconciles ? 'reconciles' : 'DOES NOT reconcile'))
                            ->body('Review the reconciliation below, then download.')->send();
                    } catch (RuntimeException $ex) {
                        Notification::make()->danger()->title($ex->getMessage())->persistent()->send();
                    }
                }),
        ];
    }

    /** Admin-only download of a prepared workbook (checksum-verified, counted and audited). */
    public function download(int $id)
    {
        $e = AdminExport::query()->forClient($this->record->client_id)->where('period_id', $this->record->id)->findOrFail($id);
        try {
            $path = AdjustedWorkbook::path($e);
        } catch (RuntimeException $ex) {
            Notification::make()->danger()->title($ex->getMessage())->send();

            return null;
        }
        $e->increment('downloads');
        AuditLog::record('admin_export.downloaded', $e->client_id, ['export' => $e->id, 'version' => $e->version]);

        return response()->download($path, 'adjusted-consumption-'.str($this->record->client?->slug)->slug().'-'.$this->record->id.'-M'.implode('-', $e->months).'-v'.$e->version.'.xlsx');
    }
}
