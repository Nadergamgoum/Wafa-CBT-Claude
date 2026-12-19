<?php

namespace App\Filament\Resources\Portal\OfflineAdjustments\Pages;

use App\Filament\Resources\Portal\OfflineAdjustments\OfflineAdjustmentResource;
use App\Models\Portal\AuditLog;
use App\Models\Portal\Period;
use App\Portal\Offline\OfflineAdjustments;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use RuntimeException;

/** Editing a request always discards its calculation and approval: it must be previewed, calculated and approved again. */
class EditOfflineAdjustment extends EditRecord
{
    protected static string $resource = OfflineAdjustmentResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $policy = Period::query()->findOrFail($data['period_id']);
        $data['months'] = array_values(array_unique(array_map('intval', (array) $data['months'])));
        sort($data['months']);
        $data['criteria'] = array_filter((array) ($data['criteria'] ?? []), fn ($v) => $v !== null && $v !== [] && $v !== '');
        $data['strategy'] = isset($data['strategy']) && array_key_exists($data['strategy'], OfflineAdjustments::strategies()) ? $data['strategy'] : null;

        return $data + ['client_id' => $policy->client_id, 'status' => 'draft', 'calculation' => null, 'approved_by' => null, 'approved_at' => null];
    }

    protected function afterSave(): void
    {
        AuditLog::record('offline.edited', $this->record->client_id, ['adjustment' => $this->record->id]);
        try {
            OfflineAdjustments::preview($this->record);
        } catch (RuntimeException $e) {
            Notification::make()->danger()->title($e->getMessage())->persistent()->send();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
