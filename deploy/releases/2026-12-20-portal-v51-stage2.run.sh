#!/bin/bash
# Launcher for the client portal V5.1 release — STAGE2 ONLY (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# hostinger-patch.sh verifies the checksum and the baseline of every replaced file, backs up replaced files and Stage2's
# own database, runs the V5.1 migration (one nullable source-region column) and rebuilds caches. Then: the line-level
# source-region backfill on the SYNTHETIC demo data (verified row by row, derived columns only) and the V5.1 checks
# (requests Coming soon + Admin switch, estimated-addition flags). Claims, amounts and members must be identical before
# and after. Production is never touched.
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=258277da27ec296c0d0b66b0c1b1b6cf81391886
SUM=df4fe206fe4b467cb8464351926ba69ebff3648c41009f6acbc83449e2bdd6a9
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
grep -q '^PORTAL_DEMO_DATA=true' "$APP/.env" || { echo "ABORT: Stage2 is not in demo mode"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/portal-v51-stage2-$REL.done"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
boot='require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\DB::class;'
figures() { (cd "$APP" && "$PHP" -r "$boot"'
  $q = fn () => $d::table("portal_claims")->where("published", true);
  echo "rows=".$d::table("portal_claims")->count()." lines=".$q()->count()." amount=".number_format((float) $q()->sum("amount"), 4, ".", "")." offline=".number_format((float) $q()->sum("amount_offline"), 4, ".", "")
    ." zero=".$q()->where("amount", 0)->count()." estimates=".$q()->where("is_estimate", true)->count()." families=".$q()->whereNotNull("family_key")->distinct()->count("family_key")
    ." members=".$d::table("portal_members")->count()." users=".$d::table("portal_client_users")->count();
  foreach ($q()->selectRaw("month_index m, SUM(amount) s")->groupBy("month_index")->orderBy("month_index")->get() as $r) echo " M".$r->m."=".number_format((float) $r->s, 2, ".", "");
  echo "\n";'); }
BEFORE=$(figures); echo "before: $BEFORE"
S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL --retry 5 "$BASE/deploy/hostinger-patch.sh" -o "$S"
Z="$HOME/deploy-work/portal-v51-$REL.zip"
curl -fsSL --retry 5 --retry-delay 5 "$BASE/deploy/releases/2026-12-20-portal-v51.zip" -o "$Z"
echo "$SUM  $Z" | sha256sum -c - >/dev/null || { echo "FAILED: package checksum"; exit 1; }
bash "$S" "$1" "file://$Z" "$SUM" migrate
rm -f "$S" "$Z"
cd "$APP"
A1=$(figures); echo "after patch: $A1"; [ "$BEFORE" = "$A1" ] || { echo "FAILED: figures changed by the patch"; exit 1; }
L="$HOME/deploy-work/portal-v51-region-stage2.log"
"$PHP" -d memory_limit=1536M artisan portal:source-region kazyon --no-ansi > "$L" 2>&1 || { tail -5 "$L"; rm -f "$L"; echo "FAILED: source-region backfill"; exit 1; }
grep -E '"(batch|status|lines|verified|filled|blank)"|region_(member|staff|history|file|family|unlinked)' "$L" | tr -s ' ' | head -40 || true; rm -f "$L"
F="$HOME/deploy-work/portal-v51-flow-$REL.php"; curl -fsSL --retry 5 "$BASE/deploy/tools/portal-v51-stage2-flow.php" -o "$F"
"$PHP" "$F" || { rm -f "$F"; echo "FAILED: V5.1 checks"; exit 1; }; rm -f "$F"
A2=$(figures); echo "after backfill + checks: $A2"; [ "$BEFORE" = "$A2" ] || { echo "FAILED: figures changed"; exit 1; }
"$PHP" artisan portal:status --no-ansi | tail -8 || true
for u in / /client/login /client/dashboard /client/requests /client/account /client/employees; do echo "web $u $(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com$u")"; done
echo "api people (signed out) $(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' https://stage2.wafa-cbt.com/client/api/people)"
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Stage2 must stay noindex)"
touch "$DONE"; echo "portal V5.1 Stage2 release done"
