#!/bin/bash
# One-off (17 Dec 2026, owner-approved): remove the three verified TEST enquiries left from launch QA.
#   curl …/remove-test-enquiries.run.sh | bash -s <site>
# Each row is matched by id AND exact created_at AND a fingerprint of its email (no addresses in this
# public file), exported to a private JSON file in ~/backups first, then deleted. Re-runs are no-ops.
set -euo pipefail
case "${1:-}" in
  wafa-cbt.com)        TARGETS='[[7,"2026-12-16 21:19:54","904131870b6b"]]' ;;
  stage2.wafa-cbt.com) TARGETS='[[1,"2026-12-11 16:50:04","ad07789ac931"],[2,"2026-12-11 16:50:08","ad07789ac931"]]' ;;
  *) echo "ABORT: unknown site"; exit 1 ;;
esac
OUT="$HOME/backups/test-enquiries-removed-20261217-$1.json"
[ -e "$OUT" ] && { echo "already done: $OUT exists"; exit 0; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
umask 077; mkdir -p "$HOME/backups"
cd "$HOME/domains/$1/wafa-app"
"$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$rows = [];
foreach (json_decode($argv[1], true) as [$id, $at, $fp]) {
  $r = Illuminate\Support\Facades\DB::table("leads")->where("id", $id)->where("created_at", $at)->first();
  if (! $r) { echo "#$id not found (nothing to do)\n"; continue; }
  if (substr(hash("sha256", (string) $r->email), 0, 12) !== $fp) { echo "#$id ABORT: email fingerprint differs - not deleted\n"; continue; }
  $rows[] = $r;
}
if ($rows) {
  file_put_contents($argv[2], json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) or exit(1);
  chmod($argv[2], 0600);
  echo "exported ".count($rows)." row(s) to ".basename($argv[2])."\n";
  foreach ($rows as $r) { echo "#$r->id deleted=".Illuminate\Support\Facades\DB::table("leads")->where("id", $r->id)->where("created_at", $r->created_at)->delete()."\n"; }
}
echo "leads remaining: ".Illuminate\Support\Facades\DB::table("leads")->count()."\n";' "$TARGETS" "$OUT"
