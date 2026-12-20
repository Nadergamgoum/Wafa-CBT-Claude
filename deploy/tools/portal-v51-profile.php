<?php

/*
 * READ-ONLY V5.1 investigation (run from wafa-app):  php portal-v51-profile.php <client-slug>
 * Aggregates, header names and location/plan category labels only: no names, member or staff numbers, or medical detail.
 * - stored workbooks: header names; distinct values of any location-like column (with counts)
 * - consumption lines without a region, by cause (before any V5.1 change)
 * - staff-number principal part (suffix removed) of unlinked lines found in the members lists
 * - plan raw values without a canonical plan
 * - Offline additions by insurance month (lines with an addition, amount)
 * Changes nothing.
 */
use App\Portal\Spreadsheet\Reader;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$say = fn (string $s) => print $s."\n";
$client = DB::table('portal_clients')->where('slug', $argv[1] ?? 'kazyon')->first() ?? exit("no client\n");
$cid = $client->id;
$norm = fn (?string $v) => $v === null ? '' : ltrim(preg_replace('/\D/', '', $v), '0');
$claims = fn () => DB::table('portal_claims')->where('client_id', $cid)->where('published', true);
$loc = '/BRANCH|REGION|LOCATION|REFERENCE|SITE|GOVERN|AREA|CITY|ZONE|DEPART|المنطق|الفرع|الموقع/u';

$say('== stored workbooks (header names; location-like columns)');
foreach (DB::table('portal_import_batches')->where('client_id', $cid)->orderBy('id')->get() as $b) {
    $line = "  batch #$b->id type=$b->type status=$b->status file=".($b->stored_path ? (Storage::disk('local')->exists($b->stored_path) ? 'present' : 'MISSING') : 'none');
    $say($line);
    if (! $b->stored_path || ! Storage::disk('local')->exists($b->stored_path)) {
        continue;
    }
    try {
        $s = Reader::read(Storage::disk('local')->path($b->stored_path));
    } catch (Throwable $e) {
        $say('    unreadable: '.$e->getMessage());
        continue;
    }
    $say('    rows='.count($s['rows']).' headers: '.implode(' | ', array_map(fn ($h) => mb_substr((string) $h, 0, 40), $s['headers'])));
    foreach ($s['headers'] as $i => $h) {
        if (preg_match($loc, mb_strtoupper((string) $h)) === 1) {
            $vals = [];
            foreach ($s['rows'] as $r) {
                $v = trim((string) ($r[$i] ?? ''));
                $vals[$v === '' ? '(blank)' : mb_substr($v, 0, 40)] = ($vals[$v === '' ? '(blank)' : mb_substr($v, 0, 40)] ?? 0) + 1;
            }
            arsort($vals);
            $say('    location-like column ['.$h.'] distinct='.count($vals).' top: '.json_encode(array_slice($vals, 0, 15, true), JSON_UNESCAPED_UNICODE));
        }
    }
    unset($s);
}

$mem = DB::table('portal_members')->where('client_id', $cid)->get(['batch_id', 'published', 'member_no', 'principal_no', 'staff_no', 'relation', 'plan', 'plan_code', 'branch', 'region', 'is_employee']);
$cur = $mem->where('published', true);
$byMemberCur = $cur->whereNotNull('member_no')->groupBy('member_no');
$byMemberAll = $mem->whereNotNull('member_no')->groupBy('member_no');
$byStaffCur = $cur->whereNotNull('staff_no')->groupBy(fn ($m) => $norm(preg_replace('/-\d{1,3}$/', '', (string) $m->staff_no)));

$say('== consumption lines without a region');
$un = $claims()->whereNull('region')->get(['member_no', 'staff_no', 'family_key', 'family_role', 'relation', 'month_index', 'amount']);
$say('  lines='.$un->count().' amount='.round($un->sum('amount'), 2).' distinct people='.$un->map(fn ($r) => $r->member_no.'|'.$r->staff_no)->unique()->count());
$cause = [];
$principalViaStaff = ['one region' => [0, 0.0], 'several regions' => [0, 0.0], 'not found' => [0, 0.0], 'no staff number' => [0, 0.0]];
foreach ($un as $r) {
    $k = match (true) {
        ($r->member_no ?? '') === '' => 'no member number',
        isset($byMemberCur[$r->member_no]) && $byMemberCur[$r->member_no]->pluck('region')->filter()->unique()->count() > 1 => 'member number in current list with several regions (ambiguous)',
        isset($byMemberCur[$r->member_no]) && $byMemberCur[$r->member_no]->pluck('region')->filter()->isEmpty() => 'member number in current list, region unmapped',
        isset($byMemberCur[$r->member_no]) => 'member number in current list (should already link)',
        isset($byMemberAll[$r->member_no]) => 'member number only in an older snapshot',
        default => 'member number not in any members snapshot',
    };
    $cause[$k] = ($cause[$k] ?? 0) + 1;
    $base = $r->staff_no ? $norm(preg_replace('/-\d{1,3}$/', '', $r->staff_no)) : '';
    $p = $base === '' ? 'no staff number' : (! isset($byStaffCur[$base]) ? 'not found' : ($byStaffCur[$base]->pluck('region')->filter()->unique()->count() === 1 ? 'one region' : 'several regions'));
    $principalViaStaff[$p][0]++;
    $principalViaStaff[$p][1] += (float) $r->amount;
}
$say('  by cause: '.json_encode($cause));
$say('  staff number (principal part, digits) in the current list -> region: '.json_encode(array_map(fn ($x) => ['lines' => $x[0], 'amount' => round($x[1], 2)], $principalViaStaff)));
$say('  relation: '.json_encode($un->countBy(fn ($r) => strtoupper((string) ($r->relation ?? '-')))->all()).' by month: '.json_encode($un->countBy('month_index')->sortKeys()->all()));

$say('== members plan values without a canonical plan');
foreach ($cur->whereNull('plan_code')->groupBy('plan') as $v => $g) {
    $say('  ['.$v.'] members='.count($g));
}
$say('== plan mappings');
foreach (DB::table('portal_value_mappings')->where('client_id', $cid)->where('kind', 'plan')->get() as $m) {
    $say('  ['.$m->source_value.'] -> '.($m->canonical ?? '-').' status='.$m->status.' members='.$m->members.' lines='.$m->claim_lines);
}
$say('== Offline additions by insurance month');
foreach ($claims()->selectRaw('month_index m, COUNT(*) n, SUM(CASE WHEN amount_offline > 0 THEN 1 ELSE 0 END) adj, SUM(amount_offline) o, SUM(amount) a')->groupBy('month_index')->orderBy('month_index')->get() as $r) {
    $say("  M$r->m lines=$r->n with_addition=$r->adj offline=".round((float) $r->o, 4).' final='.round((float) $r->a, 2));
}
