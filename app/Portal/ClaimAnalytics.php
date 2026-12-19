<?php

namespace App\Portal;

use App\Models\Portal\Claim;
use App\Models\Portal\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * All dashboard figures are computed from the same filtered set of published ACTUAL consumption rows,
 * so KPI cards, charts and the drill-down table always agree. No limits, budgets or loss ratios are
 * invented. Offline (not-yet-received) consumption is a separate, not-yet-defined extension point.
 */
class ClaimAnalytics
{
    public const MEMBER_KEY = "COALESCE(member_no, staff_no, '')";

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

    public function summary(): array
    {
        $row = $this->base()->toBase()->selectRaw('COUNT(*) as line_count, COALESCE(SUM(amount),0) as total, COUNT(DISTINCT '.self::MEMBER_KEY.') as members,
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

        return [
            'suppressed' => false,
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
            'charts' => [
                'sub_category' => $this->breakdown('sub_category'),
                'plan' => $this->breakdown('plan'),
                'class' => $this->breakdown('class'),
                'coverage' => $this->breakdown('coverage_code', 12),
                'medical_category' => $this->breakdown('medical_category', 10, true),
                'provider' => $this->breakdown('provider', 10),
                'diagnosis_cost' => $this->breakdown('diagnosis', 10, true),
                'diagnosis_freq' => $this->breakdown('diagnosis', 10, true, 'lines'),
                'icd' => $this->breakdown('icd_code', 10, true),
                'status' => $this->breakdown('claim_status'),
                'relation' => $this->breakdown('relation'),
                'member_status' => $this->breakdown('member_status'),
                'top_members' => $this->identity() ? $this->topMembers() : null,
            ],
        ];
    }

    /** Monthly actual consumption (amount + lines). */
    public function monthly(): array
    {
        $expr = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', claim_date)" : "DATE_FORMAT(claim_date, '%Y-%m')";

        return $this->base()->toBase()->selectRaw("$expr as m, SUM(amount) as total, COUNT(*) as line_count")
            ->groupByRaw($expr)->orderByRaw($expr)->get()
            ->map(fn ($r) => ['month' => $r->m, 'total' => round((float) $r->total, 2), 'lines' => (int) $r->line_count])->all();
    }

    /**
     * Amount, lines and distinct members per value of $col (top $limit by $order, rest grouped as "Other").
     * With $sensitive, values reaching fewer than k members are merged into one suppressed group
     * for users without member-identity permission.
     */
    public function breakdown(string $col, int $limit = 8, bool $sensitive = false, string $order = 'total'): array
    {
        $rows = $this->base()->toBase()->whereNotNull($col)->where($col, '!=', '')
            ->selectRaw("$col as label, SUM(amount) as total, COUNT(*) as line_count, COUNT(DISTINCT ".self::MEMBER_KEY.') as members')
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
        return $this->base()->toBase()->selectRaw('member_name as label, staff_no, relation, SUM(amount) as total, COUNT(*) as line_count')
            ->whereNotNull('member_name')->groupBy('member_name', 'staff_no', 'relation')->orderByDesc('total')->limit(10)->get()
            ->map(fn ($r) => ['label' => $r->label, 'staff_no' => $r->staff_no, 'relation' => $r->relation, 'total' => round((float) $r->total, 2), 'lines' => (int) $r->line_count])->all();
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
        $cols = ['id', 'claim_date', 'relation', 'plan', 'class', 'sub_category', 'coverage_code', 'provider', 'claim_status', 'member_status', 'amount'];
        if ($identity) {
            array_push($cols, 'member_name', 'staff_no', 'icd_code', 'diagnosis');
        }

        if (! $identity && $this->filters->hasSensitiveFilter()) {
            $members = (int) $this->base()->toBase()->selectRaw('COUNT(DISTINCT '.self::MEMBER_KEY.') as n')->value('n');
            if ($members > 0 && $members < $this->k()) {
                return ['suppressed' => true, 'threshold' => $this->k(), 'data' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'last_page' => 1];
            }
        }

        $p = $this->base()->select($cols)->orderBy($col, $dir)->orderBy('id', $dir)->paginate($perPage, ['*'], 'page', max(1, min($page, 10000)));

        return [
            'suppressed' => false,
            'identity' => $identity,
            'data' => collect($p->items())->map(fn (Claim $c) => array_filter([
                'date' => $c->claim_date?->format('Y-m-d'), 'member' => $identity ? $c->member_name : null, 'staff_no' => $identity ? $c->staff_no : null,
                'relation' => $c->relation, 'plan' => $c->plan, 'class' => $c->class, 'sub_category' => $c->sub_category, 'coverage' => $c->coverage_code,
                'icd' => $identity ? $c->icd_code : null, 'diagnosis' => $identity ? $c->diagnosis : null, 'provider' => $c->provider,
                'status' => $c->claim_status, 'member_status' => $c->member_status, 'amount' => (float) $c->amount,
            ], fn ($v) => $v !== null))->all(),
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

        return [
            'plan' => $distinct('plan'), 'class' => $distinct('class'), 'sub_category' => $distinct('sub_category'),
            'coverage' => $distinct('coverage_code'), 'provider' => $distinct('provider'), 'status' => $distinct('claim_status'),
            'relation' => $distinct('relation'), 'member_status' => $distinct('member_status'), 'gender' => $distinct('gender'),
            'medical_category' => $sensitive('medical_category'), 'diagnosis' => $sensitive('diagnosis'), 'icd' => $sensitive('icd_code'),
            'date_min' => $range?->a ? substr((string) $range->a, 0, 10) : null, 'date_max' => $range?->b ? substr((string) $range->b, 0, 10) : null,
        ];
    }
}
