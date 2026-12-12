#!/bin/bash
# Launcher for the 2026-12-13 UX/UI refinement (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# STAGE2 ONLY until the client approves the design. Runs database migrations after a private DB backup.
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this release is approved for stage2.wafa-cbt.com only"; exit 1; }
REL=7b2dabf8d1b5a075343140ebb7caddb3fe62f7f3
SUM=16169b2325df05e8cd381b8acff0268ded1852c5d83a7e6315dabbbc59069a7f
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
mkdir -p "$HOME/deploy-work"; S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-13-ux-refinement.zip" "$SUM" migrate
rm -f "$S"
