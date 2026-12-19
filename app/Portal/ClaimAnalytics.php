<?php

namespace App\Portal;

use App\Models\Portal\Claim;
use App\Models\Portal\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * All dashboard figures are computed from the same filtered set of published consumption rows, so KPI cards,
 * charts and the drill-down table always agree. Amounts include published offline ESTIMATES (approved by WAFA);
 * line counts are actual insurer lines only, so estimates never inflate claim counts. No limits, budgets or loss
 * ratios are invented. Fields hidden by the admin's field-visibility settings are never selected or returned.
 */
class ClaimAnalytics
{
    public const MEMBER_KEY = "COALESCE(member_no, staff_no, '')";

    /** Actual (insurer) lines only. */
    public const LINES = 'SUM(CASE WHEN is_estimate = 0 THEN 1 ELSE 0 END)';

    /** Chart key => consumption field governing it. */
    public const CHART_FIELDS = ['sub_category' => 'sub_category', 'plan' => 'plan', 'class' => 'class', 'coverage' => 'coverage',
        'medical_category' => 'medical_category', 'provider' => 'provider', 'diagnosis_cost' => 'diagnosis', 'diagnosis_freq' => 'diagnosis',
        'icd' => 'icd', 'status' => 'status', 'relation' => 'relation', 'member_status' => 'member_status'];

    public function __construct(protected ClaimFilters $filters)
    {
    }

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

