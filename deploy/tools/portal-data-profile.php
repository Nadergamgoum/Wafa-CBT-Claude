<?php
/**
 * READ-ONLY data profile of a client's published consumption, for dashboard design (run from wafa-app):
 *   php portal-data-profile.php <client-slug>
 * Prints aggregates only: counts, amount distribution, service/class/plan LABELS (no person data), source column
 * headers (names only), user roles and portal settings. Never prints a person's name, number, diagnosis or provider.
 */
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Portal\Client;
use Illuminate\Support\Facades\DB;

$out = fn (string $s) => print($s."\n");
$j = fn ($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$client = Client::query()->where('slug', $argv[1] ?? 'kazyon')->firstOrFail();
$base = fn () => DB::table('portal_claims')->where('client_id', $client->id)->where('published', true);

$out("== data profile: client #{$client->id} member_level_access=".(int) $client->member_level_access.' family_link='.$client->family_link
    .' small_group_threshold='.$client->small_group_threshold.' field_access='.$j($client->field_access));
$out('users by role/active: '.$j(DB::table('portal_client_users')->where('client_id', $client->id)->selectRaw('role, is_active, COUNT(*) n')->groupBy('role', 'is_active')->get()));
$out('clients total='.DB::table('portal_clients')->count().' demo='.DB::table('portal_clients')->where('is_demo', true)->count());

$r = $base()->selectRaw('COUNT(*) n, SUM(amount) a, SUM(CASE WHEN amount = 0 THEN 1 ELSE 0 END) zero, SUM(CASE WHEN amount < 0 THEN 1 ELSE 0 END) neg,
    SUM(CASE WHEN amount < 0 THEN amount ELSE 0 END) neg_amt, MAX(amount) mx, SUM(CASE WHEN is_estimate = 1 THEN 1 ELSE 0 END) est,
    SUM(CASE WHEN diagnosis IS NULL OR diagnosis = \'\' THEN 1 ELSE 0 END) no_dx, SUM(CASE WHEN provider IS NULL OR provider = \'\' THEN 1 ELSE 0 END) no_prov,
    COUNT(DISTINCT provider) providers, COUNT(DISTINCT diagnosis) diagnoses, COUNT(DISTINCT icd_code) icds, COUNT(DISTINCT member_no) members,
    SUM(CASE WHEN member_name IS NULL OR member_name = \'\' THEN 1 ELSE 0 END) no_name')->first();
$out('totals: '.$j($r));
foreach ([[0, 0], [0.01, 100], [100, 500], [500, 1000], [1000, 5000], [5000, 20000], [20000, 100000], [100000, 1e12]] as [$a, $b]) {
    $x = $base()->where('amount', '>=', $a)->where('amount', $a === 0 ? '<=' : '<', $b)->selectRaw('COUNT(*) n, SUM(amount) s')->first();
    $out("  amount [$a,$b): n={$x->n} sum=".round((float) $x->s, 2));
}
foreach (['sub_category', 'medical_category', 'coverage_code', 'class', 'plan', 'claim_status', 'relation', 'member_status', 'gender', 'confinement_type'] as $col) {
    $rows = $base()->selectRaw("$col v, COUNT(*) n, SUM(amount) s, SUM(CASE WHEN amount = 0 THEN 1 ELSE 0 END) z")->groupBy($col)->orderByDesc('s')->limit(25)->get()
        ->map(fn ($x) => [$x->v, (int) $x->n, round((float) $x->s, 2), (int) $x->z]);
    $out("$col (distinct=".$base()->distinct()->count($col).'): '.$j($rows));
}
foreach (['is_emergency', 'is_chronic', 'is_reimbursement'] as $col) {
    $out("$col: ".$j($base()->selectRaw("$col v, COUNT(*) n, SUM(amount) s")->groupBy($col)->get()));
}
// Provider concentration (no names).
$prov = $base()->whereNotNull('provider')->selectRaw('SUM(amount) s')->groupBy('provider')->orderByDesc('s')->pluck('s')->map(fn ($v) => (float) $v);
$tot = $prov->sum() ?: 1;
$out('provider concentration: top1='.round($prov->take(1)->sum() / $tot * 100, 1).'% top5='.round($prov->take(5)->sum() / $tot * 100, 1).'% top10='.round($prov->take(10)->sum() / $tot * 100, 1).'% n='.$prov->count());
$mem = $base()->selectRaw("SUM(amount) s")->groupByRaw("COALESCE(member_no, staff_no, '')")->orderByDesc('s')->pluck('s')->map(fn ($v) => (float) $v);
$mt = $mem->sum() ?: 1; $n = $mem->count();
$out('member concentration: n='.$n.' top1%='.round($mem->take(max(1, (int) round($n * .01)))->sum() / $mt * 100, 1).'% top5%='.round($mem->take(max(1, (int) round($n * .05)))->sum() / $mt * 100, 1).'% top10%='.round($mem->take(max(1, (int) round($n * .1)))->sum() / $mt * 100, 1).'%');
$out('month_index: '.$j($base()->selectRaw('month_index m, COUNT(*) n, SUM(amount) s, SUM(CASE WHEN amount = 0 THEN 1 ELSE 0 END) z')->groupBy('month_index')->orderBy('month_index')->get()));
foreach (DB::table('portal_import_batches')->where('client_id', $client->id)->get(['id', 'type', 'status', 'headers', 'column_map']) as $b) {
    $out("batch #{$b->id} {$b->type}/{$b->status} headers=".$b->headers.' map='.$b->column_map);
}
$out('members rows='.DB::table('portal_members')->where('client_id', $client->id)->count().' offline='.DB::table('portal_offline_adjustments')->where('client_id', $client->id)->count());
$out('== end');
