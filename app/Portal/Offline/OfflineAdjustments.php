<?php

namespace App\Portal\Offline;

use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\OfflineAdjustment;
use App\Models\Portal\Period;
use App\Portal\Catalog;
use App\Portal\FamilyLinker;
use App\Portal\InsuranceMonths;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Offline Adjustment Builder workflow: draft → preview → (approved strategy) calculate → approve → publish.
 * Estimates are stored as separate claim lines (is_estimate = true) under an internal batch; actual lines are
 * never modified. Without a registered strategy the workflow stops at "awaiting calculation-rule configuration".
 */
class OfflineAdjustments
{
    /** @return array<string, class-string<Strategy>> */
    public static function strategies(): array
    {
        return array_filter((array) config('portal.offline_strategies', []), fn ($c) => is_string($c) && is_subclass_of($c, Strategy::class));
    }

    public static function strategy(?string $key): ?Strategy
    {
        $class = $key ? (self::strategies()[$key] ?? null) : null;

        return $class ? app($class) : null;
    }

    /** Affected ACTUAL published lines: the policy's selected months + the adjustment criteria (incl. inactive members). */
    public static function baseQuery(OfflineAdjustment $adj): Builder
    {
        $q = Claim::query()->forClient($adj->client_id)->published()->actual()->where('period_id', $adj->period_id)
            ->whereIn('month_index', $adj->monthList() ?: [0]);
        foreach (OfflineAdjustment::CRITERIA as $key => $col) {
            $v = $adj->criteria[$key] ?? null;
            if (is_array($v) ? $v !== [] : ($v !== null && $v !== '')) {
                is_array($v) ? $q->whereIn($col, $v) : $q->where($col, $v);
            }
        }

        return $q;
    }

    public static function intendedImpact(OfflineAdjustment $adj, float $base): float
    {
        return round($adj->method === 'percentage' ? $base * (float) $adj->value / 100 : (float) $adj->value, 2);
    }

    /** Preview: what the request targets and its intended financial impact. Never writes estimate rows. */
    public static function preview(OfflineAdjustment $adj): array
    {
        if ($adj->method === 'percentage' && ((float) $adj->value <= 0 || (float) $adj->value > 1000)) {
            throw new RuntimeException('Enter a percentage greater than 0.');
        }
        if ($adj->method === 'fixed' && (float) $adj->value <= 0) {
            throw new RuntimeException('Enter an amount greater than 0.');
        }
        $policy = Period::query()->findOrFail($adj->period_id);
        $valid = array_column($policy->months(), 'index');
        if (! $adj->monthList() || array_diff($adj->monthList(), $valid)) {
            throw new RuntimeException('Select insurance months within the policy coverage.');
        }
        $q = self::baseQuery($adj);
        $row = (clone $q)->toBase()->selectRaw('COUNT(*) as n, COALESCE(SUM(amount),0) as total, COUNT(DISTINCT COALESCE(member_no, staff_no, \'\')) as members')->first();
        $base = round((float) $row->total, 2);
        $strategy = self::strategy($adj->strategy);
        $eligibility = null;
        if ($strategy && method_exists($strategy, 'guard')) {
            $strategy::guard($adj);
        }
        // A rule may define its own percentage base (V4: all actual consumption of the selected months).
        $pctBase = $strategy && method_exists($strategy, 'percentageBase') ? $strategy->percentageBase($adj) : $base;
        if ($strategy && method_exists($strategy, 'eligibility')) {
            $e = $strategy->eligibility($adj, $q);
            $eligibility = ['rule' => $e['rule'], 'counts' => $e['counts'], 'service_groups' => $e['service_groups'], 'sub_categories' => $e['sub_categories'],
                'people' => array_values(array_slice($e['people'], 0, 500))];
        }
        $bySub = (clone $q)->toBase()->selectRaw("COALESCE(sub_category, '(none)') as label, COUNT(*) as n, SUM(amount) as total")
            ->groupByRaw("COALESCE(sub_category, '(none)')")->orderByDesc('total')->limit(30)->get()
            ->map(fn ($r) => ['label' => $r->label, 'lines' => (int) $r->n, 'total' => round((float) $r->total, 2)])->all();
        $byMonth = (clone $q)->toBase()->selectRaw('month_index as m, COUNT(*) as n, SUM(amount) as total')->groupBy('month_index')->orderBy('month_index')->get()
            ->map(fn ($r) => ['month' => (int) $r->m, 'lines' => (int) $r->n, 'total' => round((float) $r->total, 2)])->all();
        $existing = Claim::query()->forClient($adj->client_id)->published()->where('is_estimate', true)->where('period_id', $adj->period_id)
            ->whereIn('month_index', $adj->monthList())->where('offline_adjustment_id', '!=', $adj->id)->sum('amount');
        $span = InsuranceMonths::span($policy->months(), $adj->monthList());
        $preview = [
            'lines' => (int) $row->n, 'members' => (int) $row->members, 'base_amount' => $base,
            'percentage_base' => round($pctBase, 2),
            'intended_impact' => $pctBase > 0 || $adj->method === 'fixed' ? self::intendedImpact($adj, $pctBase) : 0.0,
            'after_amount' => round($base + self::intendedImpact($adj, $pctBase), 2),
            'eligibility' => $eligibility,
            'other_published_estimates' => round((float) $existing, 2),
            'by_sub_category' => $bySub, 'by_month' => $byMonth, 'span' => $span,
            'base_fingerprint' => self::fingerprint($q), 'at' => now()->toIso8601String(),
        ];
        $adj->update(['preview' => $preview, 'calculation' => null, 'approved_by' => null, 'approved_at' => null,
            'status' => $strategy ? 'draft' : 'awaiting_rule']);
        AuditLog::record('offline.previewed', $adj->client_id, ['adjustment' => $adj->id, 'lines' => $preview['lines'], 'strategy' => $adj->strategy]);

        return $preview;
    }

