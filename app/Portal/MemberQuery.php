<?php

namespace App\Portal;

use App\Models\Portal\ClientUser;
use App\Models\Portal\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

/**
 * Active Members list: validated filters, scoped to the signed-in client's latest published list. Only ACTIVE members
 * are ever listed. Columns, filters, search and export columns follow the client's admin field-visibility settings.
 * Families are grouped only by the insurer's explicit principal number (never by surname).
 */
class MemberQuery
{
    public const EXPORT_COLUMNS = ['member_no', 'staff_no', 'name', 'relation', 'gender', 'age', 'plan', 'class', 'branch',
        'is_employee', 'first_eligibility_date', 'start_date', 'expiry_date', 'endorsement_reason'];

    public const FILTERS = ['plan', 'class', 'relation', 'gender', 'branch'];

    public const COLUMNS = ['member_no', 'staff_no', 'name', 'relation', 'gender', 'age', 'plan', 'class', 'branch', 'start_date',
        'expiry_date', 'first_eligibility_date', 'is_employee', 'endorsement_reason'];

    public array $values = [];

    public FieldAccess $fields;

    public function __construct(public ClientUser $user, array $input)
    {
        $this->fields = $user->client->fields();
        $rules = ['q' => 'nullable|string|max:80', 'view' => 'nullable|in:list,family'];
        foreach (self::FILTERS as $f) {
            $rules[$f] = 'nullable|string|max:120';
        }
        $this->values = array_filter(Validator::make(array_intersect_key($input, $rules), $rules)->valid(), fn ($v) => $v !== null && $v !== '');
        foreach (self::FILTERS as $f) {
            if (isset($this->values[$f]) && ! $this->fields->allows('members', $f, 'filterable')) {
                unset($this->values[$f]);
            }
        }
    }

    /** @return list<string> */
    public function columns(): array
    {
        return array_values(array_filter(self::COLUMNS, fn ($c) => $this->fields->allows('members', $c, 'visible')));
    }

    /** @return list<string> */
    public function exportColumns(): array
    {
        return array_values(array_filter(self::EXPORT_COLUMNS, fn ($c) => $this->fields->allows('members_export', $c, 'export')));
    }

    public function query(): Builder
    {
        $q = Member::query()->forClient($this->user->client_id)->published()
            ->where(fn (Builder $w) => $w->whereNull('status')->orWhere('status', 'active'));
        foreach (self::FILTERS as $f) {
            if (isset($this->values[$f])) {
                $q->where($f, $this->values[$f]);
            }
        }
        if (isset($this->values['q'])) {
            $term = '%'.ClaimFilters::like($this->values['q']).'%';
            $cols = array_values(array_filter(['name', 'staff_no', 'member_no'], fn ($c) => $this->fields->allows('members', $c, 'searchable')));
            $cols ? $q->where(function (Builder $w) use ($cols, $term) {
                foreach ($cols as $c) {
                    $w->orWhere($c, 'like', $term);
                }
            }) : $q->whereRaw('1 = 0');
        }

        return $q;
    }

    protected function row(Member $m, array $cols): array
    {
        $out = [];
        foreach ($cols as $c) {
            $v = $m->{$c};
            $out[$c] = match (true) {
                $v instanceof \DateTimeInterface => $v->format('Y-m-d'),
                $c === 'is_employee' => $v === null ? null : ($v ? 'Y' : 'N'),
                default => $v,
            };
        }

        return $out;
    }

    public function page(int $page): array
    {
        $cols = $this->columns();
        $p = $this->query()->orderBy('name')->orderBy('id')->paginate(25, array_merge(['id'], $cols), 'page', max(1, min($page, 10000)));

        return [
            'columns' => $cols,
            'data' => collect($p->items())->map(fn (Member $m) => $this->row($m, $cols))->all(),
            'total' => $p->total(), 'page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => 25,
        ];
    }

