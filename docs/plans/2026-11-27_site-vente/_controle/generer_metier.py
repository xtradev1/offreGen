#!/usr/bin/env python3
"""Page qui suit le métier (demande de Xavier du 2026-12-02).

Lit sources/metier-page.html, y pose le logo de la vraie page (templates/presentation.html.twig)
et les espaces insécables (generer.typo), puis écrit MAQUETTE-site-metier-page.html.
Usage : python3 _controle/generer_metier.py
"""
import os
import re
import sys

ICI = os.path.dirname(os.path.abspath(__file__))
DOSSIER = os.path.dirname(ICI)
sys.path.insert(0, DOSSIER)
import generer  # noqa: E402

page = generer.lire(DOSSIER, 'sources', 'metier-page.html')
gabarit = generer.lire(generer.RACINE, 'templates', 'presentation.html.twig')
logos = re.findall(r'<svg class="logo".*?</svg>', gabarit, flags=re.S)
if not logos:
    sys.exit('REFUS : logo introuvable dans presentation.html.twig.')
page = generer.une(page, '@@LOGO@@', logos[0], 'logo')
page = generer.typo(page)
generer.controle('MAQUETTE-site-metier-page.html', page)
generer.ecrire(os.path.join(DOSSIER, 'MAQUETTE-site-metier-page.html'), page)
