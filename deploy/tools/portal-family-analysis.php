<?php
/**
 * READ-ONLY family-linkage analysis of a client's published consumption (run from wafa-app):
 *   php portal-family-analysis.php <client-slug>
 * Prints aggregates only: counts, identifier SHAPES (digits → 9, letters → A, with run lengths), relation labels and
 * consistency statistics. Never prints a name, member number, staff number or any other identifier. Changes nothing.
 */
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Portal\Client;
use App\Portal\FamilyLinker;
use App\Portal\Import\Importer;
use App\Portal\Spreadsheet\Reader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

$out = fn (string $s) => print($s."\n");
$j = fn ($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$shape = function (?string $v): string {
    if ($v === null || trim($v) === '') return '(empty)';
    $s = preg_replace(['/\d/', '/[A-Za-z]/'], ['9', 'A'], trim($v));
    return preg_replace_callback('/(9+|A+)/', fn ($m) => $m[1][0].(strlen($m[1]) > 1 ? '{'.strlen($m[1]).'}' : ''), $s);
};
$tally = function (?array &$a, string $k, int $n = 1) { $a[$k] = ($a[$k] ?? 0) + $n; };
$top = function (array $a, int $n = 12) { arsort($a); return array_slice($a, 0, $n, true); };

$client = Client::query()->where('slug', $argv[1] ?? 'kazyon')->firstOrFail();
$out("== family-linkage analysis: client #{$client->id} (current family_link=".($client->family_link ?? 'none').', member_level_access='.(int) $client->member_level_access.')');

// One row per person-like combination (member_no, staff_no, relation) with its lines and amount.
$rows = DB::table('portal_claims')->where('client_id', $client->id)->where('published', true)
    ->selectRaw('member_no, staff_no, relation, COUNT(*) n, SUM(amount) a')->groupBy('member_no', 'staff_no', 'relation')->get();
$lines = (int) $rows->sum('n'); $amount = (float) $rows->sum('a');
$out("published lines=$lines combinations(member,staff,relation)=".$rows->count().' distinct member numbers='.$rows->pluck('member_no')->filter()->unique()->count()
    .' distinct staff numbers='.$rows->pluck('staff_no')->filter()->unique()->count());

$norm = fn ($r) => strtoupper(trim((string) $r)) ?: '(empty)';
$isPrincipal = fn ($r) => in_array($norm($r), ['PRINCIPAL', 'PRINCIPLE', 'EMPLOYEE', 'SELF', 'MAIN'], true);

// 1. Relation labels
$rel = [];
foreach ($rows as $r) { $k = $norm($r->relation); $rel[$k]['people'] = ($rel[$k]['people'] ?? 0) + 1; $rel[$k]['lines'] = ($rel[$k]['lines'] ?? 0) + $r->n; }
$out('1. relation labels (people-combinations / lines): '.$j($rel));

// 2. Identifier shapes by principal vs dependant
$ss = ["principal" => [], "dependant" => []]; $ms = ["principal" => [], "dependant" => []];
foreach ($rows as $r) { $g = $isPrincipal($r->relation) ? 'principal' : 'dependant'; $tally($ss[$g], $shape($r->staff_no)); $tally($ms[$g], $shape($r->member_no)); }
$out('2a. staff number shapes: '.$j(array_map($top, $ss)));
$out('2b. member number shapes: '.$j(array_map($top, $ms)));

// 3. Staff-suffix hypothesis: dependants carry "<principal staff>-<n>"
$suf = ['principal_with_suffix' => 0, 'principal_plain' => 0, 'dependant_with_suffix' => 0, 'dependant_plain' => 0]; $sufNum = [];
$bases = [];
foreach ($rows as $r) {
    $p = $isPrincipal($r->relation); $has = $r->staff_no !== null && preg_match(FamilyLinker::SUFFIX, $r->staff_no, $m);
    $suf[($p ? 'principal' : 'dependant').($has ? '_with_suffix' : '_plain')]++;
    if ($has && ! $p) $tally($sufNum, $norm($r->relation).' -'.$m[2]);
    $base = $has ? $m[1] : $r->staff_no;
    if ($base === null || $base === '') continue;
    $bases[$base]['principals'][$p && ! $has ? (string) $r->member_no : '_'] = true;
    if (! $p) $bases[$base]['deps'][(string) $r->member_no] = true;
    $bases[$base]['lines'] = ($bases[$base]['lines'] ?? 0) + $r->n;
}
$out('3a. suffix use: '.$j($suf));
$out('3b. dependant suffix numbers by relation: '.$j($top($sufNum, 20)));
$fam = ['bases' => count($bases), 'exactly_one_principal' => 0, 'no_principal' => 0, 'several_principals' => 0, 'with_dependants' => 0, 'principal_only' => 0, 'lines_in_ambiguous' => 0];
foreach ($bases as $b) {
    $np = count(array_filter(array_keys($b['principals'] ?? []), fn ($k) => $k !== '_'));
    $nd = count($b['deps'] ?? []);
    if ($np === 1) $fam['exactly_one_principal']++; elseif ($np === 0) $fam['no_principal']++; else { $fam['several_principals']++; $fam['lines_in_ambiguous'] += $b['lines']; }
    $nd ? $fam['with_dependants']++ : $fam['principal_only']++;
}
$out('3c. families by staff base: '.$j($fam));

// 4. Identifier consistency
$m2s = []; $m2r = []; $s2m = [];
foreach ($rows as $r) {
    if ($r->member_no !== null) { $m2s[$r->member_no][(string) $r->staff_no] = true; $m2r[$r->member_no][$norm($r->relation)] = true; }
    if ($r->staff_no !== null) $s2m[$r->staff_no][$isPrincipal($r->relation) ? 'P' : 'D'][(string) $r->member_no] = true;
}
$c = ['member_with_several_staff_numbers' => count(array_filter($m2s, fn ($x) => count($x) > 1)),
    'member_with_several_relations' => count(array_filter($m2r, fn ($x) => count($x) > 1)),
    'staff_number_shared_by_several_principal_members' => count(array_filter($s2m, fn ($x) => count($x['P'] ?? []) > 1)),
    'staff_number_shared_by_several_dependant_members' => count(array_filter($s2m, fn ($x) => count($x['D'] ?? []) > 1)),
    'staff_number_used_by_principal_and_dependant' => count(array_filter($s2m, fn ($x) => ! empty($x['P']) && ! empty($x['D'])))];
$out('4. consistency: '.$j($c));

// 5. Member-number relationship between dependants and the principal of the same staff base (prefix length only)
$pref = []; $sameLen = 0; $cmp = 0;
foreach ($bases as $b) {
    $ps = array_values(array_filter(array_keys($b['principals'] ?? []), fn ($k) => $k !== '_' && $k !== ''));
    if (count($ps) !== 1) continue;
    foreach (array_keys($b['deps'] ?? []) as $d) {
        if ((string) $d === '') continue;
        $a = (string) $ps[0]; $d = (string) $d; $l = 0; $max = min(strlen($a), strlen($d)); while ($l < $max && $a[$l] === $d[$l]) $l++;
        $tally($pref, $l === strlen($a) ? 'dependant starts with full principal number' : 'common prefix '.$l.'/'.strlen($a));
        $cmp++; $sameLen += strlen($a) === strlen($d) ? 1 : 0;
    }
}
$out("5. dependant vs principal member numbers (compared=$cmp, same length=$sameLen): ".$j($top($pref, 12)));

// 6. Linkage the existing modes would achieve (no change)
foreach (['staff_suffix', 'members_then_suffix'] as $mode) {
    $a = FamilyLinker::assess($client->id, $mode);
    $out("6. assess($mode): ".$j(array_intersect_key($a, array_flip(['linked_lines', 'lines', 'coverage_pct', 'families', 'families_without_principal', 'unlinked_people', 'members_list_size']))));
}
// Same-staff hypothesis (dependants share the principal's exact staff number)
$g = ['groups' => 0, 'exactly_one_principal' => 0, 'no_principal' => 0, 'several_principals' => 0];
foreach ($s2m as $x) { $g['groups']++; $n = count($x['P'] ?? []); $n === 1 ? $g['exactly_one_principal']++ : ($n === 0 ? $g['no_principal']++ : $g['several_principals']++); }
$out('6b. if families were the exact staff number: '.$j($g));

// 7. Source workbook columns (header names only) and any principal-like column not imported
foreach (DB::table('portal_import_batches')->where('client_id', $client->id)->where('type', 'consumption')->where('status', 'published')->orderBy('id')->get() as $b) {
    $headers = json_decode((string) $b->headers, true) ?: []; $map = json_decode((string) $b->column_map, true) ?: [];
    $used = array_map('strval', array_values($map));
    $unmapped = array_values(array_filter($headers, fn ($h, $i) => ! in_array((string) $i, $used, true) && ! in_array((string) $h, $used, true), ARRAY_FILTER_USE_BOTH));
    $out("7. batch #{$b->id}: ".count($headers).' columns; mapped fields: '.$j(array_keys($map)));
    $out('   columns not imported: '.$j($unmapped));
    $cand = array_values(array_filter($headers, fn ($h) => preg_match('/PRINC|PRINCIPLE|MAIN|HEAD|EMPLOYEE|FAMILY|DEPEND|PARENT|SPONSOR/i', (string) $h)));
    $out('   principal-like columns: '.$j($cand));
    if ($cand && $b->stored_path && Storage::disk(Importer::DISK)->exists($b->stored_path)) {
        $sheet = Reader::read(Storage::disk(Importer::DISK)->path($b->stored_path));
        $idx = array_flip(array_map('strval', $sheet['headers']));
        $col = fn ($f) => isset($map[$f]) ? (is_numeric($map[$f]) ? (int) $map[$f] : ($idx[$map[$f]] ?? null)) : null;
        [$iM, $iS, $iR] = [$col('member_no'), $col('staff_no'), $col('relation')];
        foreach ($cand as $h) {
            $ic = $idx[(string) $h]; $sh = []; $stat = ['filled' => 0, 'equals_own_member_no_on_principal_rows' => 0, 'principal_rows' => 0, 'values_spanning_several_staff_bases' => 0];
            $v2b = [];
            foreach ($sheet['rows'] as $row) {
                $v = trim((string) ($row[$ic] ?? '')); if ($v === '') continue; $stat['filled']++; $tally($sh, $shape($v));
                if ($iR !== null && $isPrincipal($row[$iR] ?? '')) { $stat['principal_rows']++; if ($iM !== null && $v === trim((string) ($row[$iM] ?? ''))) $stat['equals_own_member_no_on_principal_rows']++; }
                if ($iS !== null) { $s = trim((string) ($row[$iS] ?? '')); $base = preg_match(FamilyLinker::SUFFIX, $s, $mm) ? $mm[1] : $s; $v2b[$v][$base] = true; }
            }
            $stat['values_spanning_several_staff_bases'] = count(array_filter($v2b, fn ($x) => count($x) > 1));
            $stat['distinct_values'] = count($v2b);
            $out("   column ".$j($h).': '.$j($stat).' shapes '.$j($top($sh, 6)));
        }
    }
}
