<?php

namespace App\Portal;

use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Member;
use App\Models\Portal\ValueMapping;
use Illuminate\Support\Facades\DB;

/**
 * Canonical plans (with annual individual limits), regions and Offline service groups of a client, and the mapping of
 * the raw values found in the insurer's files to them.
 *
 * Rules: raw values are never changed (the canonical value is written to separate DERIVED columns); amounts are never
 * touched; a mapping is applied only when it is APPROVED (by an unambiguous rule or by a WAFA admin); anything else
 * stays unmapped and is reported for review. A plus-tier is never equated with its base tier (A+ ≠ A, B+ ≠ B), and a
 * region is never guessed or invented.
 */
class Catalog
{
    public const KINDS = ['plan' => 'Benefit plan', 'region' => 'Region', 'service' => 'Offline service group'];

    public function __construct(public Client $client) {}

    public static function for(Client|int $client): self
    {
        return new self($client instanceof Client ? $client : Client::query()->findOrFail($client));
    }

    public function configured(): bool
    {
        return ! empty($this->client->catalog['plans']) || ! empty($this->client->catalog['regions']);
    }

    /** @return list<array{code:string,label:string,limit:float|null}> */
    public function plans(): array
    {
        return array_values(array_map(fn ($p) => ['code' => (string) $p['code'], 'label' => (string) ($p['label'] ?? 'Plan '.$p['code']),
            'limit' => isset($p['limit']) && $p['limit'] !== '' ? (float) $p['limit'] : null], $this->client->catalog['plans'] ?? []));
    }

    public function plan(?string $code): ?array
    {
        foreach ($this->plans() as $p) {
            if ($code !== null && $p['code'] === $code) {
                return $p;
            }
        }

        return null;
    }

    /** @return list<string> */
    public function regions(): array
    {
        return array_values(array_map(fn ($r) => (string) (is_array($r) ? $r['name'] : $r), $this->client->catalog['regions'] ?? []));
    }

    /** @return list<string> */
    public function serviceGroups(): array
    {
        return array_values(array_map(fn ($g) => (string) (is_array($g) ? $g['name'] : $g), $this->client->catalog['service_groups'] ?? []));
    }

