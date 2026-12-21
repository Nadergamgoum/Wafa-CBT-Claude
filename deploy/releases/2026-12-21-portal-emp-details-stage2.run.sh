#!/bin/bash
# Launcher for the Employees & Families consumption-details release — STAGE2 ONLY (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# Presentation only: two language files and the compiled portal assets. No migration, no data change.
# hostinger-patch.sh verifies the checksum and the baseline of every replaced file and backs up the replaced files and
# Stage2's own database. Claims, amounts and members must be identical before and after. Production is never touched.
set -euo pipefail
main() {
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=af3ba56ee9b35299d842a325a3b8c5c1fd6a86d1
SUM=8e685d839dc5485e89580426516a4673341d04ff2ab66a650c4a0cad71086701
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
grep -q '^PORTAL_DEMO_DATA=true' "$APP/.env" || { echo "ABORT: Stage2 is not in demo mode"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/portal-empws-stage2-$REL.done"; FAILED="$HOME/deploy-work/portal-empws-stage2-$REL.failed"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
[ -e "$FAILED" ] && { echo "a previous run failed: $(cat "$FAILED")"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
fail() { echo "FAILED: $1"; echo "$(date -u +%FT%TZ) $1" > "$FAILED"; exit 1; }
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
curl -fsSL --retry 5 "$BASE/deploy/hostinger-patch.sh" -o "$S" || fail "patch script download"
Z="$HOME/deploy-work/portal-empws-$REL.zip"
curl -fsSL --retry 5 --retry-delay 5 "$BASE/deploy/releases/2026-12-21-portal-emp-details.zip" -o "$Z" || fail "package download"
echo "$SUM  $Z" | sha256sum -c - >/dev/null || fail "package checksum"
bash "$S" "$1" "file://$Z" "$SUM" || fail "patch"
rm -f "$S" "$Z"
cd "$APP"
"$PHP" artisan migrate:status --no-interaction 2>/dev/null | grep -q 'portal_v52_support_policies.*Ran' || fail "V5.2 migration not applied"
A1=$(figures); echo "after patch: $A1"; [ "$BEFORE" = "$A1" ] || fail "figures changed by the patch"
M="$ROOT/public_html/build/manifest.json"; JS=$(grep -o 'assets/portal-[A-Za-z0-9_-]*\.js' "$M" | head -1 || true)
c=$(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com/build/$JS"); echo "portal script $JS $c"; [ "$c" = 200 ] || fail "portal script returned $c"
grep -q 'pt-claimsws' "$ROOT/public_html/build/$JS" || fail "new portal script not in place"
grep -q "'back_family'" "$APP/lang/en/portal.php" && grep -q "'back_family'" "$APP/lang/ar/portal.php" || fail "new labels not in place"
A2=$(figures); echo "after checks: $A2"; [ "$BEFORE" = "$A2" ] || fail "figures changed"
"$PHP" artisan portal:status --no-ansi | tail -8 || true
for u in / /ar /client/login; do c=$(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com$u"); echo "web $u $c"; [ "$c" = 200 ] || fail "page $u returned $c"; done
for u in /client/dashboard /client/analysis /client/requests /client/support /client/support/new /client/policies /client/account /admin/portal-features; do echo "web $u (signed out) $(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com$u")"; done
for u in /client/support/new /client/requests/new/urgent; do c=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' "https://stage2.wafa-cbt.com$u"); echo "POST $u (signed out) $c"; [ "$c" = 401 ] || [ "$c" = 419 ] || fail "signed-out POST $u returned $c"; done
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Stage2 must stay noindex)"
touch "$DONE"; echo "portal consumption-details Stage2 release done"
}
mkdir -p "$HOME/deploy-work"
main "$@" 2>&1 | tee -a "$HOME/deploy-work/empws-stage2.log"
exit "${PIPESTATUS[0]}"
