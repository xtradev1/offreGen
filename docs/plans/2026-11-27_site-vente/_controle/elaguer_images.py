#!/usr/bin/env python3
"""Retire de MAQUETTE-site-vente-img/ les captures que ni la planche ni la page n'emploient plus.

Gardées : les images citées par MAQUETTE-site-vente.html, les aperçus de PDF que la page charge selon le métier
(pdf-<métier>.jpg et pdf-<métier>-dicte.jpg, d'après sources/metiers.json), et les trois captures de fonio.ai, qui
ne se refont pas sans réseau. Tout le reste se refait par _controle/capturer.js.
Usage : python3 _controle/elaguer_images.py [--dire]   (--dire : liste sans rien supprimer)
"""
import io
import json
import os
import re
import sys

ICI = os.path.dirname(os.path.abspath(__file__))
RACINE = os.path.normpath(os.path.join(ICI, '..'))
IMG = os.path.join(RACINE, 'MAQUETTE-site-vente-img')

with io.open(os.path.join(RACINE, 'MAQUETTE-site-vente.html'), encoding='utf-8') as f:
    gardees = set(re.findall(r'MAQUETTE-site-vente-img/([\w.-]+)', f.read()))
with io.open(os.path.join(RACINE, 'sources', 'metiers.json'), encoding='utf-8') as f:
    for metier in json.load(f):
        gardees.update(('pdf-%s.jpg' % metier, 'pdf-%s-dicte.jpg' % metier))
gardees.update(('fonio-accueil.jpg', 'fonio-demo.jpg', 'fonio-prix.jpg'))

presentes = sorted(os.listdir(IMG))
manquantes = sorted(g for g in gardees if g not in presentes)
if manquantes:
    sys.exit('REFUS : images citées mais absentes : ' + ', '.join(manquantes))
en_trop = [p for p in presentes if p not in gardees]
dire = '--dire' in sys.argv
for p in en_trop:
    if not dire:
        os.remove(os.path.join(IMG, p))
restantes = [p for p in presentes if p in gardees]
poids = sum(os.path.getsize(os.path.join(IMG, p)) for p in restantes)
print('%d image(s) %s : %s' % (len(en_trop), 'en trop' if dire else 'retirée(s)', ', '.join(en_trop) or 'aucune'))
print('%d image(s) gardée(s), %d Ko' % (len(restantes), poids // 1024))
