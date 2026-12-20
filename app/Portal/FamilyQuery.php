<?php

namespace App\Portal;

use App\Models\Portal\Claim;
use Illuminate\Database\Eloquent\Builder;

/**
 * Consumption Family View: principal employee + dependants, per member and combined, for the CURRENT consumption
 * filters (actual + published estimates, never double counted: every line belongs to exactly one family). Only
 * available when the client has an admin-verified family linkage and the user may see member identity.
 */
class FamilyQuery
{
    public function __construct(protected ClaimFilters $filters) {}

    public static function available(ClaimFilters $filters): bool
    {
        return $filters->user->may('member_identity') && $filters->user->client->familyEnabled();
    }

    protected function fa(string $field, string $flag = 'visible'): bool
    {
        return $this->filters->fields->allows('family', $field, $flag);
    }

    protected function base(): Builder
    {
        return $this->filters->query()->whereNotNull('family_key');
    }

    /** Families ranked by combined consumption; optional search on the principal (name / staff number). */
    public function families(int $page, ?string $search): array
    {
        $q = $this->base()->toBase()->selectRaw('family_key, SUM(amount) as total, '.ClaimAnalytics::LINES.' as line_count, '.ClaimAnalytics::PAID.' as paid, COUNT(DISTINCT '.ClaimAnalytics::MEMBER_KEY.') as members')
            ->groupBy('family_key');
        $search = $search !== null ? trim($search) : '';
        if ($search !== '') {
            $term = '%'.ClaimFilters::like(mb_substr($search, 0, 80)).'%';
            $cols = array_filter(['member_name' => $this->fa('member_name', 'searchable'), 'staff_no' => $this->fa('staff_no', 'searchable')]);
            if (! $cols) {
                return ['data' => [], 'total' => 0, 'page' => 1, 'last_page' => 1];
            }
            $keys = Claim::query()->forClient($this->filters->user->client_id)->published()->whereNotNull('family_key')
                ->where(function ($w) use ($cols, $term) {
                    foreach (array_keys($cols) as $c) {
                        $w->orWhere($c, 'like', $term);
                    }
                })->select('family_key');
            $q->whereIn('family_key', $keys);
        }
        $p = $q->orderByDesc('total')->orderBy('family_key')->paginate(15, ['*'], 'page', max(1, min($page, 10000)));
        $keys = collect($p->items())->pluck('family_key')->all();
        $heads = $this->base()->toBase()->whereIn('family_key', $keys)
            ->selectRaw("family_key, MAX(CASE WHEN family_role = 'principal' THEN member_name END) as principal, MAX(CASE WHEN family_role = 'principal' THEN staff_no END) as staff, MAX(member_name) as any_name")
            ->groupBy('family_key')->get()->keyBy('family_key');

        $resolver = new PrincipalResolver($this->filters->user->client_id);
        $name = function ($key) use ($heads, $resolver) {
            if (! $this->fa('member_name')) {
                return [null, null];
            }
            if ($n = $heads[$key]->principal ?? null) {
                return [$n, 'claims'];
            }
            $r = $resolver->resolve($key);

            return [$r['name'], $r['source']];
        };

        return [
            'data' => collect($p->items())->map(fn ($r) => array_filter([
                'key' => $r->family_key,
                'reference' => PrincipalResolver::reference($r->family_key),
                'principal' => ($n = $name($r->family_key))[0],
                'principal_source' => $n[1],
                'principal_known' => (bool) ($heads[$r->family_key]->principal ?? null),
                'staff_no' => $this->fa('staff_no') ? ($heads[$r->family_key]->staff ?? null) : null,
                'members' => (int) $r->members, 'lines' => (int) $r->line_count, 'paid_lines' => (int) $r->paid, 'total' => round((float) $r->total, 2),
            ], fn ($v) => $v !== null))->values()->all(),
            'total' => $p->total(), 'page' => $p->currentPage(), 'last_page' => $p->lastPage(),
        ];
    }

