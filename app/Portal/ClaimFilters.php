<?php

namespace App\Portal;

use App\Models\Portal\Claim;
use App\Models\Portal\ClientUser;
use App\Models\Portal\Period;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Validated, whitelisted consumption filters. Unknown parameters are ignored, values are length-limited,
 * the period must belong to the signed-in client, and identity filters (employee name, staff number)
 * are only honoured for users allowed to see member identity.
 */
class ClaimFilters
{
    /** Exact-match dimension filters: request key => column. */
    public const DIMENSIONS = [
        'plan' => 'plan', 'class' => 'class', 'sub_category' => 'sub_category', 'coverage' => 'coverage_code',
        'medical_category' => 'medical_category', 'icd' => 'icd_code', 'diagnosis' => 'diagnosis', 'provider' => 'provider',
        'status' => 'claim_status', 'relation' => 'relation', 'member_status' => 'member_status', 'gender' => 'gender',
    ];

    /** Filters that narrow to medical conditions (small-group suppression applies). */
    public const SENSITIVE = ['icd', 'diagnosis', 'medical_category'];

    public array $values = [];

    public function __construct(public ClientUser $user, array $input)
    {
        $rules = ['period' => 'nullable|integer', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
            'q' => 'nullable|string|max:80', 'employee' => 'nullable|string|max:80', 'staff' => 'nullable|string|max:40',
            'min' => 'nullable|numeric|min:0|max:100000000', 'max' => 'nullable|numeric|min:0|max:100000000',
            'emergency' => 'nullable|in:yes,no', 'chronic' => 'nullable|in:yes,no'];
        foreach (array_keys(self::DIMENSIONS) as $k) {
            $rules[$k] = 'nullable|string|max:190';
        }
        $v = Validator::make(array_intersect_key($input, $rules), $rules);
        $this->values = array_filter($v->valid(), fn ($x) => $x !== null && $x !== '');

        if (isset($this->values['period']) && ! Period::query()->forClient($user->client_id)->whereKey($this->values['period'])->exists()) {
            unset($this->values['period']);
        }
        if (! $user->may('member_identity')) {
            unset($this->values['employee'], $this->values['staff']);
        }
    }

    public static function fromRequest(Request $request): self
    {
        return new self($request->user('client'), $request->isMethod('get') ? [] : $request->input());
    }

    /** Base query: this client's published rows only, with every active filter applied. */
    public function query(): Builder
    {
        $q = Claim::query()->forClient($this->user->client_id)->published();
        $f = $this->values;

        if (isset($f['period'])) {
            $q->where('period_id', $f['period']);
        }
        if (isset($f['from'])) {
            $q->whereDate('claim_date', '>=', $f['from']);
        }
        if (isset($f['to'])) {
            $q->whereDate('claim_date', '<=', $f['to']);
        }
        foreach (self::DIMENSIONS as $key => $col) {
            if (isset($f[$key])) {
                $q->where($col, $f[$key]);
            }
        }
        if (isset($f['min'])) {
            $q->where('amount', '>=', $f['min']);
        }
        if (isset($f['max'])) {
            $q->where('amount', '<=', $f['max']);
        }
        foreach (['emergency' => 'is_emergency', 'chronic' => 'is_chronic'] as $key => $col) {
            if (isset($f[$key])) {
                $q->where($col, $f[$key] === 'yes');
            }
        }
        if (isset($f['employee'])) {
            $q->where('member_name', 'like', '%'.self::like($f['employee']).'%');
        }
        if (isset($f['staff'])) {
            $q->where('staff_no', $f['staff']);
        }
        if (isset($f['q'])) {
            $term = '%'.self::like($f['q']).'%';
            $identity = $this->user->may('member_identity');
            $q->where(function (Builder $w) use ($term, $identity) {
                $w->where('provider', 'like', $term)->orWhere('diagnosis', 'like', $term)->orWhere('icd_code', 'like', $term)
                    ->orWhere('sub_category', 'like', $term);
                if ($identity) {
                    $w->orWhere('member_name', 'like', $term)->orWhere('staff_no', 'like', $term);
                }
            });
        }

        return $q;
    }

    public function hasSensitiveFilter(): bool
    {
        return (bool) array_intersect(self::SENSITIVE, array_keys($this->values)) || isset($this->values['q']);
    }

    public static function like(string $s): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);
    }
}