    public function summary(): array
    {
        $row = $this->base()->toBase()->selectRaw(self::LINES.' as line_count, COALESCE(SUM(amount),0) as total, COUNT(DISTINCT '.self::MEMBER_KEY.') as members,
            COUNT(DISTINCT staff_no) as employees, MIN(claim_date) as first_date, MAX(claim_date) as last_date')->first();

        $members = (int) $row->members;
        // Condition-specific selections that reach fewer than k people could identify someone: hide the figures.
        if (! $this->identity() && $this->filters->hasSensitiveFilter() && $members > 0 && $members < $this->k()) {
            return ['suppressed' => true, 'threshold' => $this->k()];
        }

        $total = (float) $row->total;
        $lines = (int) $row->line_count;
        $split = fn (string $where) => (float) $this->base()->whereRaw($where)->sum('amount');
        $principal = (float) $this->base()->where('relation', 'PRINCIPAL')->sum('amount');
        $dependent = (float) $this->base()->whereNotNull('relation')->where('relation', '!=', 'PRINCIPAL')->sum('amount');

        $charts = [
            'sub_category' => fn () => $this->breakdown('sub_category'),
            'plan' => fn () => $this->breakdown('plan'),
            'class' => fn () => $this->breakdown('class'),
            'coverage' => fn () => $this->breakdown('coverage_code', 12),
            'medical_category' => fn () => $this->breakdown('medical_category', 10, true),
            'provider' => fn () => $this->breakdown('provider', 10),
            'diagnosis_cost' => fn () => $this->breakdown('diagnosis', 10, true),
            'diagnosis_freq' => fn () => $this->breakdown('diagnosis', 10, true, 'lines'),
            'icd' => fn () => $this->breakdown('icd_code', 10, true),
            'status' => fn () => $this->breakdown('claim_status'),
            'relation' => fn () => $this->breakdown('relation'),
            'member_status' => fn () => $this->breakdown('member_status'),
        ];
        $out = [];
        foreach ($charts as $key => $fn) {
            $out[$key] = $this->visible(self::CHART_FIELDS[$key]) ? $fn() : null;
        }
        $out['top_members'] = $this->identity() && $this->visible('member_name') ? $this->topMembers() : null;

        return [
            'suppressed' => false,
            // Client-facing flag only (the note "may include estimated claims"); amounts and rules stay internal.
            'has_estimates' => $this->base()->where('is_estimate', true)->exists(),
            'kpis' => [
                'total' => round($total, 2),
                'lines' => $lines,
                'members' => $members,
                'employees' => (int) $row->employees,
                'avg_line' => $lines ? round($total / $lines, 2) : 0,
                'avg_member' => $members ? round($total / $members, 2) : 0,
                'principal' => round($principal, 2),
                'dependent' => round($dependent, 2),
                'inpatient' => round($split("(sub_category = 'In-Hospital' OR confinement_type IS NOT NULL)"), 2),
                'chronic' => round((float) $this->base()->where('is_chronic', true)->sum('amount'), 2),
                'emergency' => round((float) $this->base()->where('is_emergency', true)->sum('amount'), 2),
                'first_date' => $row->first_date ? substr((string) $row->first_date, 0, 10) : null,
                'last_date' => $row->last_date ? substr((string) $row->last_date, 0, 10) : null,
            ],
            'members_context' => $this->membersContext(),
            'monthly' => $this->monthly(),
            'charts' => $out,
        ];
    }

    /**
     * Monthly consumption (amount + actual lines). When the rows belong to one insurance policy the months are the
     * policy's insurance months (e.g. 25 Apr – 24 May); otherwise calendar months.
     */
    public function monthly(): array
    {
        $periodId = $this->filters->values['period'] ?? null;
        if (! $periodId) {
            $ids = $this->base()->toBase()->distinct()->limit(2)->pluck('period_id');
            $periodId = $ids->count() === 1 ? $ids->first() : null;
        }
        $policy = $periodId ? \App\Models\Portal\Period::query()->find($periodId) : null;
        $months = $policy?->months() ?? [];
        if ($months && ! $this->base()->whereNull('month_index')->exists()) {
            $byIndex = collect($months)->keyBy('index');
            $locale = app()->getLocale();

            return $this->base()->toBase()->selectRaw('month_index as m, SUM(amount) as total, '.self::LINES.' as line_count')
                ->groupBy('month_index')->orderBy('month_index')->get()
                ->map(fn ($r) => ['kind' => 'insurance', 'index' => (int) $r->m, 'month' => substr($byIndex[(int) $r->m]['start'] ?? '', 0, 7),
                    'start' => $byIndex[(int) $r->m]['start'] ?? null, 'end' => $byIndex[(int) $r->m]['end'] ?? null,
                    'label' => isset($byIndex[(int) $r->m]) ? InsuranceMonths::label($byIndex[(int) $r->m], $locale) : (string) $r->m,
                    'total' => round((float) $r->total, 2), 'lines' => (int) $r->line_count])->all();
        }
        $expr = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', claim_date)" : "DATE_FORMAT(claim_date, '%Y-%m')";

        return $this->base()->toBase()->selectRaw("$expr as m, SUM(amount) as total, ".self::LINES.' as line_count')
            ->groupByRaw($expr)->orderByRaw($expr)->get()
            ->map(fn ($r) => ['kind' => 'calendar', 'month' => $r->m, 'total' => round((float) $r->total, 2), 'lines' => (int) $r->line_count])->all();
    }

    /**
     * Amount, lines and distinct members per value of $col (top $limit by $order, rest grouped as "Other").
     * With $sensitive, values reaching fewer than k members are merged into one suppressed group
     * for users without member-identity permission.
     */
    public function breakdown(string $col, int $limit = 8, bool $sensitive = false, string $order = 'total'): array
    {
        $rows = $this->base()->toBase()->whereNotNull($col)->where($col, '!=', '')
            ->selectRaw("$col as label, SUM(amount) as total, ".self::LINES.' as line_count, COUNT(DISTINCT '.self::MEMBER_KEY.') as members')
            ->groupBy($col)->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'total' => round((float) $r->total, 2), 'lines' => (int) $r->line_count, 'members' => (int) $r->members]);

        $suppressed = ['total' => 0.0, 'lines' => 0, 'groups' => 0];
        if ($sensitive && ! $this->identity()) {
            $k = $this->k();
            $rows = $rows->filter(function ($r) use ($k, &$suppressed) {
                if ($r['members'] >= $k) {
                    return true;
                }
                $suppressed['total'] += $r['total'];
                $suppressed['lines'] += $r['lines'];
                $suppressed['groups']++;

                return false;
            });
        }

