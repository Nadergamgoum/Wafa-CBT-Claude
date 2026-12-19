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
            $data = array_merge($data, ['period_id' => null, 'reporting_start' => null, 'reporting_end' => null, 'data_through' => null, 'import_mode' => 'incremental']);
        } else {
            $data['as_of'] = null;
            $data['import_mode'] = ($data['import_mode'] ?? '') === 'replace' ? 'replace' : 'incremental';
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
