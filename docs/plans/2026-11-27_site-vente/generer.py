#!/usr/bin/env python3
"""Génère la page cliquable de la maquette « site de vente ».

Part de la vraie page d'accueil (templates/presentation.html.twig, public/css/site.css,
public/js/site.js), y greffe les blocs de sources/ et écrit :
- MAQUETTE-site-vente-page.html : la page proposée ;
- _controle/avant.html : la page actuelle, état « ouvert », pour les captures avant / après.

Chaque greffe doit trouver son point d'attache une seule fois, sinon le script refuse.
Usage : python3 generer.py
"""
import io
import json
import os
import re
import sys

ICI = os.path.dirname(os.path.abspath(__file__))
RACINE = os.path.normpath(os.path.join(ICI, '..', '..', '..'))
NBSP = chr(0xA0)
# Les deux tirets longs et leurs entités, bâtis ici pour que ce fichier n'en contienne aucun.
LONGS = (chr(0x2014), chr(0x2013), '&' + 'mdash;', '&' + 'ndash;')


def lire(*chemin):
    with io.open(os.path.join(*chemin), encoding='utf-8') as f:
        return f.read()


def ecrire(chemin, texte):
    os.makedirs(os.path.dirname(chemin), exist_ok=True)
    with io.open(chemin, 'w', encoding='utf-8', newline='\n') as f:
        f.write(texte)


def une(texte, ancien, neuf, quoi):
    n = texte.count(ancien)
    if n != 1:
        sys.exit('REFUS : point d\'attache « %s » trouvé %d fois (attendu 1).' % (quoi, n))
    return texte.replace(ancien, neuf)


def blocs(fichier='blocs.html'):
    brut = lire(ICI, 'sources', fichier)
    trouves = {}
    for m in re.finditer(r'<!--@ ([a-z-]+) -->\n(.*?)(?=\n<!--@ |\Z)', brut, flags=re.S):
        trouves[m.group(1)] = m.group(2).strip()
    return trouves


def typo(html):
    """Espaces insécables dans le texte visible, comme l'injecteur du kit des maquettes."""
    sortie, saute = [], False
    for part in re.split(r'(<[^>]+>)', html):
        if part.startswith('<'):
            bas = part.lower()
            if bas.startswith('<style') or bas.startswith('<script'):
                saute = True
            elif bas.startswith('</style') or bas.startswith('</script'):
                saute = False
            sortie.append(part)
            continue
        if not saute:
            part = part.replace('« ', '«' + NBSP).replace(' »', NBSP + '»')
            part = re.sub(r' ([:;!?])', lambda m: NBSP + m.group(1), part)
        sortie.append(part)
    return ''.join(sortie)


def page(prefixe):
    """La page actuelle, Twig résolu pour un visiteur sans session, état « ouvert »."""
    t = lire(RACINE, 'templates', 'presentation.html.twig')
    i, j = t.index('<section id="essai"'), t.index('</main>')
    essai, t = t[i:j], t[:i] + '@@ESSAI@@' + t[j:]
    t = re.sub(r'\{#.*?#\}', '', t, flags=re.S)
    t = re.sub(r'\{% if avant %\}.*?\{% endif %\}', '', t, flags=re.S)
    t = re.sub(r'\{% if connecte %\}.*?\{% else %\}(.*?)\{% endif %\}', r'\1', t, flags=re.S)
    t = re.sub(r'\{% if not connecte %\}(.*?)\{% endif %\}', r'\1', t, flags=re.S)
    t = t.replace('{% verbatim %}', '').replace('{% endverbatim %}', '')
    css = lire(RACINE, 'public', 'css', 'site.css').replace('url("/fonts/', 'url("' + prefixe + 'public/fonts/')
    js = lire(RACINE, 'public', 'js', 'site.js')
    t = une(t, '<link rel="stylesheet" href="{{ fichier(\'/css/site.css\') }}">', '<style>\n' + css + '</style>', 'feuille du site')
    t = une(t, '<script src="{{ fichier(\'/js/site.js\') }}"></script>', '<script>\n' + js + '</script>', 'script du site')
    t = re.sub(r'\{\{ fichier\(\'/img/([^\']+)\'\) \}\}', lambda m: prefixe + 'public/img/' + m.group(1), t)
    t = t.replace('src="/img/', 'src="' + prefixe + 'public/img/')
    if '{%' in t or '{{' in t:
        sys.exit('REFUS : il reste du Twig hors de la section « essai ».')
    # La section « essai » d'aujourd'hui, sans demande déposée.
    essai = re.sub(r"\{% if demande == 'recue' %\}.*?\{% else %\}", '', essai, flags=re.S)
    essai = re.sub(r"\{% if demande == 'invalide' %\}.*?\{% endif %\}", '', essai, flags=re.S)
    essai = re.sub(r'\{% if avant %\}.*?\{% endif %\}', '', essai, flags=re.S)
    essai = essai.replace('{% verbatim %}', '').replace('{% endverbatim %}', '').replace('{{ csrf() }}', 'maquette')
    essai = une(essai, '{% endif %}', '', 'fin de la condition de la demande')
    if '{%' in essai or '{{' in essai:
        sys.exit('REFUS : il reste du Twig dans la section « essai ».')
    return t, essai


