<?php

namespace App\Portal;

use App\Models\Portal\Claim;
use App\Models\Portal\Period;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Client analytics computed from ONE filtered set of published consumption rows, so every KPI, chart and table on a
 * page reconciles to the same total. Amounts include published offline ESTIMATES (approved by WAFA); transaction
 * counts are actual insurer lines only. "Paid transactions" are actual lines with a non-zero amount; zero-value lines
 * are counted (never listed) and never change a total. Plans and regions are the CANONICAL values (App\Portal\Catalog);
 * the insurance class is internal. Nothing distinguishes estimates from actual lines in client output. No limits, budgets, loss ratios or enrolment figures are
 * invented, and fields hidden by the admin's visibility settings are never selected or returned. Employee status is
 * never used to include or exclude rows and is never returned.
 */
class ClaimAnalytics
{
    public const MEMBER_KEY = "COALESCE(member_no, staff_no, '')";

    /** Actual (insurer) lines only. */
    public const LINES = 'SUM(CASE WHEN is_estimate = 0 THEN 1 ELSE 0 END)';

    /** Actual lines with a paid (non-zero) amount. */
    public const PAID = 'SUM(CASE WHEN is_estimate = 0 AND amount <> 0 THEN 1 ELSE 0 END)';

    /** Actual lines with a zero amount. */
    public const ZERO = 'SUM(CASE WHEN is_estimate = 0 AND amount = 0 THEN 1 ELSE 0 END)';

    /** Distinct people with a paid (non-zero) line. */
    public const CLAIMANTS = "COUNT(DISTINCT CASE WHEN amount <> 0 THEN COALESCE(member_no, staff_no, '') END)";

    /** Chart key => consumption field governing it. */
    public const CHART_FIELDS = ['sub_category' => 'sub_category', 'plan' => 'plan', 'region' => 'region', 'provider' => 'provider',
        'diagnosis' => 'diagnosis', 'relation' => 'relation', 'medical_category' => 'medical_category'];

    /** Chart key => column (canonical plan label; canonical region). */
    public const CHART_COLUMNS = ['plan' => 'plan_label', 'region' => 'region'];

    /** Cost bands (EGP per paid transaction) for the concentration chart. */
    public const BANDS = [[0.01, 100], [100, 500], [500, 1000], [1000, 5000], [5000, 20000], [20000, null]];

    /** Lines of the selection whose final amount includes an estimated addition (prepared Offline split or estimate row). */
    public const ESTIMATED = 'SUM(CASE WHEN COALESCE(amount_offline, 0) > 0 OR is_estimate = 1 THEN 1 ELSE 0 END)';

    public function __construct(protected ClaimFilters $filters) {}

    protected function base(): Builder
    {
        return $this->filters->query();
    }

    protected function k(): int
    {
        return max(1, (int) $this->filters->user->client->small_group_threshold);
    }

    protected function identity(): bool
    {
        return $this->filters->user->may('member_identity');
    }

    protected function visible(string $field): bool
    {
        return $this->filters->fields->allows('consumption', $field, 'visible');
    }

    /** Totals for the current selection (paid transactions, zero-value lines, claimants, averages). */
    public function totals(?Builder $q = null): array
    {
        $row = ($q ?? $this->base())->toBase()->selectRaw('COALESCE(SUM(amount),0) as total, '.self::LINES.' as line_count, '.self::PAID.' as paid, '.self::ZERO.' as zero, '
            .self::CLAIMANTS.' as claimants, COUNT(DISTINCT staff_no) as employees, MIN(claim_date) as first_date, MAX(claim_date) as last_date, '.self::ESTIMATED.' as est')->first();
        $total = (float) $row->total;
        $paid = (int) $row->paid;
        $claimants = (int) $row->claimants;

        return [
            'total' => round($total, 2), 'lines' => (int) $row->line_count, 'paid_lines' => $paid, 'zero_lines' => (int) $row->zero,
            'claimants' => $claimants, 'employees' => (int) $row->employees,
            'avg_line' => $paid ? round($total / $paid, 2) : 0, 'avg_member' => $claimants ? round($total / $claimants, 2) : 0,
            'first_date' => $row->first_date ? substr((string) $row->first_date, 0, 10) : null,
            'last_date' => $row->last_date ? substr((string) $row->last_date, 0, 10) : null,
            // V5.1: only whether the selection's totals include an estimated (Offline) addition, never how much or why.
            'estimated' => (int) $row->est > 0,
        ];
    }

