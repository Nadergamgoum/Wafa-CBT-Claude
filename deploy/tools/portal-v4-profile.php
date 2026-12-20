<?php

/**
 * READ-ONLY V4 profile (run from wafa-app):  php portal-v4-profile.php <client-slug>
 * Prints aggregates and category labels only (plans, classes, branches/regions, service sub-categories, status
 * coverage, identifier linkage counts). No names, member/staff numbers or medical detail. Changes nothing.
 */
use App\Portal\Import\Importer;
use App\Portal\Spreadsheet\Reader;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$say = fn (string $s) => print $s."\n";
$client = DB::table('portal_clients')->where('slug', $argv[1] ?? 'kazyon')->first() ?? exit("no client\n");
$claims = fn () => DB::table('portal_claims')->where('client_id', $client->id)->where('published', true);
$members = fn () => DB::table('portal_members')->where('client_id', $client->id)->where('published', true);
$dist = function (string $title, $q, string $col, int $limit = 60, bool $amount = false) use ($say) {
    $rows = (clone $q)->selectRaw("COALESCE($col, '(blank)') v, COUNT(*) n".($amount ? ', SUM(amount) s' : ''))->groupBy($col)->orderByDesc('n')->limit($limit)->get();
    $total = (clone $q)->distinct()->count($col);
    $say("-- $title ($total distinct)");
    foreach ($rows as $r) {
        $say('   ['.$r->v.'] '.$r->n.($amount ? ' '.number_format((float) $r->s, 2, '.', '') : ''));
    }
};

$say('claims published='.$claims()->count().' amount='.number_format((float) $claims()->sum('amount'), 4, '.', '').' members published='.$members()->count());
foreach (DB::table('portal_import_batches')->where('client_id', $client->id)->orderBy('id')->get() as $b) {
    $say("batch #{$b->id} {$b->type} {$b->status} months=".($b->months ?? '-').' map='.implode(',', array_keys(json_decode($b->column_map ?? '[]', true) ?: [])));
    if ($b->type === 'members') {
        $say('   headers: '.implode(' | ', json_decode($b->headers ?? '[]', true) ?: []));
        $st = json_decode($b->stats ?? '{}', true);
        $say('   unmapped: '.implode(' | ', $st['unmapped_headers'] ?? []).' ; as_of='.($b->as_of ?? '-'));
    }
}
$dist('claims plan', $claims(), 'plan', 20, true);
$dist('claims class', $claims(), 'class', 20, true);
$dist('claims sub_category', $claims(), 'sub_category', 40, true);
$dist('claims coverage_code', $claims(), 'coverage_code', 30, true);
$dist('claims claim_status', $claims(), 'claim_status', 20, true);
$dist('claims relation', $claims(), 'relation', 10, true);
$say('claims with deletion_date: '.$claims()->whereNotNull('deletion_date')->count().' lines, '.$claims()->whereNotNull('deletion_date')->distinct()->count('member_no').' members; dates '
    .$claims()->min('deletion_date').' .. '.$claims()->max('deletion_date'));
$say('claims zero lines: '.$claims()->where('amount', 0)->count());
$dist('members plan', $members(), 'plan', 20);
$dist('members class', $members(), 'class', 20);
$dist('members branch', $members(), 'branch', 80);
$dist('members relation', $members(), 'relation', 10);
$dist('members is_employee', $members(), 'is_employee', 5);
$dist('members status', $members(), 'status', 5);
$say('members with member_no='.$members()->whereNotNull('member_no')->count().' distinct='.$members()->distinct()->count('member_no')
    .' staff_no='.$members()->whereNotNull('staff_no')->count().' distinct staff='.$members()->distinct()->count('staff_no'));

// Linkage: claim member numbers vs published members (counts only)
$mByNo = $members()->whereNotNull('member_no')->selectRaw('member_no, COUNT(*) n, COUNT(DISTINCT branch) b')->groupBy('member_no')->get()->keyBy('member_no');
$cNos = $claims()->whereNotNull('member_no')->selectRaw('member_no, COUNT(*) n, SUM(amount) s')->groupBy('member_no')->get();
$one = $many = $none = 0;
$lines = ['one' => 0, 'many' => 0, 'none' => 0];
$amt = ['one' => 0.0, 'many' => 0.0, 'none' => 0.0];
foreach ($cNos as $c) {
    $m = $mByNo[$c->member_no] ?? null;
    $k = ! $m ? 'none' : ((int) $m->n === 1 ? 'one' : 'many');
    ${$k}++;
    $lines[$k] += $c->n;
    $amt[$k] += (float) $c->s;
}
$say("claim member numbers -> members by member_no: one=$one many=$many none=$none; lines ".json_encode($lines).' amount '.json_encode(array_map(fn ($v) => round($v, 2), $amt)));
$noMemberNo = $claims()->whereNull('member_no')->count();
$say("claim lines without member_no: $noMemberNo");
// staff-number linkage (principal staff number shared by the family)
$sByNo = $members()->whereNotNull('staff_no')->selectRaw('staff_no, COUNT(*) n, COUNT(DISTINCT branch) b')->groupBy('staff_no')->get()->keyBy('staff_no');
$cStaff = $claims()->whereNotNull('staff_no')->selectRaw('staff_no, COUNT(*) n, SUM(amount) s')->groupBy('staff_no')->get();
$r = ['match' => 0, 'none' => 0, 'multi_branch' => 0];
$rl = ['match' => 0, 'none' => 0];
foreach ($cStaff as $c) {
    $m = $sByNo[$c->staff_no] ?? null;
    $r[$m ? 'match' : 'none']++;
    $rl[$m ? 'match' : 'none'] += $c->n;
    if ($m && (int) $m->b > 1) {
        $r['multi_branch']++;
    }
}
$say('claim staff numbers -> members by staff_no: '.json_encode($r).' lines '.json_encode($rl));
// staff suffix vs member staff
$say('member branch consistency within member_no: members with >1 branch='.$mByNo->filter(fn ($m) => (int) $m->b > 1)->count());

// Original members file headers (private storage), in case a region column exists but is unmapped
foreach (DB::table('portal_import_batches')->where('client_id', $client->id)->where('type', 'members')->where('status', 'published')->get() as $b) {
    if ($b->stored_path && Storage::disk(Importer::DISK)->exists($b->stored_path)) {
        $sheet = Reader::read(Storage::disk(Importer::DISK)->path($b->stored_path));
        $say("members file #{$b->id}: ".count($sheet['rows']).' rows; headers: '.implode(' | ', $sheet['headers']));
        // distinct values of any header that looks like a region/branch/location column (labels only)
        foreach ($sheet['headers'] as $i => $h) {
            if (preg_match('/REGION|AREA|BRANCH|LOCATION|SITE|REFERENCE|SECTOR|DEPART|ZONE|GOVERN|CITY|المنطق|الفرع|القطاع/iu', (string) $h)) {
                $vals = [];
                foreach ($sheet['rows'] as $row) {
                    $v = trim((string) ($row[$i] ?? ''));
                    $vals[$v] = ($vals[$v] ?? 0) + 1;
                }
                arsort($vals);
                $say("   column [$h] ".count($vals).' distinct: '.implode(' ; ', array_map(fn ($k, $n) => "[$k] $n", array_keys(array_slice($vals, 0, 60, true)), array_slice($vals, 0, 60, true))));
            }
        }
    }
}
$say('done');
