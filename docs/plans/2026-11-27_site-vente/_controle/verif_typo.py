#!/usr/bin/env python3
"""Contrôle typographique des livrables du chantier : espaces insécables, tirets longs, BOM.

- Dans le texte visible des deux pages HTML (hors balises, styles et scripts) : aucune espace ordinaire devant : ; ! ?
  ni à l'intérieur des guillemets français.
- Dans _controle/textes.txt (ce que le navigateur a vraiment affiché, textes posés par le script compris) : même contrôle.
- Dans tout le dossier : aucun tiret long, aucune entité de tiret long, aucun BOM.
Usage : python3 _controle/verif_typo.py
"""
import io
import os
import re
import sys

ICI = os.path.dirname(os.path.abspath(__file__))
RACINE = os.path.normpath(os.path.join(ICI, '..'))
NBSP = chr(0xA0)
LONGS = (chr(0x2014), chr(0x2013), '&' + 'mdash;', '&' + 'ndash;')
ESPACE = ' '
FAUTE = re.compile(ESPACE + r'[:;!?](?![/\\])|' + chr(0xAB) + ESPACE + '|' + ESPACE + chr(0xBB))


def lire(chemin):
    with io.open(chemin, encoding='utf-8') as f:
        return f.read()


def texte_visible(html):
    html = re.sub(r'<(script|style)\b.*?</\1>', ' ', html, flags=re.S)
    html = re.sub(r'<[^>]+>', '\n', html)
    return html.replace('&nbsp;', NBSP)


erreurs = 0
for nom in ('MAQUETTE-site-vente-page.html', 'MAQUETTE-site-vente-a.html', 'MAQUETTE-site-vente-b.html', 'MAQUETTE-site-vente-courriel.html', 'MAQUETTE-site-vente.html'):
    t = lire(os.path.join(RACINE, nom))
    visible = texte_visible(t)
    fautes = [m.group(0) + ' dans « ' + visible[max(0, m.start() - 25):m.end() + 10].replace('\n', ' ') + ' »' for m in FAUTE.finditer(visible)]
    print('%s : %d insécables, %d espace(s) ordinaire(s) fautive(s)' % (nom, t.count(NBSP) + t.count('&nbsp;'), len(fautes)))
    for f in fautes[:8]:
        print('    ' + f)
    erreurs += len(fautes)

# Les lignes « --- … » sont les étiquettes posées par capturer.js entre deux écrans : elles ne viennent pas de la page.
rendu = '\n'.join(ligne for ligne in lire(os.path.join(ICI, 'textes.txt')).split('\n') if not ligne.startswith('---'))
fautes = [rendu[max(0, m.start() - 30):m.end() + 10].replace('\n', ' ') for m in FAUTE.finditer(rendu)]
print('_controle/textes.txt (texte affiché par le navigateur) : %d caractères, %d insécables, %d espace(s) ordinaire(s) fautive(s)' % (len(rendu), rendu.count(NBSP), len(fautes)))
for f in fautes[:8]:
    print('    « ' + f + ' »')
erreurs += len(fautes)

longs, bom, vus = 0, 0, 0
for dossier, _, fichiers in os.walk(RACINE):
    for f in fichiers:
        if not f.endswith(('.html', '.md', '.py', '.js', '.css', '.json', '.txt', '.php')):
            continue
        vus += 1
        brut = open(os.path.join(dossier, f), 'rb').read()
        if brut.startswith(b'\xef\xbb\xbf'):
            bom += 1
            print('    BOM : ' + f)
        t = brut.decode('utf-8', errors='replace')
        n = sum(t.count(c) for c in LONGS)
        if n:
            longs += n
            print('    tiret long : %s (%d)' % (f, n))
print('dossier : %d fichiers texte lus, %d tiret(s) long(s), %d BOM' % (vus, longs, bom))
sys.exit(1 if erreurs or longs or bom else 0)
