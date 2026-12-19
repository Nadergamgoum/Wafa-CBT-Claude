<?php

namespace App\Portal\Import;

use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Member;
use App\Models\Portal\Period;
use App\Portal\Spreadsheet\Reader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Import workflow: stage (parse → map → validate → stage unpublished rows + reconciliation) →
 * admin reviews the preview → publish (rows become visible to the client) → optional rollback.
 * Rows already published for the same client (identical content hash) are never counted twice,
 * and re-uploading an identical file is refused.
 */
class Importer
{
    public const DISK = 'local'; // storage/app/private — never web-accessible

    public const DIR = 'portal-imports';

    /** Parse the stored file and (re)stage the batch using the given or guessed column map. */
    public static function stage(ImportBatch $batch, ?array $map = null): ImportBatch
    {
        $path = Storage::disk(self::DISK)->path($batch->stored_path);
        try {
            $sheet = Reader::read($path);
        } catch (RuntimeException $e) {
            $batch->update(['status' => 'failed', 'issues' => [['row' => null, 'field' => null, 'message' => $e->getMessage()]]]);

            return $batch;
        }

        $fields = Fields::for($batch->type);
        $map = $map !== null ? array_filter($map, fn ($v) => $v !== null && $v !== '' && isset($sheet['headers'][(int) $v])) : Fields::guess($batch->type, $sheet['headers']);
        $map = array_map('intval', array_intersect_key($map, $fields));

        $issues = [];
        $missing = [];
        foreach ($fields as $key => [$label, , $required]) {
            if ($required && ! isset($map[$key])) {
                $missing[] = $label;
            }
        }
        if ($batch->type === 'consumption' && ! isset($map['member_no']) && ! isset($map['staff_no'])) {
            $missing[] = 'Member number or staff number';
        }

        DB::transaction(function () use ($batch, $sheet, $map, $fields, $missing, &$issues) {
            self::model($batch)::query()->where('batch_id', $batch->id)->delete();

            $stats = ['rows_total' => count($sheet['rows']), 'rows_valid' => 0, 'rows_invalid' => 0, 'rows_already_published' => 0,
                'duplicates_in_file' => 0, 'amount_source_total' => 0.0, 'amount_staged' => 0.0, 'amount_excluded' => 0.0,
                'date_min' => null, 'date_max' => null, 'distinct_members' => 0, 'by_sub_category' => [],
                'unmapped_headers' => [], 'ignored_sensitive_headers' => []];

            $mapped = array_flip($map);
            foreach ($sheet['headers'] as $i => $h) {
                if (! isset($mapped[$i]) && trim((string) $h) !== '') {
                    in_array(Fields::norm((string) $h), array_map([Fields::class, 'norm'], Fields::NEVER_IMPORTED), true)
                        ? $stats['ignored_sensitive_headers'][] = $h : $stats['unmapped_headers'][] = $h;
                }
            }
            if ($missing) {
                $issues[] = ['row' => null, 'field' => null, 'message' => 'Required column not mapped: '.implode(', ', $missing)];
                $batch->update(['status' => 'staged', 'headers' => $sheet['headers'], 'column_map' => $map, 'file_format' => $sheet['format'], 'stats' => $stats, 'issues' => $issues]);

                return;
            }

            // Rows already published count as duplicates, except those a replacement batch is about to supersede.
            $existing = $batch->type === 'consumption'
                ? self::publishedClaimsOutsideReplacement($batch)->pluck('row_hash')->flip()->all() : [];
            $seen = [];
            $members = [];
            $buffer = [];
            $now = now();

            foreach ($sheet['rows'] as $n => $raw) {
                $rowNo = $n + 2; // header is row 1
                $rec = [];
                $rowIssues = [];
                foreach ($map as $field => $idx) {
                    [$label, $type] = $fields[$field];
                    $value = $raw[$idx] ?? null;
                    [$ok, $parsed] = self::parse($type, $value);
                    if (! $ok) {
                        $rowIssues[] = [$field, $label.': unreadable value'];
                        $parsed = null;
                    }
                    $rec[$field] = $parsed;
                }
                if ($batch->type === 'consumption') {
                    if (isset($map['amount']) && $rec['amount'] !== null) {
                        $stats['amount_source_total'] += $rec['amount'];
                    }
                    foreach (['claim_date' => 'Claim date missing', 'amount' => 'Amount missing'] as $f => $msg) {
                        if ($rec[$f] === null && ! in_array($f, array_column($rowIssues, 0), true)) {
                            $rowIssues[] = [$f, $msg];
                        }
                    }
                    if (($rec['member_no'] ?? null) === null && ($rec['staff_no'] ?? null) === null) {
                        $rowIssues[] = ['member_no', 'No member or staff number'];
                    }
                    if ($rec['amount'] !== null && $rec['amount'] < 0) {
                        $rowIssues[] = ['amount', 'Negative amount'];
                    }
                } else {
                    if (($rec['name'] ?? null) === null) {
                        $rowIssues[] = ['name', 'Name missing'];
                    }
                    if (($rec['member_no'] ?? null) === null && ($rec['staff_no'] ?? null) === null) {
                        $rowIssues[] = ['member_no', 'No member or staff number'];
                    }
                }

                if ($rowIssues) {
                    $stats['rows_invalid']++;
                    $stats['amount_excluded'] += (float) ($rec['amount'] ?? 0);
                    foreach ($rowIssues as [$f, $msg]) {
                        if (count($issues) < 300) {
                            $issues[] = ['row' => $rowNo, 'field' => $f, 'message' => $msg];
                        }
                    }

                    continue;
                }

                $hash = sha1(json_encode($rec, JSON_UNESCAPED_UNICODE));
                if (isset($seen[$hash])) {
                    $stats['duplicates_in_file']++; // kept: identical lines can be genuine (e.g. two identical items); reported for review
                }
                $seen[$hash] = true;
                if (isset($existing[$hash])) {
                    $stats['rows_already_published']++;
                    $stats['amount_excluded'] += (float) ($rec['amount'] ?? 0);

                    continue;
                }

                if ($batch->type === 'consumption') {
                    $rec['member_status'] = $rec['deletion_date'] ?? null ? 'deleted' : 'active';
                    $rec['period_id'] = $batch->period_id;
                    $stats['amount_staged'] += $rec['amount'];
                    $d = $rec['claim_date'];
                    $stats['date_min'] = $stats['date_min'] === null || $d < $stats['date_min'] ? $d : $stats['date_min'];
                    $stats['date_max'] = $stats['date_max'] === null || $d > $stats['date_max'] ? $d : $stats['date_max'];
                    $sc = $rec['sub_category'] ?? '(none)';
                    $stats['by_sub_category'][$sc] = [($stats['by_sub_category'][$sc][0] ?? 0) + 1, round(($stats['by_sub_category'][$sc][1] ?? 0) + $rec['amount'], 2)];
                } else {
                    $rec['status'] = 'active';
                }
                $members[($rec['member_no'] ?? '').'|'.($rec['staff_no'] ?? '')] = true;
                $stats['rows_valid']++;

                $buffer[] = $rec + ['client_id' => $batch->client_id, 'batch_id' => $batch->id, 'published' => false,
                    'source_row' => $rowNo, 'row_hash' => $hash, 'created_at' => $now, 'updated_at' => $now];
                if (count($buffer) >= 500) {
                    self::model($batch)::query()->insert(self::normaliseColumns($buffer));
                    $buffer = [];
                }
            }
            if ($buffer) {
                self::model($batch)::query()->insert(self::normaliseColumns($buffer));
            }

            $stats['distinct_members'] = count($members);
            foreach (['amount_source_total', 'amount_staged', 'amount_excluded'] as $k) {
                $stats[$k] = round($stats[$k], 2);
            }
            ksort($stats['by_sub_category']);
            $stats['reconciles'] = $batch->type !== 'consumption'
                || abs($stats['amount_source_total'] - $stats['amount_staged'] - $stats['amount_excluded']) < 0.05;

            $batch->update(['status' => 'staged', 'headers' => $sheet['headers'], 'column_map' => $map, 'file_format' => $sheet['format'],
                'stats' => $stats, 'issues' => $issues]);
        });

        $batch->refresh();
        if ($batch->status === 'staged') {
            $batch->update(['stats' => array_merge($batch->stats ?? [], ['date_checks' => self::dateChecks($batch)])]);
        }
        AuditLog::record('import.staged', $batch->client_id, ['batch' => $batch->id, 'type' => $batch->type, 'rows' => $batch->stats['rows_valid'] ?? 0]);

        return $batch->refresh();
    }

