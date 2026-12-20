<?php

namespace App\Console\Commands;

use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ImportBatch;
use App\Portal\Catalog;
use App\Portal\Import\Fields;
use App\Portal\Import\Importer;
use App\Portal\Spreadsheet\Reader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * V5.1: fills portal_claims.source_region (the region / branch written on each line of the stored insurer file) for
 * lines imported before that field existed. Each claim is matched to ITS OWN source row (batch + row number) and the
 * row must carry the same membership number and the same insurer amount, otherwise the whole batch is skipped. Writes
 * only source_region (never an amount, date, member or publication value), then rebuilds the derived region columns.
 * Prints aggregates only.
 */
class PortalSourceRegion extends Command
{
    protected $signature = 'portal:source-region {client : Client id or slug} {--dry-run : Verify and count only}';

    protected $description = 'Backfill the line-level source region of consumption lines from their stored files (verified row by row)';

    public function handle(): int
    {
        $arg = $this->argument('client');
        $client = Client::query()->when(is_numeric($arg), fn ($q) => $q->whereKey($arg), fn ($q) => $q->where('slug', $arg))->first();
        if (! $client) {
            $this->error('Client not found.');

            return self::FAILURE;
        }
        $headerKeys = array_map(fn ($h) => Fields::norm($h), Fields::CONSUMPTION['source_region'][3]);
        $amountKeys = array_map(fn ($h) => Fields::norm($h), Fields::CONSUMPTION['amount'][3]);
        $memberKeys = array_map(fn ($h) => Fields::norm($h), Fields::CONSUMPTION['member_no'][3]);
        $report = [];
        $batchIds = Claim::query()->forClient($client->id)->whereNotNull('batch_id')->whereNotNull('source_row')->distinct()->pluck('batch_id');
        foreach (ImportBatch::query()->whereIn('id', $batchIds)->where('client_id', $client->id)->where('type', 'consumption')->orderBy('id')->get() as $b) {
            $r = ['batch' => $b->id, 'lines' => 0, 'verified' => 0, 'filled' => 0, 'blank' => 0, 'status' => ''];
            $path = $b->stored_path ? Storage::disk(Importer::DISK)->path($b->stored_path) : null;
            if (! $path || ! is_file($path)) {
                $report[] = $r + ['status' => 'file not stored: skipped'];

                continue;
            }
            $sheet = Reader::read($path);
            $norm = array_map(fn ($h) => Fields::norm((string) $h), $sheet['headers']);
            $find = function (array $keys) use ($norm) {
                foreach ($keys as $k) {
                    $i = array_search($k, $norm, true);
                    if ($i !== false) {
                        return $i;
                    }
                }

                return null;
            };
            [$ri, $ai, $mi] = [$find($headerKeys), $find($amountKeys), $find($memberKeys)];
            if ($ri === null || $ai === null || $mi === null) {
                $report[] = $r + ['status' => 'no region / amount / member column: skipped'];

                continue;
            }
            $updates = [];
            $mismatch = 0;
            foreach (Claim::query()->where('batch_id', $b->id)->where('is_estimate', false)->whereNotNull('source_row')
                ->toBase()->orderBy('id')->get(['id', 'source_row', 'member_no', 'amount', 'amount_original']) as $c) {
                $r['lines']++;
                $src = $sheet['rows'][$c->source_row - 2] ?? null;
                $insurer = $c->amount_original ?? $c->amount;
                [, $fileAmount] = $src ? Importer::parse('money', $src[$ai] ?? null) : [false, null];
                $same = $src !== null && Catalog::cleanId((string) ($src[$mi] ?? '')) === Catalog::cleanId((string) $c->member_no)
                    && $fileAmount !== null && abs(round((float) $fileAmount - (float) $insurer, 4)) < 0.005;
                if (! $same) {
                    $mismatch++;

                    continue;
                }
                $r['verified']++;
                $v = mb_substr(trim((string) ($src[$ri] ?? '')), 0, 80);
                if ($v === '') {
                    $r['blank']++;

                    continue;
                }
                $updates[$v][] = $c->id;
            }
            if ($mismatch > 0) {
                $report[] = ['status' => "$mismatch line(s) do not match their source row: batch skipped, nothing written"] + $r;

                continue;
            }
            if (! $this->option('dry-run')) {
                DB::transaction(function () use ($updates) {
                    foreach ($updates as $v => $ids) {
                        foreach (array_chunk($ids, 500) as $chunk) {
                            Claim::query()->whereIn('id', $chunk)->update(['source_region' => $v]);
                        }
                    }
                });
            }
            $r['filled'] = array_sum(array_map('count', $updates));
            $r['values'] = array_map('count', $updates);
            $report[] = ['status' => $this->option('dry-run') ? 'verified (dry run)' : 'filled'] + $r;
        }
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        if (! $this->option('dry-run')) {
            AuditLog::record('catalog.source_region_backfill', $client->id, ['batches' => array_map(fn ($x) => array_intersect_key($x, array_flip(['batch', 'lines', 'filled', 'status'])), $report)]);
            $summary = Catalog::refresh($client->id, 'source region backfill');
            $this->line(json_encode($summary['claims'] ?? null, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        return self::SUCCESS;
    }
}
