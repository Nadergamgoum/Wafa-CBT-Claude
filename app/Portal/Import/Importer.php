<?php

namespace App\Portal\Import;

use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Member;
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

            $existing = $batch->type === 'consumption'
                ? Claim::query()->forClient($batch->client_id)->published()->pluck('row_hash')->flip()->all() : [];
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

        AuditLog::record('import.staged', $batch->client_id, ['batch' => $batch->id, 'type' => $batch->type, 'rows' => $batch->stats['rows_valid'] ?? 0]);

        return $batch->refresh();
    }

    /** Make clients able to see the staged rows. A new members list replaces the previously published one. */
    public static function publish(ImportBatch $batch, ?int $adminId = null): void
    {
        if ($batch->status !== 'staged' || ($batch->stats['rows_valid'] ?? 0) === 0) {
            throw new RuntimeException('Only a staged batch with valid rows can be published.');
        }
        DB::transaction(function () use ($batch, $adminId) {
            if ($batch->type === 'consumption') {
                // Rows published by another batch since staging are dropped, so nothing is counted twice.
                $published = Claim::query()->forClient($batch->client_id)->published()->pluck('row_hash')->flip()->all();
                $dupes = Claim::query()->where('batch_id', $batch->id)->get(['id', 'row_hash'])->filter(fn ($c) => isset($published[$c->row_hash]))->pluck('id');
                if ($dupes->isNotEmpty()) {
                    Claim::query()->whereIn('id', $dupes)->delete();
                }
            } else {
                $previous = ImportBatch::query()->forClient($batch->client_id)->where('type', 'members')->where('status', 'published')->pluck('id');
                Member::query()->whereIn('batch_id', $previous)->update(['published' => false]);
                ImportBatch::query()->whereIn('id', $previous)->update(['status' => 'rolled_back', 'rolled_back_at' => now()]);
            }
            self::model($batch)::query()->where('batch_id', $batch->id)->update(['published' => true]);
            $batch->update(['status' => 'published', 'published_by' => $adminId, 'published_at' => now()]);
        });
        AuditLog::record('import.published', $batch->client_id, ['batch' => $batch->id, 'type' => $batch->type]);
    }

    /** Remove a published batch's rows from the client's dashboards (the source file and history are kept). */
    public static function rollback(ImportBatch $batch): void
    {
        if ($batch->status !== 'published') {
            throw new RuntimeException('Only a published batch can be rolled back.');
        }
        DB::transaction(function () use ($batch) {
            self::model($batch)::query()->where('batch_id', $batch->id)->delete();
            $batch->update(['status' => 'rolled_back', 'rolled_back_at' => now()]);
        });
        AuditLog::record('import.rolled_back', $batch->client_id, ['batch' => $batch->id, 'type' => $batch->type]);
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
