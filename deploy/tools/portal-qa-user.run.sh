#!/bin/bash
# Temporary QA login for verifying the client portal, removed right after QA.
#   curl …/portal-qa-user.run.sh | bash -s <site> create '<bcrypt-hash>' [client_admin|analyst|viewer]
#   curl …/portal-qa-user.run.sh | bash -s <site> remove
# <site> is stage2.wafa-cbt.com or wafa-cbt.com. The user is qa-temp@<site>.invalid on the kazyon client;
# portal:status flags it as a test user until it is removed. Only a bcrypt HASH is ever passed: the password
# never leaves the QA machine. Re-runs are no-ops.
set -euo pipefail
case "${1:-}" in stage2.wafa-cbt.com) URL='https://stage2\.wafa-cbt\.com';; wafa-cbt.com) URL='https://wafa-cbt\.com';; *) echo "ABORT: unknown site"; exit 1;; esac
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
cd "$HOME/domains/$1/wafa-app"
grep -qE "^APP_URL=${URL}/?\$" .env || { echo "ABORT: .env APP_URL does not match $1"; exit 1; }
"$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::table("portal_client_users"); $email = "qa-temp@".$argv[1].".invalid";
if ($argv[2] === "remove") { echo "removed: ".$db->where("email", $email)->delete()."\n"; exit; }
if ($argv[2] !== "create") { echo "ABORT: create or remove\n"; exit(1); }
if (! preg_match("/^\\\$2y\\\$1[0-2]\\\$[.\/A-Za-z0-9]{53}$/", $argv[3] ?? "")) { echo "ABORT: not a bcrypt hash\n"; exit(1); }
$role = in_array($argv[4] ?? "", ["client_admin", "analyst", "viewer"], true) ? $argv[4] : "client_admin";
$client = Illuminate\Support\Facades\DB::table("portal_clients")->where("slug", "kazyon")->first() ?? exit("ABORT: kazyon client missing\n");
$db->updateOrInsert(["email" => $email], ["client_id" => $client->id, "name" => "QA (temporary)", "password" => $argv[3], "role" => $role,
  "is_active" => 1, "locale" => "en", "created_at" => now(), "updated_at" => now()]);
echo "qa user ready ($role, kazyon, $email)\n";' "$1" "${2:-}" "${3:-}" "${4:-}"
