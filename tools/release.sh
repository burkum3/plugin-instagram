#!/usr/bin/env bash
# Publica una versión del plugin en GitHub Releases, de donde la recoge el panel MDP Licencias.
#
# Uso (desde main, sin cambios pendientes):  bash tools/release.sh 1.0.2 "Notas de la versión"
#
# Antes: poner la versión en instagram-feed-plugin.php (cabecera "Version" e INSTAGRAM_FEED_VERSION).
set -euo pipefail

V="${1:?Falta la versión, p. ej. 1.0.2}"
NOTES="${2:-}"
cd "$(dirname "$0")/.."

[ "$(git branch --show-current)" = main ] || { echo "Haz la release desde main."; exit 1; }
[ -z "$(git status --porcelain)" ] || { echo "Hay cambios sin commit."; exit 1; }
grep -qE "^ \* Version: +${V//./\.}[[:space:]]*\$" instagram-feed-plugin.php && grep -q "'INSTAGRAM_FEED_VERSION', '$V'" instagram-feed-plugin.php \
	|| { echo "La versión $V no está en la cabecera y en INSTAGRAM_FEED_VERSION de instagram-feed-plugin.php."; exit 1; }
git rev-parse -q --verify "refs/tags/v$V" >/dev/null && { echo "La etiqueta v$V ya existe."; exit 1; }

# Zip con la carpeta plugin-instagram/ (tools/ queda fuera por .gitattributes export-ignore).
mkdir -p dist
git archive --format=zip -o dist/plugin-instagram.zip --prefix=plugin-instagram/ HEAD

git tag "v$V"
git push -q origin main "v$V"
gh release create "v$V" dist/plugin-instagram.zip --title "v$V" --notes "${NOTES:-Versión $V}"
echo "Publicada v$V. El panel MDP Licencias la recogerá en una hora; hay que confirmarla allí."