        $rows = $rows->sortByDesc($order)->values();
        $top = $rows->take($limit)->all();
        $rest = $rows->slice($limit);
        $out = ['items' => $top, 'other' => null, 'suppressed' => null];
        if ($rest->isNotEmpty()) {
            $out['other'] = ['total' => round($rest->sum('total'), 2), 'lines' => $rest->sum('lines'), 'groups' => $rest->count()];
        }
        if ($suppressed['groups']) {
            $out['suppressed'] = ['total' => round($suppressed['total'], 2), 'lines' => $suppressed['lines'], 'groups' => $suppressed['groups'], 'threshold' => $this->k()];
        }

        return $out;
    }

    protected function topMembers(): array
    {
        $staff = $this->visible('staff_no');

        return $this->base()->toBase()->selectRaw('member_name as label, staff_no, relation, SUM(amount) as total, '.self::LINES.' as line_count')
            ->whereNotNull('member_name')->groupBy('member_name', 'staff_no', 'relation')->orderByDesc('total')->limit(10)->get()
            ->map(fn ($r) => ['label' => $r->label, 'staff_no' => $staff ? $r->staff_no : null, 'relation' => $this->visible('relation') ? $r->relation : null,
                'total' => round((float) $r->total, 2), 'lines' => (int) $r->line_count])->all();
    }

    /** Active-members context (latest published list): totals and how many of them appear in the filtered claims. */
    protected function membersContext(): ?array
    {
        $members = Member::query()->forClient($this->filters->user->client_id)->published();
        $active = (clone $members)->count();
        if (! $active) {
            return null;
        }
        $claimants = (clone $members)->whereIn('member_no', $this->base()->toBase()->select('member_no')->whereNotNull('member_no'))->count();

        return ['active' => $active, 'claimants' => $claimants, 'claimant_share' => round($claimants / $active * 100, 1)];
    }

    /** Paginated drill-down lines; identity columns only with permission; page size capped server-side. */
    public function lines(int $page, int $perPage, string $sort): array
    {
        $perPage = in_array($perPage, [10, 25], true) ? $perPage : 25;
        [$col, $dir] = match ($sort) {
            'date_asc' => ['claim_date', 'asc'], 'amount_desc' => ['amount', 'desc'], 'amount_asc' => ['amount', 'asc'], default => ['claim_date', 'desc'],
        };
        $identity = $this->identity();
        // Record columns: admin-visible fields only; person and diagnosis fields additionally need member identity.
        $map = ['claim_date' => 'claim_date', 'member_name' => 'member_name', 'staff_no' => 'staff_no', 'member_no' => 'member_no',
            'relation' => 'relation', 'plan' => 'plan', 'class' => 'class', 'sub_category' => 'sub_category', 'coverage' => 'coverage_code',
            'medical_category' => 'medical_category', 'icd' => 'icd_code', 'diagnosis' => 'diagnosis', 'provider' => 'provider',
            'status' => 'claim_status', 'member_status' => 'member_status', 'chronic' => 'is_chronic'];
        $show = array_filter($map, fn ($col, $f) => $this->visible($f) && ($identity || ! \App\Portal\FieldAccess::isIdentity('consumption', $f)), ARRAY_FILTER_USE_BOTH);
        $show['claim_date'] = 'claim_date';
        $cols = array_values(array_unique(array_merge(['id', 'amount'], array_values($show))));

        if (! $identity && $this->filters->hasSensitiveFilter()) {
            $members = (int) $this->base()->toBase()->selectRaw('COUNT(DISTINCT '.self::MEMBER_KEY.') as n')->value('n');
            if ($members > 0 && $members < $this->k()) {
                return ['suppressed' => true, 'threshold' => $this->k(), 'data' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'last_page' => 1];
            }
        }

        // Records are actual insurer lines; estimates only enter the totals (never as client-visible records).
        $p = $this->base()->where('is_estimate', false)->select($cols)->orderBy($col, $dir)->orderBy('id', $dir)->paginate($perPage, ['*'], 'page', max(1, min($page, 10000)));
        $outKey = ['claim_date' => 'date', 'member_name' => 'member', 'chronic' => 'chronic'];

        return [
            'suppressed' => false,
            'identity' => $identity,
            'columns' => array_values(array_map(fn ($f) => $outKey[$f] ?? $f, array_keys($show))),
            'data' => collect($p->items())->map(function (Claim $c) use ($show, $outKey) {
                $row = [];
                foreach ($show as $f => $col) {
                    $v = $c->{$col};
                    $row[$outKey[$f] ?? $f] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (is_bool($v) ? ($v ? 'Y' : null) : $v);
                }
                $row['amount'] = (float) $c->amount;

                return array_filter($row, fn ($v) => $v !== null);
            })->all(),
            'total' => $p->total(), 'page' => $p->currentPage(), 'per_page' => $perPage, 'last_page' => $p->lastPage(),
        ];
    }

    /** Distinct values for the filter drop-downs (sensitive lists respect small-group suppression). */
    public function options(): array
    {
        $client = $this->filters->user->client_id;
        $base = fn () => Claim::query()->forClient($client)->published()->toBase();
        $distinct = fn (string $col) => $base()->whereNotNull($col)->where($col, '!=', '')->distinct()->orderBy($col)->limit(500)->pluck($col)->all();
        $sensitive = function (string $col) use ($base) {
            $q = $base()->whereNotNull($col)->where($col, '!=', '')->groupBy($col)->orderBy($col)->limit(500);
            if (! $this->identity()) {
                $q->havingRaw('COUNT(DISTINCT '.self::MEMBER_KEY.') >= ?', [$this->k()]);
            }

            return $q->pluck($col)->all();
        };
        $range = $base()->selectRaw('MIN(claim_date) as a, MAX(claim_date) as b')->first();
        $fields = $this->filters->fields;
        $ok = fn (string $f) => $fields->allows('consumption', $f, 'filterable');
        $lists = [
            'plan' => fn () => $distinct('plan'), 'class' => fn () => $distinct('class'), 'sub_category' => fn () => $distinct('sub_category'),
            'coverage' => fn () => $distinct('coverage_code'), 'provider' => fn () => $distinct('provider'), 'status' => fn () => $distinct('claim_status'),
            'relation' => fn () => $distinct('relation'), 'member_status' => fn () => $distinct('member_status'), 'gender' => fn () => $distinct('gender'),
            'medical_category' => fn () => $sensitive('medical_category'), 'diagnosis' => fn () => $sensitive('diagnosis'), 'icd' => fn () => $sensitive('icd_code'),
        ];
        $out = [];
        foreach ($lists as $k => $fn) {
            $out[$k] = $ok($k) ? $fn() : [];
        }

        // Insurance months with published data, per policy (labels only: no upload or publication metadata).
        $withData = $base()->whereNotNull('month_index')->select('period_id', 'month_index')->distinct()->get()->groupBy('period_id');
        $months = [];
        foreach (\App\Models\Portal\Period::query()->forClient($client)->get() as $policy) {
            $have = collect($withData[$policy->id] ?? [])->pluck('month_index')->map(fn ($m) => (int) $m)->flip();
            $months[$policy->id] = collect($policy->months())->filter(fn ($m) => isset($have[$m['index']]))
                ->map(fn ($m) => ['index' => $m['index'], 'label' => InsuranceMonths::label($m, app()->getLocale())])->values()->all();
        }

        return $out + [
            'months' => $months,
            'filterable' => array_values(array_filter(array_merge(array_keys($lists), ['emergency', 'chronic', 'member_name', 'staff_no']), $ok)),
            'searchable' => array_values(array_filter(array_keys(ClaimFilters::SEARCH), fn ($f) => $this->filters->maySearch($f))),
            'date_min' => $range?->a ? substr((string) $range->a, 0, 10) : null, 'date_max' => $range?->b ? substr((string) $range->b, 0, 10) : null,
        ];
    }
}
