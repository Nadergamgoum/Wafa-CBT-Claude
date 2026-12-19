<?php

namespace App\Portal;

use App\Models\Portal\Claim;
use App\Models\Portal\Client;

/**
 * Client-facing description of what the published consumption data covers. Dates come only from the
 * approved import batches (entered and audited by WAFA admins), never from today's date.
 */
class Coverage
{
    public static function forClient(Client $client, ?int $periodId = null): array
    {
        $c = $client->consumptionCoverage($periodId);
        $tz = config('portal.timezone');
        $hasData = Claim::query()->forClient($client->id)->published()->when($periodId, fn ($q) => $q->where('period_id', $periodId))->exists();

        return [
            'has_data' => $hasData,
            'data_through' => $c['data_through']?->toDateString(),
            'data_through_label' => $c['data_through']?->translatedFormat('j F Y'),
            'period_label' => $c['reporting_start'] && $c['reporting_end']
                ? $c['reporting_start']->translatedFormat('j M Y').' – '.$c['reporting_end']->translatedFormat('j M Y') : null,
            'updated_label' => $c['updated_at']?->copy()->timezone($tz)->translatedFormat('j M Y, H:i'),
        ];
    }

    public static function members(Client $client): array
    {
        $m = $client->membersInfo();

        return [
            'as_of_label' => $m['as_of']?->translatedFormat('j F Y'),
            'updated_label' => $m['updated_at']?->copy()->timezone(config('portal.timezone'))->translatedFormat('j M Y, H:i'),
        ];
    }
}