    /** Published claims of the client that a replacement batch would NOT supersede (all of them for an incremental batch). */
    protected static function publishedClaimsOutsideReplacement(ImportBatch $batch)
    {
        $q = Claim::query()->forClient($batch->client_id)->published()->where('batch_id', '!=', $batch->id);
        if ($batch->import_mode === 'replace' && $batch->reporting_start && $batch->reporting_end) {
            $q->where(fn ($w) => $w->where('period_id', '!=', $batch->period_id)->orWhereNull('period_id')
                ->orWhere('claim_date', '<', $batch->reporting_start->toDateString())
                ->orWhere('claim_date', '>', $batch->reporting_end->toDateString()));
        }

        return $q;
    }

    /** Published claims (from other batches) that a replacement batch supersedes when it is published. */
    protected static function claimsToSupersede(ImportBatch $batch)
    {
        return Claim::query()->forClient($batch->client_id)->published()->where('batch_id', '!=', $batch->id)
            ->where('period_id', $batch->period_id)
            ->whereBetween('claim_date', [$batch->reporting_start->toDateString(), $batch->reporting_end->toDateString()]);
    }

    /**
     * Consistency of the batch's reporting dates with each other, with the policy and with the claim dates
     * actually staged. "blocking" problems prevent publication; "warnings" must be reviewed by the admin.
     *
     * @return array{blocking: list<string>, warnings: list<string>, claim_min: ?string, claim_max: ?string}
     */
    public static function dateChecks(ImportBatch $batch, array $override = []): array
    {
        $d = fn ($k) => array_key_exists($k, $override) ? ($override[$k] ? \Illuminate\Support\Carbon::parse($override[$k])->startOfDay() : null) : $batch->{$k};
        $start = $d('reporting_start');
        $end = $d('reporting_end');
        $through = $d('data_through');
        $asOf = $d('as_of');
        $today = now(config('portal.timezone'))->startOfDay();
        $fmt = fn ($c) => $c->format('d M Y');
        $blocking = [];
        $warnings = [];
        $claimMin = $claimMax = null;

        if ($batch->type === 'members') {
            if (! $asOf) {
                $blocking[] = 'Enter the membership "As of" date.';
            } elseif ($asOf->gt($today)) {
                $blocking[] = 'The "As of" date ('.$fmt($asOf).') is in the future.';
            }

            return compact('blocking', 'warnings') + ['claim_min' => null, 'claim_max' => null];
        }

        if (! $batch->period_id) {
            $blocking[] = 'Select the insurance policy.';
        }
        if (! $start || ! $end) {
            $blocking[] = 'Enter the reporting period start and end dates.';
        }
        if (! $through) {
            $blocking[] = 'Enter the "Data through" date (the last date the consumption data covers).';
        }
        if ($start && $end && $start->gt($end)) {
            $blocking[] = 'The reporting period starts after it ends.';
        }
        if ($through && $through->gt($today)) {
            $blocking[] = '"Data through" ('.$fmt($through).') is in the future. Data cannot be current beyond today.';
        }
        if ($through && $start && $end && ($through->lt($start) || $through->gt($end))) {
            $blocking[] = '"Data through" ('.$fmt($through).') must fall within the reporting period ('.$fmt($start).' – '.$fmt($end).').';
        }
        $policy = $batch->period_id ? Period::query()->find($batch->period_id) : null;
        if ($policy && $start && $end && $policy->starts_on && $policy->ends_on
            && ($start->lt($policy->starts_on) || $end->gt($policy->ends_on))) {
            $warnings[] = 'The reporting period ('.$fmt($start).' – '.$fmt($end).') is not entirely within the policy dates ('
                .$fmt($policy->starts_on).' – '.$fmt($policy->ends_on).').';
        }
        if ($batch->import_mode === 'replace' && (! $start || ! $end)) {
            $blocking[] = 'A replacement batch needs a reporting period: it replaces published claims dated within it.';
        }

        $rows = Claim::query()->where('batch_id', $batch->id);
        $claimMin = (clone $rows)->min('claim_date');
        $claimMax = (clone $rows)->max('claim_date');
        $claimMin = $claimMin ? substr((string) $claimMin, 0, 10) : null;
        $claimMax = $claimMax ? substr((string) $claimMax, 0, 10) : null;
        if ($through) {
            $after = (clone $rows)->where('claim_date', '>', $through->toDateString())->count();
            if ($after) {
                $blocking[] = number_format($after).' claim line(s) are dated after "Data through" ('.$fmt($through).'). Correct the date or the file.';
            }
        }
        if ($start) {
            $before = (clone $rows)->where('claim_date', '<', $start->toDateString())->count();
            if ($before) {
                $msg = number_format($before).' claim line(s) are dated before the reporting period start ('.$fmt($start).').';
                $batch->import_mode === 'replace' ? $blocking[] = $msg.' A replacement batch may only contain claims within its reporting period.' : $warnings[] = $msg;
            }
        }
        if ($through && $claimMax && \Illuminate\Support\Carbon::parse($claimMax)->startOfDay()->lt($through->copy()->subDays(31))) {
            $warnings[] = 'The latest claim in the file ('.\Illuminate\Support\Carbon::parse($claimMax)->format('d M Y').') is more than a month before "Data through" ('.$fmt($through).'). Check the date.';
        }

        return ['blocking' => $blocking, 'warnings' => $warnings, 'claim_min' => $claimMin, 'claim_max' => $claimMax];
    }

