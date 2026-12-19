#!/bin/bash
# STAGE2 ONLY. Temporary QA login for screenshot verification of the client portal, removed right after QA.
#   curl …/portal-qa-user.run.sh | bash -s stage2.wafa-cbt.com create '<bcrypt-hash>'
#   curl …/portal-qa-user.run.sh | bash -s stage2.wafa-cbt.com remove
# Only a bcrypt HASH is ever passed; the password itself never leaves the QA machine. Re-runs are no-ops.
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: stage2 only"; exit 1; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
cd "$HOME/domains/$1/wafa-app"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' .env || { echo "ABORT: .env is not Stage2"; exit 1; }
"$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::table("portal_client_users"); $email = "qa-temp@stage2.invalid";
if ($argv[1] === "remove") { echo "removed: ".$db->where("email", $email)->delete()."\n"; exit; }
if (! preg_match("/^\\\$2y\\\$1[0-2]\\\$[.\/A-Za-z0-9]{53}$/", $argv[2] ?? "")) { echo "ABORT: not a bcrypt hash\n"; exit(1); }
$client = Illuminate\Support\Facades\DB::table("portal_clients")->where("slug", "kazyon")->first() ?? exit("ABORT: kazyon demo client missing\n");
$db->updateOrInsert(["email" => $email], ["client_id" => $client->id, "name" => "QA (temporary)", "password" => $argv[2], "role" => "client_admin",
  "is_active" => 1, "locale" => "en", "created_at" => now(), "updated_at" => now()]);
echo "qa user ready (client_admin, kazyon)\n";' "${2:-}" "${3:-}"
