<?php
// READ-ONLY application audit (run from wafa-app):  php server-audit.php
// Prints configuration STATUS, never values of secrets: passwords/keys are reported as set / not set,
// the database name only as a short fingerprint (to prove two sites use different databases),
// email addresses masked. Changes nothing.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

$mask = function (?string $e): string {
    $e = trim((string) $e);
    if ($e === '') return '(empty)';
    if (! str_contains($e, '@')) return '(not an email)';
    [$u, $d] = explode('@', $e, 2);
    return mb_substr($u, 0, 1).str_repeat('*', max(2, mb_strlen($u) - 1)).'@'.$d;
};
$fp = fn ($v) => $v === null || $v === '' ? '(empty)' : substr(hash('sha256', (string) $v), 0, 8);
$yn = fn ($v) => filled($v) ? 'set' : 'NOT SET';

echo "== environment (values of secrets are never printed)\n";
$env = Dotenv\Dotenv::createArrayBacked(getcwd())->load();
foreach (['APP_ENV', 'APP_DEBUG', 'APP_URL', 'APP_LOCALE', 'LOG_CHANNEL', 'LOG_LEVEL', 'SEO_FORCE_NOINDEX', 'SESSION_DRIVER', 'SESSION_ENCRYPT',
    'SESSION_SECURE_COOKIE', 'SESSION_HTTP_ONLY', 'SESSION_SAME_SITE', 'SESSION_LIFETIME', 'CACHE_STORE', 'QUEUE_CONNECTION', 'DB_CONNECTION', 'DB_HOST',
    'MAIL_MAILER', 'MAIL_HOST', 'MAIL_PORT', 'APP_PUBLIC_PATH'] as $k) {
    echo str_pad($k, 22).' '.(array_key_exists($k, $env) ? ($env[$k] === '' ? '(empty)' : $env[$k]) : '(not in .env)')."\n";
}
foreach (['APP_KEY', 'DB_USERNAME', 'DB_PASSWORD', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'INSTALL_TOKEN'] as $k) {
    echo str_pad($k, 22).' '.$yn($env[$k] ?? null)."\n";
}
echo str_pad('DB_DATABASE', 22).' fingerprint '.$fp($env['DB_DATABASE'] ?? null)."\n";
echo str_pad('APP_KEY', 22).' fingerprint '.$fp($env['APP_KEY'] ?? null)."\n";
echo 'runtime: env='.app()->environment().' debug='.var_export(config('app.debug'), true).' url='.config('app.url')
    .' session.secure='.var_export(config('session.secure'), true).' session.encrypt='.var_export(config('session.encrypt'), true)
    .' session.http_only='.var_export(config('session.http_only'), true).' same_site='.config('session.same_site')."\n";
echo 'config cached='.(app()->configurationIsCached() ? 'yes' : 'no').' routes cached='.(app()->routesAreCached() ? 'yes' : 'no')
    .' events cached='.(app()->eventsAreCached() ? 'yes' : 'no').' maintenance='.(app()->isDownForMaintenance() ? 'ON' : 'off')."\n";
echo 'php '.PHP_VERSION.' upload_max_filesize='.ini_get('upload_max_filesize').' post_max_size='.ini_get('post_max_size').' memory_limit='.ini_get('memory_limit')."\n";
echo 'database connection: ';
try { DB::select('select 1'); echo "ok (".DB::connection()->getDriverName().")\n"; } catch (Throwable $e) { echo "FAILED (".class_basename($e).")\n"; }

echo "\n== migrations\n";
Artisan::call('migrate:status', ['--no-interaction' => true]);
$st = Artisan::output();
echo 'ran='.substr_count($st, 'Ran').' pending='.substr_count($st, 'Pending')."\n";

echo "\n== admin users\n";
foreach (DB::table('users')->orderBy('id')->get() as $u) {
    echo "#{$u->id} role=".($u->role ?? '?').' active='.($u->is_active ?? '?').' email='.$mask($u->email ?? '').' username='.(filled($u->username ?? null) ? 'set' : '-')
        .' last_login='.($u->last_login_at ?? 'never')."\n";
}

