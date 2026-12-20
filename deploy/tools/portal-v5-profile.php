<?php

/**
 * READ-ONLY V5 investigation (run from wafa-app):  php portal-v5-profile.php <client-slug>
 * Aggregates, identifier SHAPES (digits shown as 9, letters as A) and category labels only: no names, no member or
 * staff numbers, no medical detail. Changes nothing.
 */
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$say = fn (string $s) => print $s."\n";
$client = DB::table('portal_clients')->where('slug', $argv[1] ?? 'kazyon')->first() ?? exit("no client\n");
$cid = $client->id;
$shape = fn (?string $v) => $v === null || $v === '' ? '(blank)' : preg_replace(['/\d/', '/[A-Za-z]/'], ['9', 'A'], $v);
$norm = fn (?string $v) => $v === null ? '' : ltrim(preg_replace('/\D/', '', $v), '0');
$claims = fn () => DB::table('portal_claims')->where('client_id', $cid)->where('published', true)->where('is_estimate', false);

$say('== member snapshots');
foreach (DB::table('portal_import_batches')->where('client_id', $cid)->where('type', 'members')->orderBy('id')->get() as $b) {
    $say("  batch #$b->id status=$b->status as_of=".($b->as_of ?? '-').' rows='.DB::table('portal_members')->where('batch_id', $b->id)->count()
        .' published='.DB::table('portal_members')->where('batch_id', $b->id)->where('published', true)->count());
}
$mem = DB::table('portal_members')->where('client_id', $cid)->get(['batch_id', 'published', 'member_no', 'principal_no', 'staff_no', 'relation', 'name', 'plan', 'plan_code', 'branch', 'region', 'is_employee']);
$cur = $mem->where('published', true);

$say('== members plan values without a canonical plan');
foreach ($cur->whereNull('plan_code')->groupBy('plan') as $v => $g) {
    $say('  ['.$v.'] members='.count($g).' relations='.json_encode($g->countBy(fn ($m) => $m->relation ?? '-')->all()));
}
$say('== members region values without a canonical region');
foreach ($cur->whereNull('region')->groupBy('branch') as $v => $g) {
    $say('  ['.$v.'] members='.count($g));
}
$say('== identifier shapes (top 6)');
foreach (['member_no', 'staff_no', 'principal_no'] as $c) {
    $say("  members.$c: ".json_encode($cur->countBy(fn ($m) => $shape($m->$c))->sortDesc()->take(6)->all()));
}
foreach (['member_no', 'staff_no'] as $c) {
    $say("  claims.$c: ".json_encode($claims()->select($c)->distinct()->pluck($c)->countBy(fn ($v) => $shape($v))->sortDesc()->take(6)->all()));
}
$say('  members.relation: '.json_encode($cur->countBy(fn ($m) => $m->relation ?? '-')->all()).' is_employee: '.json_encode($cur->countBy(fn ($m) => var_export($m->is_employee, true))->all()));
$say('  claims.relation: '.json_encode($claims()->selectRaw("COALESCE(relation,'-') r, COUNT(*) n")->groupBy('relation')->pluck('n', 'r')->all()));

$say('== unlinked region lines');
$un = $claims()->whereNull('region')->get(['member_no', 'staff_no', 'family_key', 'family_role', 'amount']);
$say('  lines='.$un->count().' amount='.round($un->sum('amount'), 2).' distinct people='.$un->map(fn ($r) => $r->member_no.'|'.$r->staff_no)->unique()->count());
$byMemberCur = $cur->whereNotNull('member_no')->groupBy('member_no');
$byMemberAll = $mem->whereNotNull('member_no')->groupBy('member_no');
$byStaffCur = $cur->whereNotNull('staff_no')->groupBy(fn ($m) => $norm($m->staff_no));
$cat = [];
foreach ($un as $r) {
    $k = match (true) {
        $r->member_no === null || $r->member_no === '' => 'no member number',
        isset($byMemberCur[$r->member_no]) && $byMemberCur[$r->member_no]->pluck('region')->filter()->unique()->count() > 1 => 'current list: several regions',
        isset($byMemberCur[$r->member_no]) && $byMemberCur[$r->member_no]->pluck('region')->filter()->isEmpty() => 'current list: region unmapped',
        isset($byMemberCur[$r->member_no]) => 'current list: should link',
        isset($byMemberAll[$r->member_no]) => 'only in an older snapshot',
        default => 'not in any members snapshot',
    };
    $cat[$k] = ($cat[$k] ?? 0) + 1;
}
$say('  by cause: '.json_encode($cat));
$sfx = 0; $sfxMatch = 0; $plainMatch = 0;
foreach ($un as $r) {
    if ($r->staff_no && preg_match('/^(.+?)-(\d{1,3})$/', $r->staff_no, $m)) {
        $sfx++;
        if (isset($byStaffCur[$norm($m[1])])) {
            $sfxMatch++;
        }
    } elseif ($r->staff_no && isset($byStaffCur[$norm($r->staff_no)])) {
        $plainMatch++;
    }
}
$say("  staff numbers: suffixed=$sfx principal-staff found in current list (digits, no leading zeros)=$sfxMatch; plain staff found=$plainMatch");
$fam = $un->whereNotNull('family_key')->pluck('family_key')->unique();
$famRegions = $claims()->whereIn('family_key', $fam->all())->whereNotNull('region')->selectRaw('family_key, COUNT(DISTINCT region) n')->groupBy('family_key')->pluck('n', 'family_key');
$say('  unlinked lines with a family: '.$un->whereNotNull('family_key')->count().'; their families with one known region='.$famRegions->filter(fn ($n) => $n == 1)->count()
    .' several='.$famRegions->filter(fn ($n) => $n > 1)->count().' none='.($fam->count() - $famRegions->count()));

