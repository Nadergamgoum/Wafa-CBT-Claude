#!/bin/bash
# Launcher for the client portal V3 PRODUCTION release (one-off cron):  ... | bash -s wafa-cbt.com
# Owner-approved (V3 brief): deploy after Stage2 + automated verification. Stage2 verified with the same package.
#  0. Guards: site argument, Production APP_URL, Production database distinct from Stage2's, no demo flag; done marker + lock.
#  1. Fresh full backup ~/backups/full-<ts>-wafa-cbt.com/ (database, wafa-app incl. .env and the private workbooks,
#     public_html), verified (table count, dump marker, checksums, private files present in the archive).
#  2. BEFORE: CMS content digest, portal counts and amount, family linkage figures, policy dates.
#  3. hostinger-patch.sh: checksum + baseline (portal code must be 29b0663), replaced-file and database backup, optimize.
#     V3 has no migration and changes no data.
#  4. AFTER: portal:status, every BEFORE figure must be identical, CMS digest identical, public pages 200.
#  5. Only if every check passed, and only if the employee-status privacy gate passes (status fields can never be
#     enabled for clients), turns on the WAFA admin setting "employee-level claim detail" for Kazyon (audited).
#     Any failure before step 5 switches the portal OFF and stops; employee-level detail stays off.
set -euo pipefail
[ "${1:-}" = "wafa-cbt.com" ] || { echo "ABORT: this launcher is for wafa-cbt.com only"; exit 1; }
REL=32d91212beb9697fa1936b21567c31d0ebae11a9
SUM=e1c0c5367fe40ebe6e08d531e628740ffb60e1a238de8ecb799f77263cc6bab3
DIGEST_REL=9a7283deb0aabea5a7dd57fd7675e17617210d9b
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
SITE=wafa-cbt.com; ROOT="$HOME/domains/$SITE"; APP="$ROOT/wafa-app"; S2ENV="$HOME/domains/stage2.wafa-cbt.com/wafa-app/.env"
grep -qE '^APP_URL=https://wafa-cbt\.com/?$' "$APP/.env" || { echo "ABORT: .env is not Production"; exit 1; }
PDB=$(grep -E '^DB_DATABASE=' "$APP/.env" | cut -d= -f2- | tr -d '"'"'"); SDB=$(grep -E '^DB_DATABASE=' "$S2ENV" 2>/dev/null | cut -d= -f2- | tr -d '"'"'")
[ -n "$PDB" ] && [ "$PDB" != "$SDB" ] || { echo "ABORT: Production database is not distinct from Stage2's"; exit 1; }
grep -qE '^PORTAL_DEMO_DATA=(true|1)' "$APP/.env" && { echo "ABORT: PORTAL_DEMO_DATA is set on Production"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/portal-v3-production-$REL.done"; FAILED="$HOME/deploy-work/portal-v3-production-$REL.failed"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
[ -e "$FAILED" ] && { echo "a previous run failed and stopped the release: $(cat "$FAILED")"; exit 0; }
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
# Aggregates only (counts, sums, dates): no names or identifiers are printed.
figures() { (cd "$APP" && "$PHP" -r "$boot"'
  foreach (["portal_clients", "portal_client_users", "portal_periods", "portal_import_batches", "portal_claims", "portal_members", "portal_offline_adjustments"] as $t) echo $t."=".(Illuminate\Support\Facades\Schema::hasTable($t) ? $d::table($t)->count() : "-")." ";
  $c = $d::table("portal_clients")->where("slug", "kazyon")->first();
  $q = fn () => $d::table("portal_claims")->where("client_id", $c->id)->where("published", true);
  echo "lines=".$q()->count()." amount=".number_format((float) $q()->sum("amount"), 2, ".", "")." zero=".$q()->where("amount", 0)->count();
  echo " linked=".$q()->whereNotNull("family_key")->count()." families=".$q()->whereNotNull("family_key")->distinct()->count("family_key");
  echo " unlinked_lines=".$q()->whereNull("family_key")->count()." family_link=".$c->family_link;
  foreach ($d::table("portal_periods")->where("client_id", $c->id)->orderBy("id")->get() as $p) echo " policy=".$p->starts_on."..".$p->ends_on;
  echo "\n";'); }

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
echo "backup ${BK#$HOME/}: db $(du -h "$BK/database.sql.gz" | cut -f1) tables dump=$DUMP_TABLES live=$LIVE_TABLES completed=$MARK; app $(du -h "$BK/app-files.tgz" | cut -f1) (private files disk=$PRIV_DISK archive=$PRIV_TAR); public $(du -h "$BK/public-files.tgz" | cut -f1)"
[ "$DUMP_TABLES" = "$LIVE_TABLES" ] && [ "$MARK" = 1 ] && [ "$PRIV_DISK" = "$PRIV_TAR" ] || { echo "ABORT: backup verification failed (nothing changed)"; exit 1; }
(cd "$BK" && sha256sum -c --quiet SHA256SUMS) || { echo "ABORT: backup checksum failed (nothing changed)"; exit 1; }
(cd "$BK" && sha256sum SHA256SUMS | cut -c1-16 | sed 's/^/backup manifest sha256: /')

echo "== 2. before"
DG="$HOME/deploy-work/digest-$DIGEST_REL.php"
curl -fsSL "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$DIGEST_REL/deploy/tools/content-digest.php" -o "$DG"
(cd "$APP" && "$PHP" "$DG") | vol > "$HOME/deploy-work/digest-before-$TS.txt"
echo "cms records: $(wc -l < "$HOME/deploy-work/digest-before-$TS.txt")"
BEFORE=$(figures); echo "before: $BEFORE"

echo "== 3. patch"
P="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$P"
bash "$P" "$SITE" "$BASE/deploy/releases/2026-12-20-portal-v3.zip" "$SUM" migrate || stop "patch failed"
rm -f "$P"
cd "$APP"

echo "== 4. verification"
"$PHP" artisan portal:status --no-ansi || stop "portal:status failed"
AFTER=$(figures); echo "after:  $AFTER"
[ "$BEFORE" = "$AFTER" ] || stop "portal figures changed"
"$PHP" "$DG" | vol > "$HOME/deploy-work/digest-after-$TS.txt"; rm -f "$DG"
if cmp -s "$HOME/deploy-work/digest-before-$TS.txt" "$HOME/deploy-work/digest-after-$TS.txt"; then echo "CMS content digest: identical ($(wc -l < "$HOME/deploy-work/digest-after-$TS.txt") records)"
else diff "$HOME/deploy-work/digest-before-$TS.txt" "$HOME/deploy-work/digest-after-$TS.txt" | head -10; stop "CMS content changed"; fi
rm -f "$HOME/deploy-work/digest-before-$TS.txt" "$HOME/deploy-work/digest-after-$TS.txt"
for u in / /ar /about /contact /client/login; do c=$(curl -s -o /dev/null -w '%{http_code}' "https://wafa-cbt.com$u"); echo "web $u $c"; [ "$c" = 200 ] || stop "public page $u returned $c"; done
for u in /client/dashboard /client/analysis /client/zero-value; do echo "web $u (signed out) $(curl -s -o /dev/null -w '%{http_code}' "https://wafa-cbt.com$u")"; done
c=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' https://wafa-cbt.com/client/api/people); echo "api people (signed out) $c"; [ "$c" = 401 ] || [ "$c" = 419 ] || stop "signed-out API returned $c"
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Production must be 0)"

echo "== 5. employee-level detail (WAFA admin setting)"
"$PHP" -r "$boot"'
  $c = App\Models\Portal\Client::where("slug", "kazyon")->firstOrFail();
  $f = $c->fields();
  foreach (App\Portal\FieldAccess::NEVER_CLIENT as $field) foreach (["visible", "searchable", "filterable", "detail", "export"] as $flag)
    foreach (["consumption", "family", "members", "members_export"] as $scope) if ($f->allows($scope, $field, $flag)) { echo "GATE FAILED: $scope.$field.$flag\n"; exit(1); }
  if (! in_array("member_status", App\Portal\FieldAccess::NEVER_CLIENT, true)) { echo "GATE FAILED: member_status not private\n"; exit(1); }
  $before = (bool) $c->member_level_access;
  $c->forceFill(["member_level_access" => true])->save();
  App\Models\Portal\AuditLog::record("client.member_level_access_enabled", $c->id, ["before" => $before, "after" => true, "by" => "V3 release (owner-approved)"]);
  echo "status privacy gate passed; member_level_access: ".($before ? "true" : "false")." -> true; users=".$d::table("portal_client_users")->where("client_id", $c->id)->where("is_active", 1)->count()." active\n";' \
  || { echo "employee-level detail NOT enabled (gate failed); aggregated portal stays live"; touch "$DONE"; exit 1; }
"$PHP" artisan optimize:clear -q && "$PHP" artisan optimize -q
touch "$DONE"; echo "portal V3 production release done"
