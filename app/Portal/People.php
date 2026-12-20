<?php

namespace App\Portal;

use App\Models\Portal\Claim;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;

/**
 * Employee & member analysis for authorised client users (member-identity permission + the client's employee-level
 * switch). People are addressed by an opaque, encrypted, client-bound reference (never a raw number in a URL).
 *
 * Business rule (V3): every employee is searchable and included whatever their employment / membership status
 * (active, deleted, inactive, out of service), and that status is NEVER selected, returned or used as a filter here.
 */
class People
{
    /** Claim-record columns: output key => [field-access key, column]. */
    public const RECORD = ['date' => ['claim_date', 'claim_date'], 'service' => ['sub_category', 'sub_category'], 'provider' => ['provider', 'provider'],
        'diagnosis' => ['diagnosis', 'diagnosis'], 'plan' => ['plan', 'plan']];

    public function __construct(protected ClaimFilters $filters) {}

    public static function available(ClaimFilters $filters): bool
    {
        return $filters->user->may('member_identity');
    }

    protected function fa(string $field, string $flag = 'visible'): bool
    {
        return $this->filters->fields->allows('consumption', $field, $flag);
    }

    public function ref(?string $memberNo, ?string $staffNo): string
    {
        return Crypt::encryptString(json_encode(['c' => $this->filters->user->client_id, 'm' => $memberNo, 's' => $memberNo === null ? $staffNo : null]));
    }

