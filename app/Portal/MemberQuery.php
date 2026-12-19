<?php

namespace App\Portal;

use App\Models\Portal\ClientUser;
use App\Models\Portal\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

/** Active Members list: validated filters, scoped to the signed-in client's latest published list. */
class MemberQuery
{
    public const EXPORT_COLUMNS = ['member_no', 'staff_no', 'name', 'relation', 'gender', 'age', 'plan', 'class', 'branch',
        'is_employee', 'first_eligibility_date', 'start_date', 'expiry_date', 'endorsement_reason', 'status'];

    public const FILTERS = ['plan', 'class', 'relation', 'gender', 'branch', 'status'];

    public array $values = [];

    public function __construct(public ClientUser $user, array $input)
    {
        $rules = ['q' => 'nullable|string|max:80'];
        foreach (self::FILTERS as $f) {
            $rules[$f] = 'nullable|string|max:120';
        }
        $this->values = array_filter(Validator::make(array_intersect_key($input, $rules), $rules)->valid(), fn ($v) => $v !== null && $v !== '');
    }

    public function query(): Builder
    {
        $q = Member::query()->forClient($this->user->client_id)->published();
        foreach (self::FILTERS as $f) {
            if (isset($this->values[$f])) {
                $q->where($f, $this->values[$f]);
            }
        }
        if (isset($this->values['q'])) {
            $term = '%'.ClaimFilters::like($this->values['q']).'%';
            $q->where(fn (Builder $w) => $w->where('name', 'like', $term)->orWhere('staff_no', 'like', $term)->orWhere('member_no', 'like', $term));
        }

        return $q;
    }

    public function page(int $page): array
    {
        $p = $this->query()->orderBy('name')->orderBy('id')->paginate(25, self::EXPORT_COLUMNS, 'page', max(1, min($page, 10000)));

        return [
            'data' => collect($p->items())->map(fn (Member $m) => [
                'member_no' => $m->member_no, 'staff_no' => $m->staff_no, 'name' => $m->name, 'relation' => $m->relation,
                'gender' => $m->gender, 'age' => $m->age, 'plan' => $m->plan, 'class' => $m->class, 'branch' => $m->branch,
                'start_date' => $m->start_date?->format('Y-m-d'), 'status' => $m->status,
            ])->all(),
            'total' => $p->total(), 'page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => 25,
        ];
    }

    public function options(): array
    {
        $out = [];
        foreach (self::FILTERS as $f) {
            $out[$f] = Member::query()->forClient($this->user->client_id)->published()->whereNotNull($f)->where($f, '!=', '')
                ->distinct()->orderBy($f)->limit(200)->pluck($f)->all();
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
            'by_plan' => (clone $q)->selectRaw('plan as label, COUNT(*) as n')->whereNotNull('plan')->groupBy('plan')->orderByDesc('n')->get()
                ->map(fn ($r) => ['label' => $r->label, 'n' => (int) $r->n])->all(),
        ];
    }
}
