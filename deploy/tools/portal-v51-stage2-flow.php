<?php

/*
 * STAGE2 ONLY: V5.1 checks on the SYNTHETIC demo client (run from wafa-app/ by the V5.1 Stage2 launcher).
 * Refuses to run unless APP_URL is Stage2 and PORTAL_DEMO_DATA is on. Prints only aggregates and pass/fail lines.
 *  1. Service requests are OFF by default and refused by the service layer; the WAFA Admin switch opens them (a synthetic
 *     request is saved and cancelled), then the switch is put back OFF and the synthetic request removed.
 *  2. Estimated-addition flags for the whole selection, months 1–3 only and months 4–6 only.
 *  3. Claims, amounts and members identical before and after.
 */

use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\Member;
use App\Models\Portal\ServiceRequest;
use App\Models\Setting;
use App\Portal\ClaimAnalytics;
use App\Portal\ClaimFilters;
use App\Portal\Requests\RequestService;
use App\Portal\Requests\RequestTypes;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\HttpKernel\Exception\HttpException;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$fail = function (string $m) {
    throw new LogicException($m);
};
if (! str_starts_with((string) config('app.url'), 'https://stage2.wafa-cbt.com') || ! config('portal.demo_data')) {
    echo "FLOW FAILED: not Stage2 demo mode\n";
    exit(1);
}
config(['mail.default' => 'log']);
$client = Client::query()->where('is_demo', true)->where('slug', 'kazyon')->first();
if (! $client) {
    echo "FLOW FAILED: no demo client\n";
    exit(1);
}
$user = ClientUser::query()->withoutGlobalScopes()->forceCreate(['client_id' => $client->id, 'name' => 'Stage2 V5.1 check', 'email' => 'v51-flow-'.bin2hex(random_bytes(4)).'@stage2.invalid',
    'password' => bin2hex(random_bytes(24)), 'role' => 'client_admin', 'is_active' => true]);
$created = null;
try {
    auth('client')->setUser($user);
    $sum = fn () => [Claim::query()->withoutGlobalScopes()->where('published', true)->count(), round((float) Claim::query()->withoutGlobalScopes()->where('published', true)->sum('amount'), 4),
        Member::query()->withoutGlobalScopes()->where('published', true)->count()];
    $before = $sum();
    $requestsBefore = ServiceRequest::query()->withoutGlobalScopes()->count();

    RequestTypes::live() && $fail('service requests are open by default');
    try {
        RequestService::save($user, 'member_addition', [], [], false);
        $fail('a request was accepted while disabled');
    } catch (HttpException $e) {
        $e->getStatusCode() === 403 || $fail('unexpected status '.$e->getStatusCode());
    }
    echo 'requests off by default: refused (403); cards='.count(RequestTypes::enabled($client))."\n";

    Setting::put(RequestTypes::FEATURES, ['requests_enabled' => true]);
    Setting::flush();
    RequestTypes::live() || $fail('switch did not open requests');
    $member = Member::query()->withoutGlobalScopes()->where('client_id', $client->id)->where('published', true)->first() ?? $fail('no demo member');
    $created = RequestService::save($user, 'member_deletion', ['member' => RequestService::memberToken($member), 'deletion_date' => now()->addDays(10)->toDateString(), 'reason' => 'resignation'], [], false);
    RequestService::cancel($created->fresh(), $user, 'Stage2 V5.1 synthetic check');
    echo 'switch on: synthetic draft saved and cancelled (status='.$created->fresh()->status.")\n";
    Setting::put(RequestTypes::FEATURES, ['requests_enabled' => false]);
    Setting::flush();
    RequestTypes::live() && $fail('switch did not close requests');
    echo "switch off again: requests closed\n";

    $flag = function (array $values) use ($user) {
        return (new ClaimAnalytics(new ClaimFilters($user, $values)))->totals()['estimated'] ? 'yes' : 'no';
    };
    echo 'estimated flag: all='.$flag([]).' months1-3='.$flag(['months' => [1, 2, 3]]).' months4-6='.$flag(['months' => [4, 5, 6]])."\n";
    $flag(['months' => [1, 2, 3]]) === 'yes' && Claim::query()->withoutGlobalScopes()->where('client_id', $client->id)->whereIn('month_index', [1, 2, 3])
        ->where('amount_offline', '>', 0)->doesntExist() && $fail('notice flagged for months without an addition');

    $sum() === $before || $fail('claims or members changed');
    echo "stage2 V5.1 checks passed (claims, amounts and members unchanged)\n";
} catch (Throwable $e) {
    echo 'FLOW FAILED: '.$e->getMessage()."\n";
    $code = 1;
} finally {
    Setting::put(RequestTypes::FEATURES, ['requests_enabled' => false]);
    Setting::flush();
    if ($created) {
        $created->files()->get()->each->delete();
        $created->events()->delete();
        $created->delete();
    }
    auth('client')->logout();
    ClientUser::query()->withoutGlobalScopes()->whereKey($user->id)->delete();
    echo 'cleanup: synthetic request removed='.($created && ServiceRequest::query()->withoutGlobalScopes()->whereKey($created->id)->exists() ? 'NO' : 'yes')
        .' temporary user removed='.(ClientUser::query()->withoutGlobalScopes()->whereKey($user->id)->exists() ? 'NO' : 'yes')
        .' requests='.ServiceRequest::query()->withoutGlobalScopes()->count().' (before '.($requestsBefore ?? '?').")\n";
}
exit($code ?? 0);
