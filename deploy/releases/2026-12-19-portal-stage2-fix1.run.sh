#!/bin/bash
# STAGE2 ONLY (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# Front-end fix for the client portal: charts update without animation. Built assets + portal.js source only; no migration.
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=f54bc1a767e30b4ce1f815ff94a4f3bf49cadf60
SUM=096b2215e97fe1a8f08bff21cbf2a0d435c5cb4e2856757af140782f8f607e8c
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$HOME/domains/$1/wafa-app/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
DONE="$HOME/deploy-work/portal-fix1-$REL.done"; [ -e "$DONE" ] && { echo "already deployed"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-19-portal-stage2-fix1.zip" "$SUM"
rm -f "$S"; touch "$DONE"; echo "portal fix1 done"