    /** Decodes a reference; null when invalid, tampered with or issued for another client. */
    public function decode(string $ref): ?array
    {
        if ($ref === '' || strlen($ref) > 1000) {
            return null;
        }
        try {
            $d = json_decode(Crypt::decryptString($ref), true, 4, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
        if (! is_array($d) || ($d['c'] ?? null) !== $this->filters->user->client_id || (($d['m'] ?? null) === null && ($d['s'] ?? null) === null)) {
            return null;
        }

        return ['m' => $d['m'] ?? null, 's' => $d['s'] ?? null];
    }

    /** The person's rows within the current filters. */
    public function rows(array $p, ?Builder $q = null): Builder
    {
        $q ??= $this->filters->query();

        return $p['m'] !== null ? $q->where('member_no', $p['m']) : $q->whereNull('member_no')->where('staff_no', $p['s']);
    }

    /** Partial-match search on the searchable identity fields; one row per person, highest consumption first. */
    public function search(string $term, string $scope = 'all'): array
    {
        $term = trim(mb_substr($term, 0, 80));
        if (mb_strlen($term) < 2) {
            return [];
        }
        $cols = array_filter(['member_name' => 'member_name', 'staff_no' => 'staff_no', 'member_no' => 'member_no'], fn ($f) => $this->fa($f, 'searchable'), ARRAY_FILTER_USE_KEY);
        if (! $cols) {
            return [];
        }
        $like = '%'.ClaimFilters::like($term).'%';
        // All published lines of the client (any status); the person's figures follow the current filters.
        $q = Claim::query()->forClient($this->filters->user->client_id)->published()->toBase()
            ->where(function ($w) use ($cols, $like) {
                foreach ($cols as $c) {
                    $w->orWhere($c, 'like', $like);
                }
            })
            ->selectRaw('member_no, staff_no, MAX(member_name) as name, MAX(relation) as relation, SUM(amount) as total, '.ClaimAnalytics::PAID.' as paid, '.ClaimAnalytics::ZERO.' as zero')
            ->groupBy('member_no', 'staff_no')->orderByDesc('total')->limit(12);
        if ($scope === 'zero') {
            $q->havingRaw(ClaimAnalytics::ZERO.' > 0');
        }

        return $q->get()->map(fn ($r) => array_filter([
            'ref' => $this->ref($r->member_no, $r->staff_no),
            'name' => $this->fa('member_name') ? $r->name : null,
            'staff_no' => $this->fa('staff_no') ? $r->staff_no : null,
            'member_no' => $this->fa('member_no') ? $r->member_no : null,
            'relation' => $this->fa('relation') ? $r->relation : null,
            'total' => round((float) $r->total, 2), 'paid_lines' => (int) $r->paid, 'zero_lines' => (int) $r->zero,
        ], fn ($v) => $v !== null))->values()->all();
    }

    /** Person profile and analytics for the current filters, plus their family (verified linkage only). */
    public function person(array $p): ?array
    {
        $any = $this->rows($p, Claim::query()->forClient($this->filters->user->client_id)->published());
        $id = (clone $any)->toBase()->selectRaw('MAX(member_name) as name, MAX(staff_no) as staff_no, MAX(member_no) as member_no, MAX(relation) as relation,
            MAX(plan) as plan, MAX(class) as class, MAX(family_key) as family_key')->first();
        if (! $id || ($id->name === null && $id->staff_no === null && $id->member_no === null)) {
            return null;
        }
        $a = new ClaimAnalytics($this->filters);
        $q = $this->rows($p);
        $profile = array_filter([
            'name' => $this->fa('member_name', 'detail') ? $id->name : null,
            'staff_no' => $this->fa('staff_no', 'detail') ? $id->staff_no : null,
            'member_no' => $this->fa('member_no', 'detail') ? $id->member_no : null,
            'relation' => $this->fa('relation', 'detail') ? $id->relation : null,
            'plan' => $this->fa('plan', 'detail') ? $id->plan : null,
            'class' => $this->fa('class', 'detail') ? $id->class : null,
        ], fn ($v) => $v !== null);
        $charts = [];
        foreach (['sub_category' => 8, 'provider' => 6, 'diagnosis' => 8] as $col => $limit) {
            $charts[$col] = $this->fa($col, 'detail') ? $a->breakdown($col, $limit, false, 'total', $q) : null;
        }
        $family = null;
        if ($id->family_key && $this->filters->user->client->familyEnabled()) {
            $family = (new FamilyQuery($this->filters))->family($id->family_key, $this);
        }

        return ['profile' => $profile, 'kpis' => $a->totals($q), 'monthly' => $a->monthly($q), 'charts' => $charts, 'family' => $family,
            'linked' => (bool) $id->family_key, 'has_estimates' => (clone $q)->where('is_estimate', true)->exists()];
    }

    /** The person's actual insurer lines (paid or zero-value), paginated, with detail-enabled columns only. */
    public function claims(array $p, string $kind, int $page, string $sort): array
    {
        $cols = array_filter(self::RECORD, fn ($d) => $this->fa($d[0], 'detail'));
        $cols['date'] = self::RECORD['date'];
        [$col, $dir] = match ($sort) {
            'date_asc' => ['claim_date', 'asc'], 'amount_desc' => ['amount', 'desc'], 'amount_asc' => ['amount', 'asc'], default => ['claim_date', 'desc'],
        };
        $q = $this->rows($p)->where('is_estimate', false)->when($kind === 'zero', fn ($w) => $w->where('amount', 0), fn ($w) => $w->where('amount', '<>', 0));
        $pg = $q->select(array_values(array_unique(array_merge(['id', 'amount'], array_column($cols, 1)))))
            ->orderBy($col, $dir)->orderBy('id', $dir)->paginate(15, ['*'], 'page', max(1, min($page, 10000)));

        return [
            'columns' => array_keys($cols),
            'data' => collect($pg->items())->map(function (Claim $c) use ($cols) {
                $row = [];
                foreach ($cols as $key => [, $column]) {
                    $v = $c->{$column};
                    $row[$key] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
                }
                $row['amount'] = round((float) $c->amount, 2);

                return $row;
            })->all(),
            'total' => $pg->total(), 'page' => $pg->currentPage(), 'last_page' => $pg->lastPage(), 'per_page' => 15,
        ];
    }
}
