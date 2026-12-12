#!/bin/bash
# Launcher for the 2026-12-12 asset-version patch (one-off cron):  ... | bash -s <site-domain>
set -euo pipefail
REL=4dc0926c7128bb4a347df4307cb75dfc83b49bd2
SUM=b9aa5fed08057ce044b9931ce2d53b7a7bcf6802aa15221dde3de2e89e2bf5dc
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
mkdir -p "$HOME/deploy-work"; S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-12-asset-version.zip" "$SUM"
rm -f "$S"
