<?php

namespace App\Portal;

use Illuminate\Database\Eloquent\Builder;

/**
 * Zero-Value Transactions: actual insurer lines recorded with no paid amount. They are reviewed separately so they
 * neither inflate paid-transaction counts nor clutter paid records, and they never change a financial total. They are
 * NOT labelled "rejected": the published data carries no reliable rejection status.
 */
class ZeroValue
{
    public function __construct(protected ClaimFilters $filters) {}

    public function query(): Builder
    {
        return $this->filters->query()->where('is_estimate', false)->where('amount', 0);
    }

    public function summary(): array
    {
        $a = new ClaimAnalytics($this->filters);
        $q = $this->query();
        $row = (clone $q)->toBase()->selectRaw('COUNT(*) as n, COUNT(DISTINCT '.ClaimAnalytics::MEMBER_KEY.') as people, MIN(claim_date) as a, MAX(claim_date) as b')->first();
        $all = (int) $this->filters->query()->where('is_estimate', false)->count();
        $people = (int) $row->people;
        if (! $this->filters->user->may('member_identity') && $this->filters->hasSensitiveFilter() && $people > 0 && $people < max(1, (int) $this->filters->user->client->small_group_threshold)) {
            return ['suppressed' => true];
        }
        $fa = $this->filters->fields;
        $charts = [];
        foreach (['sub_category' => 8, 'provider' => 10, 'plan' => 6] as $col => $limit) {
            $charts[$col] = $fa->allows('consumption', $col, 'visible') ? $a->breakdown($col, $limit, false, 'zero_lines', $q) : null;
        }

        return [
            'suppressed' => false,
            'kpis' => ['zero_lines' => (int) $row->n, 'people' => $people, 'all_lines' => $all, 'share' => $all ? round((int) $row->n / $all * 100, 1) : 0,
                'first_date' => $row->a ? substr((string) $row->a, 0, 10) : null, 'last_date' => $row->b ? substr((string) $row->b, 0, 10) : null],
            'monthly' => $a->monthly($q),
            'charts' => $charts,
        ];
    }
}
