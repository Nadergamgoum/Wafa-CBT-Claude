<?php

namespace App\Portal;

use App\Models\Portal\AdminExport;
use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\OfflineAdjustment;
use App\Models\Portal\Period;
use App\Portal\Import\Fields;
use App\Portal\Import\Importer;
use App\Portal\Spreadsheet\Reader;
use App\Portal\Spreadsheet\XlsxWriter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * ADMIN-ONLY adjusted consumption workbook for selected insurance months. Built from the ORIGINAL insurer files
 * (re-read from private storage, checksum-verified): same columns, same column order, original row order, only rows
 * currently published for the months. Approved, published offline estimates are added to the amount of the line they
 * belong to, or appended as new rows using the original schema. Prepared first (reconciliation preview), then
 * downloaded; every version is recorded with its calculation basis. Never reachable from the client portal.
 */
class AdjustedWorkbook
{
    public const DIR = 'portal-exports';

    public static function prepare(int $clientId, int $periodId, array $months, ?int $adminId = null): AdminExport
    {
        $policy = Period::query()->forClient($clientId)->findOrFail($periodId);
        $months = array_values(array_unique(array_map('intval', $months)));
        sort($months);
        if (! $months || array_diff($months, array_column($policy->months(), 'index'))) {
            throw new RuntimeException('Select insurance months within the policy coverage.');
        }
        $published = fn () => Claim::query()->forClient($clientId)->published()->where('period_id', $periodId)->whereIn('month_index', $months);
        $actualTotal = round((float) $published()->where('is_estimate', false)->sum('amount'), 2);
        $actualRows = $published()->where('is_estimate', false)->count();
        $estimateTotal = round((float) $published()->where('is_estimate', true)->sum('amount'), 2);
        if (! $actualRows && ! $estimateTotal) {
            throw new RuntimeException('Nothing is published for the selected months.');
        }

        $batchIds = $published()->where('is_estimate', false)->distinct()->pluck('batch_id')->all();
        $batches = ImportBatch::query()->whereIn('id', $batchIds)->orderBy('published_at')->orderBy('id')->get();
        // Estimates attached to an existing line are added to that line; the rest become appended rows.
        $attached = $published()->where('is_estimate', true)->whereNotNull('estimate_of_claim_id')->toBase()
            ->selectRaw('estimate_of_claim_id as cid, SUM(amount) as total')->groupBy('estimate_of_claim_id')->pluck('total', 'cid')->map(fn ($v) => (float) $v)->all();
        $loose = $published()->where('is_estimate', true)->where(fn ($w) => $w->whereNull('estimate_of_claim_id')
            ->orWhereNotIn('estimate_of_claim_id', $published()->where('is_estimate', false)->select('id')))->orderBy('id')->get();

        // Schema: the headers of the first original file (all files of a policy normally share the insurer layout).
        $schema = null;
        $schemaMap = null;
        $basis = ['policy' => $policy->id, 'months' => $months, 'batches' => [], 'adjustments' => [], 'schema_from' => null];
        $sources = [];
        foreach ($batches as $b) {
            $path = $b->stored_path && Storage::disk(Importer::DISK)->exists($b->stored_path) ? Storage::disk(Importer::DISK)->path($b->stored_path) : null;
            $ok = $path && (! $b->file_sha256 || hash_file('sha256', $path) === $b->file_sha256);
            $basis['batches'][] = ['id' => $b->id, 'file_sha256' => $b->file_sha256, 'source' => $ok ? 'original' : 'reconstructed'];
            $sources[$b->id] = $ok ? $path : null;
            if ($ok && $schema === null) {
                $schema = Reader::read($path)['headers'];
                $schemaMap = $b->column_map ?? Fields::guess('consumption', $schema);
                $basis['schema_from'] = $b->id;
            }
        }
        if ($schema === null) {
            // No original file available (e.g. synthetic demo data): a plain layout with the mapped field labels.
            $schemaMap = [];
            $schema = [];
            foreach (['claim_date', 'member_no', 'member_name', 'staff_no', 'relation', 'plan', 'class', 'coverage_code', 'sub_category', 'medical_category', 'provider', 'amount'] as $i => $f) {
                $schema[] = Fields::CONSUMPTION[$f][0];
                $schemaMap[$f] = $i;
            }
        }
        $schemaNorm = array_map(fn ($h) => Fields::norm((string) $h), $schema);
        $amountIdx = $schemaMap['amount'] ?? null;
        if ($amountIdx === null) {
            throw new RuntimeException('The original layout has no mapped amount column.');
        }
        // Estimates on an insurer layout: the original amount stays as is, the Offline addition and the final amount get
        // their own columns (the prepared-workbook layout: original + offline = final).
        $extended = false;
        if ($estimateTotal != 0 && ! isset($schemaMap['amount_final'])) {
            $extended = true;
            $schema[] = 'OFFLINE ADDITION';
            $schemaMap['amount_offline'] = count($schema) - 1;
            $schema[] = 'FINAL ADJUSTED AMOUNT';
            $schemaMap['amount_final'] = count($schema) - 1;
            $basis['extended_columns'] = true;
        }

        $stats = ['rows' => 0, 'added_rows' => 0, 'workbook_total' => 0.0];
        $rows = function () use ($batches, $sources, $published, $schema, $schemaNorm, $schemaMap, $amountIdx, $attached, $loose, $extended, &$stats) {
            foreach ($batches as $b) {
                $claims = $published()->where('batch_id', $b->id)->where('is_estimate', false)->orderBy('source_row')->orderBy('id')->get();
                if ($sources[$b->id]) {
                    $sheet = Reader::read($sources[$b->id]);
                    // Columns are matched by header name, so a file with a reordered layout still lands in the schema order.
                    $pos = [];
                    foreach ($sheet['headers'] as $i => $h) {
                        $k = array_search(Fields::norm((string) $h), $schemaNorm, true);
                        if ($k !== false && ! isset($pos[$k])) {
                            $pos[$k] = $i;
                        }
                    }
                    foreach ($claims as $c) {
                        $src = $sheet['rows'][$c->source_row - 2] ?? null;
                        if ($src === null) {
                            throw new RuntimeException('Original row '.$c->source_row.' of import #'.$b->id.' is missing from its file.');
                        }
                        $out = [];
                        foreach ($schema as $k => $_) {
                            $out[$k] = isset($pos[$k]) ? ($src[$pos[$k]] ?? null) : null;
                        }
                        $amount = round((float) $c->amount + ($attached[$c->id] ?? 0), 4);
                        if (isset($schemaMap['amount_final']) && $c->amount_original !== null) {
                            // Prepared layout: insurer amount, offline addition and final amount each stay in their own column.
                            $out[$amountIdx] = round((float) $c->amount_original, 4);
                            if (isset($schemaMap['amount_offline'])) {
                                $out[$schemaMap['amount_offline']] = round((float) $c->amount_offline + ($attached[$c->id] ?? 0), 4);
                            }
                            $out[$schemaMap['amount_final']] = $amount;
                        } elseif ($extended) {
                            $out[$amountIdx] = round((float) $c->amount, 4);
                            $out[$schemaMap['amount_offline']] = round($attached[$c->id] ?? 0, 4);
                            $out[$schemaMap['amount_final']] = $amount;
                        } else {
                            $out[$amountIdx] = $amount;
                        }
                        $stats['rows']++;
                        $stats['workbook_total'] += $amount;
                        yield $out;
                    }
                } else {
                    foreach ($claims as $c) {
                        $amount = round((float) $c->amount + ($attached[$c->id] ?? 0), 4);
                        $stats['rows']++;
                        $stats['workbook_total'] += $amount;
                        yield self::fromClaim($c, $schema, $schemaMap, $amount, $extended ? round($attached[$c->id] ?? 0, 4) : null);
                    }
                }
            }
            foreach ($loose as $e) {
                $stats['rows']++;
                $stats['added_rows']++;
                $stats['workbook_total'] += (float) $e->amount;
                yield self::fromClaim($e, $schema, $schemaMap, round((float) $e->amount, 2), $extended ? round((float) $e->amount, 4) : null, $extended);
            }
        };

        $version = (int) AdminExport::query()->forClient($clientId)->where('period_id', $periodId)->max('version') + 1;
        $rel = self::DIR.'/'.$clientId.'/adjusted-p'.$periodId.'-m'.implode('_', $months).'-v'.$version.'-'.bin2hex(random_bytes(6)).'.xlsx';
        Storage::disk(Importer::DISK)->makeDirectory(dirname($rel));
        $abs = Storage::disk(Importer::DISK)->path($rel);
        XlsxWriter::write($abs, 'Consumption', $schema, $rows());

        $adjustments = $published()->where('is_estimate', true)->whereNotNull('offline_adjustment_id')->distinct()->pluck('offline_adjustment_id');
        $basis['adjustments'] = OfflineAdjustment::query()->whereIn('id', $adjustments)->get(['id', 'strategy', 'method', 'value', 'approved_at'])
            ->map(fn ($a) => ['id' => $a->id, 'strategy' => $a->strategy, 'method' => $a->method, 'value' => (float) $a->value, 'approved_at' => $a->approved_at?->toIso8601String()])->all();
        $workbook = round($stats['workbook_total'], 2);
        $export = AdminExport::create([
            'client_id' => $clientId, 'period_id' => $periodId, 'months' => $months, 'basis' => $basis,
            'rows' => $stats['rows'], 'added_rows' => $stats['added_rows'], 'actual_total' => $actualTotal, 'estimate_total' => $estimateTotal,
            'workbook_total' => $workbook, 'reconciles' => abs($workbook - $actualTotal - $estimateTotal) < 0.05 && $actualRows === $stats['rows'] - $stats['added_rows'],
            'stored_path' => $rel, 'file_sha256' => hash_file('sha256', $abs), 'version' => $version, 'created_by' => $adminId,
        ]);
        AuditLog::record('admin_export.prepared', $clientId, ['export' => $export->id, 'version' => $version, 'months' => $months,
            'rows' => $export->rows, 'reconciles' => $export->reconciles]);

        return $export;
    }

