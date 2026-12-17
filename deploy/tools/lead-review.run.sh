#!/bin/bash
# READ-ONLY enquiry review (one-off cron):  curl …/lead-review.run.sh | bash -s <site>
# Prints each stored enquiry so suspected test records can be verified before any deletion.
# Emails and phone numbers are masked; nothing is changed.
set -uo pipefail
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
cd "$HOME/domains/$1/wafa-app" || exit 1
echo "== enquiries on $1"
"$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$m = fn ($e) => $e ? substr($e, 0, 1).str_repeat("*", max(strpos($e, "@") ?: 1, 1) - 1).strstr($e, "@") : "-";
foreach (Illuminate\Support\Facades\DB::table("leads")->orderBy("id")->get() as $l) {
  echo "#$l->id $l->created_at type=$l->type status=$l->status locale=$l->locale\n";
  echo "   name=".json_encode($l->name, JSON_UNESCAPED_UNICODE)." company=".json_encode($l->company, JSON_UNESCAPED_UNICODE)."\n";
  echo "   email=".$m($l->email)." email_sha256=".substr(hash("sha256", (string) $l->email), 0, 12)." phone=".($l->phone ? substr($l->phone, 0, 3)."***".substr($l->phone, -2) : "-")." service=".json_encode($l->service)."\n";
  echo "   message=".json_encode(mb_substr((string) $l->message, 0, 200), JSON_UNESCAPED_UNICODE)."\n";
  echo "   page=$l->page_url notes=".json_encode($l->notes)." ua=".substr((string) $l->user_agent, 0, 60)."\n";
}'
