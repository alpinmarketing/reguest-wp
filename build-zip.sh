#!/bin/bash
# Baut dist/reguest-wp.zip für die Live-Umgebung.
# Positivliste: nur Laufzeitdateien landen im ZIP. Neue Dev-Dateien im Repo
# werden so nie versehentlich mit ausgeliefert.
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "$0")" && pwd)"
DIST_DIR="$PLUGIN_DIR/dist"

# Laufzeitdateien und -verzeichnisse, relativ zum Plugin-Verzeichnis.
INCLUDE=(
  reguest-wp.php
  LICENSE
  admin
  src
  vendor
)

mkdir -p "$DIST_DIR"

# Autoloader (PSR-4, ohne Dev-Abhängigkeiten) vor dem Packen aktualisieren.
composer dump-autoload --no-dev --optimize --working-dir="$PLUGIN_DIR"

# Altes Archiv entfernen: zip -r aktualisiert sonst nur und behält gelöschte Dateien.
rm -f "$DIST_DIR/reguest-wp.zip"

PATHS=()
for path in "${INCLUDE[@]}"; do
  PATHS+=("reguest-wp/$path")
done

cd "$PLUGIN_DIR/.."
# Versteckte Dateien (.DS_Store usw.) auch innerhalb der erlaubten Verzeichnisse ausschließen.
zip -rq "$DIST_DIR/reguest-wp.zip" "${PATHS[@]}" --exclude "*/.*"

echo "Created: $DIST_DIR/reguest-wp.zip"
