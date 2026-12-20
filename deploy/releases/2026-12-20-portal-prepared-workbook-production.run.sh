#!/bin/bash
# Prepared six-month workbook — PRODUCTION (one-off cron):  ... | bash -s wafa-cbt.com
# Owner-authorized: replace insurance months 1-6 of the Kazyon policy in ONE controlled replacement, only if every
# validation passes. Inputs uploaded privately (never via GitHub): ~/deploy-work/kazyon-m1-6.xlsx and
# ~/deploy-work/kazyon-m1-6.expect.json (sha256, policy dates, per-month lines and original/offline/final totals).
#  0. Guards: site, Production APP_URL, Production DB distinct from Stage2's, no demo flag, inputs present; markers + lock.
#  1. Fresh verified full backup (database, wafa-app incl. private workbooks, public_html).
#  2. BEFORE: CMS digest + portal figures.
#  3. Patch + migration (amounts to 4 decimals, admin-only original/offline columns); figures must be unchanged.
#  4. deploy/tools/portal-prepared-import.php: gates -> one replace batch -> atomic publish -> post checks
#     (discards before publishing, or rolls back after, on any failure: the previous months stay/are restored).
#  5. AFTER: portal:status, CMS digest identical, public pages, signed-out API refused. Log: ~/deploy-work (mode 600).
set -euo pipefail
[ "${1:-}" = "wafa-cbt.com" ] || { echo "ABORT: this launcher is for wafa-cbt.com only"; exit 1; }
REL=e7b5c9c3a5aebf132126b2b391abfa121f1d6541
ZIPREL=177a8511dcdff729f1e18acc06bbc462a4fe0694
IMPORTER_SHA=12d3f20253a6d627dfcc7425ed4cc20d29bfc3ad02890f9a08a4f93ef2fa3002
SUM=879a46c2604f765becf3cb3563a3374e6c7b3c49d8ac52099fd648353d229aa4
DIGEST_REL=9a7283deb0aabea5a7dd57fd7675e17617210d9b
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
SITE=wafa-cbt.com; ROOT="$HOME/domains/$SITE"; APP="$ROOT/wafa-app"; S2ENV="$HOME/domains/stage2.wafa-cbt.com/wafa-app/.env"
WB="$HOME/deploy-work/kazyon-m1-6.xlsx"; EXP="$HOME/deploy-work/kazyon-m1-6.expect.json"
grep -qE '^APP_URL=https://wafa-cbt\.com/?$' "$APP/.env" || { echo "ABORT: .env is not Production"; exit 1; }
PDB=$(grep -E '^DB_DATABASE=' "$APP/.env" | cut -d= -f2- | tr -d '"'"'"); SDB=$(grep -E '^DB_DATABASE=' "$S2ENV" 2>/dev/null | cut -d= -f2- | tr -d '"'"'")
[ -n "$PDB" ] && [ "$PDB" != "$SDB" ] || { echo "ABORT: Production database is not distinct from Stage2's"; exit 1; }
grep -qE '^PORTAL_DEMO_DATA=(true|1)' "$APP/.env" && { echo "ABORT: PORTAL_DEMO_DATA is set on Production"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups" "$HOME/deploy-work"
LOG="$HOME/deploy-work/prepared-workbook-production-$REL.log"; touch "$LOG"; chmod 600 "$LOG"; # Output also goes to the private log (cron shells have no /dev/fd, so a pipe is used).
{
DONE="$HOME/deploy-work/prepared-workbook-production-$REL.done"; FAILED="$HOME/deploy-work/prepared-workbook-production-$REL.failed"
[ -e "$DONE" ] && { echo "already done ($DONE)"; exit 0; }
[ -e "$FAILED" ] && { echo "a previous run stopped: $(cat "$FAILED")"; exit 0; }
[ -s "$WB" ] && [ -s "$EXP" ] || { echo "ABORT: workbook or expectations not uploaded"; exit 1; }
chmod 600 "$WB" "$EXP"
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
echo "run $(date -u +%FT%TZ)"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
vol() { grep -vE '^(portal_|last migration|redirects |count (portal_[a-z_]+|migrations|sessions|cache|cache_locks|jobs|job_batches|failed_jobs|leads|analytics_events|form_submissions|personal_access_tokens|password_reset_tokens) )' | sort; }
stop() { echo "STOPPING: $1"; echo "$(date -u +%FT%TZ) $1" > "$FAILED"; exit 1; }
# Data integrity concern: switch the portal off so no client sees unverified figures.
halt() {
  if grep -q '^PORTAL_ENABLED=' "$APP/.env"; then sed -i 's/^PORTAL_ENABLED=.*/PORTAL_ENABLED=false/' "$APP/.env"; fi
  (cd "$APP" && "$PHP" artisan optimize:clear -q && "$PHP" artisan optimize -q) || true
  echo "portal switched OFF; /client/login now $(curl -s -o /dev/null -w '%{http_code}' https://wafa-cbt.com/client/login)"; stop "$1"; }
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

echo "== 3. patch + migration"
# The first run (08:40 UTC) already applied this patch and migration, then stopped before importing (tool bug, no data
# changed). Re-apply only if the server does not hold the patched importer and the new columns.
HAS_COLS=$(cd "$APP" && "$PHP" artisan tinker --execute='echo Schema::hasColumn("portal_claims", "amount_original") ? "yes" : "no";' 2>/dev/null | tail -1)
if [ "$HAS_COLS" = yes ] && [ "$(sha256sum "$APP/app/Portal/Import/Importer.php" | cut -c1-64)" = "$IMPORTER_SHA" ]; then
  echo "patch and migration already applied (importer checksum verified); not re-applied"
else
P="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$P"
bash "$P" "$SITE" "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$ZIPREL/deploy/releases/2026-12-20-portal-prepared-workbook.zip" "$SUM" migrate || stop "patch failed (replaced files restored by the patch script)"
rm -f "$P"
fi
cd "$APP"
MIGRATED=$(figures); echo "after migration: $MIGRATED"
[ "$BEFORE" = "$MIGRATED" ] || halt "portal figures changed by the migration"
"$PHP" artisan tinker --execute='echo "columns: ".implode(",", array_intersect(Schema::getColumnListing("portal_claims"), ["amount", "amount_original", "amount_offline"]))."\n";' 2>/dev/null | tail -1

echo "== 4. six-month replacement"
T="$HOME/deploy-work/portal-prepared-import-$REL.php"
curl -fsSL "$BASE/deploy/tools/portal-prepared-import.php" -o "$T"
set +e; "$PHP" -d memory_limit=1536M "$T" kazyon "$WB" "$EXP"; RC=$?; set -e
rm -f "$T"
"$PHP" artisan optimize:clear -q && "$PHP" artisan optimize -q
if [ "$RC" != 0 ]; then
  NOW=$(figures); echo "figures now: $NOW"
  # A discarded batch leaves its (empty) import record: compare the published figures only.
  [ "${NOW#*lines=}" = "${BEFORE#*lines=}" ] && stop "replacement not published (gates); previous data unchanged" || halt "replacement failed and figures differ from before"
fi
AFTER=$(figures); echo "after: $AFTER"

echo "== 5. verification"
"$PHP" artisan portal:status --no-ansi || true
"$PHP" "$DG" | vol > "$HOME/deploy-work/digest-after-$TS.txt"; rm -f "$DG"
if cmp -s "$HOME/deploy-work/digest-before-$TS.txt" "$HOME/deploy-work/digest-after-$TS.txt"; then echo "CMS content digest: identical ($(wc -l < "$HOME/deploy-work/digest-after-$TS.txt") records)"
else diff "$HOME/deploy-work/digest-before-$TS.txt" "$HOME/deploy-work/digest-after-$TS.txt" | head -10; echo "WARNING: CMS content changed"; fi
rm -f "$HOME/deploy-work/digest-before-$TS.txt" "$HOME/deploy-work/digest-after-$TS.txt"
for u in / /ar /about /contact /client/login; do echo "web $u $(curl -s -o /dev/null -w '%{http_code}' "https://wafa-cbt.com$u")"; done
echo "api people (signed out) $(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Accept: application/json' https://wafa-cbt.com/client/api/people)"
echo "client export (signed out) $(curl -s -o /dev/null -w '%{http_code}' -X POST https://wafa-cbt.com/client/export)"
rm -f "$WB" "$EXP"; echo "upload copies removed from deploy-work (the workbook is kept privately with its import, and in the backup)"
touch "$DONE"; echo "prepared six-month workbook published and verified"
} 2>&1 | tee -a "$LOG"
exit "${PIPESTATUS[0]}"
