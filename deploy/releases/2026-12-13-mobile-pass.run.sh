#!/bin/bash
# Launcher for the 2026-12-13 mobile UX pass (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# STAGE2 ONLY until the client approves the design. Two Blade views + CSS/assets; no database changes.
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this release is approved for stage2.wafa-cbt.com only"; exit 1; }
REL=c056bd4dda334a0b2c69771f618a7285038cfa04
SUM=c9651b80efb4d98420e9bf850415262b0d93a2fd18c66485457844b0a5bae32c
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
mkdir -p "$HOME/deploy-work"; S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-13-mobile-pass.zip" "$SUM"
rm -f "$S"
