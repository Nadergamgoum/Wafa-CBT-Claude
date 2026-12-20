#!/bin/bash
# Finishes the V5 PRODUCTION release after the host stopped the long release process (one-off cron):  ... | bash -s wafa-cbt.com
# The release run (backup full-20261220-195202) applied the verified package, the V5 migration and the owner-confirmed aliases,
# then was terminated before its final checks. This runs ONLY those checks, changing nothing until all pass:
#   V5 files + migration in place; every figure identical to the saved V5 baseline; no service-request rows on Production;
#   CMS digest identical to the digest saved before the patch; privacy gate. Then PORTAL_ENABLED=true and web checks.
set -euo pipefail
[ "${1:-}" = "wafa-cbt.com" ] || { echo "ABORT: this launcher is for wafa-cbt.com only"; exit 1; }
REL=40cc1a3181e5c3a02918225fe33dbd5d47f74b6a
SUM=06a3816b278007395c03742f2d11c4122b1bd1b1e40f338be965ecf443494c0b
STAGE2_REL=$REL  # the identical package must be verified on Stage2 first
DIGEST_REL=9a7283deb0aabea5a7dd57fd7675e17617210d9b
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
SITE=wafa-cbt.com; ROOT="$HOME/domains/$SITE"; APP="$ROOT/wafa-app"; S2ENV="$HOME/domains/stage2.wafa-cbt.com/wafa-app/.env"
grep -qE '^APP_URL=https://wafa-cbt\.com/?$' "$APP/.env" || { echo "ABORT: .env is not Production"; exit 1; }
PDB=$(grep -E '^DB_DATABASE=' "$APP/.env" | cut -d= -f2- | tr -d '"'"'"); SDB=$(grep -E '^DB_DATABASE=' "$S2ENV" 2>/dev/null | cut -d= -f2- | tr -d '"'"'")
[ -n "$PDB" ] && [ "$PDB" != "$SDB" ] || { echo "ABORT: Production database is not distinct from Stage2's"; exit 1; }
grep -qE '^PORTAL_DEMO_DATA=(true|1)' "$APP/.env" && { echo "ABORT: PORTAL_DEMO_DATA is set on Production"; exit 1; }
[ -e "$HOME/deploy-work/portal-v5-stage2-$STAGE2_REL.done" ] || { echo "ABORT: the same package is not verified on Stage2"; exit 1; }
REL=40cc1a3181e5c3a02918225fe33dbd5d47f74b6a
DONE="$HOME/deploy-work/portal-v5-production-$REL.done"; FAILED="$HOME/deploy-work/portal-v5-production-$REL.failed"
[ -e "$DONE" ] && { echo "already done"; exit 0; }
[ -e "$FAILED" ] && { echo "stopped earlier: $(cat "$FAILED")"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
vol() { grep -vE '^(portal_|last migration|redirects |count (portal_[a-z_]+|migrations|sessions|cache|cache_locks|jobs|job_batches|failed_jobs|leads|analytics_events|form_submissions|personal_access_tokens|password_reset_tokens) )' | sort; }
stop() {
  echo "STOPPING RELEASE: $1"
  if grep -q '^PORTAL_ENABLED=' "$APP/.env"; then sed -i 's/^PORTAL_ENABLED=.*/PORTAL_ENABLED=false/' "$APP/.env"; fi
  (cd "$APP" && "$PHP" artisan optimize:clear -q && "$PHP" artisan optimize -q) || true
  echo "portal on /client/login now: $(curl -s -o /dev/null -w '%{http_code}' https://wafa-cbt.com/client/login)"
  echo "$(date -u +%FT%TZ) $1" > "$FAILED"; exit 1; }
boot='require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\DB::class;'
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

regions() { (cd "$APP" && "$PHP" -r "$boot"'
  $c = $d::table("portal_clients")->where("slug", "kazyon")->first(); $q = fn () => $d::table("portal_claims")->where("client_id", $c->id)->where("published", true);
  echo "region coverage: linked=".$q()->whereNotNull("region")->count()." unlinked=".$q()->whereNull("region")->count()." unlinked_amount=".number_format((float) $q()->whereNull("region")->sum("amount"), 2, ".", "");
  foreach ($q()->selectRaw("region_source s, COUNT(*) n")->groupBy("region_source")->orderBy("region_source")->get() as $r) echo " ".($r->s ?? "none")."=".$r->n;
  echo " | members with region=".$d::table("portal_members")->where("client_id", $c->id)->where("published", true)->whereNotNull("region")->count()."\n";'); }

cd "$APP"
[ "$(sha256sum config/portal.php | cut -d' ' -f1)" = "011466478d83a27cfa81d6a45d7092c7177e372d5a6aa9326bd0c4133b0fb987" ] || stop "V5 files not in place"
"$PHP" artisan migrate:status --no-interaction 2>/dev/null | grep -q 'portal_v5_services.*Ran' || stop "V5 migration not applied"
B=$(ls -1t "$HOME"/deploy-work/portal-v5-baseline-*.txt | head -1); NOW=$(figures)
echo "baseline: $(cat "$B")"; echo "now:      $NOW"; [ "$(cat "$B")" = "$NOW" ] || stop "portal figures differ from the V5 baseline"
regions
N=$("$PHP" -r "$boot"' echo $d::table("portal_service_requests")->count()."/".$d::table("portal_service_request_files")->count()."/".$d::table("portal_notifications")->count();')
echo "service requests/files/notifications on Production: $N"; [ "$N" = "0/0/0" ] || stop "unexpected service request rows on Production"
DB4=$(ls -1t "$HOME"/deploy-work/digest-before-*.txt | head -1); DIGEST_REL=9a7283deb0aabea5a7dd57fd7675e17617210d9b
DG="$HOME/deploy-work/digest-$DIGEST_REL.php"; curl -fsSL --retry 5 "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$DIGEST_REL/deploy/tools/content-digest.php" -o "$DG"
# The V5 migration adds Laravel's (empty) "notifications" table for WAFA's in-app admin alerts: a new table, not CMS content.
"$PHP" "$DG" | vol | grep -v '^count notifications 0$' > "$HOME/deploy-work/digest-after-finish.txt"; rm -f "$DG"
if cmp -s "$DB4" "$HOME/deploy-work/digest-after-finish.txt"; then echo "CMS content digest: identical ($(wc -l < "$DB4") records, before = ${DB4##*/})"
else diff "$DB4" "$HOME/deploy-work/digest-after-finish.txt" | head -10 || true; stop "CMS content changed"; fi
rm -f "$HOME"/deploy-work/digest-before-*.txt "$HOME/deploy-work/digest-after-finish.txt" "$HOME/deploy-work/portal-v5-$REL.zip"
"$PHP" -r "$boot"'
  $c = App\Models\Portal\Client::where("slug", "kazyon")->firstOrFail(); $f = $c->fields();
  foreach (["class", "branch", "plan_code", "region_source", "is_estimate", "offline_adjustment_id", "member_status"] as $x) if (! in_array($x, App\Portal\FieldAccess::NEVER_CLIENT, true)) { echo "GATE FAILED: $x not private\n"; exit(1); }
  foreach (App\Portal\FieldAccess::NEVER_CLIENT as $field) foreach (["visible", "searchable", "filterable", "detail", "export"] as $flag)
    foreach (["consumption", "family", "members", "members_export"] as $scope) if ($f->allows($scope, $field, $flag)) { echo "GATE FAILED: $scope.$field.$flag\n"; exit(1); }
  echo "privacy gate passed\n";' || stop "privacy gate failed"
if grep -q '^PORTAL_ENABLED=' .env; then sed -i 's/^PORTAL_ENABLED=.*/PORTAL_ENABLED=true/' .env; else echo 'PORTAL_ENABLED=true' >> .env; fi
"$PHP" artisan optimize:clear -q && "$PHP" artisan optimize -q; echo "portal enabled"
for u in / /ar /about /contact /client/login; do c=$(curl -s -o /dev/null -w '%{http_code}' "https://wafa-cbt.com$u"); echo "web $u $c"; [ "$c" = 200 ] || stop "public page $u returned $c"; done
for u in /client/dashboard /client/employees /client/requests /client/requests/SR-2026-00001 /client/account /client/notifications; do echo "web $u (signed out) $(curl -s -o /dev/null -w '%{http_code}' "https://wafa-cbt.com$u")"; done
c=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' https://wafa-cbt.com/client/api/people); echo "api people (signed out) $c"; [ "$c" = 401 ] || [ "$c" = 419 ] || stop "signed-out API returned $c"
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Production must be 0)"
touch "$DONE"; echo "portal V5 production release done"
