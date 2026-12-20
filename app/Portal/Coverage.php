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
        $hasData = Claim::query()->forClient($client->id)->published()->when($periodId, fn ($q) => $q->where('period_id', $periodId))->exists();

        return [
            'has_data' => $hasData,
            'data_through' => $c['data_through']?->toDateString(),
            'data_through_label' => $c['data_through']?->translatedFormat('j F Y'),
            // V3: clients see only "Consumption through <date>". The policy period, upload / publication times and
            // import history are deliberately NOT exposed (admin-only).
        ];
    }

    public static function members(Client $client): array
    {
        $m = $client->membersInfo();

        return [
            'as_of_label' => $m['as_of']?->translatedFormat('j F Y'),
        ];
    }
}
