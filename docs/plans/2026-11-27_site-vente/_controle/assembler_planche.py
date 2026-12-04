#!/usr/bin/env python3
"""Assemble la planche MAQUETTE-site-vente.html : en-tête et feuille, corps, avis, contrôles, script des réponses.

Les quatre morceaux vivent dans sources/planche/ : corps.html (avec les repères @@AVIS@@ et @@PREUVES@@), avis.html,
preuves.html. Après l'assemblage, relancer l'injecteur du kit des maquettes :
    python ~/.claude/skills/maquette/scripts/inject_kit.py MAQUETTE-site-vente.html
Usage : python3 _controle/assembler_planche.py
"""
import io
import os
import sys

ICI = os.path.dirname(os.path.abspath(__file__))
SRC = os.path.join(ICI, '..', 'sources', 'planche')
LONGS = (chr(0x2014), chr(0x2013), '&' + 'mdash;', '&' + 'ndash;')


def lire(nom):
    with io.open(os.path.join(SRC, nom), encoding='utf-8') as f:
        return f.read()


TETE = '''<!doctype html>
<html lang="fr-CH">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dicta, site de vente : deuxième tour</title>
<style>
''' + lire('planche.css') + '''</style>
</head>
'''

corps = lire('corps.html')
for repere, fichier in (('@@AVIS@@', 'avis.html'), ('@@PREUVES@@', 'preuves.html')):
    if corps.count(repere) != 1:
        sys.exit('REFUS : repère %s trouvé %d fois.' % (repere, corps.count(repere)))
    corps = corps.replace(repere, lire(fichier).strip())
page = TETE + corps.rstrip() + '\n<script>\n' + lire('planche.js') + '</script>\n</body>\n</html>\n'
longs = sum(page.count(c) for c in LONGS)
if longs:
    sys.exit('REFUS : %d tiret(s) long(s) dans la planche.' % longs)
if chr(0xFEFF) in page:
    sys.exit('REFUS : BOM dans la planche.')
with io.open(os.path.join(ICI, '..', 'MAQUETTE-site-vente.html'), 'w', encoding='utf-8', newline='\n') as f:
    f.write(page)
print('MAQUETTE-site-vente.html : %d caractères, %d blocs de choix, %d images' % (len(page), page.count('class="choix"'), page.count('<img ')))
