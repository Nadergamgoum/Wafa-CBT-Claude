<?php

namespace App\Portal;

use App\Models\Portal\Claim;
use App\Models\Portal\Period;
use App\Portal\Offline\ProportionalCapped;

/**
 * Exception pool of a policy (e.g. EGP 500,000 for company-approved exceptions above the annual individual limits):
 * configuration and REPORTING only, kept separate from Offline. Nothing is attributed to it automatically: historical
 * over-limit consumption is listed as "not attributed", no Offline amount is ever deducted from it, and no remaining
 * balance is stated until verified approvals are recorded (left for the detailed accounting phase).
 */
class ExceptionPool
{
    public static function report(Period $policy): array
    {
        $catalog = Catalog::for($policy->client_id);
        $limits = array_column($catalog->plans(), 'limit', 'code');
        $people = [];
        $rows = Claim::query()->forClient($policy->client_id)->published()->where('period_id', $policy->id)->toBase()
            ->selectRaw('member_no, staff_no, MIN(plan_code) as p1, MAX(plan_code) as p2, SUM(CASE WHEN plan_code IS NULL THEN 1 ELSE 0 END) as unmapped,
                SUM(CASE WHEN is_estimate = 0 THEN amount ELSE 0 END) as actual, SUM(CASE WHEN is_estimate = 1 THEN amount ELSE 0 END) as est')
            ->groupBy('member_no', 'staff_no')->get();
        foreach ($rows as $r) {
            $k = ProportionalCapped::personKey($r->member_no, $r->staff_no);
            if ($k === null) {
                continue;
            }
            $p = $people[$k] ?? (object) ['plans' => [], 'unmapped' => 0, 'actual' => 0.0, 'est' => 0.0];
            foreach ([$r->p1, $r->p2] as $c) {
                if ($c !== null) {
                    $p->plans[$c] = true;
                }
            }
            $p->unmapped += (int) $r->unmapped;
            $p->actual += (float) $r->actual;
            $p->est += (float) $r->est;
            $people[$k] = $p;
        }
        $over = ['people' => 0, 'excess' => 0.0, 'by_plan' => []];
        $estOver = 0;
        foreach ($people as $r) {
            $code = count($r->plans) === 1 && ! $r->unmapped ? array_key_first($r->plans) : null;
            if ($code === null || ($limits[$code] ?? null) === null) {
                continue;
            }
            $r->p1 = $code;
            $limit = (float) $limits[$code];
            $actual = (float) $r->actual;
            if ($actual > $limit) {
                $over['people']++;
                $over['excess'] += $actual - $limit;
                $over['by_plan'][$r->p1] = ($over['by_plan'][$r->p1] ?? 0) + 1;
            }
            if ((float) $r->est > 0 && $actual + (float) $r->est > $limit + 0.005) {
                $estOver++; // should always be 0: estimates never push anyone over a limit
            }
        }
        ksort($over['by_plan']);

        return [
            'configured' => $policy->exception_pool !== null,
            'pool' => $policy->exception_pool !== null ? (float) $policy->exception_pool : null,
            'notes' => $policy->exception_pool_notes,
            'over_limit_people' => $over['people'],
            'over_limit_excess' => round($over['excess'], 2),
            'over_limit_by_plan' => $over['by_plan'],
            'estimates_over_limit' => $estOver,
            'attributed' => null, // no verified approvals recorded: nothing attributed, no balance stated
        ];
    }
}