    /**
     * Controlled change of a batch's reporting dates, publication time or notes. A reason is required,
     * the change is refused if it would make the batch inconsistent, and old and new values are audited.
     */
    public static function updateDates(ImportBatch $batch, array $data, string $reason, ?int $adminId = null): void
    {
        $fields = ['reporting_start', 'reporting_end', 'data_through', 'as_of', 'source_uploaded_at', 'published_at', 'notes'];
        $data = array_intersect_key($data, array_flip($fields));
        if (trim($reason) === '') {
            throw new RuntimeException('Give a reason for the change.');
        }
        if (isset($data['published_at']) && $batch->status !== 'published') {
            unset($data['published_at']);
        }
        if (! empty($data['published_at']) && \Illuminate\Support\Carbon::parse($data['published_at'])->isFuture()) {
            throw new RuntimeException('The publication time cannot be in the future.');
        }
        if (! empty($data['source_uploaded_at']) && \Illuminate\Support\Carbon::parse($data['source_uploaded_at'])->gt(now()->addMinutes(5))) {
            throw new RuntimeException('"File received" cannot be in the future.');
        }
        $checks = self::dateChecks($batch, $data);
        if ($batch->status === 'published' && $checks['blocking']) {
            throw new RuntimeException('Not saved: '.implode(' ', $checks['blocking']));
        }
        $old = [];
        foreach ($data as $k => $v) {
            $cur = $batch->{$k};
            $old[$k] = $cur instanceof \DateTimeInterface ? $cur->format(in_array($k, ['source_uploaded_at', 'published_at'], true) ? 'Y-m-d H:i' : 'Y-m-d') : $cur;
        }
        $batch->update($data + ['stats' => array_merge($batch->stats ?? [], ['date_checks' => $checks])]);
        $new = [];
        foreach ($data as $k => $v) {
            $cur = $batch->{$k};
            $new[$k] = $cur instanceof \DateTimeInterface ? $cur->format(in_array($k, ['source_uploaded_at', 'published_at'], true) ? 'Y-m-d H:i' : 'Y-m-d') : $cur;
        }
        $changed = array_keys(array_filter($new, fn ($v, $k) => ($old[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
        AuditLog::record('import.dates_changed', $batch->client_id, ['batch' => $batch->id, 'admin' => $adminId, 'reason' => mb_substr($reason, 0, 500),
            'changed' => $changed, 'old' => array_intersect_key($old, array_flip($changed)), 'new' => array_intersect_key($new, array_flip($changed))]);
    }

    /**
     * Make the staged rows visible to the client. Consumption: rows published by another batch since staging are
     * dropped (no double counting); a replacement batch first supersedes the policy's published claims within its
     * reporting period (reversible by rolling it back). Members: the new list supersedes the previous one.
     */
    public static function publish(ImportBatch $batch, ?int $adminId = null, mixed $publishedAt = null): void
    {
        if ($batch->status !== 'staged' || ($batch->stats['rows_valid'] ?? 0) === 0) {
            throw new RuntimeException('Only a staged batch with valid rows can be published.');
        }
        $checks = self::dateChecks($batch);
        if ($checks['blocking']) {
            throw new RuntimeException('Cannot publish: '.implode(' ', $checks['blocking']));
        }
        $at = $publishedAt ? \Illuminate\Support\Carbon::parse($publishedAt) : now();
        if ($at->isFuture()) {
            $at = now();
        }
        $replaced = ['rows' => 0, 'amount' => 0.0];
        DB::transaction(function () use ($batch, $adminId, $at, $checks, &$replaced) {
            if ($batch->type === 'consumption') {
                if ($batch->import_mode === 'replace') {
                    $sup = self::claimsToSupersede($batch);
                    $replaced = ['rows' => (clone $sup)->count(), 'amount' => round((float) (clone $sup)->sum('amount'), 2)];
                    $sup->update(['published' => false, 'superseded_by' => $batch->id]);
                }
                $published = self::publishedClaimsOutsideReplacement($batch)->pluck('row_hash')->flip()->all();
                $dupes = Claim::query()->where('batch_id', $batch->id)->get(['id', 'row_hash'])->filter(fn ($c) => isset($published[$c->row_hash]))->pluck('id');
                if ($dupes->isNotEmpty()) {
                    Claim::query()->whereIn('id', $dupes)->delete();
                }
            } else {
                $previous = ImportBatch::query()->forClient($batch->client_id)->where('type', 'members')->where('status', 'published')->pluck('id');
                Member::query()->whereIn('batch_id', $previous)->update(['published' => false]);
                ImportBatch::query()->whereIn('id', $previous)->update(['status' => 'superseded']);
            }
            self::model($batch)::query()->where('batch_id', $batch->id)->update(['published' => true]);
            $batch->update(['status' => 'published', 'published_by' => $adminId, 'published_at' => $at,
                'stats' => array_merge($batch->stats ?? [], ['date_checks' => $checks, 'replaced_rows' => $replaced['rows'], 'replaced_amount' => $replaced['amount']])]);
        });
        AuditLog::record('import.published', $batch->client_id, ['batch' => $batch->id, 'type' => $batch->type, 'admin' => $adminId,
            'mode' => $batch->import_mode, 'replaced_rows' => $replaced['rows']]);
    }

    /**
     * Remove a published batch's rows from the client's dashboards (the source file and history are kept).
     * Claims this batch had superseded are restored; rolling back the current members list restores the previous one.
     */
    public static function rollback(ImportBatch $batch, ?int $adminId = null): void
    {
        if ($batch->status !== 'published') {
            throw new RuntimeException('Only a published batch can be rolled back.');
        }
        if ($batch->type === 'consumption') {
            $blocker = Claim::query()->where('batch_id', $batch->id)->whereNotNull('superseded_by')->value('superseded_by');
            if ($blocker && ImportBatch::query()->whereKey($blocker)->where('status', 'published')->exists()) {
                throw new RuntimeException("Some of this batch's claims were replaced by import #{$blocker}. Roll back #{$blocker} first.");
            }
        }
        $restored = 0;
        DB::transaction(function () use ($batch, &$restored) {
            self::model($batch)::query()->where('batch_id', $batch->id)->delete();
            if ($batch->type === 'consumption') {
                $restored = Claim::query()->where('superseded_by', $batch->id)->update(['published' => true, 'superseded_by' => null]);
            } else {
                $prev = ImportBatch::query()->forClient($batch->client_id)->where('type', 'members')->where('status', 'superseded')
                    ->where('id', '!=', $batch->id)->latest('published_at')->first();
                if ($prev) {
                    $restored = Member::query()->where('batch_id', $prev->id)->update(['published' => true]);
                    $prev->update(['status' => 'published']);
                }
            }
            $batch->update(['status' => 'rolled_back', 'rolled_back_at' => now()]);
        });
        AuditLog::record('import.rolled_back', $batch->client_id, ['batch' => $batch->id, 'type' => $batch->type, 'admin' => $adminId, 'restored_rows' => $restored]);
    }

    public static function discard(ImportBatch $batch): void
    {
        if (! in_array($batch->status, ['staged', 'failed'], true)) {
            throw new RuntimeException('Only a staged batch can be discarded.');
        }
        self::model($batch)::query()->where('batch_id', $batch->id)->delete();
        $batch->update(['status' => 'discarded']);
        AuditLog::record('import.discarded', $batch->client_id, ['batch' => $batch->id, 'type' => $batch->type]);
    }

    /** @return class-string<Claim|Member> */
    protected static function model(ImportBatch $batch): string
    {
        return $batch->type === 'members' ? Member::class : Claim::class;
    }

    /** Bulk inserts need identical keys on every row. */
    protected static function normaliseColumns(array $rows): array
    {
        $keys = [];
        foreach ($rows as $r) {
            $keys += array_flip(array_keys($r));
        }

        return array_map(fn ($r) => array_merge(array_map(fn () => null, $keys), $r), $rows);
    }

    /** @return array{0:bool,1:mixed} [ok, value] — empty cells are ok and null. */
    public static function parse(string $type, mixed $v): array
    {
        if ($v === null || (is_string($v) && trim($v) === '')) {
            return [true, null];
        }
        $s = is_string($v) ? trim($v) : $v;

        return match ($type) {
            'money' => self::money($s),
            'date' => self::date($s),
            'year' => self::year($s),
            'int' => is_numeric($s) ? [true, (int) $s] : [false, null],
            'bool' => self::bool($s),
            default => [true, mb_substr(trim(is_float($s) && floor($s) == $s ? (string) (int) $s : (string) $s), 0, 190)],
        };
    }

    protected static function money(mixed $s): array
    {
        if (is_int($s) || is_float($s)) {
            return [true, round((float) $s, 2)];
        }
        $clean = preg_replace('/[^\d.\-]/', '', str_replace(['٫', '٬'], ['.', ''], strtr((string) $s, '٠١٢٣٤٥٦٧٨٩', '0123456789')));

        return is_numeric($clean) ? [true, round((float) $clean, 2)] : [false, null];
    }

    protected static function date(mixed $s): array
    {
        if (is_int($s) || is_float($s) || (is_string($s) && preg_match('/^\d{5}(\.\d+)?$/', $s))) {
            $f = (float) $s;

            return $f > 20000 && $f < 80000 ? [true, Reader::excelDate($f)] : [false, null];
        }
        $s = (string) $s;
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return [true, sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3])];
        }
        // Day first (Egyptian / British convention): 25/04/2026, 25-04-2026, 25.04.2026
        if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})/', $s, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return [true, sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1])];
        }
        $ts = strtotime($s);

        return $ts ? [true, date('Y-m-d', $ts)] : [false, null];
    }

    protected static function year(mixed $s): array
    {
        if (is_numeric($s) && (int) $s >= 1900 && (int) $s <= 2100) {
            return [true, (int) $s];
        }
        [$ok, $d] = self::date($s);

        return $ok && $d ? [true, (int) substr($d, 0, 4)] : [false, null];
    }

    protected static function bool(mixed $s): array
    {
        $u = strtoupper(trim((string) $s));

        return match (true) {
            in_array($u, ['YES', 'Y', 'TRUE', '1', 'نعم'], true) => [true, true],
            in_array($u, ['NO', 'N', 'FALSE', '0', 'لا'], true) => [true, false],
            default => [false, null],
        };
    }
}