    /** Small-group protection: a condition-specific selection reaching fewer than k people is not shown without identity permission. */
    protected function suppressed(int $people): bool
    {
        return ! $this->identity() && $this->filters->hasSensitiveFilter() && $people > 0 && $people < $this->k();
    }

    /** Detailed Analysis (aggregated, for the current filters): no individual records. */
    public function summary(): array
    {
        $kpis = $this->totals();
        if ($this->suppressed($kpis['claimants'])) {
            return ['suppressed' => true, 'threshold' => $this->k()];
        }
        $kpis += $this->relationSplit();
        $charts = [];
        foreach (['sub_category' => [8, false], 'provider' => [10, false], 'plan' => [8, false], 'region' => [8, false], 'diagnosis' => [10, true]] as $key => [$limit, $sens]) {
            $charts[$key] = $this->visible(self::CHART_FIELDS[$key]) ? $this->breakdown(self::CHART_COLUMNS[$key] ?? $key, $limit, $sens) : null;
        }
        if ($charts['region']) {
            $charts['region'] += $this->regionCoverage($kpis['total']);
        }

        return [
            'suppressed' => false,
            'kpis' => $kpis,
            'monthly' => $this->monthly(),
            'charts' => $charts,
        ];
    }

    /** Executive overview: curated KPIs, trends, cost drivers and concentration metrics for the whole published dataset. */
    public function overview(): array
    {
        $kpis = $this->totals() + $this->relationSplit();
        $total = $kpis['total'] ?: 1.0;
        $services = $this->visible('sub_category') ? $this->breakdown('sub_category', 12) : null;
        $plans = $this->visible('plan') ? $this->breakdown('plan_label', 8) : null;
        $regions = $this->visible('region') ? $this->breakdown('region', 8) : null;
        $top = fn (?array $b) => $b && $b['items'] ? $b['items'][0] + ['share' => round($b['items'][0]['total'] / $total * 100, 1)] : null;

        $inpatient = (clone $this->base())->where(fn ($w) => $w->where('sub_category', 'In-Hospital')->orWhereNotNull('confinement_type'))
            ->toBase()->selectRaw('COALESCE(SUM(amount),0) as total, '.self::PAID.' as paid')->first();

        return [
            'kpis' => $kpis + [
                'top_service' => $top($services),
                'top_plan' => $top($plans),
                'families' => $this->filters->user->client->familyEnabled()
                    ? (int) $this->base()->toBase()->whereNotNull('family_key')->where('amount', '<>', 0)->distinct()->count('family_key') : null,
                'inpatient' => ['total' => round((float) $inpatient->total, 2), 'paid_lines' => (int) $inpatient->paid,
                    'share' => round((float) $inpatient->total / $total * 100, 1), 'line_share' => $kpis['paid_lines'] ? round((int) $inpatient->paid / $kpis['paid_lines'] * 100, 1) : 0],
            ],
            'monthly' => $this->monthly(),
            'services' => $services,
            'providers' => $this->visible('provider') ? $this->breakdown('provider', 10) + ['concentration' => $this->concentration('provider')] : null,
            'plans' => $plans,
            'regions' => $regions && $regions['items'] ? $regions + $this->regionCoverage($kpis['total']) : null,
            'diagnoses' => $this->visible('diagnosis') ? $this->breakdown('diagnosis', 10, true) : null,
            'relation' => $this->visible('relation') ? $this->relationDetail() : null,
            'bands' => $this->bands(),
            'claimants' => $this->claimantConcentration(),
        ];
    }

    /** Share of the selection whose region is known (linked through verified Active Members identifiers). */
    protected function regionCoverage(float $total): array
    {
        $linked = (float) $this->base()->whereNotNull('region')->sum('amount');

        return ['coverage' => ['linked' => round($linked, 2), 'share' => $total ? round($linked / $total * 100, 1) : 0.0,
            'unlinked' => round($total - $linked, 2)]];
    }

