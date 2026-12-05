#!/bin/bash
PLUGIN_DIR="$(cd "$(dirname "$0")" && pwd)"
DIST_DIR="$PLUGIN_DIR/dist"
mkdir -p "$DIST_DIR"
# Autoloader (PSR-4, ohne Dev-Abhängigkeiten) vor dem Packen aktualisieren.
composer dump-autoload --no-dev --optimize --working-dir="$PLUGIN_DIR" || exit 1
# Altes Archiv entfernen: zip -r aktualisiert sonst nur und behält gelöschte Dateien.
rm -f "$DIST_DIR/reguest-wp.zip"
cd "$PLUGIN_DIR/.." && \
zip -r "$DIST_DIR/reguest-wp.zip" reguest-wp \
  --exclude "*.git*" \
  --exclude "*/.gitignore" \
  --exclude "*/.gitlab-ci.yml" \
  --exclude "*/.DS_Store" \
  --exclude "*/.claude*" \
  --exclude "*/build-zip.sh" \
  --exclude "*/dist/*" \
  --exclude "*/tools/*" \
  --exclude "*/phpcs.xml.dist" \
  --exclude "*/phpstan.neon.dist"
echo "Created: $DIST_DIR/reguest-wp.zip"
