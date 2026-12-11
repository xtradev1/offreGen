#!/usr/bin/env python3
"""Schéma des écrans de Dicta, tenu à jour par le code (D-0331).

    python3 outils/schema-ecrans.py [--controle docs/ecrans/controle.json] [--kit inject_kit.py] [--copie <fichier.html>]

Lit docs/ecrans/ecrans.json (les écrans rangés et leurs liens) et templates/ (les gabarits de page réels) :
- un gabarit de page absent de la liste sort dans « À classer » (un nouvel écran apparaît de lui-même) ;
- un écran de la liste dont le gabarit n'existe plus, ou n'est plus rendu par aucun contrôleur, est signalé ;
- le dernier contrôle des règles (design-dicta), s'il est donné, colore chaque écran.
Écrit docs/ecrans/schema.html. Code de sortie 1 s'il reste un écran à classer ou un gabarit disparu.
"""
import argparse
import datetime
import json
import os
import re
import shutil
import subprocess
import sys

RACINE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
GABARITS = os.path.join(RACINE, 'templates')
PARENTS_APP = ('base.html.twig', 'refonte/reglages_cadre.html.twig')
PARENT_ADMIN = 'admin/base.html.twig'


def gabarits_par_parent():
    """{chemin relatif sans .html.twig: parent} pour tout gabarit qui étend un parent."""
    res = {}
    for dossier, _, fichiers in os.walk(GABARITS):
        for f in fichiers:
            if not f.endswith('.html.twig'):
                continue
            chemin = os.path.relpath(os.path.join(dossier, f), GABARITS).replace(os.sep, '/')
            with open(os.path.join(dossier, f), encoding='utf-8') as h:
                m = re.search(r"\{%\s*extends\s+['\"]([^'\"]+)['\"]", h.read())
            if m:
                res[chemin[:-len('.html.twig')]] = m.group(1)
    return res


def sources_php():
    texte = []
    for base in ('src', 'config'):
        for dossier, _, fichiers in os.walk(os.path.join(RACINE, base)):
            for f in fichiers:
                if f.endswith('.php'):
                    with open(os.path.join(dossier, f), encoding='utf-8') as h:
                        texte.append(h.read())
    return '\n'.join(texte)


def main():
    p = argparse.ArgumentParser()
    p.add_argument('--controle', default=os.path.join(RACINE, 'docs/ecrans/controle.json'))
    p.add_argument('--kit', default='')
    p.add_argument('--copie', default='')
    a = p.parse_args()

    with open(os.path.join(RACINE, 'docs/ecrans/ecrans.json'), encoding='utf-8') as h:
        donnees = json.load(h)
    parents = gabarits_par_parent()
    php = sources_php()
    rendu = lambda g: (g + '.html.twig') in php
    pages = sorted(g for g, par in parents.items() if par in PARENTS_APP and g not in PARENTS_APP_SANS_EXT)
    # Un écran de l'équipe qui étend base.html.twig (codes de secours) : rangé avec l'administration.
    admin = sorted({g for g, par in parents.items() if par == PARENT_ADMIN} | set(donnees.get('administration', [])))
    pages = [g for g in pages if g not in admin]

    ecrans = [dict(zip(['k', 'n', 'a', 'g', 'd', 'c', 'f', 'ctl'], e)) for e in donnees['ecrans']]
    ranges = {e['g'] for e in ecrans}
    a_classer = [g for g in pages if g not in ranges]
    disparus = sorted(g for g in ranges if g not in parents)
    morts = sorted(g for g in pages if not rendu(g))
    morts_admin = sorted(g for g in admin if not rendu(g))
    for g in a_classer:
        ecrans.append({'k': 'n-' + g, 'n': g.split('/')[-1].replace('_', ' '), 'a': 'templates/' + g + '.html.twig', 'g': g,
                       'd': 'À classer', 'c': 0, 'f': 0, 'ctl': ''})

    controle = {}
    if os.path.exists(a.controle):
        with open(a.controle, encoding='utf-8') as h:
            controle = json.load(h)
    for e in ecrans:
        c = controle.get('resultats', {}).get(e['ctl']) if e['ctl'] else None
        e['etat'] = 'non' if c is None else ('ok' if c['defauts'] == 0 else 'defaut')
        e['detail'] = c['regles'] if c else []

    try:
        commit = subprocess.run(['git', 'rev-parse', '--short', 'HEAD'], cwd=RACINE, capture_output=True, text=True).stdout.strip()
        branche = subprocess.run(['git', 'rev-parse', '--abbrev-ref', 'HEAD'], cwd=RACINE, capture_output=True, text=True).stdout.strip()
    except OSError:
        commit, branche = '?', '?'
    contexte = {
        'ecrans': ecrans, 'liens': donnees['liens'], 'parcours': donnees['parcours'], 'menu': donnees['menu'],
        'admin': admin, 'morts': morts + morts_admin, 'disparus': disparus,
        'genere': datetime.datetime.now().strftime('%d.%m.%Y %H:%M'), 'commit': commit, 'branche': branche,
        'controle_date': controle.get('date', ''),
    }
    with open(os.path.join(RACINE, 'docs/ecrans/schema-modele.html'), encoding='utf-8') as h:
        modele = h.read()
    sortie = os.path.join(RACINE, 'docs/ecrans/schema.html')
    with open(sortie, 'w', encoding='utf-8', newline='\n') as h:
        h.write(modele.replace('/*DONNEES*/null', json.dumps(contexte, ensure_ascii=False)))
    if a.kit and os.path.exists(a.kit):
        subprocess.run([sys.executable, a.kit, sortie], check=False, capture_output=True)
    if a.copie:
        shutil.copyfile(sortie, a.copie)

    print(f'{len({e["g"] for e in ecrans if e["d"] != "À classer"})} écrans rangés, {len(a_classer)} à classer, '
          f'{len(admin)} d\'administration ; schéma : {sortie}')
    for g in a_classer:
        print(f'  À CLASSER : templates/{g}.html.twig (ajouter à docs/ecrans/ecrans.json)')
    for g in disparus:
        print(f'  DISPARU : {g} figure dans ecrans.json, le gabarit n\'existe plus')
    for g in morts + morts_admin:
        print(f'  PLUS AFFICHÉ : templates/{g}.html.twig, aucun contrôleur ne le rend (à supprimer)')
    return 1 if a_classer or disparus else 0


PARENTS_APP_SANS_EXT = {p[:-len('.html.twig')] for p in PARENTS_APP}

if __name__ == '__main__':
    sys.exit(main())
