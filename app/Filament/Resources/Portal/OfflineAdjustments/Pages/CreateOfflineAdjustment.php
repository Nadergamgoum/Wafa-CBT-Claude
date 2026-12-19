<?php

namespace App\Filament\Resources\Portal\OfflineAdjustments\Pages;

use App\Filament\Resources\Portal\OfflineAdjustments\OfflineAdjustmentResource;
use App\Models\Portal\AuditLog;
use App\Models\Portal\Period;
use App\Portal\Offline\OfflineAdjustments;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use RuntimeException;

class CreateOfflineAdjustment extends CreateRecord
{
    protected static string $resource = OfflineAdjustmentResource::class;

    protected static ?string $title = 'New offline adjustment';

    protected function afterFill(): void
    {
        $q = request()->query();
        $prefill = array_filter([
            'period_id' => isset($q['policy']) ? (int) $q['policy'] : null,
            'months' => isset($q['months']) ? array_values(array_filter(array_map('intval', (is_array($q['months']) ? $q['months'] : explode(',', (string) $q['months']))))) : null,
        ]);
        if ($prefill) {
            // Set only the prefilled keys: re-filling the whole form would shift the timezone-converted date pickers again.
            foreach ($prefill as $key => $value) {
                $this->data[$key] = $value;
            }
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $policy = Period::query()->findOrFail($data['period_id']);
        $data['months'] = array_values(array_unique(array_map('intval', (array) $data['months'])));
        sort($data['months']);
        $data['criteria'] = array_filter((array) ($data['criteria'] ?? []), fn ($v) => $v !== null && $v !== [] && $v !== '');
        $data['strategy'] = isset($data['strategy']) && array_key_exists($data['strategy'], OfflineAdjustments::strategies()) ? $data['strategy'] : null;

        return $data + ['client_id' => $policy->client_id, 'status' => 'draft', 'created_by' => auth()->id()];
    }

    protected function afterCreate(): void
    {
        AuditLog::record('offline.created', $this->record->client_id, ['adjustment' => $this->record->id, 'method' => $this->record->method]);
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