    /** Uppercase, collapsed whitespace, punctuation removed ("+" kept: it is meaningful in plan tiers). Arabic letters kept. */
    public static function key(?string $raw): string
    {
        $s = mb_strtoupper(trim((string) $raw));
        $s = preg_replace('/[^\p{L}\p{N}+]+/u', ' ', $s);

        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /** Key without spaces and without the client's own name (e.g. "KAZYON - New Giza" → "NEWGIZA"). */
    public function compact(string $key): string
    {
        $own = array_filter(array_unique([self::key($this->client->name), self::key($this->client->slug)]));
        $words = array_filter(explode(' ', $key), fn ($w) => ! in_array($w, $own, true));

        return implode('', $words);
    }

    /**
     * Rule-based suggestion for a raw value: [canonical|null, approved?, note]. Only an unambiguous match is approved
     * automatically; everything else is left for an admin.
     */
    public function suggest(string $kind, string $raw): array
    {
        $key = self::key($raw);
        if ($key === '') {
            return [null, false, 'Empty value'];
        }

        return match ($kind) {
            'plan' => $this->suggestPlan($key),
            'region' => $this->suggestAlias($this->client->catalog['regions'] ?? [], $this->compact($key)),
            'service' => $this->suggestAlias($this->client->catalog['service_groups'] ?? [], $this->compact($key)),
            default => [null, false, 'Unknown kind'],
        };
    }

    protected function suggestPlan(string $key): array
    {
        $codes = array_column($this->plans(), 'code');
        // The tier must be written as a plan tier ("PLAN A+", "A+", "PLAN A"): anything else is not guessed.
        if (preg_match('/^(?:.*\bPLAN\s*)?([A-Z])\s*(\+?)(?:\s+(\d+)\s*K)?$/u', $key, $m) !== 1) {
            return [null, false, 'No explicit plan tier in the value'];
        }
        $code = $m[1].$m[2];
        if (! in_array($code, $codes, true)) {
            return [null, false, "Tier \"$code\" is not a catalog plan"];
        }
        // A limit written in the value must agree with the catalog (e.g. "( 150k )" for A+).
        $limit = $this->plan($code)['limit'];
        if (! empty($m[3]) && $limit !== null && (float) $m[3] * 1000 !== $limit) {
            return [$code, false, "Written limit {$m[3]}K differs from the catalog limit"];
        }

        return [$code, true, 'Explicit plan tier'];
    }

    /** Exact match of the compacted value with a canonical name or one of its approved aliases. */
    protected function suggestAlias(array $entries, string $compact): array
    {
        $hits = [];
        foreach ($entries as $e) {
            $name = (string) (is_array($e) ? $e['name'] : $e);
            $aliases = array_merge([$name], is_array($e) ? ($e['aliases'] ?? []) : []);
            foreach ($aliases as $a) {
                if ($this->compact(self::key($a)) === $compact) {
                    $hits[$name] = true;
                }
            }
        }
        if (count($hits) === 1) {
            return [array_key_first($hits), true, 'Name or approved alias'];
        }

        return [null, false, $hits ? 'Matches several canonical values' : 'No canonical name or approved alias matches'];
    }

    /** Raw values observed in the client's data, per kind: [raw => [claim_lines, members]]. */
    public function observed(string $kind): array
    {
        $out = [];
        $add = function ($rows, int $slot) use (&$out) {
            foreach ($rows as $r) {
                if ($r->v === null || trim((string) $r->v) === '') {
                    continue;
                }
                $out[(string) $r->v] ??= [0, 0];
                $out[(string) $r->v][$slot] += (int) $r->n;
            }
        };
        $claims = fn (string $col) => Claim::query()->forClient($this->client->id)->published()->where('is_estimate', false)->toBase()
            ->selectRaw("$col as v, COUNT(*) as n")->groupBy($col)->get();
        $members = fn (string $col) => Member::query()->forClient($this->client->id)->published()->toBase()
            ->selectRaw("$col as v, COUNT(*) as n")->groupBy($col)->get();
        match ($kind) {
            'plan' => [$add($claims('plan'), 0), $add($members('plan'), 1)],
            'region' => [$add($members('branch'), 1), $add($claims('source_region'), 0)],
            'service' => $add($claims('sub_category'), 0),
        };

        return $out;
    }

    /**
     * Records every observed value in the mapping table. New values get the rule suggestion (approved only when
     * unambiguous); existing admin decisions are never overwritten. Counts are refreshed. Returns the summary.
     */
    public function sync(): array
    {
        if (! $this->configured()) {
            return $this->summary();
        }
        foreach (array_keys(self::KINDS) as $kind) {
            $byKey = [];
            foreach ($this->observed($kind) as $raw => [$lines, $members]) {
                $k = mb_substr(self::key($raw), 0, 190);
                $byKey[$k] ??= ['raw' => $raw, 'lines' => 0, 'members' => 0];
                $byKey[$k]['lines'] += $lines;
                $byKey[$k]['members'] += $members;
            }
            $existing = ValueMapping::query()->where('client_id', $this->client->id)->where('kind', $kind)->get()->keyBy('source_key');
            foreach ($byKey as $k => $o) {
                if ($k === '') {
                    continue;
                }
                $m = $existing[$k] ?? null;
                if (! $m) {
                    [$canonical, $ok, $note] = $this->suggest($kind, $o['raw']);
                    ValueMapping::query()->create(['client_id' => $this->client->id, 'kind' => $kind, 'source_key' => $k,
                        'source_value' => mb_substr($o['raw'], 0, 190), 'canonical' => $ok ? $canonical : null, 'suggested' => $canonical,
                        'status' => $ok ? 'approved' : 'review', 'origin' => 'rule', 'approved_at' => $ok ? now() : null,
                        'claim_lines' => $o['lines'], 'members' => $o['members'], 'notes' => $note]);
                } else {
                    $m->forceFill(['claim_lines' => $o['lines'], 'members' => $o['members']]);
                    // A value still awaiting review that no admin has decided is re-checked against the (possibly extended)
                    // rules, e.g. after an owner-confirmed alias was added. Admin decisions are never touched.
                    if ($m->origin === 'rule' && $m->status === 'review') {
                        [$canonical, $ok, $note] = $this->suggest($kind, $m->source_value);
                        if ($ok) {
                            $m->forceFill(['canonical' => $canonical, 'suggested' => $canonical, 'status' => 'approved', 'approved_at' => now(), 'notes' => $note]);
                        }
                    }
                    $m->save();
                }
            }
            // Values no longer present keep their decision (they may come back) but show zero counts.
            ValueMapping::query()->where('client_id', $this->client->id)->where('kind', $kind)->whereNotIn('source_key', array_keys($byKey) ?: [''])
                ->update(['claim_lines' => 0, 'members' => 0]);
        }

        return $this->summary();
    }

    /** @return array<string, array{canonical: ?string}> approved mapping per source key */
    protected function approved(string $kind): array
    {
        return ValueMapping::query()->where('client_id', $this->client->id)->where('kind', $kind)->where('status', 'approved')
            ->whereNotNull('canonical')->pluck('canonical', 'source_key')->all();
    }

    /** Canonical value for a raw value (approved mappings only), else null. */
    public function canonical(string $kind, ?string $raw, ?array $approved = null): ?string
    {
        $approved ??= $this->approved($kind);
        $c = $approved[self::key($raw)] ?? null;
        $valid = match ($kind) {
            'plan' => array_column($this->plans(), 'code'), 'region' => $this->regions(), default => $this->serviceGroups(),
        };

        return $c !== null && in_array($c, $valid, true) ? $c : null;
    }

    /** Service group of each sub-category (approved mappings only): [raw sub-category => group]. */
    public function serviceMap(): array
    {
        $approved = $this->approved('service');
        $out = [];
        foreach (array_keys($this->observed('service')) as $raw) {
            if ($g = $this->canonical('service', $raw, $approved)) {
                $out[$raw] = $g;
            }
        }

        return $out;
    }

    /**
     * Rewrites the DERIVED columns (plan_label / plan_code / region / region_source) of all the client's rows from the
     * approved mappings. Never changes amounts, source values, publication state or anything else. Idempotent.
     */
    public function rebuild(): array
    {
        $cid = $this->client->id;
        DB::transaction(function () use ($cid) {
            $plans = $this->approved('plan');
            $regions = $this->approved('region');
            $labels = array_column($this->plans(), 'label', 'code');

            foreach ([Claim::class, Member::class] as $model) {
                $model::query()->where('client_id', $cid)->update(['plan_label' => DB::raw('plan'), 'plan_code' => null]);
                $values = $model::query()->where('client_id', $cid)->whereNotNull('plan')->distinct()->pluck('plan');
                foreach ($values as $raw) {
                    if ($code = $this->canonical('plan', $raw, $plans)) {
                        $model::query()->where('client_id', $cid)->where('plan', $raw)->update(['plan_label' => $labels[$code] ?? 'Plan '.$code, 'plan_code' => $code]);
                    }
                }
            }

            // Members: region from the Active Members "branch / reference" value (approved mappings only).
            Member::query()->where('client_id', $cid)->update(['region' => null]);
            foreach (Member::query()->where('client_id', $cid)->whereNotNull('branch')->distinct()->pluck('branch') as $raw) {
                if ($r = $this->canonical('region', $raw, $regions)) {
                    Member::query()->where('client_id', $cid)->where('branch', $raw)->update(['region' => $r]);
                }
            }

            // Claims: (1) the exact membership number in the published Active Members list, with exactly one region.
            Claim::query()->where('client_id', $cid)->update(['region' => null, 'region_source' => null]);
            $byMember = Member::query()->forClient($cid)->published()->whereNotNull('member_no')->where('member_no', '!=', '')->toBase()
                ->selectRaw('member_no, MIN(region) as r, COUNT(*) as n, SUM(CASE WHEN region IS NULL THEN 1 ELSE 0 END) as unmapped, COUNT(DISTINCT region) as d')
                ->groupBy('member_no')->get()->filter(fn ($m) => $m->r !== null && (int) $m->unmapped === 0 && (int) $m->d === 1)
                ->groupBy('r');
            foreach ($byMember as $region => $rows) {
                foreach ($rows->pluck('member_no')->chunk(500) as $chunk) {
                    Claim::query()->where('client_id', $cid)->whereIn('member_no', $chunk->all())->update(['region' => $region, 'region_source' => 'member']);
                }
            }
            // (2) Exact staff / employee number (the Excel text marker "'" removed), current list, exactly one region.
            // (3) Exact membership number, then exact staff number, in an OLDER Active Members snapshot (e.g. a member who
            // has since left), exactly one region. Each line is updated at most once: only lines still without a region.
            $current = Member::query()->forClient($cid)->published()->toBase()->get(['member_no', 'staff_no', 'region']);
            $history = Member::query()->forClient($cid)->where('published', false)
                ->whereIn('batch_id', ImportBatch::query()->forClient($cid)->where('type', 'members')->where('status', 'superseded')->select('id'))
                ->toBase()->get(['member_no', 'staff_no', 'region']);
            $this->linkBy($cid, $current, 'staff_no', 'staff');
            $this->linkBy($cid, $history, 'member_no', 'history');
            $this->linkBy($cid, $history, 'staff_no', 'history');
            // (4) V5.1: a line still without a region takes the region / branch written on that same line of the insurer
            // file (approved mappings only). It is the line's own value, never inferred from names or other people.
            $byRaw = [];
            foreach (Claim::query()->where('client_id', $cid)->whereNull('region')->whereNotNull('source_region')->distinct()->pluck('source_region') as $raw) {
                if ($r = $this->canonical('region', $raw, $regions)) {
                    $byRaw[$r][] = $raw;
                }
            }
            foreach ($byRaw as $region => $raws) {
                Claim::query()->where('client_id', $cid)->whereNull('region')->whereIn('source_region', $raws)
                    ->update(['region' => $region, 'region_source' => 'file']);
            }
            // (5) A line without its own match inherits the region of its verified family, only when every member-matched
            // line of that family carries one and the same region (never a guess between regions).
            if (($this->client->catalog['region_via_family'] ?? false) && $this->client->familyEnabled()) {
                $fam = Claim::query()->where('client_id', $cid)->whereIn('region_source', ['member', 'staff', 'history', 'file'])->whereNotNull('family_key')->toBase()
                    ->selectRaw('family_key, MIN(region) as r, COUNT(DISTINCT region) as d')->groupBy('family_key')->get()
                    ->filter(fn ($f) => (int) $f->d === 1)->groupBy('r');
                foreach ($fam as $region => $rows) {
                    foreach ($rows->pluck('family_key')->chunk(500) as $chunk) {
                        Claim::query()->where('client_id', $cid)->whereNull('region')->whereIn('family_key', $chunk->all())
                            ->update(['region' => $region, 'region_source' => 'family']);
                    }
                }
            }
        });

        return $this->summary();
    }

    /** An identifier as written in an insurer file, without the Excel text marker and surrounding blanks. */
    public static function cleanId(?string $v): string
    {
        return trim((string) $v, " \t\n\r\0\x0B'\"");
    }

    /**
     * Gives lines still without a region the region of member rows with the same exact identifier, only when every such
     * row maps to one and the same region (an unmapped or conflicting row blocks the link).
     */
    protected function linkBy(int $cid, $rows, string $col, string $source): void
    {
        $map = [];
        foreach ($rows as $r) {
            $id = self::cleanId($r->{$col});
            if ($id === '') {
                continue;
            }
            $map[$id][] = $r->region;
        }
        $ok = [];
        foreach ($map as $id => $regions) {
            $u = array_unique($regions);
            if (count($u) === 1 && $u[0] !== null) {
                $ok[$id] = $u[0];
            }
        }
        if (! $ok) {
            return;
        }
        $by = [];
        foreach (Claim::query()->where('client_id', $cid)->whereNull('region')->whereNotNull($col)->distinct()->pluck($col) as $raw) {
            if (isset($ok[self::cleanId($raw)])) {
                $by[$ok[self::cleanId($raw)]][] = $raw;
            }
        }
        foreach ($by as $region => $raws) {
            foreach (array_chunk($raws, 500) as $chunk) {
                // Never for a line whose membership number IS in the current list: step (1) either linked it or left it
                // unmapped as ambiguous, and a second identifier must not overrule that.
                Claim::query()->where('client_id', $cid)->whereNull('region')->whereIn($col, $chunk)
                    ->where(fn ($q) => $q->whereNull('member_no')->orWhereNotIn('member_no', Member::query()->forClient($cid)->published()->whereNotNull('member_no')->select('member_no')))
                    ->update(['region' => $region, 'region_source' => $source]);
            }
        }
    }

    /**
     * Approves an owner-confirmed mapping of one observed raw value to a canonical value (e.g. a plan name variant to
     * Plan B). The raw value stays as written in the data; only the mapping row changes (derived columns follow on the
     * next rebuild). Returns false for an unknown canonical value or a value never observed.
     */
    public function approve(string $kind, string $canonical, string $raw): bool
    {
        $valid = match ($kind) {
            'plan' => array_column($this->plans(), 'code'), 'region' => $this->regions(), 'service' => $this->serviceGroups(), default => [],
        };
        if (! in_array($canonical, $valid, true)) {
            return false;
        }
        $this->sync();
        $m = ValueMapping::query()->where('client_id', $this->client->id)->where('kind', $kind)->where('source_key', mb_substr(self::key($raw), 0, 190))->first();
        if (! $m) {
            return false;
        }
        $m->forceFill(['canonical' => $canonical, 'status' => 'approved', 'origin' => 'release', 'approved_at' => now(),
            'notes' => 'Owner-confirmed mapping'])->save();

        return true;
    }

    /**
     * Adds an owner-confirmed alias to a canonical region or service group (e.g. "HO" for "HQ") and re-checks the values
     * awaiting review. Returns false when the canonical value does not exist.
     */
    public function addAlias(string $kind, string $canonical, string $alias): bool
    {
        $slot = ['region' => 'regions', 'service' => 'service_groups'][$kind] ?? null;
        $catalog = $this->client->catalog ?? [];
        if (! $slot || trim($alias) === '') {
            return false;
        }
        $found = false;
        foreach ($catalog[$slot] ?? [] as $i => $e) {
            $name = (string) (is_array($e) ? $e['name'] : $e);
            if ($name === $canonical) {
                $e = is_array($e) ? $e : ['name' => $name, 'aliases' => []];
                $e['aliases'] = array_values(array_unique(array_merge($e['aliases'] ?? [], [trim($alias)])));
                $catalog[$slot][$i] = $e;
                $found = true;
            }
        }
        if ($found) {
            $this->client->forceFill(['catalog' => $catalog])->save();
        }

        return $found;
    }

    /** Rows without a derived plan label show the source plan (clients without a catalog, freshly staged rows). */
    public static function fillDefaults(int $clientId): void
    {
        foreach ([Claim::class, Member::class] as $model) {
            $model::query()->where('client_id', $clientId)->whereNull('plan_label')->whereNotNull('plan')->update(['plan_label' => DB::raw('plan')]);
        }
    }

    /** sync() then rebuild(): the one call made after every publication, rollback or mapping change. */
    public static function refresh(int $clientId, ?string $reason = null, ?int $adminId = null): ?array
    {
        $c = self::for($clientId);
        if (! $c->configured()) {
            self::fillDefaults($clientId);

            return null;
        }
        $c->sync();
        $summary = $c->rebuild();
        AuditLog::record('catalog.rebuilt', $clientId, ['reason' => $reason, 'admin' => $adminId, 'review' => $summary['review']]);

        return $summary;
    }

    /** Mapped / unmapped counts (aggregates only), for Admin and for the import validation summary. */
    public function summary(): array
    {
        $cid = $this->client->id;
        $claims = fn () => Claim::query()->forClient($cid)->published()->where('is_estimate', false)->toBase();
        $members = fn () => Member::query()->forClient($cid)->published()->toBase();
        $amount = fn ($q) => round((float) $q->sum('amount'), 2);
        $total = $claims()->count();
        $mappings = ValueMapping::query()->where('client_id', $cid)->get()->groupBy('kind');
        $review = [];
        foreach (array_keys(self::KINDS) as $k) {
            $review[$k] = ($mappings[$k] ?? collect())->where('status', 'review')->filter(fn ($m) => $m->claim_lines + $m->members > 0)->count();
        }

        return [
            'configured' => $this->configured(),
            'review' => $review,
            'claims' => [
                'lines' => $total,
                'plan_mapped' => $claims()->whereNotNull('plan_code')->count(),
                'plan_unmapped' => $claims()->whereNull('plan_code')->count(),
                'region_member' => $claims()->where('region_source', 'member')->count(),
                'region_staff' => $claims()->where('region_source', 'staff')->count(),
                'region_history' => $claims()->where('region_source', 'history')->count(),
                'region_file' => $claims()->where('region_source', 'file')->count(),
                'region_family' => $claims()->where('region_source', 'family')->count(),
                'region_unlinked' => $claims()->whereNull('region')->count(),
                'amount' => $amount($claims()),
                'amount_region_linked' => $amount($claims()->whereNotNull('region')),
                'by_region' => $claims()->whereNotNull('region')->selectRaw('region, COUNT(*) as n, SUM(amount) as s')->groupBy('region')->orderBy('region')->get()
                    ->map(fn ($r) => ['region' => $r->region, 'lines' => (int) $r->n, 'amount' => round((float) $r->s, 2)])->all(),
                'by_plan' => $claims()->selectRaw('plan_code, COUNT(*) as n, SUM(amount) as s')->groupBy('plan_code')->orderBy('plan_code')->get()
                    ->map(fn ($r) => ['plan' => $r->plan_code, 'lines' => (int) $r->n, 'amount' => round((float) $r->s, 2)])->all(),
            ],
            'members' => [
                'rows' => $members()->count(),
                'plan_mapped' => $members()->whereNotNull('plan_code')->count(),
                'region_mapped' => $members()->whereNotNull('region')->count(),
                'by_region' => $members()->whereNotNull('region')->selectRaw('region, COUNT(*) as n')->groupBy('region')->orderBy('region')->pluck('n', 'region')->map(fn ($n) => (int) $n)->all(),
            ],
        ];
    }

    /**
     * Validation summary for a STAGED batch before it is accepted: how many of its rows map to a canonical plan /
     * region / service group under the current approved mappings, and which raw values are still unmapped.
     */
    public function stagedSummary(int $batchId, string $type): array
    {
        if (! $this->configured()) {
            return [];
        }
        $model = $type === 'members' ? Member::class : Claim::class;
        $cols = $type === 'members' ? ['plan' => 'plan', 'region' => 'branch'] : ['plan' => 'plan', 'service' => 'sub_category'];
        $out = [];
        foreach ($cols as $kind => $col) {
            $approved = $this->approved($kind);
            $mapped = 0;
            $unmapped = [];
            foreach ($model::query()->where('batch_id', $batchId)->toBase()->selectRaw("$col as v, COUNT(*) as n")->groupBy($col)->get() as $r) {
                if ($this->canonical($kind, $r->v, $approved)) {
                    $mapped += (int) $r->n;
                } else {
                    $unmapped[(string) ($r->v ?? '(blank)')] = (int) $r->n;
                }
            }
            arsort($unmapped);
            $out[$kind] = ['mapped' => $mapped, 'unmapped' => array_sum($unmapped), 'values' => array_slice($unmapped, 0, 15, true)];
        }

        return $out;
    }

    /** Applies a preset catalog from config (only when the client has none, unless $force). */
    public function applyPreset(string $preset, bool $force = false): bool
    {
        $p = config("portal.catalog_presets.$preset");
        if (! is_array($p) || ($this->configured() && ! $force)) {
            return false;
        }
        $this->client->forceFill(['catalog' => $p])->save();

        return true;
    }
}
