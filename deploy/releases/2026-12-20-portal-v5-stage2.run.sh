#!/bin/bash
# Launcher for the client portal V5 release — STAGE2 ONLY (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# hostinger-patch.sh verifies the checksum and the baseline of every replaced file, backs up replaced files and Stage2's
# own database, runs the V5 migration (service requests, notifications, account columns) and rebuilds caches.
# Then: the owner-confirmed In-Hospital = Surgery / Operations alias (the demo catalog has no HQ region), a SYNTHETIC end-to-end service-request flow
# on the demo client (Stage2 only). Claims, amounts and members must be identical before and after. Production is never touched.
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=40cc1a3181e5c3a02918225fe33dbd5d47f74b6a
SUM=06a3816b278007395c03742f2d11c4122b1bd1b1e40f338be965ecf443494c0b
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
grep -q '^PORTAL_DEMO_DATA=true' "$APP/.env" || { echo "ABORT: Stage2 is not in demo mode"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/portal-v5-stage2-$REL.done"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
boot='require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\DB::class;'
figures() { (cd "$APP" && "$PHP" -r "$boot"'
  $q = fn () => $d::table("portal_claims")->where("published", true);
  echo "rows=".$d::table("portal_claims")->count()." lines=".$q()->count()." amount=".number_format((float) $q()->sum("amount"), 4, ".", "")." zero=".$q()->where("amount", 0)->count()
    ." estimates=".$q()->where("is_estimate", true)->count()." families=".$q()->whereNotNull("family_key")->distinct()->count("family_key")." members=".$d::table("portal_members")->count()." users=".$d::table("portal_client_users")->count();
  foreach ($q()->selectRaw("month_index m, SUM(amount) s")->groupBy("month_index")->orderBy("month_index")->get() as $r) echo " M".$r->m."=".number_format((float) $r->s, 2, ".", "");
  echo "\n";'); }
BEFORE=$(figures); echo "before: $BEFORE"
S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-20-portal-v5.zip" "$SUM" migrate
rm -f "$S"
cd "$APP"
A1=$(figures); echo "after patch: $A1"; [ "$BEFORE" = "$A1" ] || { echo "FAILED: figures changed by the patch"; exit 1; }
L="$HOME/deploy-work/portal-v5-alias.log"  # the demo catalog has no "HQ" region
"$PHP" artisan portal:catalog kazyon "--alias=service:Surgery / Operations=In-Hospital" --no-ansi > "$L"; sed -n 1,2p "$L"; rm -f "$L"
F="$HOME/deploy-work/portal-v5-flow-$REL.php"; curl -fsSL "$BASE/deploy/tools/portal-v5-stage2-flow.php" -o "$F"
"$PHP" "$F" || { rm -f "$F"; echo "FAILED: synthetic flow"; exit 1; }; rm -f "$F"
A2=$(figures); echo "after aliases + flow: $A2"; [ "$BEFORE" = "$A2" ] || { echo "FAILED: figures changed by aliases or flow"; exit 1; }
"$PHP" artisan portal:status --no-ansi | tail -8 || true
for u in / /client/login /client/dashboard /client/requests /client/account /client/employees; do echo "web $u $(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com$u")"; done
echo "api people (signed out) $(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' https://stage2.wafa-cbt.com/client/api/people)"
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Stage2 must stay noindex)"
touch "$DONE"; echo "portal V5 Stage2 release done"
