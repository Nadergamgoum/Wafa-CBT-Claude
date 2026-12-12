#!/bin/bash
# Launcher for the 2026-12-12 logo & typography patch (one-off cron):  ... | bash -s <site-domain>
set -euo pipefail
REL=3bda4d56cf9ff3cd47c8327eedc712b1fbf33dc3
SUM=42cbafdb9e0ea54553f9c88826a971dcb8d17dd76d3cc2bb6ffeae131d958f5c
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
mkdir -p "$HOME/deploy-work"; S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-12-logo-typography.zip" "$SUM"
rm -f "$S"
