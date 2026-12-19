<?php

namespace App\Portal;

use Illuminate\Database\Eloquent\Builder;

/**
 * Consumption Family View: principal employee + dependants, per member and combined, for the CURRENT consumption
 * filters (actual + published estimates, never double counted: every line belongs to exactly one family). Only
 * available when the client has an admin-verified family linkage and the user may see member identity.
 */
class FamilyQuery
{
    public function __construct(protected ClaimFilters $filters)
    {
    }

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
        $q = $this->base()->toBase()->selectRaw('family_key, SUM(amount) as total, '.ClaimAnalytics::LINES.' as line_count, COUNT(DISTINCT '.ClaimAnalytics::MEMBER_KEY.') as members')
            ->groupBy('family_key');
        $search = $search !== null ? trim($search) : '';
        if ($search !== '') {
            $term = '%'.ClaimFilters::like(mb_substr($search, 0, 80)).'%';
            $cols = array_filter(['member_name' => $this->fa('member_name', 'searchable'), 'staff_no' => $this->fa('staff_no', 'searchable')]);
            if (! $cols) {
                return ['data' => [], 'total' => 0, 'page' => 1, 'last_page' => 1];
            }
            $keys = \App\Models\Portal\Claim::query()->forClient($this->filters->user->client_id)->published()->whereNotNull('family_key')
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

        return [
            'data' => collect($p->items())->map(fn ($r) => array_filter([
                'key' => $r->family_key,
                'principal' => $this->fa('member_name') ? ($heads[$r->family_key]->principal ?? null) : null,
                'principal_known' => (bool) ($heads[$r->family_key]->principal ?? null),
                'staff_no' => $this->fa('staff_no') ? ($heads[$r->family_key]->staff ?? null) : null,
                'members' => (int) $r->members, 'lines' => (int) $r->line_count, 'total' => round((float) $r->total, 2),
            ], fn ($v) => $v !== null))->values()->all(),
            'total' => $p->total(), 'page' => $p->currentPage(), 'last_page' => $p->lastPage(),
        ];
    }

    /** One family: per member totals and category / sub-category breakdowns, plus combined breakdowns. */
    public function family(string $key): ?array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $key)) {
            return null;
        }
        $q = fn () => $this->base()->where('family_key', $key)->toBase();
        if (! $q()->exists()) {
            return null;
        }
        $memberCols = ['member_name', 'staff_no', 'relation', 'family_role'];
        $people = $q()->selectRaw('member_name, staff_no, relation, family_role, '.ClaimAnalytics::MEMBER_KEY.' as mk, SUM(amount) as total, '.ClaimAnalytics::LINES.' as line_count')
            ->groupBy('member_name', 'staff_no', 'relation', 'family_role', 'member_no')->orderByRaw("CASE WHEN family_role = 'principal' THEN 0 ELSE 1 END")->orderByDesc('total')->get();
        $breakdowns = [];
        foreach (['sub_category' => 'sub_category', 'medical_category' => 'medical_category', 'diagnosis' => 'diagnosis'] as $f => $col) {
            if (! $this->fa($f, 'detail')) {
                continue;
            }
            $breakdowns[$f] = $q()->whereNotNull($col)->selectRaw(ClaimAnalytics::MEMBER_KEY." as mk, $col as label, SUM(amount) as total, ".ClaimAnalytics::LINES.' as line_count')
                ->groupBy('member_no', 'staff_no', $col)->get();
        }
        $members = [];
        foreach ($people as $i => $p) {
            $m = array_filter([
                'id' => $i + 1,
                'name' => $this->fa('member_name') ? $p->member_name : null,
                'staff_no' => $this->fa('staff_no') ? $p->staff_no : null,
                'relation' => $this->fa('relation') ? $p->relation : null,
                'role' => $p->family_role,
                'total' => round((float) $p->total, 2), 'lines' => (int) $p->line_count,
            ], fn ($v) => $v !== null);
            foreach ($breakdowns as $f => $rows) {
                $m[$f] = $rows->where('mk', $p->mk)->sortByDesc('total')->take(12)
                    ->map(fn ($r) => ['label' => (string) $r->label, 'total' => round((float) $r->total, 2), 'lines' => (int) $r->line_count])->values()->all();
            }
            $members[] = $m;
        }
        $combined = [];
        foreach ($breakdowns as $f => $rows) {
            $combined[$f] = $rows->groupBy('label')->map(fn ($g, $label) => ['label' => (string) $label, 'total' => round($g->sum(fn ($r) => (float) $r->total), 2), 'lines' => $g->sum(fn ($r) => (int) $r->line_count)])
                ->sortByDesc('total')->take(12)->values()->all();
        }
        $tot = $q()->selectRaw('SUM(amount) as total, '.ClaimAnalytics::LINES.' as line_count')->first();
        unset($memberCols);

        return ['key' => $key, 'total' => round((float) $tot->total, 2), 'lines' => (int) $tot->line_count, 'members' => $members, 'combined' => $combined];
    }
}
