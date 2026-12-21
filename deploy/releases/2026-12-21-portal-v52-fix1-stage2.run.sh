#!/bin/bash
# Launcher for the client portal V5.2 fix1 release — STAGE2 ONLY (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# hostinger-patch.sh verifies the checksum and the baseline of every replaced file, backs up replaced files and Stage2's
# own database, runs the V5.2 migration (new, empty support/policy tables only) and rebuilds caches. Then the V5.2 checks
# on the SYNTHETIC demo data (switches off and refused, a synthetic ticket end to end, then removed). Claims, amounts and
# members must be identical before and after. Production is never touched.
set -euo pipefail
main() {
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=3f54adc9e75f51d687bd790263112e9ba3aa05c8
SUM=0c381c18e7dbb897197b85bab718c5ae150b26d54bcf3123b35b720cb761dd4c
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
grep -q '^PORTAL_DEMO_DATA=true' "$APP/.env" || { echo "ABORT: Stage2 is not in demo mode"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/portal-v52f1-stage2-$REL.done"; FAILED="$HOME/deploy-work/portal-v52f1-stage2-$REL.failed"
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
Z="$HOME/deploy-work/portal-v52f1-$REL.zip"
curl -fsSL --retry 5 --retry-delay 5 "$BASE/deploy/releases/2026-12-21-portal-v52-fix1.zip" -o "$Z" || fail "package download"
echo "$SUM  $Z" | sha256sum -c - >/dev/null || fail "package checksum"
bash "$S" "$1" "file://$Z" "$SUM" migrate || fail "patch"
rm -f "$S" "$Z"
cd "$APP"
"$PHP" artisan migrate:status --no-interaction 2>/dev/null | grep -q 'portal_v52_support_policies.*Ran' || fail "V5.2 migration not applied"
A1=$(figures); echo "after patch: $A1"; [ "$BEFORE" = "$A1" ] || fail "figures changed by the patch"
F="$HOME/deploy-work/portal-v52f1-flow-$REL.php"; curl -fsSL --retry 5 "$BASE/deploy/tools/portal-v52f1-stage2-flow.php" -o "$F" || fail "flow download"
"$PHP" "$F" || { rm -f "$F"; fail "V5.2 checks"; }; rm -f "$F"
A2=$(figures); echo "after checks: $A2"; [ "$BEFORE" = "$A2" ] || fail "figures changed"
"$PHP" artisan portal:status --no-ansi | tail -8 || true
for u in / /ar /client/login; do c=$(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com$u"); echo "web $u $c"; [ "$c" = 200 ] || fail "page $u returned $c"; done
for u in /client/dashboard /client/analysis /client/requests /client/support /client/support/new /client/policies /client/account /admin/portal-features; do echo "web $u (signed out) $(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com$u")"; done
for u in /client/support/new /client/requests/new/urgent; do c=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' "https://stage2.wafa-cbt.com$u"); echo "POST $u (signed out) $c"; [ "$c" = 401 ] || [ "$c" = 419 ] || fail "signed-out POST $u returned $c"; done
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Stage2 must stay noindex)"
touch "$DONE"; echo "portal V5.2 fix1 Stage2 release done"
}
mkdir -p "$HOME/deploy-work"
main "$@" 2>&1 | tee -a "$HOME/deploy-work/v52f1-stage2.log"
exit "${PIPESTATUS[0]}"
