<?php

namespace App\Portal;

use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\Member;
use Illuminate\Support\Facades\DB;

/**
 * Links claim lines to families (principal employee + dependants) ONLY through explicit principal identifiers chosen by
 * a WAFA admin for the client — never through surnames or similar heuristics:
 *  - members:      claim member number → Active Members list → its principal number (insurer "PRINCIPLE" column);
 *  - staff_suffix: dependants' staff number is "<principal staff number>-<n>" (verified pattern in insurer files);
 *  - members_then_suffix: members list first, then the staff suffix.
 * Lines that cannot be linked keep family_key = null: they still count in every total, but family views leave them out
 * and the admin assessment reports them. Keys are salted hashes so client APIs never expose raw identifiers.
 */
class FamilyLinker
{
    public const SUFFIX = '/^(.+?)-(\d{1,3})$/';

    /** @return array{0:?string,1:?string} [raw principal identifier, role] */
    public static function resolve(string $mode, ?string $memberNo, ?string $staffNo, ?string $relation, array $principalOf): array
    {
        if (in_array($mode, ['members', 'members_then_suffix'], true) && $memberNo !== null && isset($principalOf[$memberNo])) {
            $p = $principalOf[$memberNo];

            return ['M:'.$p, $p === $memberNo ? 'principal' : 'dependent'];
        }
        if (in_array($mode, ['staff_suffix', 'members_then_suffix'], true) && $staffNo !== null && $staffNo !== '') {
            if (preg_match(self::SUFFIX, $staffNo, $m)) {
                return ['S:'.$m[1], 'dependent'];
            }
            // A staff number without suffix is a principal only when the insurer marks the line as the principal.
            if (strtoupper((string) $relation) === 'PRINCIPAL') {
                return ['S:'.$staffNo, 'principal'];
            }
        }

        return [null, null];
    }

    /** member number => principal number, from the published members list. */
    public static function principalMap(int $clientId): array
    {
        return Member::query()->forClient($clientId)->published()->whereNotNull('member_no')->whereNotNull('principal_no')
            ->where('principal_no', '!=', '')->pluck('principal_no', 'member_no')->map(fn ($v) => (string) $v)->all();
    }

    public static function key(int $clientId, string $raw): string
    {
        return substr(hash_hmac('sha256', $clientId.'|'.$raw, (string) config('app.key')), 0, 32);
    }

    /** Recompute family keys for all of the client's claim lines (after a publication or a settings change). */
    public static function rebuild(int $clientId): array
    {
        $client = Client::query()->find($clientId);
        $mode = $client?->family_link ?? 'none';
        if ($mode === 'none') {
            Claim::query()->forClient($clientId)->whereNotNull('family_key')->update(['family_key' => null, 'family_role' => null]);

            return ['mode' => 'none'];
        }
        $principalOf = in_array($mode, ['members', 'members_then_suffix'], true) ? self::principalMap($clientId) : [];
        $groups = [];
        Claim::query()->forClient($clientId)->toBase()->select('member_no', 'staff_no', 'relation')->distinct()->orderBy('staff_no')
            ->get()->each(function ($r) use ($mode, $principalOf, $clientId, &$groups) {
                [$raw, $role] = self::resolve($mode, $r->member_no, $r->staff_no, $r->relation, $principalOf);
                $k = $raw ? self::key($clientId, $raw).'|'.$role : '|';
                $groups[$k][] = [$r->member_no, $r->staff_no, $r->relation];
            });
        DB::transaction(function () use ($clientId, $groups) {
            foreach ($groups as $k => $rows) {
                [$key, $role] = explode('|', $k);
                foreach (array_chunk($rows, 200) as $chunk) {
                    Claim::query()->forClient($clientId)->where(function ($w) use ($chunk) {
                        foreach ($chunk as [$m, $s, $rel]) {
                            $w->orWhere(fn ($x) => self::eq(self::eq(self::eq($x, 'member_no', $m), 'staff_no', $s), 'relation', $rel));
                        }
                    })->update(['family_key' => $key ?: null, 'family_role' => $role ?: null]);
                }
            }
        });

        return ['mode' => $mode, 'groups' => count($groups)];
    }

    protected static function eq($q, string $col, $v)
    {
        return $v === null ? $q->whereNull($col) : $q->where($col, $v);
    }

    /**
     * What a linkage mode would achieve on the client's current published data, without changing anything:
     * linked lines / amount, families, dependants without a resolvable principal. Shown to the admin before enabling.
     */
    public static function assess(int $clientId, string $mode): array
    {
        $principalOf = in_array($mode, ['members', 'members_then_suffix'], true) ? self::principalMap($clientId) : [];
        $rows = Claim::query()->forClient($clientId)->published()->toBase()
            ->selectRaw('member_no, staff_no, relation, COUNT(*) as n, SUM(amount) as total')->groupBy('member_no', 'staff_no', 'relation')->get();
        $out = ['mode' => $mode, 'lines' => 0, 'amount' => 0.0, 'linked_lines' => 0, 'linked_amount' => 0.0, 'families' => 0,
            'families_without_principal' => 0, 'unlinked_people' => 0, 'members_list_size' => count($principalOf)];
        $families = [];
        foreach ($rows as $r) {
            $out['lines'] += (int) $r->n;
            $out['amount'] += (float) $r->total;
            [$raw, $role] = $mode === 'none' ? [null, null] : self::resolve($mode, $r->member_no, $r->staff_no, $r->relation, $principalOf);
            if ($raw === null) {
                $out['unlinked_people']++;

                continue;
            }
            $out['linked_lines'] += (int) $r->n;
            $out['linked_amount'] += (float) $r->total;
            $families[$raw] = ($families[$raw] ?? false) || $role === 'principal';
        }
        $out['families'] = count($families);
        $out['families_without_principal'] = count(array_filter($families, fn ($hasPrincipal) => ! $hasPrincipal));
        $out['amount'] = round($out['amount'], 2);
        $out['linked_amount'] = round($out['linked_amount'], 2);
        $out['coverage_pct'] = $out['lines'] ? round($out['linked_lines'] / $out['lines'] * 100, 1) : 0.0;

        return $out;
    }
}
