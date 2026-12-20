#!/bin/bash
# READ-ONLY V5 status (one-off cron):  curl …/portal-v5-status.run.sh | bash -s wafa-cbt.com
# Is a release still running (lock), markers, portal flag, figures vs the saved V5 baseline, aliases applied, region and
# principal-name coverage, service-request rows. Aggregates only. Changes nothing.
set -uo pipefail
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
APP="$HOME/domains/$1/wafa-app"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
if flock -n "$HOME/deploy-work/portal.lock" true; then echo "release lock: free (nothing running)"; else echo "release lock: HELD (a release is still running)"; fi
for f in "$HOME"/deploy-work/portal-v5-production-*; do [ -e "$f" ] && echo "marker: ${f##*/} $(head -c 120 "$f")"; done
cd "$APP"; grep -E '^PORTAL_ENABLED=' .env
B=$(ls -1t "$HOME"/deploy-work/portal-v5-baseline-*.txt 2>/dev/null | head -1)
"$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\DB::class;
  $c = $d::table("portal_clients")->where("slug", "kazyon")->first(); $q = fn () => $d::table("portal_claims")->where("client_id", $c->id)->where("published", true);
  $now = "lines=".$q()->count()." amount=".number_format((float) $q()->sum("amount"), 4, ".", "")." original=".number_format((float) $q()->sum("amount_original"), 4, ".", "")." offline=".number_format((float) $q()->sum("amount_offline"), 4, ".", "");
  $base = is_file($argv[1]) ? file_get_contents($argv[1]) : ""; preg_match("/lines=\S+ amount=\S+ original=\S+ offline=\S+/", $base, $m);
  echo "now: $now\nbaseline: ".($m[0] ?? "n/a")."\nfigures identical: ".(($m[0] ?? "") === $now ? "yes" : "NO")."\n";
  $cat = json_decode($d::table("portal_clients")->where("id", $c->id)->value("catalog") ?? "{}", true);
  foreach ($cat["regions"] ?? [] as $r) if (($r["name"] ?? "") === "HQ") echo "HQ aliases: ".implode(", ", $r["aliases"] ?? [])."\n";
  foreach ($cat["service_groups"] ?? [] as $r) if (($r["name"] ?? "") === "Surgery / Operations") echo "Surgery aliases: ".implode(", ", $r["aliases"] ?? [])."\n";
  echo "region: linked=".$q()->whereNotNull("region")->count()." unlinked=".$q()->whereNull("region")->count()." unlinked_amount=".number_format((float) $q()->whereNull("region")->sum("amount"), 2, ".", "");
  foreach ($q()->selectRaw("region_source s, COUNT(*) n, SUM(amount) a")->groupBy("region_source")->orderBy("region_source")->get() as $r) echo " ".($r->s ?? "none")."=".$r->n."/".number_format((float) $r->a, 2, ".", "");
  echo "\nmembers with region: ".$d::table("portal_members")->where("client_id", $c->id)->where("published", true)->whereNotNull("region")->count()." of ".$d::table("portal_members")->where("client_id", $c->id)->where("published", true)->count()."\n";
  foreach ($d::table("portal_value_mappings")->where("client_id", $c->id)->selectRaw("kind, status, COUNT(*) n, SUM(claim_lines) l, SUM(members) m")->groupBy("kind", "status")->orderBy("kind")->get() as $r)
    echo "mappings ".$r->kind." ".$r->status.": values=".$r->n." lines=".$r->l." members=".$r->m."\n";
  $p = (new App\Portal\PrincipalResolver($c->id))->coverage(); echo "principal names: ".json_encode($p)."\n";
  echo "service requests/files/notifications: ".$d::table("portal_service_requests")->count()."/".$d::table("portal_service_request_files")->count()."/".$d::table("portal_notifications")->count()."\n";' "$B" 2>&1 | tail -20
"$PHP" artisan portal:status --no-ansi 2>&1 | tail -7
for u in / /ar /client/login; do echo "web $u $(curl -s -o /dev/null -w '%{http_code}' "https://$1$u")"; done
