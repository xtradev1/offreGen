#!/bin/sh
# Rebâtit la maquette v4 et la page publique de bout en bout.
# Usage : sh batir_v4.sh <dossier des sources> <dossier du chantier> <dossier des captures>
set -e
S="$1"; D="$2"; C="$3"
export MK_PLAYWRIGHT='C:/Users/xavie/AppData/Local/npm-cache/_npx/9833c18b2d85bc59/node_modules/playwright'
export MK_CHROMIUM='C:/Users/xavie/AppData/Local/ms-playwright/chromium-1243/chrome-win64/chrome.exe'
python "$S/monter_v4.py" "$D/sources-maquette/v3-corps.html" "$S/v4-page.html" "$S/v4-corps.html"
python "$S/retouche_v4.py" "$S/v4-corps.html"
python "$S/retouche_v4b.py" "$S/v4-corps.html"
python "$S/assembler_v3.py" "$D" "$S/v4-corps.html" MAQUETTE-relances-v4.html "Relance des offres, maquette v4"
python ~/.claude/skills/maquette/scripts/inject_kit.py "$D/MAQUETTE-relances-v4.html"
python "$S/poser_page.py" "$S/page-suivi.html" "$D/MAQUETTE-page-suivi.html"
python ~/.claude/skills/maquette/scripts/inject_kit.py "$D/MAQUETTE-page-suivi.html"
mkdir -p "$C"
node ~/.claude/skills/maquette/scripts/check.js "$D/MAQUETTE-relances-v4.html" "$C"
node ~/.claude/skills/maquette/scripts/check.js "$D/MAQUETTE-page-suivi.html" "$C/page"
