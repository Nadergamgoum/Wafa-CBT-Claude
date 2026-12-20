<?php

/**
 * Gated month replacement from a prepared consumption workbook (run from wafa-app):
 *   php portal-prepared-import.php <client-slug> <workbook> <expectations.json> [original-name]
 *
 * The expectations file (kept privately on the server, never in the repository) holds the workbook's sha256, the
 * policy dates, the months to replace, the expected line count and, per month, lines / original / offline / final
 * (4 decimals) and the per-line cent total of the currently published lines. Prints aggregates only — no names,
 * numbers or other personal data.
 *
 * Steps: verify file + policy + current state -> copy the workbook to the private import folder -> create and stage
 * ONE replace batch for all months -> gates -> publish atomically -> post checks. A gate failing before publication
 * discards the staged batch (published data untouched); a post check failing rolls the batch back
 * (the previous months are restored). Exit code 0 only when published and verified.
 */
use App\Models\Portal\AuditLog;
use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Period;
use App\Models\User;
use App\Portal\ClaimAnalytics;
use App\Portal\ClaimFilters;
use App\Portal\Import\Importer;
use App\Portal\InsuranceMonths;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$_, $slug, $file, $expFile, $originalName] = $argv + [null, null, null, null, null];
$say = fn (string $s) => print $s."\n";
$fail = function (string $why) use ($say) {
    $say('GATE FAILED: '.$why);
    exit(1);
};
$f4 = fn ($v) => number_format((float) $v, 4, '.', '');
$near = fn ($a, $b, $tol = 0.00005) => abs((float) $a - (float) $b) <= $tol;

if (! $slug || ! is_readable((string) $file) || ! is_readable((string) $expFile)) {
    $fail('usage: <client-slug> <workbook> <expectations.json> [original-name]');
}
$exp = json_decode(file_get_contents($expFile), true, 512, JSON_THROW_ON_ERROR);
$originalName = $originalName ?: ($exp['original_name'] ?? basename($file));
$months = array_map('intval', $exp['months']);
$sha = hash_file('sha256', $file);
$sha === $exp['sha256'] || $fail('workbook checksum differs from the expected file');
$say('workbook sha256 '.substr($sha, 0, 16).'… verified, '.filesize($file).' bytes');

$client = Client::query()->where('slug', $slug)->firstOrFail();
$policy = Period::query()->where('client_id', $client->id)->whereDate('starts_on', $exp['policy_start'])->whereDate('ends_on', $exp['policy_end'])->first();
$policy || $fail('policy '.$exp['policy_start'].'..'.$exp['policy_end'].' not found');
$policyMonths = $policy->months();
$say("policy #{$policy->id} {$exp['policy_start']}..{$exp['policy_end']}, ".count($policyMonths).' insurance months');

$published = fn () => Claim::query()->where('client_id', $client->id)->where('published', true);
$inMonths = fn () => $published()->where('period_id', $policy->id)->whereIn('month_index', $months);
$outside = fn () => $published()->where(fn ($w) => $w->where('period_id', '!=', $policy->id)->orWhereNull('period_id')->orWhereNull('month_index')->orWhereNotIn('month_index', $months));
// Fingerprint of everything outside the replaced months: ids and amounts must be identical afterwards.
$fingerprint = fn () => hash('sha256', $outside()->orderBy('id')->get(['id', 'amount', 'month_index', 'period_id'])->map(fn ($c) => $c->id.':'.$c->amount.':'.$c->month_index.':'.$c->period_id)->implode(','));
$key = fn ($c) => implode('|', [substr((string) $c->claim_date, 0, 10), $c->member_no, $c->staff_no, number_format(round((float) $c->amount, 2), 2, '.', ''), $c->sub_category, $c->provider, $c->coverage_code]);

// ---------------------------------------------------------------- before
$before = ['all' => $published()->count(), 'amount' => (float) $published()->sum('amount'), 'outside' => $outside()->count(), 'outside_amount' => (float) $outside()->sum('amount'),
    'months' => $inMonths()->count(), 'months_amount' => (float) $inMonths()->sum('amount'), 'estimates' => $published()->where('is_estimate', true)->count()];
$fpBefore = $fingerprint();
$say('before: published='.$before['all'].' amount='.number_format($before['amount'], 2, '.', '').' | months '.implode(',', $months).': '.$before['months'].' lines '.number_format($before['months_amount'], 2, '.', '')
    .' | outside: '.$before['outside'].' lines '.number_format($before['outside_amount'], 2, '.', '').' | estimate lines='.$before['estimates']);