    protected static function fingerprint(Builder $q): string
    {
        $r = (clone $q)->toBase()->selectRaw('COUNT(*) as n, COALESCE(SUM(amount),0) as t, COALESCE(MAX(id),0) as mx')->first();

        return sha1($r->n.'|'.number_format((float) $r->t, 2, '.', '').'|'.$r->mx);
    }

    /** Dry-run allocation with the approved strategy; verifies the allocation adds up to the intended impact. */
    public static function calculate(OfflineAdjustment $adj): array
    {
        $strategy = self::strategy($adj->strategy);
        if (! $strategy) {
            $adj->update(['status' => 'awaiting_rule']);
            throw new RuntimeException('No approved calculation rule is configured for Offline consumption. The request is saved as a draft awaiting calculation-rule configuration.');
        }
        $preview = self::preview($adj);
        $rows = self::allocation($adj, $strategy, $preview['intended_impact']);
        $sum = round(array_sum(array_column($rows, 'amount')), 2);
        $report = method_exists($strategy, 'report') ? $strategy->report() : [];
        $unallocated = round((float) ($report['unallocated'] ?? 0), 2);
        if (abs($sum + $unallocated - $preview['intended_impact']) > 0.05) {
            throw new RuntimeException('The calculation rule allocated '.number_format($sum, 2).' instead of '.number_format($preview['intended_impact'], 2).'. Not saved.');
        }
        $bySub = [];
        foreach ($rows as $r) {
            $k = $r['sub_category'] ?? '(none)';
            $bySub[$k] = round(($bySub[$k] ?? 0) + $r['amount'], 2);
        }
        arsort($bySub);
        $calc = ['strategy' => $adj->strategy, 'strategy_label' => $strategy->label(), 'rows' => count($rows), 'total' => $sum,
            'members' => count(array_unique(array_map(fn ($r) => ($r['member_no'] ?? '').'|'.($r['staff_no'] ?? ''), $rows))),
            'by_sub_category' => $bySub, 'base_fingerprint' => $preview['base_fingerprint'], 'at' => now()->toIso8601String(),
            'unallocated' => $unallocated, 'blocked' => $unallocated > 0, 'report' => $report];
        $adj->update(['calculation' => $calc, 'status' => 'calculated']);
        AuditLog::record('offline.calculated', $adj->client_id, ['adjustment' => $adj->id, 'rows' => $calc['rows'], 'strategy' => $adj->strategy]);

        return $calc;
    }

    /** @return list<array<string, mixed>> */
    protected static function allocation(OfflineAdjustment $adj, Strategy $strategy, float $impact): array
    {
        $months = collect(Period::query()->findOrFail($adj->period_id)->months())->keyBy('index');
        $out = [];
        foreach ($strategy->allocate($adj, self::baseQuery($adj), $impact) as $r) {
            $mi = (int) ($r['month_index'] ?? 0);
            if (! in_array($mi, $adj->monthList(), true) || ! isset($r['amount']) || ! is_numeric($r['amount'])) {
                throw new RuntimeException('The calculation rule returned a row outside the selected months or without an amount.');
            }
            $date = (string) ($r['claim_date'] ?? $months[$mi]['end']);
            if ($date < $months[$mi]['start'] || $date > $months[$mi]['end']) {
                throw new RuntimeException('The calculation rule returned a date outside its insurance month.');
            }
            $out[] = array_intersect_key($r, array_flip(['member_no', 'staff_no', 'member_name', 'relation', 'gender', 'plan', 'class',
                'coverage_code', 'sub_category', 'medical_category', 'member_status', 'estimate_of_claim_id'])) + ['claim_date' => $date, 'month_index' => $mi, 'amount' => round((float) $r['amount'], 2)];
        }

        return $out;
    }

