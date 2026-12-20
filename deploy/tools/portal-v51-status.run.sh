#!/bin/bash
# READ-ONLY V5.1 status (one-off cron):  curl …/portal-v51-status.run.sh | bash -s <site> >> ~/deploy-work/v51-status.log
# Aggregates only: figures, derived plan / region coverage, request switch, request rows, estimated flags. Changes nothing.
set -uo pipefail
# Output is written by the script itself (a redirect on the cron command line leaves an empty file on this host).
main() {
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
APP="$HOME/domains/$1/wafa-app"; cd "$APP" || exit 1
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
echo "== $(date -u +%FT%TZ) $1"
ls "$HOME"/deploy-work/portal-v51-*.done "$HOME"/deploy-work/portal-v51-*.failed "$HOME"/deploy-work/portal-v51-*.patched 2>/dev/null | sed 's#.*/##'
"$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\DB::class;
  $c = App\Models\Portal\Client::where("slug", "kazyon")->firstOrFail(); $q = fn () => $d::table("portal_claims")->where("client_id", $c->id)->where("published", true);
  echo "migration v51: ".(Illuminate\Support\Facades\Schema::hasColumn("portal_claims", "source_region") ? "yes" : "no")."\n";
  echo "lines=".$q()->count()." amount=".number_format((float) $q()->sum("amount"), 4, ".", "")." original=".number_format((float) $q()->sum("amount_original"), 4, ".", "")." offline=".number_format((float) $q()->sum("amount_offline"), 4, ".", "")." zero=".$q()->where("amount", 0)->count()." members=".$d::table("portal_members")->where("client_id", $c->id)->where("published", true)->count()."\n";
  foreach ($q()->selectRaw("month_index m, COUNT(*) n, SUM(CASE WHEN amount_offline > 0 THEN 1 ELSE 0 END) a, SUM(amount) s")->groupBy("month_index")->orderBy("month_index")->get() as $r) echo " M".$r->m." lines=".$r->n." with_addition=".$r->a." total=".number_format((float) $r->s, 2, ".", "")."\n";
  echo "region: linked=".$q()->whereNotNull("region")->count()." unlinked=".$q()->whereNull("region")->count()." unlinked_amount=".number_format((float) $q()->whereNull("region")->sum("amount"), 2, ".", "");
  foreach ($q()->selectRaw("region_source s, COUNT(*) n")->groupBy("region_source")->orderBy("region_source")->get() as $r) echo " ".($r->s ?? "none")."=".$r->n;
  echo "\nsource value present on lines: ".$q()->whereNotNull("source_region")->count()."\nregion by canonical:";
  foreach ($q()->whereNotNull("region")->selectRaw("region r, COUNT(*) n, SUM(amount) s")->groupBy("region")->orderBy("region")->get() as $r) echo " [".$r->r."]=".$r->n."/".number_format((float) $r->s, 2, ".", "");
  $m = fn () => $d::table("portal_members")->where("client_id", $c->id)->where("published", true);
  echo "\nmembers: with region=".$m()->whereNotNull("region")->count()." plan:"; foreach ($m()->selectRaw("plan_code p, COUNT(*) n")->groupBy("plan_code")->orderBy("plan_code")->get() as $r) echo " ".($r->p ?? "none")."=".$r->n;
  echo "\nlines plan:"; foreach ($q()->selectRaw("plan_code p, COUNT(*) n")->groupBy("plan_code")->orderBy("plan_code")->get() as $r) echo " ".($r->p ?? "none")."=".$r->n;
  foreach ($d::table("portal_value_mappings")->where("client_id", $c->id)->selectRaw("kind, status, origin, COUNT(*) n, SUM(claim_lines) l, SUM(members) mm")->groupBy("kind", "status", "origin")->orderBy("kind")->get() as $r)
    echo "\nmappings ".$r->kind." ".$r->status." ".$r->origin.": values=".$r->n." lines=".$r->l." members=".$r->mm;
  echo "\nrequests open: ".(App\Portal\Requests\RequestTypes::live() ? "yes" : "no")." rows: ".$d::table("portal_service_requests")->count()."/".$d::table("portal_service_request_files")->count()."/".$d::table("portal_notifications")->count()." client users: ".$d::table("portal_client_users")->count()."\n";
  $u = new App\Models\Portal\ClientUser(["client_id" => $c->id, "role" => "client_admin"]); $u->setRelation("client", $c);
  $f = fn ($v) => (new App\Portal\ClaimAnalytics(new App\Portal\ClaimFilters($u, $v)))->totals()["estimated"] ? "yes" : "no";
  echo "estimated flag: all=".$f([])." months1-3=".$f(["months" => [1, 2, 3]])." months4-6=".$f(["months" => [4, 5, 6]])."\n";' 2>&1 | tail -40
echo "audit (last V5.1 actions):"; "$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  foreach (App\Models\Portal\AuditLog::query()->whereIn("action", ["catalog.mapping_approved", "catalog.source_region_backfill", "requests.enabled", "requests.disabled"])->latest("id")->limit(6)->get(["action", "created_at"]) as $a) echo " ".$a->action." ".$a->created_at."\n";' 2>&1 | tail -8
}
mkdir -p "$HOME/deploy-work"
main "$@" 2>&1 | tee -a "$HOME/deploy-work/v51-status-$1.txt"
exit "${PIPESTATUS[0]}"
