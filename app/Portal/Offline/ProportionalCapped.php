<?php

namespace App\Portal\Offline;

use App\Models\Portal\Claim;
use App\Models\Portal\OfflineAdjustment;
use App\Models\Portal\Period;
use App\Portal\Catalog;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/**
 * V4 Offline allocation rule (approved business rule, "WAFA V4 proportional, capped"):
 *
 * 1. ELIGIBLE lines: actual published lines of the selected insurance months, within the adjustment's extra filters,
 *    whose medical service (sub-category) is mapped — by an approved mapping — to one of the selected service groups,
 *    of people OUT OF SERVICE by a verified Deletion Date: exactly one deletion date across the person's published
 *    lines of the policy, on or before the end of the last selected month. Inconsistent dates are excluded and reported.
 * 2. MONTHLY split: month amount = total × (actual consumption of the month ÷ actual consumption of all selected months),
 *    all actual published consumption of the policy counted, in integer cents with largest-remainder rounding.
 * 3. Within each month the amount is spread proportionally to the eligible lines' actual amounts, person by person,
 *    under each person's ANNUAL INDIVIDUAL HEADROOM: plan limit − (all actual consumption of the policy year + other
 *    published estimates). People at or over their limit get nothing; existing over-limit consumption is untouched. A
 *    capped share is redistributed only to people with capacity (water-filling). Unknown or ambiguous plans get nothing.
 * 4. Cents are assigned deterministically and never push anyone over the limit. What cannot be placed is reported as
 *    UNALLOCATED and blocks approval.
 *
 * Every estimate row is linked to its source actual line (estimate_of_claim_id), member, service and month. Actual
 * lines are never modified; estimates are never presented as insurer-confirmed claims.
 */
class ProportionalCapped implements Strategy
{
    public const KEY = 'proportional_capped';

    protected array $report = [];

    public function label(): string
    {
        return 'WAFA V4 — monthly proportional, service groups, out-of-service members, annual individual limits (v1)';
    }

    public function report(): array
    {
        return $this->report;
    }

    public static function personKey(?string $memberNo, ?string $staffNo): ?string
    {
        if ($memberNo !== null && $memberNo !== '') {
            return 'M:'.$memberNo;
        }

        return $staffNo !== null && $staffNo !== '' ? 'S:'.$staffNo : null;
    }

    /** All actual published lines of the selected months (the monthly-split basis), per month. */
    public static function monthTotals(OfflineAdjustment $adj): array
    {
        return Claim::query()->forClient($adj->client_id)->published()->actual()->where('period_id', $adj->period_id)
            ->whereIn('month_index', $adj->monthList() ?: [0])->toBase()->selectRaw('month_index as m, SUM(amount) as s')
            ->groupBy('month_index')->orderBy('month_index')->pluck('s', 'm')->map(fn ($v) => (float) $v)->all();
    }

    /** Base of a percentage: all actual consumption of the selected months. */
    public function percentageBase(OfflineAdjustment $adj): float
    {
        return round(array_sum(self::monthTotals($adj)), 2);
    }

    /** Refuses months that already include an Offline addition (prepared workbook) or another published adjustment. */
    public static function guard(OfflineAdjustment $adj): void
    {
        $months = $adj->monthList() ?: [0];
        $published = fn () => Claim::query()->forClient($adj->client_id)->published()->where('period_id', $adj->period_id)->whereIn('month_index', $months);
        if ($published()->actual()->whereNotNull('amount_original')->exists()) {
            throw new RuntimeException('These months were published from a prepared workbook that already includes an Offline addition. They cannot be adjusted again.');
        }
        $replaces = (int) ($adj->criteria['replaces'] ?? 0);
        if ($published()->where('is_estimate', true)->whereNotNull('offline_adjustment_id')->where('offline_adjustment_id', '!=', $adj->id)
            ->when($replaces, fn ($q) => $q->where('offline_adjustment_id', '!=', $replaces))->exists()) {
            throw new RuntimeException('Another published Offline adjustment covers these months. Select it under "Replaces" (or withdraw it) first, so nothing is added twice.');
        }
    }

