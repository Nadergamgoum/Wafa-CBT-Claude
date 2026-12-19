<?php
/**
 * READ-ONLY Portal V2 verification (run from wafa-app):  php portal-v2-verify.php <path-to-pre-release-database.sql.gz>
 * Prints aggregates only (counts, amounts, ids, dates) — no names, numbers or other personal data. Changes nothing.
 *  A. BEFORE: portal figures parsed from the pre-release mysqldump (no database is restored or written).
 *  B. AFTER: the same figures from the live database, plus V2 checks: insurance-month assignment recomputed from each
 *     policy's own dates, lines outside their policy, original files present and checksum-intact, offline adjustments,
 *     estimates, admin exports, family linkage, field visibility, the client-visible default total, consumption export routes.
 */
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\Period;
use App\Portal\ClaimAnalytics;
use App\Portal\ClaimFilters;
use App\Portal\Import\Importer;
use App\Portal\InsuranceMonths;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

$out = fn (string $s) => print($s."\n");

// ---------------------------------------------------------------- A. BEFORE (from the dump)
$dump = $argv[1] ?? '';
$tables = ['portal_clients', 'portal_client_users', 'portal_periods', 'portal_import_batches', 'portal_claims', 'portal_members'];
$cols = []; $rowsBefore = array_fill_keys($tables, 0); $claims = ['published' => 0, 'amount' => 0.0, 'by_batch' => []]; $batchesBefore = [];
if ($dump && is_readable($dump)) {
    $h = gzopen($dump, 'r'); $cur = null; $ins = null; $row = []; $val = ''; $inStr = false; $depth = 0;
    while (($line = gzgets($h)) !== false) {
        if ($ins === null) {
            if (preg_match('/^CREATE TABLE `(\w+)`/', $line, $m)) { $cur = in_array($m[1], $tables, true) ? $m[1] : null; if ($cur) $cols[$cur] = []; continue; }
            if ($cur && preg_match('/^\s+`(\w+)`/', $line, $m)) { $cols[$cur][] = $m[1]; continue; }
            if ($cur && str_starts_with($line, ')')) { $cur = null; continue; }
            if (! preg_match('/^INSERT INTO `(\w+)` VALUES/', $line, $m) || ! in_array($m[1], $tables, true)) continue;
            $ins = $m[1]; $c = array_flip($cols[$ins]); $line = substr($line, strlen($m[0])); $depth = 0; $inStr = false; $val = '';
        }
        // Rows may be on one line or one per line: the tokenizer state carries across lines until the closing ";".
        $s = $line; $n = strlen($s); $t = $ins;
        for ($i = 0; $i < $n; $i++) {
            $ch = $s[$i];
            if ($inStr) { if ($ch === '\\') { $val .= $s[++$i] ?? ''; } elseif ($ch === "'") { $inStr = false; } else { $val .= $ch; } continue; }
            if ($ch === "'") { $inStr = true; continue; }
            if ($depth === 0 && $ch === ';') { $ins = null; break; }
            if ($ch === '(' && $depth === 0) { $depth = 1; $row = []; $val = ''; continue; }
            if ($depth === 1 && ($ch === ',' || $ch === ')')) {
                $row[] = $val === 'NULL' ? null : $val; $val = '';
                if ($ch === ')') {
                    $depth = 0; $rowsBefore[$t]++;
                    if ($t === 'portal_claims' && (int) $row[$c['published']] === 1) {
                        $claims['published']++; $claims['amount'] += (float) $row[$c['amount']];
                        $b = $row[$c['batch_id']]; $claims['by_batch'][$b] = ($claims['by_batch'][$b] ?? 0) + (float) $row[$c['amount']];
                    }
                    if ($t === 'portal_import_batches') $batchesBefore[] = $row[$c['id']].':'.$row[$c['type']].':'.$row[$c['status']];
                }
                continue;
            }
            if ($depth === 1) $val .= $ch;
        }
    }
    gzclose($h);
    $out('== A. BEFORE (pre-release backup '.basename(dirname($dump)).')');
    $out('rows: '.implode(' ', array_map(fn ($t) => $t.'='.$rowsBefore[$t], $tables)));
    $out('published claims='.$claims['published'].' amount='.number_format($claims['amount'], 2, '.', ''));
    ksort($claims['by_batch']);
    $out('published amount by batch: '.implode(' ', array_map(fn ($b, $a) => "#$b=".number_format($a, 2, '.', ''), array_keys($claims['by_batch']), $claims['by_batch'])));
    $out('batches (id:type:status): '.implode(' ', $batchesBefore));
} else {
    $out('== A. BEFORE: dump not readable');
}

// ---------------------------------------------------------------- B. AFTER (live)
$out('== B. AFTER (live database)');
$cnt = fn ($t) => DB::table($t)->count();
$out('rows: '.implode(' ', array_map(fn ($t) => $t.'='.$cnt($t), $tables)));
$pub = DB::table('portal_claims')->where('published', true);
$out('published claims='.(clone $pub)->count().' amount='.number_format((float) (clone $pub)->sum('amount'), 2, '.', '')
    .' estimates(all)='.DB::table('portal_claims')->where('is_estimate', true)->count());
