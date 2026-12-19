#!/bin/bash
# READ-ONLY Portal V2 verification (one-off cron):  curl …/portal-v2-verify.run.sh | bash -s wafa-cbt.com <commit>
# Compares portal figures in the newest pre-release full backup with the live database and checks the V2 derived data.
# Aggregates only; changes nothing. Output also kept privately in ~/deploy-work/v2-verify-<site>.txt (mode 600).
set -uo pipefail
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
REL="${2:?commit}"
APP="$HOME/domains/$1/wafa-app"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
DUMP=$(ls -1dt "$HOME/backups/full-"*"-$1" 2>/dev/null | head -1)/database.sql.gz
T="$HOME/deploy-work/portal-v2-verify-$REL.php"; umask 077
curl -fsSL "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL/deploy/tools/portal-v2-verify.php" -o "$T" || { echo "ABORT: download failed"; exit 1; }
cd "$APP" && "$PHP" -d memory_limit=1024M "$T" "$DUMP" 2>&1 | tee "$HOME/deploy-work/v2-verify-$1.txt"
rm -f "$T"
