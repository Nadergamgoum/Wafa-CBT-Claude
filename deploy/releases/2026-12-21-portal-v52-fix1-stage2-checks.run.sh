#!/bin/bash
# STAGE2 ONLY: completes the V5.2 fix1 Stage2 verification after the patch was applied but the check script URL was wrong.
# Verifies the patched file matches the package, runs the V5.2 Stage2 checks on SYNTHETIC data, compares figures, checks
# pages, then records the Stage2 verification marker for package 3f54adc9e75f51d687bd790263112e9ba3aa05c8. Changes no data except the synthetic check rows,
# which the check script removes.
set -euo pipefail
main() {
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: stage2 only"; exit 1; }
REL=3f54adc9e75f51d687bd790263112e9ba3aa05c8
FLOW=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL/deploy/tools/portal-v52-stage2-flow.php
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"; W="$HOME/deploy-work"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
grep -q '^PORTAL_DEMO_DATA=true' "$APP/.env" || { echo "ABORT: Stage2 is not in demo mode"; exit 1; }
DONE="$W/portal-v52f1-stage2-$REL.done"; [ -e "$DONE" ] && { echo "already verified"; exit 0; }
CHK="$W/portal-v52f1-stage2-checks.failed"; [ -e "$CHK" ] && { echo "a previous check run failed: $(cat "$CHK")"; exit 0; }
exec 9>"$W/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
fail() { echo "FAILED: $1"; echo "$(date -u +%FT%TZ) $1" > "$CHK"; exit 1; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
cd "$APP"
[ "$(sha256sum app/Http/Controllers/Portal/PolicyController.php | cut -d' ' -f1)" = "eebbf7a406a836af204c88f7bc2d759f710ed2506ad2ae05f0b47079da351472" ] || fail "patched file does not match the package"
echo "patched file verified"
fig() { "$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\DB::class;
  $q = fn () => $d::table("portal_claims")->where("published", true); echo "lines=".$q()->count()." amount=".number_format((float) $q()->sum("amount"), 4, ".", "")." members=".$d::table("portal_members")->count()." users=".$d::table("portal_client_users")->count();'; }
B=$(fig); echo "before: $B"
F="$W/portal-v52f1-flow.php"; curl -fsSL --retry 5 "$FLOW" -o "$F" || fail "flow download"
"$PHP" "$F" || { rm -f "$F"; fail "V5.2 checks"; }; rm -f "$F"
A=$(fig); echo "after: $A"; [ "$B" = "$A" ] || fail "figures changed"
for u in / /ar /client/login; do c=$(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com$u"); echo "web $u $c"; [ "$c" = 200 ] || fail "page $u returned $c"; done
for u in /client/support/new /client/requests/new/urgent; do c=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' "https://stage2.wafa-cbt.com$u"); echo "POST $u (signed out) $c"; [ "$c" = 401 ] || [ "$c" = 419 ] || fail "POST $u returned $c"; done
rm -f "$W/portal-v52f1-stage2-$REL.failed"
touch "$DONE"; echo "portal V5.2 fix1 Stage2 verification done"
}
mkdir -p "$HOME/deploy-work"
main "$@" 2>&1 | tee -a "$HOME/deploy-work/v52f1-stage2.log"
exit "${PIPESTATUS[0]}"