$byBatch = DB::table('portal_claims')->where('published', true)->groupBy('batch_id')->orderBy('batch_id')->selectRaw('batch_id, SUM(amount) a, COUNT(*) n')->get();
$out('published amount by batch: '.$byBatch->map(fn ($r) => "#{$r->batch_id}=".number_format((float) $r->a, 2, '.', '')." ({$r->n})")->implode(' '));
if (isset($claims)) {
    $same = abs($claims['amount'] - (float) (clone $pub)->sum('amount')) < 0.005 && $claims['published'] === (clone $pub)->count()
        && array_map(fn ($a) => round($a, 2), $claims['by_batch']) == $byBatch->mapWithKeys(fn ($r) => [$r->batch_id => round((float) $r->a, 2)])->all();
    $rowsSame = true; foreach ($tables as $t) $rowsSame = $rowsSame && $rowsBefore[$t] === $cnt($t);
    $out('CHECK before=after: claims/amounts/batches '.($same ? 'IDENTICAL' : 'DIFFERENT').'; table row counts '.($rowsSame ? 'IDENTICAL' : 'DIFFERENT'));
}

foreach (Client::query()->orderBy('id')->get() as $client) {
    $out("-- client #{$client->id} {$client->slug}: demo=".(int) $client->is_demo.' active='.(int) $client->is_active.' identity='.(int) $client->member_level_access
        .' family_link='.($client->family_link ?? 'none').' field_access='.(empty($client->field_access) ? 'defaults' : 'custom'));
    foreach (Period::query()->where('client_id', $client->id)->orderBy('starts_on')->get() as $p) {
        $months = $p->months();
        $out("   policy #{$p->id} ".$p->starts_on->toDateString().' .. '.$p->ends_on->toDateString().' months='.count($months)
            .($months ? ' month1='.$months[0]['start'].'..'.$months[0]['end'].' month2='.($months[1]['start'] ?? '-').'..'.($months[1]['end'] ?? '-') : ''));
        $lines = DB::table('portal_claims')->where('period_id', $p->id)->where('published', true)->get(['id', 'claim_date', 'month_index']);
        $wrong = 0; $null = 0; $outside = 0; $per = [];
        foreach ($lines as $l) {
            $d = substr((string) $l->claim_date, 0, 10); $exp = InsuranceMonths::indexFor($months, $d);
            if ($exp === null) $outside++;
            if ($l->month_index === null) $null++;
            elseif ((int) $l->month_index !== $exp) $wrong++;
            $per[$exp ?? 'outside'] = ($per[$exp ?? 'outside'] ?? 0) + 1;
        }
        ksort($per);
        $out('   published lines='.$lines->count()." month_index wrong=$wrong unassigned=$null outside_policy=$outside per_month: "
            .implode(' ', array_map(fn ($k, $v) => "M$k=$v", array_keys($per), $per)));
        $dates = DB::table('portal_claims')->where('period_id', $p->id)->where('published', true)->selectRaw('MIN(claim_date) a, MAX(claim_date) b')->first();
        $out('   claim dates '.substr((string) $dates->a, 0, 10).' .. '.substr((string) $dates->b, 0, 10));
    }
    foreach (DB::table('portal_import_batches')->where('client_id', $client->id)->orderBy('id')->get() as $b) {
        $file = $b->stored_path && Storage::disk(Importer::DISK)->exists($b->stored_path);
        $sha = $file && $b->file_sha256 ? (hash('sha256', Storage::disk(Importer::DISK)->get($b->stored_path)) === $b->file_sha256 ? 'sha-ok' : 'SHA-MISMATCH') : ($b->file_format === 'generated' ? 'generated' : 'no-sha');
        $out("   batch #{$b->id} {$b->type} {$b->status} mode=".($b->import_mode ?? '-').' months='.($b->months ?? '-').' period='.($b->period_id ?? '-')
            .' published_at='.($b->published_at ?? '-').' file='.($file ? 'present' : ($b->stored_path ? 'MISSING' : 'none'))." $sha");
    }
    $u = new ClientUser(['client_id' => $client->id, 'role' => 'client_admin']); $u->setRelation('client', $client);
    $s = (new ClaimAnalytics(new ClaimFilters($u, [])))->summary();
    $out('   client-visible default view: total='.number_format((float) ($s['kpis']['total'] ?? 0), 2, '.', '').' lines='.($s['kpis']['lines'] ?? 0)
        .' has_estimates='.json_encode($s['has_estimates'] ?? null).' coverage_through='.($s['coverage']['data_through'] ?? $s['coverage']['data_through_label'] ?? '-'));
}
$out('offline adjustments: '.DB::table('portal_offline_adjustments')->count().' (by status: '.DB::table('portal_offline_adjustments')->groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status')->toJson().')'
    .'; offline strategies configured: '.count((array) config('portal.offline_strategies')));
$out('admin exports: '.DB::table('portal_admin_exports')->count());
$routes = collect(app('router')->getRoutes()->getRoutes())->map(fn ($r) => implode('|', $r->methods()).' '.$r->uri());
$out('client export/download routes: '.$routes->filter(fn ($r) => str_contains($r, 'client') && preg_match('/export|download/i', $r))->values()->toJson());
$out('admin V2 routes: '.$routes->filter(fn ($r) => preg_match('#admin/portal/(offline-adjustments|periods/\{record\}/months|clients/\{record\}/data-settings)#', $r))->count());
$out('migration 2026_12_21: '.(DB::table('migrations')->where('migration', 'like', '2026_12_21%')->exists() ? 'ran' : 'MISSING')
    .'; portal.enabled='.(int) config('portal.enabled').' portal.demo_data='.(int) config('portal.demo_data'));