$say('== staff-number linkage claims -> members (whole dataset)');
$cs = $claims()->whereNotNull('staff_no')->distinct()->pluck('staff_no');
$exact = $cs->filter(fn ($s) => $cur->firstWhere('staff_no', $s))->count();
$digits = $cs->filter(fn ($s) => isset($byStaffCur[$norm(preg_replace('/-\d{1,3}$/', '', $s))]))->count();
$say("  distinct claim staff numbers=".$cs->count()." exact match=$exact principal-part digits match=$digits");
$cm = $claims()->whereNotNull('member_no')->distinct()->pluck('member_no');
$say('  distinct claim member numbers='.$cm->count().' in current list='.$cm->filter(fn ($m) => isset($byMemberCur[$m]))->count().' in any snapshot='.$cm->filter(fn ($m) => isset($byMemberAll[$m]))->count());

$say('== principal names');
$fams = $claims()->whereNotNull('family_key')->selectRaw("family_key, MAX(CASE WHEN family_role='principal' THEN member_name END) p, MAX(CASE WHEN family_role='principal' THEN 1 ELSE 0 END) hasp, MAX(staff_no) s")->groupBy('family_key')->get();
$noName = $fams->filter(fn ($f) => ! $f->p);
$say('  families='.$fams->count().' with principal line='.$fams->where('hasp', 1)->count().' principal name known='.$fams->filter(fn ($f) => $f->p)->count().' unknown='.$noName->count());
$res = ['principal via staff number, current list' => 0, 'several candidates' => 0, 'not found' => 0];
foreach ($noName as $f) {
    $base = preg_replace('/-\d{1,3}$/', '', (string) $f->s);
    $cands = ($byStaffCur[$norm($base)] ?? collect())->filter(fn ($m) => in_array(strtoupper((string) $m->relation), ['PRINCIPAL', 'EMPLOYEE', 'SELF'], true) || $m->is_employee || $m->member_no === $m->principal_no);
    $k = $cands->count() === 1 ? 'principal via staff number, current list' : ($cands->count() > 1 ? 'several candidates' : 'not found');
    $res[$k]++;
}
$say('  unknown-name families resolvable: '.json_encode($res));
$say('== service categories (lines, amount)');
foreach ($claims()->selectRaw("COALESCE(sub_category,'(blank)') v, COUNT(*) n, SUM(amount) s")->groupBy('sub_category')->orderByDesc('n')->get() as $r) {
    $say('  ['.$r->v.'] '.$r->n.' '.round((float) $r->s, 2));
}
$say('== medical_category values (top 15)');
foreach ($claims()->selectRaw("COALESCE(medical_category,'(blank)') v, COUNT(*) n")->groupBy('medical_category')->orderByDesc('n')->limit(15)->get() as $r) {
    $say('  ['.$r->v.'] '.$r->n);
}
$say('== mail: '.config('mail.default').' from='.(config('mail.from.address') ? 'set' : 'unset').' queue='.config('queue.default'));
$say('== clamav: '.(trim((string) shell_exec('command -v clamscan clamdscan 2>/dev/null')) ?: 'none'));
$say('== portal users: '.json_encode(DB::table('portal_client_users')->where('client_id', $cid)->selectRaw('role, is_active, COUNT(*) n')->groupBy('role', 'is_active')->get()));
$say('== admin users: '.DB::table('users')->count());