$before['estimates'] === 0 || $fail('estimate (offline) lines are published: an offline addition would be counted twice');
$byMonthBefore = $inMonths()->toBase()->selectRaw('month_index m, COUNT(*) n, SUM(amount) s')->groupBy('month_index')->get()->keyBy('m');
foreach ($months as $m) {
    $e = $exp['by_month'][$m];
    $n = (int) ($byMonthBefore[$m]->n ?? 0);
    $s = (float) ($byMonthBefore[$m]->s ?? 0);
    $say("  M$m published now: $n lines ".number_format($s, 2, '.', '').(isset($e['published_lines']) ? " (expected {$e['published_lines']} / {$e['published_cents']})" : ' (expected none)'));
    if (isset($e['published_lines'])) {
        ($n === (int) $e['published_lines'] && $near($s, $e['published_cents'], 0.005)) || $fail("published month $m is not the expected data");
    } else {
        $n === 0 || $fail("month $m already has published lines");
    }
}
$dupe = ImportBatch::query()->where('client_id', $client->id)->where('file_sha256', $sha)->whereIn('status', ['staged', 'published'])->first();
$dupe && $fail("this exact file is already import #{$dupe->id} ({$dupe->status})");

if (getenv('CHECK_ONLY')) {
    $say('CHECK ONLY: pre-conditions passed, nothing staged or changed');
    exit(0);
}

// ---------------------------------------------------------------- stage
$rel = Importer::DIR.'/'.$client->id.'/'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(6)).'.xlsx';
$disk = Storage::disk(Importer::DISK);
$disk->makeDirectory(dirname($rel));
copy($file, $disk->path($rel)) && hash_file('sha256', $disk->path($rel)) === $sha || $fail('could not store the workbook privately');
@chmod($disk->path($rel), 0600);
$span = InsuranceMonths::span($policyMonths, $months);
$batch = ImportBatch::create(['client_id' => $client->id, 'period_id' => $policy->id, 'type' => 'consumption', 'status' => 'staged',
    'stored_path' => $rel, 'original_name' => $originalName, 'file_sha256' => $sha, 'import_mode' => 'replace', 'months' => $months,
    'reporting_start' => $span['start'], 'reporting_end' => $span['end'], 'data_through' => $exp['data_through'], 'source_uploaded_at' => now(),
    'notes' => 'Prepared six-month workbook (original + offline = final). One controlled replacement of months '.implode(', ', $months).', published by the WAFA deployment on the owner\'s authorization.']);
$t = microtime(true);
$batch = Importer::stage($batch);
$s = $batch->stats;
$say("staged import #{$batch->id} in ".round(microtime(true) - $t, 1).'s: rows '.$s['rows_valid'].' valid / '.$s['rows_invalid'].' invalid of '.$s['rows_total']
    .' | file total '.number_format($s['amount_source_total'], 2, '.', '').' staged '.number_format($s['amount_staged'], 2, '.', '').' excluded '.number_format($s['amount_excluded'], 2, '.', ''));
$b = $s['breakdown'] ?? [];
$say('breakdown: original '.$f4($b['original'] ?? 0).' offline '.$f4($b['offline'] ?? 0).' final '.$f4($b['final'] ?? 0).' lines with offline '.($b['lines_with_offline'] ?? 0));
$say('identical-looking groups (kept as separate claims): '.$s['ambiguous_duplicates']['groups'].' groups / '.$s['ambiguous_duplicates']['lines'].' lines; repeated in file '.$s['duplicates_in_file']);
$say('unmapped headers: '.count($s['unmapped_headers']).'; ignored sensitive headers: '.count($s['ignored_sensitive_headers']));

$discard = function (string $why) use ($batch, $fail) {
    Importer::discard($batch->fresh());
    $fail($why.' — staged import discarded, published data untouched');
};
$checks = Importer::dateChecks($batch->fresh());
foreach ($checks['warnings'] as $w) {
    $say('  note: '.$w);
}
$checks['blocking'] && $discard('date checks: '.implode(' ', $checks['blocking']));
foreach (['amount_final', 'amount_offline', 'amount', 'claim_date'] as $f) {
    isset($batch->column_map[$f]) || $discard("column for $f not recognised");
}
$s['rows_invalid'] === 0 || $discard($s['rows_invalid'].' invalid rows');
$s['rows_valid'] === (int) $exp['rows'] || $discard('row count '.$s['rows_valid'].' differs from '.$exp['rows']);
($s['excluded_outside_policy']['lines'] ?? 0) === 0 && empty($s['excluded_other_months']) || $discard('lines outside the selected months');
$near($b['original'] ?? 0, $exp['original'], 0.0005) && $near($b['offline'] ?? 0, $exp['offline'], 0.0005) && $near($b['final'] ?? 0, $exp['final'], 0.0005) || $discard('totals differ from the workbook');
$staged = fn () => Claim::query()->where('batch_id', $batch->id);
$bad = $staged()->whereRaw('ROUND(amount_original + amount_offline - amount, 4) <> 0')->count();
$bad === 0 || $discard("$bad lines where original + offline <> final");
$byMonth = $staged()->toBase()->selectRaw('month_index m, COUNT(*) n, SUM(amount_original) o, SUM(amount_offline) f, SUM(amount) t')->groupBy('month_index')->get()->keyBy('m');
foreach ($months as $m) {
    $r = $byMonth[$m] ?? null;
    $e = $exp['by_month'][$m];
    $say("  M$m staged: ".($r->n ?? 0).' lines original '.$f4($r->o ?? 0).' offline '.$f4($r->f ?? 0).' final '.$f4($r->t ?? 0));
    $r && (int) $r->n === (int) $e['lines'] && $near($r->o, $e['original']) && $near($r->f, $e['offline']) && $near($r->t, $e['final']) || $discard("month $m differs from the workbook");
}
// Months already published must hold exactly the same lines (date, member, staff, cents, service, provider, coverage).
$old = [];
foreach ($inMonths()->cursor() as $c) {
    $old[$key($c)] = ($old[$key($c)] ?? 0) + 1;
}
$newKeys = [];
foreach ($staged()->whereIn('month_index', array_keys(array_filter($exp['by_month'], fn ($e) => isset($e['published_lines']))))->cursor() as $c) {
    $newKeys[$key($c)] = ($newKeys[$key($c)] ?? 0) + 1;
}
$diff = 0;
foreach ($old + $newKeys as $k => $_) {
    $diff += abs(($old[$k] ?? 0) - ($newKeys[$k] ?? 0));
}
$say('re-supplied months vs published: '.array_sum($old).' published lines, '.array_sum($newKeys).' re-supplied lines, '.$diff.' differing');
$diff === 0 || $discard('the re-supplied months do not contain the same lines as the published ones');

