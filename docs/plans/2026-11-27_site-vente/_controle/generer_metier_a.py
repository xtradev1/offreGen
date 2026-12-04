#!/usr/bin/env python3
"""Page A réglée sur un métier (Xavier, 2026-12-02 : « reprendre la maquette propre »).

Part de la page A telle que generer.py la produit (scénario a, calculette 1), y greffe la couche « métier »
(sources/metier-a.html, .css, .js, .json) et écrit MAQUETTE-site-vente-metier.html. La page A elle-même n'est pas touchée.
Chaque greffe doit trouver son point d'attache une seule fois, sinon le script refuse.
Usage : python3 _controle/generer_metier_a.py
"""
import json
import os
import sys

ICI = os.path.dirname(os.path.abspath(__file__))
DOSSIER = os.path.dirname(ICI)
sys.path.insert(0, DOSSIER)
import generer  # noqa: E402

une = generer.une
t = generer.apres('../../../', 'a', '1')
b = generer.blocs('metier-a.html')

# generer.apres rend la page déjà passée par typo() : « Maquette » est suivi d'une espace insécable.
t = une(t, '<title>Maquette' + generer.NBSP + ': Dicta, essai sans compte et tarifs</title>', '<title>Maquette' + generer.NBSP + ': Dicta, page par métier</title>', 'titre')
t = une(t, '</head>', '<style>\n' + generer.lire(DOSSIER, 'sources', 'metier-a.css') + '</style>\n</head>', 'fin de l\'en-tête')
# Le bouton du métier, au-dessus du titre (placement « haut » ; le script le déplace pour « phrase » et « bande »).
t = une(t, '<h1>Dictez votre visite de chantier.', b['pilule'] + '<h1>Dictez votre visite de chantier.', 'titre du haut de page')
# Dicta connaît votre métier : après « Décrivez les travaux comme à un collègue ».
# La page A n'a plus « Décrivez les travaux » (Xavier, 2026-12-02 : « ça enlève ») ; la page par métier la garde
# (« remet la section page par métier ») : le bloc de sources/blocs.html revient ici, avant « Dicta connaît votre métier ».
t = une(t, '<section id="produit"', generer.blocs()['dicter'] + '\n\n' + b['connait'] + '\n\n<section id="produit"', 'section produit')
# Le schéma « Vos données en Suisse » partait du chantier : il part du téléphone, quel que soit le métier.
t = une(t, '>Votre chantier</b>', '>Votre téléphone</b>', 'schéma Suisse')
# Deux légendes : grand écran et téléphone (voir SUISSE dans generer.py).
if t.count('La dictée part du chantier vers') != 2:
    sys.exit('REFUS : légende Suisse trouvée %d fois (attendu 2).' % t.count('La dictée part du chantier vers'))
t = t.replace('La dictée part du chantier vers', 'La dictée part de votre téléphone vers')
# L'essai : continuer avec le métier de la page (D6 de Xavier).
t = une(t, '<div class="metiers" id="metiers" role="group" aria-labelledby="l-metier"></div>',
        '<button type="button" class="btn p" id="metier-suite" data-metier-suite hidden>Continuer</button><div class="metiers" id="metiers" role="group" aria-labelledby="l-metier"></div>',
        'métiers de l\'essai')

metiers = json.loads(generer.lire(DOSSIER, 'sources', 'metiers.json'))
couche = json.loads(generer.lire(DOSSIER, 'sources', 'metier-a.json'))
couche.pop('_note', None)
manque = sorted(set(metiers) ^ set(couche))
if manque:
    sys.exit('REFUS : métiers présents d\'un seul côté (metiers.json, metier-a.json) : ' + ', '.join(manque))
for k, x in couche.items():
    for phrase, i in x['phr']:
        if not 0 <= i < len(metiers[k]['lignes']):
            sys.exit('REFUS : %s, phrase « %s » vers une ligne absente.' % (k, phrase))
    if 'dicte' not in metiers[k]['lignes'][x['phr'][1][1]]:
        sys.exit('REFUS : %s, la seconde phrase doit porter le prix dicté.' % k)
    c = x['calc']
    if metiers[k]['lignes'][c[4]]['q'] != c[2]:
        sys.exit('REFUS : %s, calcul %s différent de la quantité de la ligne.' % (k, c[2]))
donnees = [json.dumps(v, ensure_ascii=False, separators=(',', ':')) for v in (metiers, couche)]
if any('</' in v for v in donnees):
    sys.exit('REFUS : une donnée contient une balise fermante.')
js = une(generer.lire(DOSSIER, 'sources', 'metier-a.js'), '/*@METIERS@*/{}', donnees[0], 'métiers')
js = une(js, '/*@COUCHE@*/{}', donnees[1], 'couche')
t = une(t, '</body>', '<script>\n' + js + '</script>\n</body>', 'fin du corps')

# La démonstration passe seule à « Vérifier » après 7,4 s : trop court pour une dictée parlée de 28 à 37 mots
# (un mot toutes les 0,2 s). Sur cette page seulement : 11,5 s. La page en service garde ses temps.
t = une(t, 'D=[7400,7600,6000]', 'D=[11500,7600,6000]', 'temps de la démonstration')
t = generer.typo(t)
generer.controle('MAQUETTE-site-vente-metier.html', t)
generer.ecrire(os.path.join(DOSSIER, 'MAQUETTE-site-vente-metier.html'), t)

# La page A reçoit le choix du métier et les textes qui le suivent (Xavier, 2026-12-03 : « choix + textes ») :
# bouton du métier, couche métier, essai qui continue avec le métier, temps de la démonstration. Sans « Décrivez les
# travaux », sans « Dicta connaît votre métier », sans le schéma Suisse modifié, sans les réglages d'adresse (?place=, ?liste=).
# Ce script écrit donc aussi MAQUETTE-site-vente-a.html : le lancer après « generer.py MAQUETTE-site-vente-a.html a 1 ».
a = generer.apres('../../../', 'a', '1')
a = une(a, '</head>', '<style>\n' + generer.lire(DOSSIER, 'sources', 'metier-a.css') + '</style>\n</head>', 'A : fin de l\'en-tête')
a = une(a, '<h1>Dictez votre visite de chantier.', b['pilule'] + '<h1>Dictez votre visite de chantier.', 'A : titre du haut de page')
a = une(a, '<div class="metiers" id="metiers" role="group" aria-labelledby="l-metier"></div>',
        '<button type="button" class="btn p" id="metier-suite" data-metier-suite hidden>Continuer</button><div class="metiers" id="metiers" role="group" aria-labelledby="l-metier"></div>',
        'A : métiers de l\'essai')
js_a = une(js, "var PLACE = /^(haut|phrase|bande)$/.test(q.get('place') || '') ? q.get('place') : 'haut';", "var PLACE = 'haut';", 'A : sans ?place=')
js_a = une(js_a, "lc = q.get('liste') || 'lien';", "lc = 'lien';", 'A : sans ?liste=')
a = une(a, '</body>', '<script>\n' + js_a + '</script>\n</body>', 'A : fin du corps')
a = une(a, 'D=[7400,7600,6000]', 'D=[11500,7600,6000]', 'A : temps de la démonstration')
a = generer.typo(a)
generer.controle('MAQUETTE-site-vente-a.html', a)
generer.ecrire(os.path.join(DOSSIER, 'MAQUETTE-site-vente-a.html'), a)