    protected static function fromClaim(Claim $c, array $schema, array $map, float $amount, ?float $offline = null, bool $estimateRow = false): array
    {
        $out = array_fill(0, count($schema), null);
        foreach ($map as $field => $idx) {
            if (! isset($out[$idx]) && array_key_exists($idx, $out)) {
                $v = match (true) {
                    $field === 'amount_final' => $amount,
                    $field === 'amount_offline' && $offline !== null => $offline,
                    $field === 'amount' && $offline !== null => $estimateRow ? 0.0 : round($amount - $offline, 4),
                    $field === 'amount' && isset($map['amount_final']) && $c->amount_original !== null => (float) $c->amount_original,
                    $field === 'amount' => $amount,
                    default => $c->getAttribute($field),
                };
                $out[$idx] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (is_bool($v) ? ($v ? 'Y' : 'N') : $v);
            }
        }

        return $out;
    }

    /** Absolute path of a prepared workbook (admin download only), after verifying its checksum. */
    public static function path(AdminExport $export): string
    {
        $disk = Storage::disk(Importer::DISK);
        if (! $export->stored_path || ! $disk->exists($export->stored_path) || hash_file('sha256', $disk->path($export->stored_path)) !== $export->file_sha256) {
            throw new RuntimeException('The prepared workbook is missing or was altered. Prepare it again.');
        }

        return $disk->path($export->stored_path);
    }
}