    /**
     * Eligibility of the people in the base selection (admin preview): who qualifies, who is excluded and why,
     * their plan, limit, policy-wide consumption and headroom.
     */
    public function eligibility(OfflineAdjustment $adj, Builder $base): array
    {
        $catalog = Catalog::for($adj->client_id);
        $policy = Period::query()->findOrFail($adj->period_id);
        $months = collect($policy->months())->keyBy('index');
        $last = $months[max($adj->monthList())]['end'] ?? $policy->ends_on->format('Y-m-d');
        $groups = array_values(array_filter((array) ($adj->criteria['service_groups'] ?? [])));
        if (! $groups) {
            throw new RuntimeException('Select at least one target service group.');
        }
        $serviceMap = $catalog->serviceMap();
        $subs = array_keys(array_filter($serviceMap, fn ($g) => in_array($g, $groups, true)));
        $replaces = (int) ($adj->criteria['replaces'] ?? 0);

        // Policy-wide figures per person (all months, all actual lines; other published estimates).
        $people = [];
        $all = Claim::query()->forClient($adj->client_id)->published()->where('period_id', $adj->period_id)->toBase()
            ->selectRaw('member_no, staff_no, is_estimate, offline_adjustment_id, SUM(amount) as s, MIN(deletion_date) as d1, MAX(deletion_date) as d2,
                MIN(plan_code) as p1, MAX(plan_code) as p2, SUM(CASE WHEN plan_code IS NULL THEN 1 ELSE 0 END) as unmapped, MAX(member_name) as name')
            ->groupBy('member_no', 'staff_no', 'is_estimate', 'offline_adjustment_id')->get();
        foreach ($all as $r) {
            $k = self::personKey($r->member_no, $r->staff_no);
            if ($k === null) {
                continue;
            }
            $p = &$people[$k];
            $p ??= ['actual' => 0.0, 'estimates' => 0.0, 'dates' => [], 'plans' => [], 'unmapped' => 0, 'name' => null];
            if ($r->is_estimate) {
                if ((int) $r->offline_adjustment_id !== $adj->id && (int) $r->offline_adjustment_id !== $replaces) {
                    $p['estimates'] += (float) $r->s;
                }
                unset($p);

                continue;
            }
            $p['actual'] += (float) $r->s;
            foreach ([$r->d1, $r->d2] as $d) {
                if ($d !== null) {
                    $p['dates'][substr((string) $d, 0, 10)] = true;
                }
            }
            foreach ([$r->p1, $r->p2] as $c) {
                if ($c !== null) {
                    $p['plans'][$c] = true;
                }
            }
            $p['unmapped'] += (int) $r->unmapped;
            $p['name'] ??= $r->name;
            unset($p);
        }

        $inBase = (clone $base)->toBase()->selectRaw('member_no, staff_no, SUM(amount) as s')->groupBy('member_no', 'staff_no')->get();
        $out = ['rule' => 'Out of service by a verified Deletion Date on or before '.$last.'; services: '.implode(', ', $groups),
            'last_month_end' => $last, 'service_groups' => $groups, 'sub_categories' => $subs,
            'counts' => ['people' => 0, 'eligible' => 0, 'no_deletion_date' => 0, 'deleted_later' => 0, 'inconsistent_dates' => 0,
                'unknown_plan' => 0, 'at_limit' => 0, 'no_service' => 0], 'people' => []];
        $serviceAmounts = $subs ? (clone $base)->whereIn('sub_category', $subs)->toBase()->selectRaw('member_no, staff_no, SUM(amount) as s')
            ->groupBy('member_no', 'staff_no')->get()->mapWithKeys(fn ($r) => [self::personKey($r->member_no, $r->staff_no) => (float) $r->s])->all() : [];
        foreach ($inBase as $r) {
            $k = self::personKey($r->member_no, $r->staff_no);
            if ($k === null || ! isset($people[$k])) {
                continue;
            }
            $p = $people[$k];
            $out['counts']['people']++;
            $dates = array_keys($p['dates']);
            $plans = array_keys($p['plans']);
            $plan = count($plans) === 1 && $p['unmapped'] === 0 ? $plans[0] : null;
            $limit = $plan ? $catalog->plan($plan)['limit'] ?? null : null;
            $headroom = $limit !== null ? max(0.0, $limit - $p['actual'] - $p['estimates']) : 0.0;
            $reason = match (true) {
                ! $dates => 'no_deletion_date',
                count($dates) > 1 => 'inconsistent_dates',
                $dates[0] > $last => 'deleted_later',
                $limit === null => 'unknown_plan',
                ($serviceAmounts[$k] ?? 0) <= 0 => 'no_service',
                $headroom <= 0.004 => 'at_limit',
                default => null,
            };
            $reason ? $out['counts'][$reason]++ : $out['counts']['eligible']++;
            if ($reason !== 'no_deletion_date' && $reason !== 'deleted_later') {
                $out['people'][$k] = ['key' => $k, 'name' => $p['name'], 'deletion_date' => $dates[0] ?? null, 'plan' => $plan, 'limit' => $limit,
                    'actual_policy' => round($p['actual'], 2), 'estimates_policy' => round($p['estimates'], 2), 'headroom' => round($headroom, 2),
                    'service_amount' => round($serviceAmounts[$k] ?? 0, 2), 'eligible' => $reason === null, 'reason' => $reason];
            }
        }
        ksort($out['people']);

        return $out;
    }

    public function allocate(OfflineAdjustment $adj, Builder $base, float $impact): iterable
    {
        self::guard($adj);
        $elig = $this->eligibility($adj, $base);
        $eligible = array_filter($elig['people'], fn ($p) => $p['eligible']);
        $totalCents = (int) round($impact * 100);

        // 1. Monthly targets (cents), largest remainder, ties by month order.
        $mt = self::monthTotals($adj);
        $sum = array_sum($mt);
        if ($sum <= 0) {
            throw new RuntimeException('There is no actual consumption in the selected months.');
        }
        $targets = self::apportion($totalCents, array_map(fn ($v) => max(0.0, $v), $mt));

        // Remaining annual headroom per person, in cents (floored: rounding never exceeds a limit).
        $cap = [];
        foreach ($eligible as $k => $p) {
            $cap[$k] = (int) floor($p['headroom'] * 100 + 1e-6);
        }

        // Eligible lines per month and person.
        $lines = $elig['sub_categories'] && $eligible
            ? (clone $base)->whereIn('sub_category', $elig['sub_categories'])->where('amount', '>', 0)->orderBy('month_index')->orderBy('id')
                ->get(['id', 'member_no', 'staff_no', 'member_name', 'relation', 'gender', 'plan', 'class', 'coverage_code', 'sub_category',
                    'medical_category', 'member_status', 'claim_date', 'month_index', 'amount'])
            : collect();
        $byMonth = [];
        foreach ($lines as $l) {
            $k = self::personKey($l->member_no, $l->staff_no);
            if (isset($cap[$k])) {
                $byMonth[(int) $l->month_index][$k][] = $l;
            }
        }

        $rows = [];
        $months = [];
        $capped = [];
        foreach ($targets as $m => $target) {
            $persons = $byMonth[$m] ?? [];
            ksort($persons);
            $weights = array_map(fn ($ls) => array_sum(array_map(fn ($l) => (float) $l->amount, $ls)), $persons);
            $alloc = self::waterFill($target, $weights, array_intersect_key($cap, $persons));
            $placed = array_sum($alloc);
            foreach ($alloc as $k => $cents) {
                if ($cents <= 0) {
                    continue;
                }
                $cap[$k] -= $cents;
                if ($cap[$k] <= 0) {
                    $capped[$k] = true;
                }
                $ls = $persons[$k];
                $parts = self::apportion($cents, array_map(fn ($l) => (float) $l->amount, $ls));
                foreach ($ls as $i => $l) {
                    if (($parts[$i] ?? 0) <= 0) {
                        continue;
                    }
                    $rows[] = ['member_no' => $l->member_no, 'staff_no' => $l->staff_no, 'member_name' => $l->member_name, 'relation' => $l->relation,
                        'gender' => $l->gender, 'plan' => $l->plan, 'class' => $l->class, 'coverage_code' => $l->coverage_code, 'sub_category' => $l->sub_category,
                        'medical_category' => $l->medical_category, 'member_status' => $l->member_status, 'estimate_of_claim_id' => $l->id,
                        'claim_date' => $l->claim_date->format('Y-m-d'), 'month_index' => $m, 'amount' => $parts[$i] / 100];
                }
            }
            $months[$m] = ['month' => $m, 'actual' => round($mt[$m], 2), 'target' => $target / 100, 'allocated' => $placed / 100,
                'unallocated' => ($target - $placed) / 100, 'people' => count(array_filter($alloc)), 'eligible_lines' => array_sum(array_map('count', $persons))];
        }
        $placedTotal = array_sum(array_map(fn ($m) => (int) round($m['allocated'] * 100), $months));
        $this->report = [
            'rule' => $elig['rule'], 'eligibility' => $elig['counts'], 'service_groups' => $elig['service_groups'], 'sub_categories' => $elig['sub_categories'],
            'months' => array_values($months), 'requested' => $totalCents / 100, 'allocated' => $placedTotal / 100,
            'unallocated' => ($totalCents - $placedTotal) / 100, 'capped_people' => count($capped),
            'blocked' => $totalCents !== $placedTotal,
            'people' => array_values(array_map(fn ($p) => $p + ['allocated' => 0.0], $elig['people'])),
        ];
        // Per-person allocated totals for the admin preview.
        $per = [];
        foreach ($rows as $r) {
            $k = self::personKey($r['member_no'], $r['staff_no']);
            $per[$k] = ($per[$k] ?? 0) + (int) round($r['amount'] * 100);
        }
        foreach ($this->report['people'] as &$p) {
            $p['allocated'] = ($per[$p['key']] ?? 0) / 100;
            $p['after_policy'] = round($p['actual_policy'] + $p['estimates_policy'] + $p['allocated'], 2);
        }
        unset($p);

        return $rows;
    }

    /**
     * Splits $cents over $weights (largest remainder; ties broken by key order). Zero weights get nothing.
     *
     * @param  array<array-key, float>  $weights
     * @return array<array-key, int>
     */
    public static function apportion(int $cents, array $weights): array
    {
        $w = array_sum($weights);
        $out = array_map(fn () => 0, $weights);
        if ($cents <= 0 || $w <= 0) {
            return $out;
        }
        $rem = [];
        foreach ($weights as $k => $x) {
            $exact = $cents * $x / $w;
            $out[$k] = (int) floor($exact + 1e-9);
            $rem[$k] = $exact - $out[$k];
        }
        $left = $cents - array_sum($out);
        $order = array_flip(array_keys($weights));
        $keys = array_keys($rem);
        usort($keys, fn ($a, $b) => [$rem[$b], $order[$a]] <=> [$rem[$a], $order[$b]]);
        foreach ($keys as $k) {
            if ($left <= 0) {
                break;
            }
            if ($weights[$k] > 0) {
                $out[$k]++;
                $left--;
            }
        }

        return $out;
    }

    /**
     * Proportional allocation of $cents over $weights with per-key caps (cents). Capped shares are redistributed to
     * keys with capacity until everything is placed or nobody has capacity left. Integer cents; never exceeds a cap.
     *
     * @param  array<string, float>  $weights
     * @param  array<string, int>  $caps
     * @return array<string, int>
     */
    public static function waterFill(int $cents, array $weights, array $caps): array
    {
        $alloc = array_map(fn () => 0, $weights);
        $open = array_filter($weights, fn ($w, $k) => $w > 0 && ($caps[$k] ?? 0) > 0, ARRAY_FILTER_USE_BOTH);
        $left = $cents;
        while ($left > 0 && $open) {
            $share = self::apportion($left, $open);
            $placed = 0;
            $full = [];
            foreach ($share as $k => $c) {
                $room = $caps[$k] - $alloc[$k];
                $give = min($c, $room);
                $alloc[$k] += $give;
                $placed += $give;
                if ($alloc[$k] >= $caps[$k]) {
                    $full[] = $k;
                }
            }
            $left -= $placed;
            foreach ($full as $k) {
                unset($open[$k]);
            }
            if ($placed === 0) {
                break;
            }
        }

        return $alloc;
    }
}
