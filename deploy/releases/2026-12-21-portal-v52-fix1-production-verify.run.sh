#!/bin/bash
# V5.2 fix1 PRODUCTION verification and portal re-enable (one-off cron):  ... | bash -s wafa-cbt.com
# The fix1 release patched Production (one controller + compiled assets, no data change), then its own verification stopped
# the release because a temporary QA login still existed, and switched the client portal OFF. The QA login has been
# removed. This launcher re-runs the whole verification WITHOUT editing any saved baseline:
#  - portal figures must equal the untouched pre-V5.2 record in ~/deploy-work/v52-production.log ("before:" line, taken
#    before any QA login existed), field for field;
#  - the CMS digest must equal the digest saved by fix1 before patching;
#  - the patched file must match the package; portal:status must pass (no test users); no service-request, support or
#    policy rows; all three switches OFF; privacy gate.
# Only then is the portal switched back on and the public / signed-out checks run. Any failure keeps the portal OFF.
set -euo pipefail
main() {
[ "${1:-}" = "wafa-cbt.com" ] || { echo "ABORT: this launcher is for wafa-cbt.com only"; exit 1; }
REL=3f54adc9e75f51d687bd790263112e9ba3aa05c8
SUM=0c381c18e7dbb897197b85bab718c5ae150b26d54bcf3123b35b720cb761dd4c
STAGE2_REL=$REL  # the identical package must be verified on Stage2 first
DIGEST_REL=9a7283deb0aabea5a7dd57fd7675e17617210d9b
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
SITE=wafa-cbt.com; ROOT="$HOME/domains/$SITE"; APP="$ROOT/wafa-app"; S2ENV="$HOME/domains/stage2.wafa-cbt.com/wafa-app/.env"
grep -qE '^APP_URL=https://wafa-cbt\.com/?$' "$APP/.env" || { echo "ABORT: .env is not Production"; exit 1; }
PDB=$(grep -E '^DB_DATABASE=' "$APP/.env" | cut -d= -f2- | tr -d '"'"'"); SDB=$(grep -E '^DB_DATABASE=' "$S2ENV" 2>/dev/null | cut -d= -f2- | tr -d '"'"'")
[ -n "$PDB" ] && [ "$PDB" != "$SDB" ] || { echo "ABORT: Production database is not distinct from Stage2's"; exit 1; }
grep -qE '^PORTAL_DEMO_DATA=(true|1)' "$APP/.env" && { echo "ABORT: PORTAL_DEMO_DATA is set on Production"; exit 1; }
[ -e "$HOME/deploy-work/portal-v52f1-stage2-$STAGE2_REL.done" ] || { echo "ABORT: the same package is not verified on Stage2"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
W="$HOME/deploy-work"; DONE="$W/portal-v52f1-production-$REL.done"; FAILED="$W/portal-v52f1-production-$REL.failed"; PATCHED="$W/portal-v52f1-production-$REL.patched"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
VFAILED="$W/portal-v52f1-verify.failed"; [ -e "$VFAILED" ] && { echo "a previous verification stopped: $(cat "$VFAILED")"; exit 0; }
[ -e "$PATCHED" ] || { echo "ABORT: the fix1 patch is not recorded as applied"; exit 1; }
exec 9>"$W/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
vol() { grep -vE '^(portal_|last migration|redirects |count (portal_[a-z_]+|migrations|sessions|cache|cache_locks|jobs|job_batches|failed_jobs|leads|analytics_events|form_submissions|personal_access_tokens|password_reset_tokens) )' | sort; }
stop() {
  echo "STOPPING RELEASE: $1"
  if grep -q '^PORTAL_ENABLED=' "$APP/.env"; then sed -i 's/^PORTAL_ENABLED=.*/PORTAL_ENABLED=false/' "$APP/.env"; fi
  (cd "$APP" && "$PHP" artisan optimize:clear -q && "$PHP" artisan optimize -q) || true
  echo "portal on /client/login now: $(curl -s -o /dev/null -w '%{http_code}' https://wafa-cbt.com/client/login)"
  echo "$(date -u +%FT%TZ) $1" > "$VFAILED"; exit 1; }
boot='require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\DB::class;'
# Aggregates only (counts, sums, dates): no names, labels or identifiers are printed.
figures() { (cd "$APP" && "$PHP" -r "$boot"'
  foreach (["portal_clients", "portal_client_users", "portal_periods", "portal_import_batches", "portal_claims", "portal_members", "portal_offline_adjustments"] as $t) echo $t."=".$d::table($t)->count()." ";
  $c = $d::table("portal_clients")->where("slug", "kazyon")->first();
  $q = fn () => $d::table("portal_claims")->where("client_id", $c->id)->where("published", true);
  echo "lines=".$q()->count()." amount=".number_format((float) $q()->sum("amount"), 4, ".", "")." original=".number_format((float) $q()->sum("amount_original"), 4, ".", "")
    ." offline=".number_format((float) $q()->sum("amount_offline"), 4, ".", "")." zero=".$q()->where("amount", 0)->count()." estimates=".$q()->where("is_estimate", true)->count();
  echo " linked=".$q()->whereNotNull("family_key")->count()." families=".$q()->whereNotNull("family_key")->distinct()->count("family_key")." unlinked_lines=".$q()->whereNull("family_key")->count();
  echo " members=".$d::table("portal_members")->where("client_id", $c->id)->where("published", true)->count()." family_link=".$c->family_link." mla=".(int) $c->member_level_access;
  foreach ($q()->selectRaw("month_index m, SUM(amount) s")->groupBy("month_index")->orderBy("month_index")->get() as $r) echo " M".$r->m."=".number_format((float) $r->s, 2, ".", "");
  foreach ($d::table("portal_periods")->where("client_id", $c->id)->orderBy("id")->get() as $p) echo " policy=".$p->starts_on."..".$p->ends_on;
  echo "\n";'); }
gate() { (cd "$APP" && "$PHP" -r "$boot"'
  $c = App\Models\Portal\Client::where("slug", "kazyon")->firstOrFail(); $f = $c->fields();
  foreach (["class", "branch", "plan_code", "region_source", "source_region", "is_estimate", "offline_adjustment_id", "member_status", "amount_offline", "amount_original"] as $x) if (! in_array($x, App\Portal\FieldAccess::NEVER_CLIENT, true)) { echo "GATE FAILED: $x not private\n"; exit(1); }
  foreach (App\Portal\FieldAccess::NEVER_CLIENT as $field) foreach (["visible", "searchable", "filterable", "detail", "export"] as $flag)
    foreach (["consumption", "family", "members", "members_export"] as $scope) if ($f->allows($scope, $field, $flag)) { echo "GATE FAILED: $scope.$field.$flag\n"; exit(1); }
  echo "privacy gate passed; service requests open=".(App\Portal\Requests\RequestTypes::live() ? "yes" : "no")."\n";'); }
DG="$W/digest-$DIGEST_REL.php"

cd "$APP"
[ "$(sha256sum app/Http/Controllers/Portal/PolicyController.php | cut -d' ' -f1)" = "eebbf7a406a836af204c88f7bc2d759f710ed2506ad2ae05f0b47079da351472" ] || stop "patched file does not match the package"
echo "patched file verified"
REF=$(grep -m1 '^before: ' "$W/v52-production.log" | sed 's/^before: //')
[ -n "$REF" ] || stop "pre-V5.2 record missing"
NOW=$(figures); echo "reference (pre-V5.2): $REF"; echo "now: $NOW"
[ "$REF" = "$NOW" ] || stop "portal figures differ from the pre-V5.2 record"
echo "figures identical to the pre-V5.2 record"
"$PHP" artisan migrate:status --no-interaction 2>/dev/null | grep -q 'portal_v52_support_policies.*Ran' || stop "V5.2 migration not applied"
"$PHP" artisan portal:status --no-ansi | tail -8 || stop "portal:status failed"
N=$("$PHP" -r "$boot"' echo $d::table("portal_service_requests")->count()."/".$d::table("portal_service_request_files")->count()."/".$d::table("portal_notifications")->count();')
echo "service requests/files/notifications: $N"; [ "$N" = "0/0/0" ] || stop "unexpected service request rows"
V=$("$PHP" -r "$boot"' echo $d::table("portal_support_tickets")->count()."/".$d::table("portal_support_events")->count()."/".$d::table("portal_support_files")->count()."/".$d::table("portal_policies")->count()."/".$d::table("portal_policy_benefits")->count()."/".$d::table("portal_policy_documents")->count();')
echo "support tickets/events/files, policies/benefits/documents: $V"; [ "$V" = "0/0/0/0/0/0" ] || stop "unexpected support or policy rows"
SW=$("$PHP" -r "$boot"' Illuminate\Support\Facades\Cache::forget(App\Models\Setting::CACHE_KEY); App\Models\Setting::flush(); echo json_encode(App\Portal\Features::states());')
echo "switches: $SW"; [ "$SW" = '{"requests":false,"support":false,"policies":false}' ] || stop "a portal switch is ON"
[ -s "$W/digest-before-v52.txt" ] || stop "saved CMS digest missing"
[ -e "$DG" ] || curl -fsSL --retry 5 "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$DIGEST_REL/deploy/tools/content-digest.php" -o "$DG"
umask 077; "$PHP" "$DG" | vol > "$W/digest-after-v52f1.txt"; umask 022; rm -f "$DG"
cmp -s "$W/digest-before-v52.txt" "$W/digest-after-v52f1.txt" || stop "CMS content changed"
echo "CMS content digest: identical ($(wc -l < "$W/digest-after-v52f1.txt") records)"
rm -f "$W/digest-before-v52.txt" "$W/digest-after-v52f1.txt"
gate || stop "privacy gate failed"
if grep -q '^PORTAL_ENABLED=' .env; then sed -i 's/^PORTAL_ENABLED=.*/PORTAL_ENABLED=true/' .env; else echo 'PORTAL_ENABLED=true' >> .env; fi
"$PHP" artisan optimize:clear -q && "$PHP" artisan optimize -q; echo "portal enabled"
for u in / /ar /about /contact /client/login; do c=$(curl -s -o /dev/null -w '%{http_code}' "https://wafa-cbt.com$u"); echo "web $u $c"; [ "$c" = 200 ] || stop "public page $u returned $c"; done
for u in /client/dashboard /client/requests /client/support /client/support/new /client/policies /client/account /admin/portal-features; do echo "web $u (signed out) $(curl -s -o /dev/null -w '%{http_code}' "https://wafa-cbt.com$u")"; done
c=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' https://wafa-cbt.com/client/api/people); echo "api people (signed out) $c"; [ "$c" = 401 ] || [ "$c" = 419 ] || stop "signed-out API returned $c"
for u in /client/requests/new/urgent /client/support/new; do c=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' "https://wafa-cbt.com$u"); echo "POST $u (signed out) $c"; [ "$c" = 401 ] || [ "$c" = 419 ] || stop "signed-out POST $u returned $c"; done
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Production must be 0)"
[ -e "$FAILED" ] && mv "$FAILED" "$FAILED.ack-$(date +%Y%m%d-%H%M%S)"
rm -f "$PATCHED" "$W/portal-v52f1-baseline.txt"
touch "$DONE"; echo "portal V5.2 fix1 production verification done; portal re-enabled"
}
mkdir -p "$HOME/deploy-work"
main "$@" 2>&1 | tee -a "$HOME/deploy-work/v52f1-verify.log"
exit "${PIPESTATUS[0]}"