echo "\n== enquiries (leads)\n";
$leads = DB::table('leads')->get();
echo 'count='.$leads->count()."\n";
foreach ($leads as $l) {
    $email = (string) ($l->email ?? '');
    $test = preg_match('/example\.(com|org|net)$|@test\.|qa-test|^test@/i', $email) || preg_match('/\b(qa|test)\b/i', (string) ($l->name ?? ''));
    echo "#{$l->id} ".($l->created_at ?? '').' type='.($l->type ?? '?').' email='.$mask($email).($test ? '  <-- looks like a TEST record' : '')."\n";
}

echo "\n== media integrity\n";
$media = DB::table('media')->orderBy('id')->get();
$dupPath = $media->groupBy('path')->filter(fn ($g) => $g->count() > 1)->keys();
$hashes = [];
$missing = 0;
foreach ($media as $m) {
    $p = Storage::disk($m->disk)->path($m->path);
    if (! is_file($p)) { $missing++; echo "MISSING FILE for media #{$m->id} {$m->path}\n"; continue; }
    $hashes[sha1_file($p)][] = $m->id;
}
$dupHash = array_filter($hashes, fn ($ids) => count($ids) > 1);
echo 'records='.$media->count().' missing_files='.$missing.' duplicate_paths='.$dupPath->count().' duplicate_file_contents='.count($dupHash)."\n";
foreach ($dupHash as $ids) echo 'identical files: media #'.implode(', #', $ids)."\n";
$root = Storage::disk('media')->path('');
$onDisk = 0;
if (is_dir($root)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) $onDisk++;
echo 'files under uploads/: '.$onDisk."\n";

echo "\n== content counts\n";
foreach (['pages', 'services', 'service_categories', 'training_programs', 'posts', 'faqs', 'engagements', 'menus', 'redirects', 'settings', 'team_members', 'testimonials'] as $t) {
    echo str_pad($t, 20).DB::table($t)->count()."\n";
}

echo "\n== email (SMTP) settings — status only\n";
$mail = App\Support\MailSettings::stored();
echo 'saved in admin: '.(empty($mail) ? 'NO (never saved)' : 'yes')."\n";
echo 'notifications enabled: '.(App\Support\MailSettings::notificationsEnabled() ? 'yes' : 'no')."\n";
echo 'recipient (effective): '.$mask(App\Support\MailSettings::recipient())."\n";
echo 'smtp host: '.(filled($mail['host'] ?? null) ? $mail['host'] : '(not set)').' port: '.($mail['port'] ?? '-').' encryption: '.($mail['encryption'] ?? '-')."\n";
echo 'smtp username: '.$yn($mail['username'] ?? null).' password: '.(App\Support\MailSettings::hasPassword() ? 'set (encrypted)' : 'NOT SET')
    .' decrypts: '.(App\Support\MailSettings::hasPassword() ? (App\Support\MailSettings::password() !== null ? 'yes' : 'NO') : '-')."\n";
echo 'sender: '.$mask($mail['from_address'] ?? null).' name: '.($mail['from_name'] ?? '(default)')."\n";
App\Support\MailSettings::apply();
echo 'effective mailer: '.config('mail.default').' from: '.$mask(config('mail.from.address'))."\n";

echo "\n== social settings — status only\n";
foreach ((setting('social.items') ?: []) as $s) echo ($s['platform'] ?? '?').': '.(filled($s['url'] ?? null) ? 'URL set' : 'empty').' / '.(($s['enabled'] ?? false) ? 'enabled' : 'disabled')."\n";

echo "\n== logs (storage/logs)\n";
foreach (glob(storage_path('logs/*.log')) ?: [] as $f) {
    $c = (string) file_get_contents($f);
    $lvl = [];
    foreach (['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR', 'WARNING'] as $L) $lvl[] = $L.'='.preg_match_all('/\]\s\w+\.'.$L.':/', $c);
    echo basename($f).' '.round(filesize($f) / 1024).'K '.implode(' ', $lvl).' mentions_of_password='.preg_match_all('/password/i', $c)."\n";
    preg_match_all('/\]\s\w+\.(ERROR|CRITICAL|WARNING):\s([^\n]{0,140})/', $c, $mm);
    $top = array_count_values(array_map(fn ($s) => preg_replace('/(password|pass|secret|token|key)\S*/i', '$1[...]', $s), $mm[2]));
    arsort($top);
    foreach (array_slice($top, 0, 6, true) as $msg => $n) echo "   {$n}x {$msg}\n";
}
