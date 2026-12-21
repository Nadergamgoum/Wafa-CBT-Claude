#!/bin/bash
# READ-ONLY V5.2 status (one-off cron):  curl …/portal-v52-status.run.sh | bash -s <site>
# Aggregates only: figures, the three portal switches, support/policy row counts, estimated flags. Changes nothing.
set -uo pipefail
# Output is written by the script itself (a redirect on the cron command line leaves an empty file on this host).
main() {
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
APP="$HOME/domains/$1/wafa-app"; cd "$APP" || exit 1
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
echo "== $(date -u +%FT%TZ) $1"
ls "$HOME"/deploy-work/portal-v52-*.done "$HOME"/deploy-work/portal-v52-*.failed "$HOME"/deploy-work/portal-v52-*.patched 2>/dev/null | sed 's#.*/##'
"$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\DB::class; $s = Illuminate\Support\Facades\Schema::class;
  $c = App\Models\Portal\Client::where("slug", "kazyon")->firstOrFail(); $q = fn () => $d::table("portal_claims")->where("client_id", $c->id)->where("published", true);
  echo "migration v52: ".($s::hasTable("portal_support_tickets") && $s::hasTable("portal_policy_documents") ? "yes" : "no")."\n";
  echo "lines=".$q()->count()." amount=".number_format((float) $q()->sum("amount"), 4, ".", "")." original=".number_format((float) $q()->sum("amount_original"), 4, ".", "")." offline=".number_format((float) $q()->sum("amount_offline"), 4, ".", "")." zero=".$q()->where("amount", 0)->count()." members=".$d::table("portal_members")->where("client_id", $c->id)->where("published", true)->count()." families=".$q()->whereNotNull("family_key")->distinct()->count("family_key")."\n";
  foreach ($d::table("portal_periods")->where("client_id", $c->id)->orderBy("id")->get() as $p) echo "policy=".$p->starts_on."..".$p->ends_on."\n";
  echo "switches: ".(class_exists(App\Portal\Features::class) ? json_encode(App\Portal\Features::states()) : "n/a")."\n";
  if ($s::hasTable("portal_support_tickets")) echo "support tickets/events/files: ".$d::table("portal_support_tickets")->count()."/".$d::table("portal_support_events")->count()."/".$d::table("portal_support_files")->count()." policies/benefits/documents: ".$d::table("portal_policies")->count()."/".$d::table("portal_policy_benefits")->count()."/".$d::table("portal_policy_documents")->count()."\n";
  echo "service requests/files/notifications: ".$d::table("portal_service_requests")->count()."/".$d::table("portal_service_request_files")->count()."/".$d::table("portal_notifications")->count()." client users: ".$d::table("portal_client_users")->count()." catalog plans: ".count(App\Portal\Catalog::for($c)->plans())."\n";
  echo "request types offered: ".implode(",", App\Portal\Requests\RequestTypes::enabled($c))."\n";
  $u = new App\Models\Portal\ClientUser(["client_id" => $c->id, "role" => "client_admin"]); $u->setRelation("client", $c);
  $f = fn ($v) => (new App\Portal\ClaimAnalytics(new App\Portal\ClaimFilters($u, $v)))->totals()["estimated"] ? "yes" : "no";
  echo "estimated flag: all=".$f([])." months1-3=".$f(["months" => [1, 2, 3]])." months4-6=".$f(["months" => [4, 5, 6]])."\n";' 2>&1 | tail -20
echo "audit (last switch actions):"; "$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  foreach (App\Models\Portal\AuditLog::query()->where(fn ($q) => $q->where("action", "like", "requests.%")->orWhere("action", "like", "support.%")->orWhere("action", "like", "policies.%"))->latest("id")->limit(8)->get(["action", "created_at"]) as $a) echo " ".$a->action." ".$a->created_at."\n";' 2>&1 | tail -10
}
mkdir -p "$HOME/deploy-work"
main "$@" 2>&1 | tee -a "$HOME/deploy-work/v52-status-$1.txt"
exit "${PIPESTATUS[0]}"
