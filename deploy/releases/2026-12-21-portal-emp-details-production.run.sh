#!/bin/bash
# Launcher for the Employees & Families consumption-details PRODUCTION release (one-off cron):  ... | bash -s wafa-cbt.com
# Presentation only (two language files + compiled portal assets; no migration). No financial value, policy date, member,
# family link, user or import changes; all three portal switches stay OFF (no setting is written).
#  0. Guards: site, Production APP_URL, Production database distinct from Stage2's, no demo flag, the SAME package verified on
#     Stage2; done/failed markers + lock. Resumable: once the patch is in place a re-run continues from the verification.
#  1. Fresh full backup ~/backups/full-<ts>-wafa-cbt.com/ (database, wafa-app incl. .env, private files, public_html), verified.
#  2. BEFORE: CMS digest; portal figures (aggregates only). Saved privately in ~/deploy-work.
#  3. hostinger-patch.sh: checksum + baseline, replaced-file and database backup, optimize.
#  4. AFTER: every BEFORE figure identical, CMS digest identical, switches OFF, no support / policy / request rows, privacy
#     gate, new assets served, public pages 200, signed-out portal refused. Any failure switches the portal OFF and stops.
#  Remove any temporary QA login BEFORE running this (portal:status fails while one exists).
set -euo pipefail
# Output is written by the script itself (a redirect on the cron command line leaves an empty file on this host).
main() {
[ "${1:-}" = "wafa-cbt.com" ] || { echo "ABORT: this launcher is for wafa-cbt.com only"; exit 1; }
REL=af3ba56ee9b35299d842a325a3b8c5c1fd6a86d1
SUM=8e685d839dc5485e89580426516a4673341d04ff2ab66a650c4a0cad71086701
STAGE2_REL=$REL  # the identical package must be verified on Stage2 first
DIGEST_REL=9a7283deb0aabea5a7dd57fd7675e17617210d9b
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
SITE=wafa-cbt.com; ROOT="$HOME/domains/$SITE"; APP="$ROOT/wafa-app"; S2ENV="$HOME/domains/stage2.wafa-cbt.com/wafa-app/.env"
grep -qE '^APP_URL=https://wafa-cbt\.com/?$' "$APP/.env" || { echo "ABORT: .env is not Production"; exit 1; }
PDB=$(grep -E '^DB_DATABASE=' "$APP/.env" | cut -d= -f2- | tr -d '"'"'"); SDB=$(grep -E '^DB_DATABASE=' "$S2ENV" 2>/dev/null | cut -d= -f2- | tr -d '"'"'")
[ -n "$PDB" ] && [ "$PDB" != "$SDB" ] || { echo "ABORT: Production database is not distinct from Stage2's"; exit 1; }
grep -qE '^PORTAL_DEMO_DATA=(true|1)' "$APP/.env" && { echo "ABORT: PORTAL_DEMO_DATA is set on Production"; exit 1; }
[ -e "$HOME/deploy-work/portal-empws-stage2-$STAGE2_REL.done" ] || { echo "ABORT: the same package is not verified on Stage2"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
W="$HOME/deploy-work"; DONE="$W/portal-empws-production-$REL.done"; FAILED="$W/portal-empws-production-$REL.failed"; PATCHED="$W/portal-empws-production-$REL.patched"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
[ -e "$FAILED" ] && { echo "a previous run stopped the release: $(cat "$FAILED")"; exit 0; }
exec 9>"$W/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
vol() { grep -vE '^(portal_|last migration|redirects |count (portal_[a-z_]+|migrations|sessions|cache|cache_locks|jobs|job_batches|failed_jobs|leads|analytics_events|form_submissions|personal_access_tokens|password_reset_tokens) )' | sort; }
stop() {
  echo "STOPPING RELEASE: $1"
  if grep -q '^PORTAL_ENABLED=' "$APP/.env"; then sed -i 's/^PORTAL_ENABLED=.*/PORTAL_ENABLED=false/' "$APP/.env"; fi
  (cd "$APP" && "$PHP" artisan optimize:clear -q && "$PHP" artisan optimize -q) || true
  echo "portal on /client/login now: $(curl -s -o /dev/null -w '%{http_code}' https://wafa-cbt.com/client/login)"
  echo "$(date -u +%FT%TZ) $1" > "$FAILED"; exit 1; }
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

if [ ! -e "$PATCHED" ]; then
echo "== 1. full backup"
TS=$(date +%Y%m%d-%H%M%S); BK="$HOME/backups/full-$TS-$SITE"
umask 077; mkdir -p "$BK"; chmod 700 "$BK"
(cd "$APP" && "$PHP" -r 'require "vendor/autoload.php"; $e = Dotenv\Dotenv::createArrayBacked(".")->load();
  $q = fn ($v) => "\"".addcslashes((string) $v, "\\\"")."\"";
  file_put_contents($argv[1], "[client]\nhost=".$q($e["DB_HOST"] ?? "127.0.0.1")."\nport=".$q($e["DB_PORT"] ?? "3306")."\nuser=".$q($e["DB_USERNAME"] ?? "")."\npassword=".$q($e["DB_PASSWORD"] ?? "")."\n");' "$BK/.my.cnf")
mysqldump --defaults-extra-file="$BK/.my.cnf" --single-transaction --no-tablespaces --routines --default-character-set=utf8mb4 "$PDB" | gzip -9 > "$BK/database.sql.gz"
LIVE_TABLES=$(mysql --defaults-extra-file="$BK/.my.cnf" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()" "$PDB")
rm -f "$BK/.my.cnf"
tar czf "$BK/app-files.tgz" -C "$ROOT" --exclude='wafa-app/storage/framework/cache/data' --exclude='wafa-app/storage/framework/sessions' \
  --exclude='wafa-app/storage/framework/views' --warning=no-file-changed wafa-app || [ $? -eq 1 ]
tar czf "$BK/public-files.tgz" -C "$ROOT" --warning=no-file-changed public_html || [ $? -eq 1 ]
(cd "$BK" && sha256sum database.sql.gz app-files.tgz public-files.tgz > SHA256SUMS); chmod 600 "$BK"/*; umask 022
gzip -t "$BK/database.sql.gz"
DUMP_TABLES=$(gzip -dc "$BK/database.sql.gz" | grep -c '^CREATE TABLE'); MARK=$(gzip -dc "$BK/database.sql.gz" | tail -1 | grep -c 'Dump completed')
PRIV_DISK=$(find "$APP/storage/app/private" -type f 2>/dev/null | wc -l); PRIV_TAR=$(tar tzf "$BK/app-files.tgz" | grep -c '^wafa-app/storage/app/private/.*[^/]$' || true)
WB_DISK=$(find "$APP/storage/app/private/portal-imports" -type f 2>/dev/null | wc -l)
echo "backup ${BK#$HOME/}: db $(du -h "$BK/database.sql.gz" | cut -f1) tables dump=$DUMP_TABLES live=$LIVE_TABLES completed=$MARK; app $(du -h "$BK/app-files.tgz" | cut -f1) (private files disk=$PRIV_DISK archive=$PRIV_TAR, stored workbooks=$WB_DISK); public $(du -h "$BK/public-files.tgz" | cut -f1)"
[ "$DUMP_TABLES" = "$LIVE_TABLES" ] && [ "$MARK" = 1 ] && [ "$PRIV_DISK" = "$PRIV_TAR" ] || { echo "ABORT: backup verification failed (nothing changed)"; exit 1; }
(cd "$BK" && sha256sum -c --quiet SHA256SUMS) || { echo "ABORT: backup checksum failed (nothing changed)"; exit 1; }
(cd "$BK" && sha256sum SHA256SUMS | cut -c1-16 | sed 's/^/backup manifest sha256: /')

echo "== 2. before"
curl -fsSL --retry 5 "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$DIGEST_REL/deploy/tools/content-digest.php" -o "$DG"
umask 077
(cd "$APP" && "$PHP" "$DG") | vol > "$W/digest-before-empws.txt"
echo "cms records: $(wc -l < "$W/digest-before-empws.txt")"
BEFORE=$(figures); echo "before: $BEFORE"; echo "$BEFORE" > "$W/portal-empws-baseline.txt"; umask 022

echo "== 3. patch"
P="$W/hostinger-patch-$REL.sh"
curl -fsSL --retry 5 --retry-delay 5 "$BASE/deploy/hostinger-patch.sh" -o "$P" || stop "patch script download failed"
Z="$W/portal-empws-$REL.zip"
curl -fsSL --retry 5 --retry-delay 5 "$BASE/deploy/releases/2026-12-21-portal-emp-details.zip" -o "$Z" || stop "package download failed"
echo "$SUM  $Z" | sha256sum -c - >/dev/null || stop "package checksum mismatch"
bash "$P" "$SITE" "file://$Z" "$SUM" || stop "patch failed"
rm -f "$Z" "$P"
touch "$PATCHED"
else
  echo "== resuming after the patch (steps 1–3 done earlier)"
  [ -s "$W/portal-empws-baseline.txt" ] && [ -s "$W/digest-before-empws.txt" ] || stop "saved baseline missing"
  BEFORE=$(cat "$W/portal-empws-baseline.txt"); echo "before (saved): $BEFORE"
  [ -e "$DG" ] || curl -fsSL --retry 5 "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$DIGEST_REL/deploy/tools/content-digest.php" -o "$DG"
fi
cd "$APP"
"$PHP" artisan migrate:status --no-interaction 2>/dev/null | grep -q 'portal_v52_support_policies.*Ran' || stop "V5.2 migration not applied"
A1=$(figures); echo "after patch: $A1"; [ "$BEFORE" = "$A1" ] || stop "portal figures changed by the patch"

echo "== 4. verification"
"$PHP" artisan portal:status --no-ansi | tail -8 || stop "portal:status failed"
N=$("$PHP" -r "$boot"' echo $d::table("portal_service_requests")->count()."/".$d::table("portal_service_request_files")->count()."/".$d::table("portal_notifications")->count();')
echo "service requests/files/notifications on Production: $N"; [ "$N" = "0/0/0" ] || stop "unexpected service request rows on Production"
V=$("$PHP" -r "$boot"' echo $d::table("portal_support_tickets")->count()."/".$d::table("portal_support_events")->count()."/".$d::table("portal_support_files")->count()."/".$d::table("portal_policies")->count()."/".$d::table("portal_policy_benefits")->count()."/".$d::table("portal_policy_documents")->count();')
echo "support tickets/events/files, policies/benefits/documents on Production: $V"; [ "$V" = "0/0/0/0/0/0" ] || stop "unexpected support or policy rows on Production"
SW=$("$PHP" -r "$boot"' Illuminate\Support\Facades\Cache::forget(App\Models\Setting::CACHE_KEY); App\Models\Setting::flush(); echo json_encode(App\Portal\Features::states());')
echo "switches: $SW"; [ "$SW" = '{"requests":false,"support":false,"policies":false}' ] || stop "a portal switch is ON on Production"
"$PHP" "$DG" | vol > "$W/digest-after-empws.txt"; rm -f "$DG"
if cmp -s "$W/digest-before-empws.txt" "$W/digest-after-empws.txt"; then echo "CMS content digest: identical ($(wc -l < "$W/digest-after-empws.txt") records)"
else diff "$W/digest-before-empws.txt" "$W/digest-after-empws.txt" > "$W/digest-diff-empws.txt" || true; sed -n 1,10p "$W/digest-diff-empws.txt"; stop "CMS content changed"; fi
rm -f "$W/digest-before-empws.txt" "$W/digest-after-empws.txt"
gate || stop "privacy gate failed"
if grep -q '^PORTAL_ENABLED=' .env; then sed -i 's/^PORTAL_ENABLED=.*/PORTAL_ENABLED=true/' .env; else echo 'PORTAL_ENABLED=true' >> .env; fi
"$PHP" artisan optimize:clear -q && "$PHP" artisan optimize -q; echo "portal enabled"
for u in / /ar /about /contact /client/login; do c=$(curl -s -o /dev/null -w '%{http_code}' "https://wafa-cbt.com$u"); echo "web $u $c"; [ "$c" = 200 ] || stop "public page $u returned $c"; done
for u in /client/dashboard /client/analysis /client/employees /client/active-members /client/requests /client/support /client/support/new /client/policies /client/account /admin/portal-features; do echo "web $u (signed out) $(curl -s -o /dev/null -w '%{http_code}' "https://wafa-cbt.com$u")"; done
c=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' https://wafa-cbt.com/client/api/people); echo "api people (signed out) $c"; [ "$c" = 401 ] || [ "$c" = 419 ] || stop "signed-out API returned $c"
for u in /client/requests/new/urgent /client/support/new; do c=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' "https://wafa-cbt.com$u"); echo "POST $u (signed out) $c"; [ "$c" = 401 ] || [ "$c" = 419 ] || stop "signed-out POST $u returned $c"; done
M="$ROOT/public_html/build/manifest.json"; JS=$(grep -o 'assets/portal-[A-Za-z0-9_-]*\.js' "$M" | head -1 || true)
c=$(curl -s -o /dev/null -w '%{http_code}' "https://wafa-cbt.com/build/$JS"); echo "portal script $JS $c"; [ "$c" = 200 ] || stop "portal script returned $c"
grep -q 'pt-claimsws' "$ROOT/public_html/build/$JS" || stop "new portal script not in place"
grep -q "'back_family'" "$APP/lang/en/portal.php" && grep -q "'back_family'" "$APP/lang/ar/portal.php" || stop "new labels not in place"
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Production must be 0)"
rm -f "$PATCHED" "$W/portal-empws-baseline.txt"
touch "$DONE"; echo "portal consumption-details production release done"
}
mkdir -p "$HOME/deploy-work"
main "$@" 2>&1 | tee -a "$HOME/deploy-work/empws-production.log"
exit "${PIPESTATUS[0]}"