    public static function approve(OfflineAdjustment $adj, ?int $adminId): void
    {
        if ($adj->status !== 'calculated' || ! $adj->calculation) {
            throw new RuntimeException('Only a calculated adjustment can be approved.');
        }
        if (! empty($adj->calculation['blocked'])) {
            throw new RuntimeException('EGP '.number_format((float) $adj->calculation['unallocated'], 2).' could not be allocated within the annual individual limits. Change the amount, months or services and recalculate.');
        }
        $adj->update(['status' => 'approved', 'approved_by' => $adminId, 'approved_at' => now()]);
        AuditLog::record('offline.approved', $adj->client_id, ['adjustment' => $adj->id, 'strategy' => $adj->strategy]);
    }

    /** Atomic publication of the approved estimate rows. Refused when the underlying actual data changed since calculation. */
    public static function publish(OfflineAdjustment $adj, ?int $adminId): void
    {
        $strategy = self::strategy($adj->strategy);
        if ($adj->status !== 'approved' || ! $strategy) {
            throw new RuntimeException('Only an approved adjustment with a configured calculation rule can be published.');
        }
        if (self::fingerprint(self::baseQuery($adj)) !== ($adj->calculation['base_fingerprint'] ?? null)) {
            $adj->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);
            throw new RuntimeException('The actual consumption of these months changed since the calculation. Recalculate and approve again.');
        }
        $impact = (float) ($adj->preview['intended_impact'] ?? 0);
        $replaces = (int) ($adj->criteria['replaces'] ?? 0);
        $old = $replaces ? OfflineAdjustment::query()->forClient($adj->client_id)->whereKey($replaces)->where('status', 'published')->first() : null;
        $rows = self::allocation($adj, $strategy, $impact);
        if (abs(round(array_sum(array_column($rows, 'amount')), 2) - $impact) > 0.05) {
            throw new RuntimeException('The allocation no longer adds up to the approved amount. Recalculate and approve again.');
        }
        DB::transaction(function () use ($adj, $rows, $adminId, $old) {
            if ($old) {
                // Replacement: the previous adjustment is withdrawn from the portal in the same transaction (kept for history).
                Claim::query()->where('offline_adjustment_id', $old->id)->update(['published' => false]);
                ImportBatch::query()->whereKey($old->batch_id)->update(['status' => 'rolled_back', 'rolled_back_at' => now()]);
                $old->update(['status' => 'unpublished']);
                AuditLog::record('offline.replaced', $adj->client_id, ['adjustment' => $old->id, 'by' => $adj->id]);
            }
            $batch = ImportBatch::create(['client_id' => $adj->client_id, 'period_id' => $adj->period_id, 'type' => 'offline', 'import_mode' => 'incremental',
                'status' => 'published', 'original_name' => null, 'months' => $adj->monthList(), 'created_by' => $adminId, 'published_by' => $adminId,
                'published_at' => now(), 'stats' => ['adjustment' => $adj->id, 'rows' => count($rows), 'amount' => round(array_sum(array_column($rows, 'amount')), 2)]]);
            $now = now();
            foreach (array_chunk($rows, 500) as $i => $chunk) {
                Claim::query()->insert(array_map(fn ($r) => array_merge(array_fill_keys(['member_no', 'staff_no', 'member_name', 'relation', 'gender', 'plan', 'class',
                    'coverage_code', 'sub_category', 'medical_category', 'member_status', 'estimate_of_claim_id'], null), $r, [
                        'client_id' => $adj->client_id, 'batch_id' => $batch->id, 'period_id' => $adj->period_id, 'published' => true, 'is_estimate' => true,
                        'offline_adjustment_id' => $adj->id, 'row_hash' => sha1('offline|'.$adj->id.'|'.json_encode($r)), 'created_at' => $now, 'updated_at' => $now,
                    ]), $chunk));
            }
            $adj->update(['status' => 'published', 'batch_id' => $batch->id, 'published_by' => $adminId, 'published_at' => now()]);
        });
        FamilyLinker::rebuild($adj->client_id);
        Catalog::refresh($adj->client_id, 'offline');
        AuditLog::record('offline.published', $adj->client_id, ['adjustment' => $adj->id, 'rows' => count($rows), 'strategy' => $adj->strategy]);
    }

    /** Withdraw published estimates from the portal (rows kept for history). */
    public static function unpublish(OfflineAdjustment $adj): void
    {
        if (! in_array($adj->status, ['published', 'superseded'], true)) {
            throw new RuntimeException('Only a published adjustment can be unpublished.');
        }
        DB::transaction(function () use ($adj) {
            Claim::query()->where('offline_adjustment_id', $adj->id)->update(['published' => false]);
            ImportBatch::query()->whereKey($adj->batch_id)->update(['status' => 'rolled_back', 'rolled_back_at' => now()]);
            $adj->update(['status' => 'unpublished']);
        });
        AuditLog::record('offline.unpublished', $adj->client_id, ['adjustment' => $adj->id]);
    }

    public static function withdraw(OfflineAdjustment $adj): void
    {
        if (! $adj->editable() || $adj->status === 'withdrawn') {
            throw new RuntimeException('This adjustment cannot be withdrawn.');
        }
        $adj->update(['status' => 'withdrawn']);
        AuditLog::record('offline.withdrawn', $adj->client_id, ['adjustment' => $adj->id]);
    }
}
