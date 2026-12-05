#!/usr/bin/env bash
# Wrapper für das gemeinsame QA-Gate aus alpinmarketing/wp-qa.
#   tools/qa/check.sh           → ganzes Plugin
#   tools/qa/check.sh --staged  → gestagte Dateien (pre-commit)
set -euo pipefail
QA="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
if [[ ! -x "${QA}/vendor/bin/am-wp-qa" ]]; then
  echo "QA: Werkzeuge fehlen. Einmalig installieren mit:" >&2
  echo "    composer install --working-dir=tools/qa" >&2
  exit 1
fi
exec "${QA}/vendor/bin/am-wp-qa" "$@"
