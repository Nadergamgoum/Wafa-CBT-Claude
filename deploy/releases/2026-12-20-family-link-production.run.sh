#!/bin/bash
# One-off (cron) on PRODUCTION, owner-approved: enable family grouping for one client with the "staff_suffix" method.
#   curl …/2026-12-20-family-link-production.run.sh | bash -s wafa-cbt.com <client-slug> <linked_lines/families/unlinked_people>
# 1. Guards, done marker, lock. 2. Verified database backup (~/backups/family-link-<ts>-<site>/database.sql.gz).
# 3. Pre-checks: linkage currently off and no family keys set; the staff_suffix assessment must equal the expected
#    counts given on the command line (verified beforehand); record published lines, amount, policies, permissions.
# 4. Save ONLY family_link=staff_suffix and rebuild family keys (two internal columns; amounts and lines untouched). Audited.
# 5. Post-checks: lines, amount, per-batch amounts, policy dates, field visibility and member-level access unchanged;
#    linked lines / families / unlinked people equal the assessment; no client user can open the family view
#    (member-level access stays off). On any failure: linkage is switched off again (keys cleared = previous state).
# No figures are stored in this repository; they are compared on the server only.
set -euo pipefail
[ "${1:-}" = "wafa-cbt.com" ] || { echo "ABORT: Production only"; exit 1; }
SLUG="${2:?client slug}"; EXPECT="${3:?expected linked/families/unlinked}"
SITE=$1; APP="$HOME/domains/$SITE/wafa-app"
grep -qE '^APP_URL=https://wafa-cbt\.com/?$' "$APP/.env" || { echo "ABORT: .env is not Production"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/family-link-$SLUG.done"; FAILED="$HOME/deploy-work/family-link-$SLUG.failed"
[ -e "$DONE" ] && { echo "already done ($DONE)"; exit 0; }
[ -e "$FAILED" ] && { echo "a previous run failed: $(cat "$FAILED")"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
LOG="$HOME/deploy-work/family-link-$SLUG.log"; ( umask 077; : >> "$LOG" )
# Plain pipe to tee (process substitution needs /dev/fd, which the cron environment lacks).
main() {
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)

echo "== 1. database backup"
TS=$(date +%Y%m%d-%H%M%S); BK="$HOME/backups/family-link-$TS-$SITE"; umask 077; mkdir -p "$BK"
(cd "$APP" && "$PHP" -r 'require "vendor/autoload.php"; $e = Dotenv\Dotenv::createArrayBacked(".")->load();
  $q = fn ($v) => "\"".addcslashes((string) $v, "\\\"")."\"";
  file_put_contents($argv[1], "[client]\nhost=".$q($e["DB_HOST"] ?? "127.0.0.1")."\nport=".$q($e["DB_PORT"] ?? "3306")."\nuser=".$q($e["DB_USERNAME"] ?? "")."\npassword=".$q($e["DB_PASSWORD"] ?? "")."\n");
  file_put_contents($argv[2], $e["DB_DATABASE"] ?? "");' "$BK/.my.cnf" "$BK/.db")
DB=$(cat "$BK/.db"); rm -f "$BK/.db"
mysqldump --defaults-extra-file="$BK/.my.cnf" --single-transaction --no-tablespaces --routines --default-character-set=utf8mb4 "$DB" | gzip -9 > "$BK/database.sql.gz"
LIVE=$(mysql --defaults-extra-file="$BK/.my.cnf" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()" "$DB")
rm -f "$BK/.my.cnf"; umask 022
DUMP=$(gzip -dc "$BK/database.sql.gz" | grep -c '^CREATE TABLE'); MARK=$(gzip -dc "$BK/database.sql.gz" | tail -1 | grep -c 'Dump completed')
(cd "$BK" && sha256sum database.sql.gz > SHA256SUMS); chmod 600 "$BK"/*
echo "backup ${BK#$HOME/}: $(du -h "$BK/database.sql.gz" | cut -f1) tables dump=$DUMP live=$LIVE completed=$MARK"
[ "$DUMP" = "$LIVE" ] && [ "$MARK" = 1 ] || { echo "ABORT: backup verification failed (nothing changed)"; exit 1; }

echo "== 2-5. assess, save, verify"
cd "$APP"
set +e
"$PHP" -r '
require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function ($e) { echo "ERROR: ".get_class($e)." (nothing changed unless reported above)\n"; exit(3); });
use App\Models\Portal\{AuditLog, Client, ClientUser, Period}; use App\Portal\{FamilyLinker, FamilyQuery, ClaimFilters}; use Illuminate\Support\Facades\DB;
[$slug, $expect] = [$argv[1], array_map("intval", explode("/", $argv[2]))];
$c = Client::query()->where("slug", $slug)->where("is_demo", false)->firstOrFail();
$snap = function () use ($c) {
  $q = DB::table("portal_claims")->where("client_id", $c->id);
  return ["rows" => (clone $q)->count(), "published" => (clone $q)->where("published", true)->count(),
    "amount" => round((float) (clone $q)->where("published", true)->sum("amount"), 2),
    "by_batch" => (clone $q)->where("published", true)->groupBy("batch_id")->orderBy("batch_id")->selectRaw("batch_id, ROUND(SUM(amount),2) a, COUNT(*) n")->get()->map(fn ($r) => $r->batch_id.":".$r->n.":".$r->a)->implode(","),
    "policies" => Period::query()->where("client_id", $c->id)->orderBy("id")->get()->map(fn ($p) => $p->id.":".$p->starts_on->toDateString()."..".$p->ends_on->toDateString())->implode(","),
    "member_level_access" => (int) Client::query()->find($c->id)->member_level_access, "field_access" => md5(json_encode(Client::query()->find($c->id)->field_access)),
    "members" => DB::table("portal_members")->where("client_id", $c->id)->count(), "batches" => DB::table("portal_import_batches")->where("client_id", $c->id)->count()];
};
$fail = function (string $why) use ($c) {
  DB::table("portal_clients")->where("id", $c->id)->update(["family_link" => "none"]); FamilyLinker::rebuild($c->id);
  AuditLog::record("client.family_link_reverted", $c->id, ["reason" => $why]);
  echo "FAILED: $why — family linkage switched off again (family keys cleared)\n"; exit(2);
};
if (($c->family_link ?? "none") !== "none") { echo "ABORT: linkage is already ".$c->family_link."\n"; exit(1); }
$preKeys = DB::table("portal_claims")->where("client_id", $c->id)->whereNotNull("family_key")->count();
if ($preKeys !== 0) { echo "ABORT: family keys already present ($preKeys)\n"; exit(1); }
$a = FamilyLinker::assess($c->id, "staff_suffix");
echo "assessment: linked_lines={$a["linked_lines"]} of {$a["lines"]} ({$a["coverage_pct"]}%) families={$a["families"]} families_without_principal_claims={$a["families_without_principal"]} unlinked_people={$a["unlinked_people"]}\n";
if ([$a["linked_lines"], $a["families"], $a["unlinked_people"]] !== $expect) { echo "ABORT: assessment differs from the verified expectation (nothing changed)\n"; exit(1); }
$before = $snap(); echo "before: published={$before["published"]} rows={$before["rows"]} amount={$before["amount"]} policies={$before["policies"]} member_level_access={$before["member_level_access"]}\n";
if ($before["member_level_access"] !== 0) { echo "ABORT: member-level access is not off\n"; exit(1); }

try {
DB::table("portal_clients")->where("id", $c->id)->update(["family_link" => "staff_suffix", "updated_at" => now()]);
$r = FamilyLinker::rebuild($c->id);
AuditLog::record("client.family_link_enabled", $c->id, ["family_link" => "staff_suffix", "family_link_before" => "none", "family_groups" => $r["groups"] ?? 0, "by" => "owner-approved maintenance"]);

$after = $snap(); echo "after:  published={$after["published"]} rows={$after["rows"]} amount={$after["amount"]} policies={$after["policies"]} member_level_access={$after["member_level_access"]}\n";
if ($before !== $after) $fail("lines, amounts, policies, members, imports or permissions changed");
$pub = DB::table("portal_claims")->where("client_id", $c->id)->where("published", true);
$linked = (clone $pub)->whereNotNull("family_key")->count(); $fams = (clone $pub)->whereNotNull("family_key")->distinct()->count("family_key");
$unl = (clone $pub)->whereNull("family_key")->selectRaw("COUNT(DISTINCT CONCAT(COALESCE(member_no,\"\"),\"|\",COALESCE(staff_no,\"\"))) p, COUNT(*) n")->first();
$roles = (clone $pub)->whereNotNull("family_key")->groupBy("family_role")->selectRaw("family_role, COUNT(*) n")->pluck("n", "family_role")->toJson();
$multi = DB::table("portal_claims")->where("client_id", $c->id)->where("published", true)->where("family_role", "principal")->select("family_key")->groupBy("family_key")->havingRaw("COUNT(DISTINCT member_no) > 1")->get()->count();
echo "linkage: linked_lines=$linked families=$fams unlinked_people={$unl->p} unlinked_lines={$unl->n} roles=$roles families_with_several_principals=$multi\n";
if ([$linked, $fams, (int) $unl->p] !== $expect || $multi !== 0) $fail("linkage counts differ from the assessment");
$u = new ClientUser(["client_id" => $c->id, "role" => "client_admin"]); $u->setRelation("client", Client::query()->find($c->id));
$visible = FamilyQuery::available(new ClaimFilters($u, []));
echo "client family view available to a client administrator now: ".($visible ? "YES" : "no (member-level access is off)")."\n";
if ($visible) $fail("family view would be visible to clients");
echo "OK\n";
} catch (Throwable $e) { $fail("error after saving: ".get_class($e)); }
exit(0);
' "$SLUG" "$EXPECT"
RC=$?; set -e
if [ $RC -ne 0 ]; then echo "$(date -u +%FT%TZ) exit $RC" > "$FAILED"; echo "STOPPED (rc=$RC)"; exit 1; fi
touch "$DONE"; echo "family linkage enabled ($SLUG, staff_suffix)"
}
main 2>&1 | tee -a "$LOG"; exit "${PIPESTATUS[0]}"
