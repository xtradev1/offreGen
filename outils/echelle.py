#!/usr/bin/env python3
"""Ramène les espacements d'une feuille de style sur l'échelle de Dicta (skill design-dicta, règle 1 ; D-0312, D-0327).

Usage : python3 outils/echelle.py [--ecrire] fichier.css [...]
        python3 outils/echelle.py --miroir public/css/app.css public/css/echelle-app.css
Sans --ecrire, le script montre ce qu'il changerait. --miroir recopie les espacements d'une feuille partagée avec
d'autres chantiers (app.css) dans une feuille à part, limitée aux écrans refaits : à relancer quand app.css change. Seules les propriétés d'espacement sont touchées (margin, padding,
gap et leurs variantes), et seulement les valeurs en px positives écrites telles quelles : une marge négative, une valeur
dans calc(), clamp(), min(), max() ou var(), et une valeur de plus de 32 px restent comme elles sont (une réserve sous la
barre du bas n'est pas un écart entre deux blocs). Échelle : 0, 4, 8, 12, 16, 24, 32 px.
"""
import re
import sys

ECHELLE = [0, 4, 8, 12, 16, 24, 32]
# À égale distance, le choix validé sur maquette (D-0316) : plus d'air jusqu'à 14 px, 16 px dans une carte, 24 px en haut
# de page. 1 px est une correction optique qui ne se justifie plus ; 2 et 3 px passent à 4.
EGALITES = {6: 8, 10: 12, 14: 16, 20: 16, 28: 24, 2: 4}
PROPRIETES = re.compile(r'^(margin|padding|gap|row-gap|column-gap|grid-gap|margin-(top|right|bottom|left|block|inline)(-start|-end)?|padding-(top|right|bottom|left|block|inline)(-start|-end)?)$')
DECLARATION = re.compile(r'(?P<av>(?:^|[{;])\s*)(?P<prop>[a-z-]+)(?P<deux>\s*:\s*)(?P<val>[^;{}]+?)(?P<fin>\s*(?:!important)?\s*(?=;|}))')
NOMBRE_PX = re.compile(r'(?<![\w.-])(\d+(?:\.\d+)?)px\b')


def arrondir(px):
    if px > 32 or px in ECHELLE:
        return px
    if px in EGALITES:
        return EGALITES[px]
    if px < 2:
        return 0
    return min(ECHELLE, key=lambda e: (abs(e - px), -e))


def valeur(texte):
    # Rien ne change dans une fonction : calc(), clamp(), var() portent un calcul voulu.
    if '(' in texte:
        return texte

    def un(m):
        px = float(m.group(1))
        n = arrondir(px)
        if n == px:
            return m.group(0)
        return '0' if n == 0 else f'{n}px'
    return NOMBRE_PX.sub(un, texte)


def traiter(css):
    changes = []

    def remplacer(m):
        prop = m.group('prop')
        if not PROPRIETES.match(prop):
            return m.group(0)
        avant = m.group('val')
        apres = valeur(avant)
        if apres != avant:
            changes.append(f'{prop}: {avant.strip()} -> {apres.strip()}')
        return m.group('av') + prop + m.group('deux') + apres + m.group('fin')
    # Les commentaires ne bougent pas : on les met de côté le temps du remplacement.
    morceaux = re.split(r'(/\*.*?\*/)', css, flags=re.S)
    sortie = ''.join(p if p.startswith('/*') else DECLARATION.sub(remplacer, p) for p in morceaux)
    return sortie, changes


def couper_selecteurs(texte):
    """Sépare une liste de sélecteurs à ses virgules de premier niveau (pas celles de :is(a, b))."""
    morceaux, profondeur, courant = [], 0, ''
    for c in texte:
        if c == '(':
            profondeur += 1
        elif c == ')':
            profondeur -= 1
        if c == ',' and profondeur == 0:
            morceaux.append(courant.strip())
            courant = ''
        else:
            courant += c
    morceaux.append(courant.strip())
    return [m for m in morceaux if m]


def blocs(css):
    """Découpe une feuille en (prélude, corps) de premier niveau, commentaires retirés."""
    css = re.sub(r'/\*.*?\*/', '', css, flags=re.S)
    i, n, sortie = 0, len(css), []
    while i < n:
        debut = css.find('{', i)
        if debut < 0:
            break
        prelude = css[i:debut].strip()
        profondeur, j = 1, debut + 1
        while j < n and profondeur:
            if css[j] == '{':
                profondeur += 1
            elif css[j] == '}':
                profondeur -= 1
            j += 1
        # Une instruction sans bloc avant le prélude (@import ...;) : on garde ce qui suit le dernier « ; ».
        prelude = prelude.split(';')[-1].strip()
        sortie.append((prelude, css[debut + 1:j - 1]))
        i = j
    return sortie


def miroir(css, portee=':where(body)'):
    """Recopie les espacements d'une feuille, ramenés à l'échelle et limités aux écrans refaits. :where() ne pèse rien :
    chaque copie garde la spécificité de l'original ; chargée juste après lui, elle garde aussi sa place dans la cascade.
    Toutes les déclarations d'espacement sont recopiées, même justes, pour que leur ordre reste celui de l'original."""
    lignes, compte = [], 0
    for prelude, corps in blocs(css):
        if prelude.startswith('@'):
            if re.match(r'@(media|supports|container)\b', prelude):
                dedans, c = miroir(corps, portee)
                if dedans.strip():
                    lignes.append(prelude + ' {\n' + dedans + '}')
                    compte += c
            continue
        decls = []
        for m in DECLARATION.finditer(';' + corps + ';'):
            prop = m.group('prop')
            if not PROPRIETES.match(prop):
                continue
            v = valeur(m.group('val'))
            if v != m.group('val'):
                compte += 1
            decls.append(f'{prop}: {v.strip()}{m.group("fin").strip() and " " + m.group("fin").strip()}')
        if not decls:
            continue
        sels = [x for x in couper_selecteurs(prelude) if not re.match(r'^(html|body|:root)\b', x)]
        if not sels:
            continue
        lignes.append(', '.join(f'{portee} {x}' for x in sels) + ' { ' + '; '.join(decls) + '; }')
    return '\n'.join(lignes) + '\n', compte


def main(args):
    if args and args[0] == '--miroir':
        source, cible = args[1], args[2]
        texte, compte = miroir(open(source, encoding='utf-8').read())
        entete = ('/* Généré par outils/echelle.py --miroir ' + source + ' ' + cible + ' : ne pas modifier à la main.\n'
                  '   Les espacements de ' + source + ' ramenés à l\'échelle de Dicta (4, 8, 12, 16, 24, 32 px),\n'
                  '   sur tous les écrans depuis D-0330 (règle 1 de la skill design-dicta). Chargé juste après ' + source + ' (base.html.twig). */\n')
        open(cible, 'w', encoding='utf-8', newline='\n').write(entete + texte)
        print(f'{cible} : {compte} valeur(s) ramenée(s)')
        return
    ecrire = '--ecrire' in args
    for f in [a for a in args if a != '--ecrire']:
        css = open(f, encoding='utf-8').read()
        sortie, changes = traiter(css)
        print(f'{f} : {len(changes)} valeur(s)')
        if not ecrire:
            for c in changes[:40]:
                print('  ' + c)
        elif changes:
            open(f, 'w', encoding='utf-8', newline='').write(sortie)


if __name__ == '__main__':
    main(sys.argv[1:])
