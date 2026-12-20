#!/bin/bash
# Launcher for the client portal V4 release — STAGE2 ONLY (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# hostinger-patch.sh verifies the checksum and the baseline of every replaced file, backs up replaced files and Stage2's
# own database, runs the V4 migration (derived plan/region columns, mapping table, exception pool) and rebuilds caches.
# Then applies the SYNTHETIC demo catalog. Amounts must be identical before and after. Production is never touched.
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=e542699b0c4e866a48be8c6688e96dd4243c2aba
SUM=444d9ae90eb3d8bdab0221beacf7766249161bae33003bdc4692121881e57ffe
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
grep -q '^PORTAL_DEMO_DATA=true' "$APP/.env" || { echo "ABORT: Stage2 is not in demo mode"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/portal-v4-stage2-$REL.done"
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
bash "$S" "$1" "$BASE/deploy/releases/2026-12-20-portal-v4.zip" "$SUM" migrate
rm -f "$S"
cd "$APP"
A1=$(figures); echo "after patch: $A1"; [ "$BEFORE" = "$A1" ] || { echo "FAILED: figures changed by the patch"; exit 1; }
"$PHP" artisan portal:catalog kazyon --preset=demo --no-ansi | "$PHP" -r '$s = stream_get_contents(STDIN); $p = strpos($s, "{"); echo substr($s, 0, $p); $j = json_decode(substr($s, $p), true);
  echo json_encode(["claims" => array_diff_key($j["claims"] ?? [], ["by_region" => 1, "by_plan" => 1]), "members" => $j["members"] ?? null, "review" => $j["review"] ?? null]), "\n";'
A2=$(figures); echo "after catalog: $A2"; [ "$BEFORE" = "$A2" ] || { echo "FAILED: figures changed by the catalog"; exit 1; }
"$PHP" artisan portal:status --no-ansi | tail -8 || true
for u in / /client/login /client/dashboard /client/zero-value; do echo "web $u $(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com$u")"; done
echo "api people (signed out) $(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' https://stage2.wafa-cbt.com/client/api/people)"
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Stage2 must stay noindex)"
touch "$DONE"; echo "portal V4 Stage2 release done"
