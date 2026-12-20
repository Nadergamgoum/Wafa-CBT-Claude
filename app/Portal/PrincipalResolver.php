<?php

namespace App\Portal;

use App\Models\Portal\Claim;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Member;

/**
 * Principal employee name for a consumption family whose principal has no claim line (so the consumption data alone
 * does not name them). Exact identifiers only — never name similarity — in this order:
 *   1. explicit principal identifiers (a dependant's principal number in the members list);
 *   2. current Active Members list;
 *   3. earlier (superseded) Active Members snapshots;
 *   4. verified principal fields in the consumption workbook (a principal-role line of the family);
 *   5. staff-number family linkage (dependant "12345-1" → the single PRINCIPAL whose staff number is "12345").
 * Families that stay unresolved get a neutral family reference ("Family 7F3A-91C2"), never a guessed name.
 */
class PrincipalResolver
{
    /** @var array<string, array{name:?string, source:string}> */
    protected array $cache = [];

    public function __construct(protected int $clientId) {}

    public static function reference(string $familyKey): string
    {
        $k = strtoupper(substr($familyKey, 0, 8));

        return substr($k, 0, 4).'-'.substr($k, 4, 4);
    }

    /** @return array{name:?string, source:string} source: claims|members|history|staff|unresolved */
    public function resolve(string $familyKey): array
    {
        if (isset($this->cache[$familyKey])) {
            return $this->cache[$familyKey];
        }
        $lines = Claim::query()->forClient($this->clientId)->published()->where('family_key', $familyKey)->toBase()
            ->selectRaw('member_no, staff_no, MAX(member_name) as name, MAX(family_role) as role')->groupBy('member_no', 'staff_no')->get();
        $principal = $lines->firstWhere('role', 'principal');
        if ($principal && trim((string) $principal->name) !== '') {
            return $this->cache[$familyKey] = ['name' => $principal->name, 'source' => 'claims'];
        }
        $memberNos = $lines->pluck('member_no')->filter()->map(fn ($v) => Catalog::cleanId($v))->unique()->values()->all();
        $staffNos = $lines->pluck('staff_no')->filter()->map(fn ($v) => Catalog::cleanId($v))->unique()->values()->all();

        foreach (['members' => true, 'history' => false] as $source => $current) {
            if ($name = $this->viaPrincipalNo($memberNos, $current)) {
                return $this->cache[$familyKey] = ['name' => $name, 'source' => $source];
            }
        }
        foreach (['members' => true, 'history' => false] as $source => $current) {
            if ($name = $this->viaStaff($staffNos, $current)) {
                return $this->cache[$familyKey] = ['name' => $name, 'source' => 'staff'];
            }
        }

        return $this->cache[$familyKey] = ['name' => null, 'source' => 'unresolved'];
    }

    protected function snapshot(bool $current)
    {
        $q = Member::query()->forClient($this->clientId);

        return $current ? $q->published()
            : $q->where('published', false)->whereIn('batch_id', ImportBatch::query()->forClient($this->clientId)->where('type', 'members')->where('status', 'superseded')->select('id'));
    }

    /** A dependant's principal number → that principal's row (exactly one distinct name). */
    protected function viaPrincipalNo(array $memberNos, bool $current): ?string
    {
        if (! $memberNos) {
            return null;
        }
        $principalNos = $this->snapshot($current)->whereIn('member_no', $this->variants($memberNos))->whereNotNull('principal_no')
            ->pluck('principal_no')->map(fn ($v) => Catalog::cleanId($v))->filter()->unique()->values();
        if ($principalNos->count() !== 1) {
            return null;
        }
        $names = $this->snapshot($current)->whereIn('member_no', $this->variants([$principalNos[0]]))->whereNotNull('name')
            ->pluck('name')->map(fn ($n) => trim($n))->filter()->unique()->values();

        return $names->count() === 1 ? $names[0] : null;
    }

    /** "12345-2" → the single PRINCIPAL whose staff number is exactly "12345". */
    protected function viaStaff(array $staffNos, bool $current): ?string
    {
        $bases = collect($staffNos)->map(fn ($s) => preg_match(FamilyLinker::SUFFIX, $s, $m) ? $m[1] : $s)->unique()->values();
        if ($bases->count() !== 1) {
            return null;
        }
        $names = $this->snapshot($current)->whereIn('staff_no', $this->variants([$bases[0]]))->whereRaw('UPPER(relation) = ?', ['PRINCIPAL'])
            ->pluck('name')->map(fn ($n) => trim((string) $n))->filter()->unique()->values();

        return $names->count() === 1 ? $names[0] : null;
    }

    /** Stored identifiers may carry the spreadsheet text marker ("'12345"); match both forms exactly. */
    protected function variants(array $ids): array
    {
        return collect($ids)->flatMap(fn ($v) => [$v, "'".$v, $v."'", "'".$v."'"])->unique()->values()->all();
    }

    /** Coverage summary for WAFA Admin: how principal names are obtained across all families. */
    public function coverage(): array
    {
        $keys = Claim::query()->forClient($this->clientId)->published()->whereNotNull('family_key')->distinct()->pluck('family_key');
        $named = Claim::query()->forClient($this->clientId)->published()->whereNotNull('family_key')->where('family_role', 'principal')
            ->whereNotNull('member_name')->where('member_name', '!=', '')->distinct()->pluck('family_key')->flip();
        $out = ['families' => $keys->count(), 'claims' => 0, 'members' => 0, 'history' => 0, 'staff' => 0, 'unresolved' => 0];
        foreach ($keys as $k) {
            $out[isset($named[$k]) ? 'claims' : $this->resolve($k)['source']]++;
        }

        return $out;
    }
}