// ---------------------------------------------------------------- publish (one transaction)
$adminId = User::query()->orderBy('id')->value('id');
Importer::publish($batch->fresh(), null, now(), true);
$batch->refresh();
$say("published import #{$batch->id} at ".$batch->published_at->toIso8601String().'; replaced lines '.($batch->stats['replaced_rows'] ?? 0).' ('.number_format((float) ($batch->stats['replaced_amount'] ?? 0), 2, '.', '').')');

// ---------------------------------------------------------------- post checks (roll back on failure)
$rollback = function (string $why) use ($batch, $fail) {
    Importer::rollback($batch->fresh());
    $fail($why.' — import rolled back, previous months restored');
};
$after = ['all' => $published()->count(), 'amount' => (float) $published()->sum('amount'), 'months' => $inMonths()->count(), 'months_amount' => (float) $inMonths()->sum('amount')];
$say('after: published='.$after['all'].' amount='.$f4($after['amount']).' | months '.implode(',', $months).': '.$after['months'].' lines '.$f4($after['months_amount']));
$after['months'] === (int) $exp['rows'] || $rollback('published line count in the months is not the workbook count');
$inMonths()->where('batch_id', '!=', $batch->id)->exists() && $rollback('lines of another import remain in the replaced months');
$near($after['months_amount'], $exp['final'], 0.0005) || $rollback('published amount is not the final total');
$after['all'] === $before['outside'] + (int) $exp['rows'] || $rollback('lines outside the months changed');
$fingerprint() === $fpBefore || $rollback('lines outside the replaced months changed');
$sup = Claim::query()->where('superseded_by', $batch->id);
$say('superseded (kept, restorable): '.$sup->count().' lines '.number_format((float) $sup->sum('amount'), 2, '.', ''));
$sup->count() === $before['months'] || $rollback('superseded line count differs from the previously published months');
$p = $policy->fresh();
($p->starts_on->toDateString() === $exp['policy_start'] && $p->ends_on->toDateString() === $exp['policy_end']) || $rollback('policy dates changed');
$u = new ClientUser(['client_id' => $client->id, 'role' => 'client_admin']);
$u->setRelation('client', $client);
$an = new ClaimAnalytics(new ClaimFilters($u, []));
$k = $an->summary()['kpis'];
$say('client view (default filters): total '.number_format((float) $k['total'], 2, '.', '').' lines '.$k['lines'].' paid '.($k['paid_lines'] ?? '-').' zero '.($k['zero_lines'] ?? '-'));
$near($k['total'], round($after['amount'], 2), 0.006) || $rollback('client total is not the published final amount');
foreach ($an->monthly() as $r) {
    $say('  client month '.($r['index'] ?? $r['month']).': '.number_format($r['total'], 2, '.', '').' paid lines '.$r['paid_lines'].' zero '.$r['zero_lines']);
}
$fam = DB::table('portal_claims')->where('client_id', $client->id)->where('published', true);
$say('families: linked lines '.(clone $fam)->whereNotNull('family_key')->count().' families '.(clone $fam)->whereNotNull('family_key')->distinct()->count('family_key')
    .' unlinked lines '.(clone $fam)->whereNull('family_key')->count().' (mode '.$client->fresh()->family_link.')');
AuditLog::record('import.prepared_workbook_replacement', $client->id, ['batch' => $batch->id, 'months' => $months, 'rows' => (int) $exp['rows'],
    'original' => round((float) $exp['original'], 4), 'offline' => round((float) $exp['offline'], 4), 'final' => round((float) $exp['final'], 4),
    'replaced_rows' => $before['months'], 'by' => 'deployment (owner-authorized)', 'admin_ref' => $adminId]);
$say('audit: '.AuditLog::query()->where('client_id', $client->id)->whereIn('action', ['import.published', 'import.prepared_workbook_replacement'])->latest('id')->limit(2)->pluck('action')->implode(', '));
$say('PUBLISHED AND VERIFIED');