    /** Principal vs dependant amounts (relation labels as provided by the insurer). */
    protected function relationSplit(): array
    {
        if (! $this->visible('relation')) {
            return ['principal' => null, 'dependent' => null];
        }
        $r = $this->base()->toBase()->selectRaw("COALESCE(SUM(CASE WHEN relation = 'PRINCIPAL' THEN amount END),0) as p,
            COALESCE(SUM(CASE WHEN relation IS NOT NULL AND relation <> 'PRINCIPAL' THEN amount END),0) as d")->first();

        return ['principal' => round((float) $r->p, 2), 'dependent' => round((float) $r->d, 2)];
    }

    protected function relationDetail(): array
    {
        return $this->base()->toBase()->whereNotNull('relation')->selectRaw('relation as label, SUM(amount) as total, '.self::PAID.' as paid, '.self::CLAIMANTS.' as claimants')
            ->groupBy('relation')->orderByDesc('total')->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'total' => round((float) $r->total, 2), 'paid_lines' => (int) $r->paid, 'claimants' => (int) $r->claimants,
                'avg_member' => $r->claimants ? round((float) $r->total / $r->claimants, 2) : 0])->all();
    }

    /** Share of consumption held by the top N values of $col, and how many values make up half of it. */
    protected function concentration(string $col): array
    {
        $amounts = $this->base()->toBase()->whereNotNull($col)->where($col, '!=', '')->selectRaw('SUM(amount) as s')->groupBy($col)->orderByDesc('s')->pluck('s')->map(fn ($v) => (float) $v)->all();
        $sum = array_sum($amounts) ?: 1.0;
        $share = fn (int $n) => round(array_sum(array_slice($amounts, 0, $n)) / $sum * 100, 1);
        $acc = 0.0;
        $half = 0;
        foreach ($amounts as $i => $a) {
            $acc += $a;
            if ($acc >= $sum / 2) {
                $half = $i + 1;
                break;
            }
        }
        // Cumulative curve points for a Pareto chart (no labels: counts and shares only).
        $curve = [];
        foreach ([1, 3, 5, 10, 20, 50, 100, 200, 500] as $n) {
            if ($n < count($amounts)) {
                $curve[] = ['n' => $n, 'share' => $share($n)];
            }
        }
        $curve[] = ['n' => count($amounts), 'share' => 100.0];

        return ['count' => count($amounts), 'top1' => $share(1), 'top5' => $share(5), 'top10' => $share(10), 'half' => $half, 'curve' => $curve];
    }

    /** Paid transactions and amount by cost band per transaction. */
    protected function bands(): array
    {
        $cases = [];
        foreach (self::BANDS as $i => [$a, $b]) {
            $cases[] = 'WHEN amount >= '.(float) $a.($b ? ' AND amount < '.(float) $b : '')." THEN $i";
        }
        $rows = $this->base()->toBase()->where('amount', '>', 0)->selectRaw('CASE '.implode(' ', $cases).' END as band, COUNT(*) as n, SUM(amount) as s')
            ->groupBy('band')->get()->keyBy('band');
        $n = max(1, $rows->sum('n'));
        $s = max(0.01, $rows->sum(fn ($r) => (float) $r->s));

        return array_map(fn ($i) => ['from' => self::BANDS[$i][0] < 1 ? 0 : self::BANDS[$i][0], 'to' => self::BANDS[$i][1],
            'lines' => (int) ($rows[$i]->n ?? 0), 'total' => round((float) ($rows[$i]->s ?? 0), 2),
            'line_share' => round((int) ($rows[$i]->n ?? 0) / $n * 100, 1), 'share' => round((float) ($rows[$i]->s ?? 0) / $s * 100, 1)], array_keys(self::BANDS));
    }

    /** Share of consumption from the highest-consuming 1 / 5 / 10 % of claimants (aggregate only; nobody is named). */
    protected function claimantConcentration(): ?array
    {
        $amounts = $this->base()->toBase()->selectRaw('SUM(amount) as s')->groupByRaw(self::MEMBER_KEY)->havingRaw('SUM(amount) <> 0')->orderByDesc('s')->pluck('s')->map(fn ($v) => (float) $v)->all();
        $n = count($amounts);
        if ($n < max(20, $this->k() * 4)) {
            return null; // too few people for a meaningful (and non-identifying) concentration figure
        }
        $sum = array_sum($amounts) ?: 1.0;
        $pct = fn (float $p) => ['people' => max(1, (int) round($n * $p / 100)), 'share' => round(array_sum(array_slice($amounts, 0, max(1, (int) round($n * $p / 100)))) / $sum * 100, 1)];

        return ['claimants' => $n, 'top1' => $pct(1), 'top5' => $pct(5), 'top10' => $pct(10), 'top20' => $pct(20)];
    }

    /**
     * Consumption per insurance month (amount, paid transactions, zero-value lines, claimants). When the rows belong to
     * one insurance policy the months are the policy's insurance months (e.g. 25 Apr – 24 May); otherwise calendar months.
     */
    public function monthly(?Builder $q = null): array
    {
        $base = fn () => clone ($q ?? $this->base());
        $periodId = $this->filters->values['period'] ?? null;
        if (! $periodId) {
            $ids = $base()->toBase()->distinct()->limit(2)->pluck('period_id');
            $periodId = $ids->count() === 1 ? $ids->first() : null;
        }
        $policy = $periodId ? Period::query()->find($periodId) : null;
        $months = $policy?->months() ?? [];
        $sel = 'SUM(amount) as total, '.self::PAID.' as paid, '.self::ZERO.' as zero, '.self::CLAIMANTS.' as claimants';
        if ($months && ! $base()->whereNull('month_index')->exists()) {
            $byIndex = collect($months)->keyBy('index');
            $locale = app()->getLocale();

            return $base()->toBase()->selectRaw("month_index as m, $sel")->groupBy('month_index')->orderBy('month_index')->get()
                ->map(function ($r) use ($byIndex, $locale) {
                    $m = $byIndex[(int) $r->m] ?? null;

                    return ['kind' => 'insurance', 'index' => (int) $r->m, 'short' => __('portal.month_n', ['n' => (int) $r->m]),
                        'range' => $m ? self::range($m, $locale) : null, 'label' => $m ? InsuranceMonths::label($m, $locale) : (string) $r->m,
                        'start' => $m['start'] ?? null, 'end' => $m['end'] ?? null, 'month' => substr($m['start'] ?? '', 0, 7)]
                        + self::monthRow($r);
                })->all();
        }
        $expr = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', claim_date)" : "DATE_FORMAT(claim_date, '%Y-%m')";

        return $base()->toBase()->selectRaw("$expr as m, $sel")->groupByRaw($expr)->orderByRaw($expr)->get()
            ->map(fn ($r) => ['kind' => 'calendar', 'month' => $r->m, 'short' => $r->m, 'label' => $r->m, 'range' => null] + self::monthRow($r))->all();
    }

    protected static function monthRow(object $r): array
    {
        $paid = (int) $r->paid;

        return ['total' => round((float) $r->total, 2), 'lines' => $paid, 'paid_lines' => $paid, 'zero_lines' => (int) $r->zero,
            'claimants' => (int) $r->claimants, 'avg_line' => $paid ? round((float) $r->total / $paid, 2) : 0];
    }

    protected static function range(array $m, string $locale): string
    {
        $s = CarbonImmutable::parse($m['start'])->locale($locale);
        $e = CarbonImmutable::parse($m['end'])->locale($locale);

        return $s->translatedFormat('j M').' – '.$e->translatedFormat('j M Y');
    }

    /**
     * Amount, paid transactions and distinct claimants per value of $col (top $limit by $order, rest grouped as "Other").
     * With $sensitive, values reaching fewer than k people are merged into one suppressed group for users without
     * member-identity permission.
     */
    public function breakdown(string $col, int $limit = 8, bool $sensitive = false, string $order = 'total', ?Builder $q = null): array
    {
        $rows = ($q ? clone $q : $this->base())->toBase()->whereNotNull($col)->where($col, '!=', '')
            ->selectRaw("$col as label, SUM(amount) as total, ".self::PAID.' as paid, '.self::ZERO.' as zero, COUNT(DISTINCT '.self::MEMBER_KEY.') as members')
            ->groupBy($col)->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'total' => round((float) $r->total, 2), 'lines' => (int) $r->paid, 'zero_lines' => (int) $r->zero,
                'members' => (int) $r->members, 'avg_line' => (int) $r->paid ? round((float) $r->total / (int) $r->paid, 2) : 0]);

        $suppressed = ['total' => 0.0, 'lines' => 0, 'zero_lines' => 0, 'groups' => 0];
        if ($sensitive && ! $this->identity()) {
            $k = $this->k();
            $rows = $rows->filter(function ($r) use ($k, &$suppressed) {
                if ($r['members'] >= $k) {
                    return true;
                }
                $suppressed['total'] += $r['total'];
                $suppressed['lines'] += $r['lines'];
                $suppressed['zero_lines'] += $r['zero_lines'];
                $suppressed['groups']++;

                return false;
            });
        }

        $rows = $rows->sortByDesc($order)->values();
        $top = $rows->take($limit)->all();
        $rest = $rows->slice($limit);
        $out = ['items' => $top, 'other' => null, 'suppressed' => null, 'count' => $rows->count() + $suppressed['groups']];
        if ($rest->isNotEmpty()) {
            $out['other'] = ['total' => round($rest->sum('total'), 2), 'lines' => $rest->sum('lines'), 'zero_lines' => $rest->sum('zero_lines'), 'groups' => $rest->count()];
        }
        if ($suppressed['groups']) {
            $out['suppressed'] = ['total' => round($suppressed['total'], 2), 'lines' => $suppressed['lines'], 'zero_lines' => $suppressed['zero_lines'],
                'groups' => $suppressed['groups'], 'threshold' => $this->k()];
        }

        return $out;
    }

    /** Distinct values for the filter drop-downs. Large lists (provider, diagnosis) use lookup() instead. */
    public function options(): array
    {
        $client = $this->filters->user->client_id;
        $base = fn () => Claim::query()->forClient($client)->published()->toBase();
        $distinct = fn (string $col) => $base()->whereNotNull($col)->where($col, '!=', '')->distinct()->orderBy($col)->limit(200)->pluck($col)->all();
        $fields = $this->filters->fields;
        $ok = fn (string $f) => $fields->allows('consumption', $f, 'filterable');
        $out = [];
        foreach (['plan' => 'plan_label', 'region' => 'region', 'sub_category' => 'sub_category'] as $k => $col) {
            $out[$k] = $ok($k) ? $distinct($col) : [];
        }
        $range = $base()->selectRaw('MIN(claim_date) as a, MAX(claim_date) as b')->first();

        // Insurance months with published data, per policy (labels only: no upload or publication metadata).
        $withData = $base()->whereNotNull('month_index')->select('period_id', 'month_index')->distinct()->get()->groupBy('period_id');
        $months = [];
        $policies = [];
        foreach (Period::query()->forClient($client)->orderByDesc('starts_on')->get() as $policy) {
            $have = collect($withData[$policy->id] ?? [])->pluck('month_index')->map(fn ($m) => (int) $m)->flip();
            if ($have->isEmpty()) {
                continue;
            }
            $policies[] = ['id' => $policy->id, 'name' => $policy->name];
            $months[$policy->id] = collect($policy->months())->filter(fn ($m) => isset($have[$m['index']]))
                ->map(fn ($m) => ['index' => $m['index'], 'short' => __('portal.month_n', ['n' => $m['index']]), 'label' => InsuranceMonths::label($m, app()->getLocale())])->values()->all();
        }

        return $out + [
            'months' => $months,
            'policies' => $policies,
            'filterable' => array_values(array_filter(['plan', 'region', 'sub_category', 'provider', 'diagnosis'], $ok)),
            'lookups' => array_values(array_filter(['provider', 'diagnosis'], $ok)),
            'date_min' => $range?->a ? substr((string) $range->a, 0, 10) : null, 'date_max' => $range?->b ? substr((string) $range->b, 0, 10) : null,
        ];
    }

    /** Type-ahead for large filter lists: up to 20 matching values, highest consumption first (sensitive lists respect k). */
    public function lookup(string $field, string $term): array
    {
        $col = ['provider' => 'provider', 'diagnosis' => 'diagnosis'][$field] ?? null;
        if (! $col || ! $this->filters->fields->allows('consumption', $field, 'filterable')) {
            return [];
        }
        $q = Claim::query()->forClient($this->filters->user->client_id)->published()->toBase()->whereNotNull($col)->where($col, '!=', '');
        $term = trim(mb_substr($term, 0, 80));
        if ($term !== '') {
            $q->where($col, 'like', '%'.ClaimFilters::like($term).'%');
        }
        $q->selectRaw("$col as v, SUM(amount) as s")->groupBy($col)->orderByDesc('s')->limit(20);
        if ($field === 'diagnosis' && ! $this->identity()) {
            $q->havingRaw('COUNT(DISTINCT '.self::MEMBER_KEY.') >= ?', [$this->k()]);
        }

        return $q->pluck('v')->map(fn ($v) => (string) $v)->all();
    }
}