    /** SQL expression of the family a member belongs to: the explicit principal number, else the member's own number. */
    public static function familyExpr(): string
    {
        return "COALESCE(NULLIF(principal_no, ''), member_no)";
    }

    /**
     * Employee grouping: principals with their dependants (expandable). Only members whose principal number resolves to
     * a principal in the list are grouped; anyone else is shown on their own (never guessed into a family).
     */
    public function families(int $page): array
    {
        $cols = $this->columns();
        $expr = self::familyExpr();
        $all = fn () => Member::query()->forClient($this->user->client_id)->published()->where(fn (Builder $w) => $w->whereNull('status')->orWhere('status', 'active'));
        $principals = $all()->toBase()->whereRaw("$expr = member_no")->whereNotNull('member_no')->select('member_no');
        // A "head" row is a principal, or a member whose principal number does not resolve (shown alone, flagged).
        $isHead = fn (Builder $w) => $w->whereRaw("$expr = member_no")->orWhereNull('member_no')->orWhereNotIn('principal_no', $principals);
        $matchingFamilies = $this->query()->toBase()->selectRaw("$expr as fk")->whereNotNull('member_no')->distinct();
        $matchingIds = $this->query()->toBase()->select('id');
        $p = $all()->where($isHead)->where(fn (Builder $w) => $w->whereIn('member_no', $matchingFamilies)->orWhereIn('id', $matchingIds))
            ->orderBy('name')->orderBy('id')->paginate(15, ['*'], 'page', max(1, min($page, 10000)));
        $heads = collect($p->items());
        $principalNos = $heads->filter(fn (Member $m) => $m->member_no !== null && ($m->principal_no === null || $m->principal_no === '' || $m->principal_no === $m->member_no))->pluck('member_no');
        $deps = $principalNos->isEmpty() ? collect() : $all()->whereIn('principal_no', $principalNos)->whereColumn('principal_no', '!=', 'member_no')
            ->orderBy('name')->get()->groupBy('principal_no');
        $unlinked = $all()->whereNotNull('principal_no')->where('principal_no', '!=', '')->whereColumn('principal_no', '!=', 'member_no')
            ->whereNotIn('principal_no', $principals)->count();

        return [
            'columns' => $cols,
            'data' => $heads->map(fn (Member $m) => $this->row($m, $cols) + [
                'linked' => $principalNos->contains($m->member_no),
                'family_size' => 1 + count($deps[$m->member_no] ?? []),
                'dependents' => collect($deps[$m->member_no] ?? [])->map(fn (Member $d) => $this->row($d, $cols))->values()->all(),
            ])->all(),
            'unlinked' => $unlinked,
            'total' => $p->total(), 'page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => 15,
        ];
    }

    public function options(): array
    {
        $out = [];
        foreach (self::FILTERS as $f) {
            $out[$f] = $this->fields->allows('members', $f, 'filterable')
                ? Member::query()->forClient($this->user->client_id)->published()->whereNotNull($f)->where($f, '!=', '')
                    ->distinct()->orderBy($f)->limit(200)->pluck($f)->all()
                : [];
        }

        return $out;
    }

    public function stats(): array
    {
        $q = $this->query()->toBase();

        return [
            'total' => (clone $q)->count(),
            'principals' => (clone $q)->where('relation', 'PRINCIPAL')->count(),
            'dependents' => (clone $q)->whereNotNull('relation')->where('relation', '!=', 'PRINCIPAL')->count(),
            'by_plan' => $this->fields->allows('members', 'plan', 'visible')
                ? (clone $q)->selectRaw('plan as label, COUNT(*) as n')->whereNotNull('plan')->groupBy('plan')->orderByDesc('n')->get()
                    ->map(fn ($r) => ['label' => $r->label, 'n' => (int) $r->n])->all() : [],
            'families_available' => (clone $q)->whereNotNull('principal_no')->where('principal_no', '!=', '')->exists(),
        ];
    }
}