SUISSE = [
    ('<b class="z67 et et-hote">Infomaniak</b>', '<b class="z67 et et-hote">Serveurs en Suisse</b>'),
    ('<p class="legende">La dictée part du chantier vers Infomaniak, l&#x27;offre revient.</p>', '<p class="legende">La dictée part du chantier vers des serveurs en Suisse, l&#x27;offre revient.</p><p class="legende hote-f">Hébergeur : Infomaniak, entreprise suisse.</p>'),
    ('La dictée part du chantier vers Infomaniak, l&#x27;offre', 'La dictée part du chantier vers des serveurs en Suisse, l&#x27;offre'),
    ('<b>Hébergée en Suisse, chez Infomaniak</b><p>Vos offres, vos clients et vos prix sont stockés dans les centres de données d&#x27;Infomaniak.</p>', '<b>Hébergée en Suisse</b><p>Vos offres, vos clients et vos prix sont stockés dans des centres de données en Suisse.</p>'),
    ('<p>Votre voix est transcrite et l&#x27;offre rédigée sur les serveurs d&#x27;Infomaniak.</p>', '<p>Votre voix est transcrite et l&#x27;offre rédigée sur des serveurs en Suisse.</p>'),
    ('pour entraîner ses modèles.</p>', 'pour entraîner des modèles.</p>'),
]


