#!/bin/bash
# READ-ONLY V4 release status (one-off cron):  curl …/portal-v4-status.run.sh | bash -s wafa-cbt.com
# Aggregates only: release markers, backups (names, checksum check), current figures compared with the saved pre-release
# baseline, catalog summary (counts and amounts per canonical plan / region), mapping decisions, exception pool, users.
set -uo pipefail
[ "${1:-}" = "wafa-cbt.com" ] || { echo "ABORT: Production only"; exit 1; }
APP="$HOME/domains/$1/wafa-app"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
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
echo "markers: $(ls -1 "$HOME/deploy-work" | grep -E 'portal-v4-' | tr '\n' ' ')"
for BK in $(ls -1dt "$HOME/backups/full-"*"-$1" | head -2); do echo "full backup ${BK#$HOME/}: $(cd "$BK" && sha256sum -c --quiet SHA256SUMS && echo checksums-ok) $(du -sh "$BK" | cut -f1)"; done
PB=$(ls -1dt "$HOME/backups/patch-"*"-$1" | head -1); echo "patch backup ${PB#$HOME/}: $(ls "$PB" | tr '\n' ' ')"
NOW=$(figures)
for f in $(ls -1t "$HOME"/deploy-work/portal-v4-baseline-*.txt); do echo "baseline ${f##*/}: $([ "$(cat "$f")" = "$NOW" ] && echo IDENTICAL || echo DIFFERENT)"; done
echo "now: $NOW"
cd "$APP"
grep -E '^PORTAL_ENABLED=' .env
"$PHP" artisan portal:catalog kazyon --dry-run --no-ansi | "$PHP" -r '$s = stream_get_contents(STDIN); echo json_encode(json_decode(substr($s, strpos($s, "{")), true), JSON_UNESCAPED_UNICODE), "\n";'
"$PHP" -r "$boot"'
  $c = $d::table("portal_clients")->where("slug", "kazyon")->first();
  foreach ($d::table("portal_value_mappings")->where("client_id", $c->id)->selectRaw("kind, status, COUNT(*) n, SUM(claim_lines) l, SUM(members) m")->groupBy("kind", "status")->orderBy("kind")->get() as $r)
    echo "mappings ".$r->kind." ".$r->status.": values=".$r->n." lines=".$r->l." members=".$r->m."\n";
  foreach ($d::table("portal_value_mappings")->where("client_id", $c->id)->where("kind", "service")->orderByDesc("claim_lines")->get() as $r) echo "service ".$r->status." -> ".($r->canonical ?? "-")." lines=".$r->claim_lines." [".$r->source_value."]\n";
  $p = $d::table("portal_periods")->where("client_id", $c->id)->orderByDesc("starts_on")->first(); echo "exception pool: ".$p->exception_pool."\n";
  $pool = App\Portal\ExceptionPool::report(App\Models\Portal\Period::find($p->id)); echo "exception report: over_limit_people=".$pool["over_limit_people"]." excess=".round($pool["over_limit_excess"], 2)." estimates_over_limit=".json_encode($pool["estimates_over_limit"])."\n";
  foreach ($d::table("portal_audit_logs")->where("client_id", $c->id)->orderByDesc("id")->limit(4)->get(["action", "created_at"]) as $a) echo "audit: ".$a->created_at." ".$a->action."\n";'
"$PHP" artisan portal:status --no-ansi 2>&1 | tail -9
