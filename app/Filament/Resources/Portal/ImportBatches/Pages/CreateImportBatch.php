<?php

namespace App\Filament\Resources\Portal\ImportBatches\Pages;

use App\Filament\Resources\Portal\ImportBatches\ImportBatchResource;
use App\Models\Portal\ImportBatch;
use App\Portal\Import\Importer;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Storage;

class CreateImportBatch extends CreateRecord
{
    protected static string $resource = ImportBatchResource::class;

    protected static ?string $title = 'Upload client data';

    /** Prefill from the policy months page ("Add month" / "Replace month" links). */
    protected function afterFill(): void
    {
        $q = request()->query();
        $prefill = array_filter([
            'client_id' => isset($q['client']) ? (int) $q['client'] : null,
            'type' => isset($q['client']) ? 'consumption' : null,
            'period_id' => isset($q['policy']) ? (int) $q['policy'] : null,
            'import_mode' => in_array($q['mode'] ?? null, ['incremental', 'replace'], true) ? $q['mode'] : null,
            'months' => isset($q['months']) ? array_values(array_filter(array_map('intval', (is_array($q['months']) ? $q['months'] : explode(',', (string) $q['months']))))) : null,
        ]);
        if ($prefill) {
            if (! empty($prefill['months']) && ! empty($prefill['period_id']) && ($p = \App\Models\Portal\Period::query()->find($prefill['period_id']))) {
                $span = \App\Portal\InsuranceMonths::span($p->months(), $prefill['months']);
                $today = now(config('portal.timezone'))->toDateString();
                if ($span['end'] && min($span['end'], $today) >= $span['start']) {
                    $prefill['data_through'] = min($span['end'], $today);
                }
            }
            // Set only the prefilled keys: re-filling the whole form would shift the timezone-converted date pickers again.
            foreach ($prefill as $key => $value) {
                $this->data[$key] = $value;
            }
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Timezone-converted pickers cannot carry a reliable max attribute, so the check lives here (UTC values).
        if (! empty($data['source_uploaded_at']) && \Illuminate\Support\Carbon::parse($data['source_uploaded_at'])->gt(now()->addMinutes(5))) {
            Notification::make()->danger()->title('"File received" cannot be in the future')->persistent()->send();
            $this->halt();
        }
        $disk = Storage::disk(Importer::DISK);
        $hash = hash_file('sha256', $disk->path($data['stored_path']));
        $dupe = ImportBatch::query()->where('client_id', $data['client_id'])->where('type', $data['type'])
            ->where('file_sha256', $hash)->whereIn('status', ['staged', 'published'])->first();
        if ($dupe) {
            $disk->delete($data['stored_path']);
            Notification::make()->danger()->title('This exact file was already uploaded')
                ->body("It is import #{$dupe->id} ({$dupe->status}). Roll back or discard that import first if you need to load it again.")->persistent()->send();
            $this->halt();
        }

        if ($data['type'] === 'members') {
            $data = array_merge($data, ['months' => null, 'period_id' => null, 'reporting_start' => null, 'reporting_end' => null, 'data_through' => null, 'import_mode' => 'incremental']);
        } else {
            $data['as_of'] = null;
            $data['import_mode'] = ($data['import_mode'] ?? '') === 'replace' ? 'replace' : 'incremental';
            $months = array_values(array_unique(array_map('intval', (array) ($data['months'] ?? []))));
            sort($months);
            $data['months'] = $months ?: null;
            if ($months) {
                $span = \App\Portal\InsuranceMonths::span(\App\Models\Portal\Period::query()->find($data['period_id'])?->months() ?? [], $months);
                $data['reporting_start'] = $span['start'];
                $data['reporting_end'] = $span['end'];
            }
        }

        return $data + ['file_sha256' => $hash, 'status' => 'staged', 'created_by' => auth()->id()];
    }

    protected function afterCreate(): void
    {
        Importer::stage($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
