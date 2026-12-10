# -*- coding: utf-8 -*-
"""Lit le dernier courriel écrit dans var/courriels pour une adresse (serveur local du prototype, rien ne part).
Usage : python3 vrai-courriel.py <adresse> [<fichier html de sortie>] [<rang depuis la fin, 1 par défaut>]
Imprime l'objet, puis le premier lien à jeton ; écrit la partie HTML si un fichier est donné."""
import email, email.policy, pathlib, re, sys

dossier = pathlib.Path.home() / 'offreGen-lot14/var/courriels-recus'
adresse, sortie = sys.argv[1], (sys.argv[2] if len(sys.argv) > 2 else None)
rang = int(sys.argv[3]) if len(sys.argv) > 3 else 1
trouves = []
for f in sorted(dossier.glob('*.eml')):
    m = email.message_from_bytes(f.read_bytes(), policy=email.policy.default)
    if adresse in str(m['To']):
        trouves.append(m)
LIEN = r'https?://[^\s"<>]+/[A-Za-z0-9_-]{20,}[^\s"<>]*'
if rang == 0:  # le plus récent qui porte un lien à jeton (deux courriels écrits la même seconde se classent au hasard)
    trouves = [m for m in trouves if re.search(LIEN, (m.get_body(preferencelist=('html', 'plain'))).get_content())]
    rang = 1
if len(trouves) < rang:
    sys.exit('aucun courriel pour ' + adresse)
m = trouves[-rang]
html = m.get_body(preferencelist=('html',))
texte = m.get_body(preferencelist=('plain',))
corps = (html or texte).get_content()
lien = re.search(r'https?://[^\s"<>]+/[A-Za-z0-9_-]{20,}[^\s"<>]*', corps)
print(m['Subject'])
print(lien.group(0) if lien else '')
if sortie and html:
    pathlib.Path(sortie).write_text(html.get_content(), encoding='utf-8')
