#!/bin/bash
# READ-ONLY V3 release status (one-off cron):  curl …/portal-v3-status.run.sh | bash -s wafa-cbt.com
# Prints release markers, the newest verified backups (names, sizes, checksum check), portal aggregates
# (counts, sums, dates; no names or identifiers), the employee-level setting and recent admin audit actions.
set -uo pipefail
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
APP="$HOME/domains/$1/wafa-app"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
echo "markers: $(ls -1 "$HOME/deploy-work" | grep -E 'portal-v3-' | tr '\n' ' ')"
for f in "$HOME"/deploy-work/portal-v3-*.failed; do [ -e "$f" ] && echo "FAILED: $(cat "$f")"; done
BK=$(ls -1dt "$HOME/backups/full-"*"-$1" 2>/dev/null | head -1); echo "full backup: ${BK#$HOME/} $(cd "$BK" && sha256sum -c --quiet SHA256SUMS && echo checksums-ok) $(du -sh "$BK" | cut -f1)"
ls -l "$BK" | awk 'NR>1{print "  "$5" "$9}'
echo "  private files in archive: $(tar tzf "$BK/app-files.tgz" | grep -c '^wafa-app/storage/app/private/.*[^/]$')  on disk: $(find "$APP/storage/app/private" -type f | wc -l)"
PB=$(ls -1dt "$HOME/backups/patch-"*"-$1" 2>/dev/null | head -1); echo "patch backup: ${PB#$HOME/}"; ls -l "$PB" | awk 'NR>1{print "  "$5" "$9}'
cd "$APP" && "$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\DB::class;
  $c = $d::table("portal_clients")->where("slug", "kazyon")->first();
  $q = fn () => $d::table("portal_claims")->where("client_id", $c->id)->where("published", true);
  echo "kazyon: lines=".$q()->count()." amount=".number_format((float) $q()->sum("amount"), 2, ".", "")." zero=".$q()->where("amount", 0)->count()." linked=".$q()->whereNotNull("family_key")->count()
    ." families=".$q()->whereNotNull("family_key")->distinct()->count("family_key")." unlinked_lines=".$q()->whereNull("family_key")->count()." family_link=".$c->family_link."\n";
  foreach ($d::table("portal_periods")->where("client_id", $c->id)->get() as $p) echo "policy: ".$p->starts_on." .. ".$p->ends_on."\n";
  echo "member_level_access=".(int) $c->member_level_access." field_access=".($c->field_access ? "custom" : "defaults")." users_active=".$d::table("portal_client_users")->where("client_id", $c->id)->where("is_active", 1)->count()."\n";
  foreach ($d::table("portal_audit_logs")->where("action", "like", "client.%")->orderByDesc("id")->limit(3)->get(["action", "actor_type", "created_at"]) as $a) echo "audit: ".$a->created_at." ".$a->action." (".$a->actor_type.")\n";'
"$PHP" artisan portal:status --no-ansi 2>&1 | tail -12
