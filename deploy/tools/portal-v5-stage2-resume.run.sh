#!/bin/bash
# STAGE2 ONLY: resumes the V5 Stage2 release after the patch step (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# Runs only when the V5 files are already in place; logs to ~/deploy-work/portal-v5-stage2-resume.log (aggregates only).
set -uo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: Stage2 only"; exit 1; }
REL=40cc1a3181e5c3a02918225fe33dbd5d47f74b6a
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
APP="$HOME/domains/$1/wafa-app"; DONE="$HOME/deploy-work/portal-v5-stage2-$REL.done"; LOG="$HOME/deploy-work/portal-v5-stage2-resume.log"
[ -e "$DONE" ] && { echo "already done"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || exit 0
exec > >(tee "$LOG") 2>&1
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" && grep -q '^PORTAL_DEMO_DATA=true' "$APP/.env" || { echo "ABORT: not Stage2 demo"; exit 1; }
[ "$(sha256sum "$APP/config/portal.php" | cut -d' ' -f1)" = "011466478d83a27cfa81d6a45d7092c7177e372d5a6aa9326bd0c4133b0fb987" ] || { echo "ABORT: V5 files not in place"; exit 1; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && { echo "$p"; break; }; done)
cd "$APP"
boot='require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\DB::class;'
figures() { "$PHP" -r "$boot"'$q = fn () => $d::table("portal_claims")->where("published", true); echo "lines=".$q()->count()." amount=".number_format((float) $q()->sum("amount"), 4, ".", "")." members=".$d::table("portal_members")->count()." users=".$d::table("portal_client_users")->count()."\n";'; }
echo "migration: $("$PHP" artisan migrate:status --no-ansi 2>&1 | grep -c 'portal_v5_services.*Ran')"
echo "tables: $("$PHP" -r "$boot"'echo $d::table("portal_service_requests")->count();' 2>&1 | tail -1) requests"
"$PHP" -r "$boot"'echo "demo client: ".App\Models\Portal\Client::query()->where("slug","kazyon")->get(["is_demo"])->toJson()." super admins: ".App\Models\User::query()->where("role", App\Models\User::ROLE_SUPER_ADMIN)->where("is_active", true)->count()."\n";' 2>&1 | tail -2
B=$(figures); echo "before: $B"
"$PHP" artisan portal:catalog kazyon "--alias=service:Surgery / Operations=In-Hospital" --no-ansi > "$HOME/deploy-work/v5a.log" 2>&1; echo "alias exit=$?"; sed -n 1,3p "$HOME/deploy-work/v5a.log"; rm -f "$HOME/deploy-work/v5a.log"
F="$HOME/deploy-work/portal-v5-flow.php"; curl -fsSL "$BASE/deploy/tools/portal-v5-stage2-flow.php" -o "$F"; "$PHP" "$F" 2>&1 | tail -6; FL=${PIPESTATUS[0]}; rm -f "$F"; echo "flow exit=$FL"
A=$(figures); echo "after: $A"
"$PHP" artisan portal:status --no-ansi 2>&1 | tail -6
for u in / /client/login /client/dashboard /client/requests /client/account /client/employees; do echo "web $u $(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com$u")"; done
if [ "$FL" = 0 ] && [ "$A" = "$B" ]; then touch "$DONE"; echo "portal V5 Stage2 release done"; else echo "NOT DONE"; fi
