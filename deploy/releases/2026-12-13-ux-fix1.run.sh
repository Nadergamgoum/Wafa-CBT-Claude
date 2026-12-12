#!/bin/bash
# Launcher for the 2026-12-13 UX CSS fix (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# STAGE2 ONLY until the client approves the design. Runs database migrations after a private DB backup.
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this release is approved for stage2.wafa-cbt.com only"; exit 1; }
REL=3375c7ad3416da7ff7d1ced351c75c2e500917be
SUM=66097154c4d50c2c6730d6090411392dbbd2f73164c2bcd384a0bd4f814c98c0
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
mkdir -p "$HOME/deploy-work"; S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-13-ux-fix1.zip" "$SUM"
rm -f "$S"
