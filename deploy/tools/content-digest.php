<?php
// READ-ONLY digest of CMS content, for comparing two sites (e.g. Stage2 vs Production).
// Usage (from wafa-app):  php content-digest.php
// Prints one line per record: "<table> <stable key> <sha1 of its content columns>". Prints no values,
// skips credentials-bearing settings and personal data (leads, users, sessions) — for those only counts.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$skipTables = ['migrations', 'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches',
    'failed_jobs', 'leads', 'analytics_events', 'form_submissions', 'personal_access_tokens'];
$skipColumns = ['id', 'created_at', 'updated_at', 'deleted_at', 'last_login_at', 'last_login_ip'];
$secretKey = '/mail|smtp|password|secret|token|api_?key|recaptcha|turnstile|home_backup/i';

$tables = array_map(fn ($t) => is_array($t) ? $t['name'] : $t, Schema::getTables());
sort($tables);
$norm = function ($v) use (&$norm) {
    if (is_string($v) && $v !== '' && ($v[0] === '{' || $v[0] === '[')) {
        $d = json_decode($v, true);
        if (json_last_error() === JSON_ERROR_NONE) $v = $d;
    }
    if (is_array($v)) { ksort($v); return array_map($norm, $v); }
    return $v;
};
foreach ($tables as $t) {
    if (in_array($t, $skipTables, true)) {
        echo "count $t ".DB::table($t)->count()."\n";
        continue;
    }
    $cols = Schema::getColumnListing($t);
    $keyCol = collect(['key', 'slug', 'path', 'source', 'name'])->first(fn ($c) => in_array($c, $cols, true));
    $rows = [];
    foreach (DB::table($t)->get() as $r) {
        $r = (array) $r;
        $k = $keyCol ? (string) $r[$keyCol] : (string) ($r['id'] ?? '?');
        if (isset($r['locale'])) $k .= '@'.$r['locale'];
        if (isset($r['parent_id']) || isset($r['category_id'])) $k .= '#'.($r['id'] ?? '');
        if ($t === 'settings' && preg_match($secretKey, $k)) { $rows[$k] = 'skipped'; continue; }
        foreach ($skipColumns as $c) unset($r[$c]);
        $rows[$k] = substr(sha1(json_encode($norm($r), JSON_UNESCAPED_UNICODE)), 0, 12);
    }
    ksort($rows);
    echo "count $t ".count($rows)."\n";
    foreach ($rows as $k => $h) echo "$t $k $h\n";
}
echo 'last migration '.DB::table('migrations')->orderByDesc('id')->value('migration')."\n";