    /**
     * One family: principal and dependants with per-member totals and service / provider / diagnosis breakdowns, plus
     * combined family figures. Each line belongs to exactly one family and one member, so nothing is double counted.
     * Employment / membership status is never selected.
     */
    public function family(string $key, ?People $people = null): ?array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $key)) {
            return null;
        }
        $q = fn () => $this->base()->where('family_key', $key)->toBase();
        if (! Claim::query()->forClient($this->filters->user->client_id)->published()->where('family_key', $key)->exists()) {
            return null;
        }
        $people ??= new People($this->filters);
        // Members come from all published lines of the family (so a member with no lines in the filtered period still shows, at zero).
        $all = Claim::query()->forClient($this->filters->user->client_id)->published()->where('family_key', $key)->toBase()
            ->selectRaw('member_no, staff_no, MAX(member_name) as name, MAX(relation) as relation, MAX(family_role) as role')
            ->groupBy('member_no', 'staff_no')->get();
        $sums = $q()->selectRaw(ClaimAnalytics::MEMBER_KEY.' as mk, SUM(amount) as total, '.ClaimAnalytics::PAID.' as paid, '.ClaimAnalytics::ZERO.' as zero, MIN(claim_date) as first, MAX(claim_date) as last')
            ->groupBy('member_no', 'staff_no')->get()->keyBy('mk');
        $breakdowns = [];
        foreach (['sub_category' => 'sub_category', 'provider' => 'provider', 'diagnosis' => 'diagnosis', 'medical_category' => 'medical_category'] as $f => $col) {
            if (! $this->fa($f, 'detail')) {
                continue;
            }
            $breakdowns[$f] = $q()->whereNotNull($col)->where($col, '!=', '')->selectRaw(ClaimAnalytics::MEMBER_KEY." as mk, $col as label, SUM(amount) as total, ".ClaimAnalytics::PAID.' as line_count')
                ->groupBy('member_no', 'staff_no', $col)->get();
        }
        $members = [];
        foreach ($all as $p) {
            $mk = $p->member_no ?? $p->staff_no ?? '';
            $s = $sums[$mk] ?? null;
            $m = array_filter([
                'ref' => $people->ref($p->member_no, $p->staff_no),
                'name' => $this->fa('member_name') ? $p->name : null,
                'staff_no' => $this->fa('staff_no') ? $p->staff_no : null,
                'member_no' => $this->fa('member_no') ? $p->member_no : null,
                'relation' => $this->fa('relation') ? $p->relation : null,
                'role' => $p->role,
                'total' => round((float) ($s->total ?? 0), 2), 'paid_lines' => (int) ($s->paid ?? 0), 'zero_lines' => (int) ($s->zero ?? 0),
                'first_date' => isset($s->first) ? substr((string) $s->first, 0, 10) : null, 'last_date' => isset($s->last) ? substr((string) $s->last, 0, 10) : null,
            ], fn ($v) => $v !== null);
            foreach ($breakdowns as $f => $rows) {
                $m[$f] = $rows->where('mk', $mk)->sortByDesc('total')->take(8)
                    ->map(fn ($r) => ['label' => (string) $r->label, 'total' => round((float) $r->total, 2), 'lines' => (int) $r->line_count])->values()->all();
            }
            $members[] = $m;
        }
        usort($members, fn ($a, $b) => [($a['role'] ?? '') === 'principal' ? 0 : 1, -$a['total']] <=> [($b['role'] ?? '') === 'principal' ? 0 : 1, -$b['total']]);
        $combined = [];
        foreach ($breakdowns as $f => $rows) {
            $combined[$f] = $rows->groupBy('label')->map(fn ($g, $label) => ['label' => (string) $label, 'total' => round($g->sum(fn ($r) => (float) $r->total), 2), 'lines' => $g->sum(fn ($r) => (int) $r->line_count)])
                ->sortByDesc('total')->take(10)->values()->all();
        }
        $tot = $q()->selectRaw('COALESCE(SUM(amount),0) as total, '.ClaimAnalytics::PAID.' as paid, '.ClaimAnalytics::ZERO.' as zero, '.ClaimAnalytics::ESTIMATED.' as est')->first();
        $principal = collect($members)->firstWhere('role', 'principal');

        $resolved = $principal === null && $this->fa('member_name') ? (new PrincipalResolver($this->filters->user->client_id))->resolve($key) : null;

        return ['key' => $key, 'reference' => PrincipalResolver::reference($key), 'principal_name' => $resolved['name'] ?? null,
            'principal_source' => $resolved['source'] ?? ($principal ? 'claims' : null), 'total' => round((float) $tot->total, 2), 'paid_lines' => (int) $tot->paid, 'zero_lines' => (int) $tot->zero,
            'estimated' => (int) $tot->est > 0, 'size' => count($members), 'principal_known' => $principal !== null, 'members' => $members, 'combined' => $combined];
    }
}