def apres(prefixe, variante=None, compte_v=None):
    b = blocs()
    css = lire(ICI, 'sources', 'vente.css')
    # Un scénario de lecture remplace des blocs (sources/scenario-<x>.html) et ajoute sa feuille (sources/scenarios.css).
    if variante:
        b.update(blocs('scenario-commun.html'))
        b.update(blocs('scenario-' + variante + '.html'))
        compte = lire(ICI, 'sources', 'scenario-compte-%s.html' % compte_v if compte_v else 'scenario-compte.html').strip()
        b = {k: v.replace('@@COMPTE@@', compte) for k, v in b.items()}
        css += '\n' + lire(ICI, 'sources', 'scenarios.css')
    attendus = ('lancement', 'nav', 'bouton-bande', 'appels', 'gain', 'dicter', 'tarifs', 'appel', 'bouton-pouce', 'fenetre')
    manque = [k for k in attendus if k not in b]
    if manque:
        sys.exit('REFUS : blocs absents de sources/blocs.html : ' + ', '.join(manque))
    t, _ = page(prefixe)
    t = une(t, '<title>Dicta, vos offres dictées</title>', '<title>Maquette : Dicta, essai sans compte et tarifs</title>', 'titre')
    t = une(t, '</head>', '<style>\n' + css + '</style>\n</head>', 'fin de l\'en-tête')
    t = une(t, '<div class="bande">', b['lancement'] + '\n<div class="bande">', 'bande du logo')
    t = une(t, '<nav><a href="#produit">Ce que fait Dicta</a><a href="#image">Logo et couleurs</a><a href="#suisse">Vos données en Suisse</a></nav>', b['nav'], 'navigation')
    t = une(t, '<a class="btn" href="#essai"><span class="si-ouvert">Essayer Dicta</span><span class="si-avant">Être prévenu</span></a>', b['bouton-bande'], 'bouton de la bande')
    t = une(t, '<div class="appels"><a class="btn p g" href="#essai"><span class="si-ouvert">Essayer Dicta</span><span class="si-avant">Être prévenu de l&#x27;ouverture</span></a><p class="note"><span class="si-ouvert">Premier mois sans engagement.</span><span class="si-avant">Dicta ouvre d&#x27;abord avec vingt artisans.</span></p></div>', b['appels'], 'appels du haut de page')
    t = une(t, '<section id="produit"', b['gain'] + '\n\n' + b['dicter'] + '\n\n<section id="produit"', 'section produit')
    t = une(t, '@@ESSAI@@', (b['nefait'] + '\n\n' if 'nefait' in b else '') + b['tarifs'] + '\n\n' + (b['faq'] + '\n\n' if 'faq' in b else '') + b['appel'] + '\n\n', 'section essai')
    if variante:
        # Infomaniak nommé une fois, comme hébergeur ; ailleurs : des serveurs et des centres de données en Suisse.
        for ancien, neuf in SUISSE:
            t = une(t, ancien, neuf, 'Suisse : ' + ancien[:40])
    t = une(t, '<a class="btn p" href="#essai"><span class="si-ouvert">Essayer Dicta</span><span class="si-avant">Être prévenu</span></a>', b['bouton-pouce'], 'bouton de la barre du pouce')
    # Les métiers de l'essai : une seule source, sources/metiers.json, lue aussi par _controle/pdf.php.
    metiers = json.dumps(json.loads(lire(ICI, 'sources', 'metiers.json')), ensure_ascii=False, separators=(',', ':'))
    js = une(lire(ICI, 'sources', 'vente.js'), '/*@METIERS@*/{}', metiers, 'métiers du script')
    if '</' in metiers:
        sys.exit('REFUS : sources/metiers.json contient une balise fermante.')
    t = une(t, '</body>', b['fenetre'] + '\n<script>\n' + js + '</script>\n</body>', 'fin du corps')
    return typo(t)


def avant(prefixe):
    t, essai = page(prefixe)
    return typo(une(t, '@@ESSAI@@', essai, 'section essai'))


def controle(nom, html):
    longs = sum(html.count(c) for c in LONGS)
    if longs:
        sys.exit('REFUS : %d tiret(s) long(s) dans %s.' % (longs, nom))
    if '﻿' in html:
        sys.exit('REFUS : BOM dans %s.' % nom)
    print('%s : %d caractères, %d insécables, 0 tiret long' % (nom, len(html), html.count(NBSP) + html.count('&nbsp;')))


def main():
    # Un nom en argument écrit la page sous ce nom, dans le même dossier (essai d'une variante sans toucher à la page).
    nom = sys.argv[1] if len(sys.argv) > 1 else 'MAQUETTE-site-vente-page.html'
    if os.path.basename(nom) != nom or not nom.endswith('.html'):
        sys.exit('REFUS : le nom de sortie doit être un fichier .html du dossier.')
    # Second argument facultatif : le scénario (a, b...), écrit sous le nom donné en premier.
    variante = sys.argv[2] if len(sys.argv) > 2 else None
    # Troisième argument facultatif : la proposition de calculette (1, 2, 3).
    compte_v = sys.argv[3] if len(sys.argv) > 3 else None
    a = apres('../../../', variante, compte_v)
    controle(nom, a)
    ecrire(os.path.join(ICI, nom), a)
    # Le courriel reçu : le client de l'offre d'exemple vient de sources/metiers.json.
    clients = json.dumps({k: m['client'] for k, m in json.loads(lire(ICI, 'sources', 'metiers.json')).items()}, ensure_ascii=False, separators=(',', ':'))
    courriel = typo(une(lire(ICI, 'sources', 'courriel.html'), '/*@CLIENTS@*/{}', clients, 'clients du courriel'))
    controle('MAQUETTE-site-vente-courriel.html', courriel)
    ecrire(os.path.join(ICI, 'MAQUETTE-site-vente-courriel.html'), courriel)
    v = avant('../../../../')
    controle('_controle/avant.html', v)
    ecrire(os.path.join(ICI, '_controle', 'avant.html'), v)


if __name__ == '__main__':
    main()
