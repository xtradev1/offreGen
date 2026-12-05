#!/usr/bin/env python3
"""Porte la page A de la maquette dans l'application (chantier site-vente, lot 0).

Part du gabarit d'avant la page A (commit ORIGINE de la copie de code), y greffe les blocs de sources/ comme le font
generer.py et _controle/generer_metier_a.py, et écrit dans la copie de code :
- templates/presentation.html.twig : la page, Twig gardé (session, fichiers versionnés, jeton CSRF) ;
- public/css/vente.css : vente.css, scenarios.css et metier-a.css à la suite ;
- public/js/vente-donnees.js : les métiers et la couche métier ;
- public/js/metier.js : sources/metier-a.js, réglé pour l'application ;
- public/img/vente/, public/video/ : les images et la vidéo que la page cite ;
- config/metiers-site.json : une adresse par métier, avec son titre et ses deux phrases rendues par le serveur.

Ce que la maquette joue et que l'application fait pour de bon n'est pas généré : public/js/vente.js (calculette,
tarifs, contact, vidéo) et public/js/essai.js (la fenêtre de l'essai) s'écrivent dans la copie de code.

La page de l'application n'a ni script ni style en ligne (CSP fermée) : les scripts des blocs sont retirés ici, leur
logique vit dans vente.js. Le témoignage inventé et les notes « Maquette : » ne partent pas.

Chaque greffe doit trouver son point d'attache une seule fois, sinon le script refuse.
Usage : python3 _controle/integrer.py [chemin de la copie de code]
"""
import io
import json
import os
import re
import shutil
import subprocess
import sys

ICI = os.path.dirname(os.path.abspath(__file__))
DOSSIER = os.path.dirname(ICI)
sys.path.insert(0, DOSSIER)
import generer  # noqa: E402
sys.path.insert(0, ICI)
import couche_chat  # noqa: E402

une = generer.une
CIBLE = os.path.abspath(sys.argv[1]) if len(sys.argv) > 1 else os.path.expanduser('~/offreGen-vente-code')
# Le gabarit d'avant la page A : le script repart toujours de lui, jamais de ce qu'il a écrit.
ORIGINE = '1fb372a'
IMG = 'MAQUETTE-site-vente-img/'
# Scripts en ligne attendus dans les blocs de la page A : la vidéo (scenario-a) et la calculette (scenario-compte-1).
# Celui des tarifs de scenario-commun ne sert plus : la page A porte ses propres tarifs depuis le 02.12.
SCRIPTS_ATTENDUS = 2
ENTETE = 'Généré par docs/plans/2026-11-27_site-vente/_controle/integrer.py depuis les sources de la maquette : ne pas éditer à la main.'

# Ce que le serveur rend par activité (lot 5). Les mêmes phrases vivent dans sources/metier-a.js (ACT) : le script
# vérifie qu'elles y sont encore, mot pour mot.
ACTIVITES = {
    'batiment': {'h1': "Dictez votre visite de chantier. Dicta rédige l'offre pour vous.", 'groupe': 'pièce par pièce'},
    'exterieur': {'h1': "Dictez lors de votre visite. Dicta rédige l'offre pour vous.", 'groupe': 'zone par zone'},
    'prestations': {'h1': 'Dictez votre offre après le rendez-vous. Dicta la rédige pour vous.', 'groupe': 'prestation par prestation'},
}
GROUPES_JS = "var GROUPES = {batiment: ['peintre', 'platrier', 'carreleur', 'macon', 'sanitaire', 'menuisier', 'sols', 'autre'], exterieur: ['paysagiste'], prestations: ['informatique', 'conseil', 'marketing', 'prestation']};"
EXTERIEUR = ('paysagiste',)
PRESTATIONS = ('informatique', 'conseil', 'marketing', 'prestation')


def refus(message):
    sys.exit('REFUS : ' + message)


def git_origine(chemin):
    try:
        return subprocess.check_output(['git', '-C', CIBLE, 'show', ORIGINE + ':' + chemin]).decode('utf-8')
    except subprocess.CalledProcessError:
        refus('%s introuvable au commit %s de %s.' % (chemin, ORIGINE, CIBLE))


def ecrire(relatif, texte):
    for c in generer.LONGS:
        if c in texte:
            refus('tiret long dans ' + relatif)
    if texte.startswith('﻿'):
        refus('BOM dans ' + relatif)
    generer.ecrire(os.path.join(CIBLE, relatif), texte)
    print('%-40s %7d caractères' % (relatif, len(texte)))


def propre(html, nom, compte):
    """Un bloc de la maquette, prêt pour l'application : sans script, sans note de maquette, sans témoignage."""
    html, n = re.subn(r'<figure class="temoignage.*?</figure>', '', html, flags=re.S)
    compte['temoignage'] += n
    html, n = re.subn(r'<p class="note-maquette[^"]*"[^>]*>.*?</p>', '', html, flags=re.S)
    compte['notes'] += n
    html, n = re.subn(r'<script>.*?</script>', '', html, flags=re.S)
    compte['scripts'] += n
    html = html.replace(IMG + 'dicta-video-@.mp4', '/video/dicta-video-a.mp4').replace(IMG + 'dicta-video-@-v.mp4', '/video/dicta-video-a-v.mp4')
    html = html.replace(IMG, '/img/vente/')
    for motif, quoi in ((r'\sstyle\s*=', 'attribut style'), (r'<script', 'script'), (r'\son[a-z]+\s*=', 'gestionnaire en ligne'),
                        (r'\{\{|\{%|\{#', 'syntaxe Twig'), (r'Maquette\s*:', 'note de maquette'), (r'MAQUETTE-', 'chemin de maquette')):
        if re.search(motif, html):
            refus('bloc « %s » : %s.' % (nom, quoi))
    return html.strip()


def typo_twig(t):
    """generer.typo sur le texte visible, les constructions Twig mises à l'abri."""
    gardes = []

    def garder(m):
        gardes.append(m.group(0))
        return '\x00%d\x00' % (len(gardes) - 1)

    t = re.sub(r'\{#.*?#\}|\{%.*?%\}|\{\{.*?\}\}', garder, t, flags=re.S)
    t = generer.typo(t)
    return re.sub(r'\x00(\d+)\x00', lambda m: gardes[int(m.group(1))], t)


# Xavier, 2026-12-04 : la vidéo est cachée tant que la définitive manque (voix de synthèse provisoire). Le lien du haut
# de page et la section restent dans le gabarit, en commentaire Twig, hors des blocs verbatim où un commentaire serait
# rendu tel quel. Pour la remontrer : retirer l'appel dans gabarit(), relancer ce script, rétablir les contrôles de
# tests/Http/PageVenteTest.php et retirer public/video de outils/exclus-production.txt.
def cacher_video(t):
    for motif, quoi in ((r'<p class="ou-appel"><a class="video-lien".*?</a></p>', 'lien de la vidéo'),
                        (r'<section id="video".*?</section>', 'section de la vidéo')):
        trouves = re.findall(motif, t, flags=re.S)
        if len(trouves) != 1:
            refus('%s trouvé %d fois (attendu 1).' % (quoi, len(trouves)))
        if '#}' in trouves[0] or '{%' in trouves[0] or '{{' in trouves[0]:
            refus('%s : du Twig dans le bloc à cacher.' % quoi)
        t = t.replace(trouves[0], '{% endverbatim %}{# Vidéo cachée (Xavier, 2026-12-04) : ' + trouves[0] + ' #}{% verbatim %}')
    return t


def gabarit():
    compte = {'temoignage': 0, 'notes': 0, 'scripts': 0}
    b = generer.blocs()
    b.update(generer.blocs('scenario-commun.html'))
    b.update(generer.blocs('scenario-a.html'))
    calculette = generer.lire(DOSSIER, 'sources', 'scenario-compte-1.html').strip()
    b = {k: v.replace('@@COMPTE@@', calculette) for k, v in b.items()}
    couche = generer.blocs('metier-a.html')
    attendus = ('lancement', 'nav', 'bouton-bande', 'appels', 'gain', 'dicter', 'tarifs', 'faq', 'appel', 'bouton-pouce', 'fenetre')
    manque = [k for k in attendus if k not in b]
    if manque:
        refus('blocs absents des sources : ' + ', '.join(manque))
    b = {k: propre(v, k, compte) for k, v in b.items()}
    b['appel'] = une(une(b['appel'], 'id="l-heure"', 'id="l-heure-demo"', 'heure du contact'), 'aria-labelledby="l-heure"', 'aria-labelledby="l-heure-demo"', 'libellé de l\'heure du contact')
    pilule = propre(couche['pilule'], 'pilule', compte)
    if compte['scripts'] != SCRIPTS_ATTENDUS:
        refus('%d scripts en ligne dans les blocs, %d attendus : porter le nouveau dans public/js/vente.js, puis corriger SCRIPTS_ATTENDUS.' % (compte['scripts'], SCRIPTS_ATTENDUS))
    if compte['temoignage'] != 1:
        refus('témoignage trouvé %d fois (attendu 1).' % compte['temoignage'])

    t = git_origine('templates/presentation.html.twig')
    # L'état « avant l'ouverture » (?etat=avant) part avec le formulaire « Bon pour essai » : la page A ouvre l'essai.
    t = une(t, '<html lang="fr-CH"{% if avant %} class="avant"{% endif %}>', '<html lang="fr-CH" data-page-metier="{{ metier }}">', 'balise html')
    # Indexation (Xavier, 2026-12-04) : ouverte par INDEXABLE=1 dans le .env, que seule la production porte. Le serveur
    # décide (PresentationControleur) : hors index ailleurs, et pour « Autre métier » et « Autre prestation ».
    t = une(t, "{# En recette sur le site de test : pas d'indexation tant que cette page n'est pas l'accueil public de dicta.ch. #}\n"
            '  <meta name="robots" content="noindex">',
            '{# Indexation ouverte par INDEXABLE=1 dans le .env (la production) ; ailleurs la page reste hors index. #}\n'
            '  {% if indexable %}<link rel="canonical" href="{{ canonique }}">{% else %}<meta name="robots" content="noindex">{% endif %}', 'indexation')
    t = une(t, '<title>Dicta, vos offres dictées</title>',
            '<title>{{ titre }}</title>\n  <meta name="description" content="{{ description }}">\n  <meta name="csrf" content="{{ csrf() }}">', 'titre')
    t = une(t, '<link rel="stylesheet" href="{{ fichier(\'/css/site.css\') }}">',
            '<link rel="stylesheet" href="{{ fichier(\'/css/site.css\') }}">\n  <link rel="stylesheet" href="{{ fichier(\'/css/vente.css\') }}">', 'feuille du site')
    t = une(t, '{# Page statique : aucun attribut style, aucun script en ligne (CSP fermée).', '{# ' + ENTETE + ' #}\n{# Page sans attribut style ni script en ligne (CSP fermée).', 'commentaire du corps')
    t = une(t, '<div class="bande">', b['lancement'] + '\n<div class="bande">', 'bande du logo')
    t = une(t, '<nav><a href="#produit">Ce que fait Dicta</a><a href="#image">Logo et couleurs</a><a href="#suisse">Vos données en Suisse</a></nav>', b['nav'], 'navigation')
    t = une(t, '<a class="btn" href="#essai"><span class="si-ouvert">Essayer Dicta</span><span class="si-avant">Être prévenu</span></a>', b['bouton-bande'], 'bouton de la bande')
    t = une(t, '<div class="appels"><a class="btn p g" href="#essai"><span class="si-ouvert">Essayer Dicta</span><span class="si-avant">Être prévenu de l&#x27;ouverture</span></a><p class="note"><span class="si-ouvert">Premier mois sans engagement.</span><span class="si-avant">Dicta ouvre d&#x27;abord avec vingt artisans.</span></p></div>', b['appels'], 'appels du haut de page')
    t = une(t, '<h1>Dictez votre visite de chantier.', pilule + '<h1>Dictez votre visite de chantier.', 'titre du haut de page')
    # Lot 5 : le titre principal et la phrase d'introduction viennent du serveur, selon l'adresse du métier.
    t = une(t, '<h1>Dictez votre visite de chantier. Dicta rédige l&#x27;offre pour vous.</h1>', '<h1>{% endverbatim %}{{ h1 }}{% verbatim %}</h1>', 'titre principal')
    intro = 'Une application pour les artisans du bâtiment. Vous parlez pièce par pièce, l&#x27;offre arrive chiffrée avec vos prix.</p>'
    for classe in ('intro', 'intro apres'):
        t = une(t, '<p class="%s">%s' % (classe, intro), '<p class="%s">{%% endverbatim %%}{{ intro }}{%% verbatim %%}</p>' % classe, 'introduction (%s)' % classe)
    t = une(t, '<section id="produit"', b['gain'] + '\n\n' + (b['dicter'] + '\n\n' if b['dicter'] else '') + '<section id="produit"', 'section produit')
    # La section « essai » d'avant (le formulaire « Bon pour essai » et son Twig) laisse la place aux tarifs, aux
    # questions et au contact. Elle commence et finit dans un bloc verbatim : l'équilibre des blocs est conservé.
    i, j = t.index('<section id="essai"'), t.index('</main>')
    if t.count('<section id="essai"') != 1 or t.count('</main>') != 1:
        refus('section essai ou fin de main en double.')
    ancienne = t[i:j]
    if ancienne.count('{% verbatim %}') != ancienne.count('{% endverbatim %}'):
        refus('la section essai n\'est plus équilibrée en blocs verbatim.')
    t = t[:i] + (b['nefait'] + '\n\n' if 'nefait' in b else '') + b['tarifs'] + '\n\n' + b['faq'] + '\n\n' + b['appel'] + '\n\n' + t[j:]
    for ancien, neuf in generer.SUISSE:
        t = une(t, ancien, neuf, 'Suisse : ' + ancien[:40])
    t = une(t, '<a class="btn p" href="#essai"><span class="si-ouvert">Essayer Dicta</span><span class="si-avant">Être prévenu</span></a>', b['bouton-pouce'], 'bouton de la barre du pouce')
    fenetre = une(b['fenetre'], '<div class="metiers" id="metiers" role="group" aria-labelledby="l-metier"></div>',
                  '<button type="button" class="btn p" id="metier-suite" data-metier-suite hidden>Continuer</button><div class="metiers" id="metiers" role="group" aria-labelledby="l-metier"></div>',
                  'métiers de l\'essai')
    # Ce que la maquette ne joue pas et que l'essai réel doit dire : micro refusé, limite, attente longue, corrections
    # non enregistrées, aperçu en préparation. Des paragraphes vides, que public/js/essai.js remplit.
    for ancre, ajout, quoi in (
        ('<button type="button" class="rec-encore" id="rec-encore">Recommencer</button>', '<p class="reponse" id="rec-refus" role="alert" hidden></p>', 'refus du micro'),
        ('<div class="metiers" id="metiers" role="group" aria-labelledby="l-metier"></div>', '<p class="reponse" id="metier-refus" role="alert" hidden></p>', 'refus du métier'),
        ('<button type="button" class="lien-refaire" id="o-annuler">Annuler</button></p>', '<p class="reponse" id="offre-refus" role="alert" hidden></p>', 'refus des corrections'),
    ):
        fenetre = une(fenetre, ancre, ancre + ajout, quoi)
    # Xavier, 2026-12-05 (MAQUETTE-passer-dictee.html, variante B) : un bouton au contour sous « Recommencer ». Au toucher,
    # public/js/essai.js arrête l'enregistrement sans rien envoyer, puis ouvre la page du compte gratuit.
    fenetre = une(fenetre, '<p class="reponse" id="rec-refus" role="alert" hidden></p>',
                  '<p class="reponse" id="rec-refus" role="alert" hidden></p><a class="rec-passer" id="rec-passer" href="/compte-gratuit">Passer la dictée et créer mon compte</a>',
                  'passer la dictée')
    # Xavier, 2026-12-04 au soir (variante A) : à la limite du jour, la dernière offre se reçoit par courriel, et ce
    # courriel porte le bouton du compte. Les deux boutons mènent donc à la même étape, celle du courriel. Cachés tant
    # que public/js/essai.js n'a pas d'offre à recevoir ; le lien des questions reste.
    fenetre = une(fenetre, '<button type="button" class="btn p g" data-aller="offre">Reprendre mon offre</button>',
                  '<div class="limite-choix" id="limite-choix" hidden><button type="button" class="btn p g" data-aller="pdf">Recevoir mon offre</button>'
                  '<button type="button" class="btn s g" data-aller="pdf">Créer mon compte gratuit</button></div>', 'boutons de la limite')
    fenetre = une(fenetre, '<ol class="etapes-ia" id="etapes-ia">', '<p class="note" id="attente-note" role="status" hidden></p><ol class="etapes-ia" id="etapes-ia">', 'attente longue')
    fenetre = une(fenetre, '<div class="vis-img">', '<div class="vis-img"><p class="note" id="pdf-attente" role="status" hidden></p>', 'aperçu en préparation')
    # Xavier, 2026-12-03 : le compte gratuit ne se crée que par le bouton du courriel, qui prouve l'adresse. Le bouton de
    # la fenêtre et ses deux notes laissent la place à la consigne ; l'état « compte créé » de la fenêtre n'existe plus.
    # Textes relus par l'agent XtraDev le 2026-12-03.
    # Xavier, 2026-12-05, d'après son dessin : le bloc de l'offre partie dit d'abord que l'offre est prête et où elle est
    # partie, puis « Et si on continuait ? », trois points, et la consigne du compte dans une carte claire. Ses textes,
    # mot pour mot. Le bloc d'origine (statut, « Corriger l'adresse », titre, texte, bouton, notes) est remplacé entier.
    fenetre, n = re.subn(r'<p class="reponse ok" role="status">Votre offre arrive à.*?<button type="button" class="btn p" id="creer-compte">.*?</div>',
                         '<div class="envoi-fait"><span class="envoi-coche" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span><h3 id="envoi-titre">Votre première offre est prête&nbsp;!</h3><p class="envoi-adresse" role="status">Elle a été envoyée à <b id="envoye-courriel"></b></p><button type="button" class="lien-refaire" id="corriger">Corriger l\'adresse</button></div><div class="envoi-suite"><h3>Et si on continuait&nbsp;?</h3><ul class="envoi-liste"><li>Retrouvez votre première offre</li><li>Créez 5&nbsp;offres gratuites de plus</li><li>Sans carte bancaire</li></ul><div class="consigne-compte" id="consigne-compte"><p class="consigne-titre"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m4 7 8 6 8-6"/></svg>À vous de jouer&nbsp;!</p><p id="compte-suite">Ouvrez votre courriel et cliquez sur «&nbsp;Créer mon compte gratuit&nbsp;».</p></div><p class="note">Courriel introuvable&nbsp;? Vérifiez vos indésirables.</p></div></div>', fenetre, flags=re.S)
    if n != 1:
        refus('bloc de l\'offre partie trouvé %d fois (attendu 1).' % n)
    fenetre, n = re.subn(r'\s*<div class="carte-form suite-compte" id="etat-compte".*?</div>', '', fenetre, flags=re.S)
    if n != 1:
        refus('état « compte créé » de la fenêtre trouvé %d fois (attendu 1).' % n)
    for parti in ('creer-compte', 'etat-compte', 'ouvrir-dicta', 'Un clic suffit'):
        if parti in fenetre:
            refus('« %s » est encore dans la fenêtre.' % parti)
    scripts = ''.join('<script src="{{ fichier(\'/js/%s\') }}"></script>\n' % f for f in ('vente-donnees.js', 'vente.js', 'metier.js'))
    t = une(t, '</body>', '{% if not connecte %}{% verbatim %}\n' + fenetre + '\n{% endverbatim %}{% endif %}\n' + scripts
            + '{% if not connecte %}<script src="{{ fichier(\'/js/essai.js\') }}"></script>\n{% endif %}</body>', 'fin du corps')
    t = typo_twig(t)
    # La maquette validée par Xavier le 04.12 (MAQUETTE-chat.html) : textes et blocs de la page, la dictée inchangée.
    t = couche_chat.appliquer(t)
    t = cacher_video(t)
    # Hors des constructions Twig : ni script ni style en ligne dans ce que le navigateur reçoit.
    nu = re.sub(r'\{#.*?#\}', '', t, flags=re.S)
    if re.search(r'<script(?![^>]*\ssrc=)', nu) or re.search(r'<[^>]+\sstyle\s*=', nu) or '<style' in nu:
        refus('script ou style en ligne dans la page.')
    if nu.count('{% verbatim %}') != nu.count('{% endverbatim %}'):
        refus('blocs verbatim déséquilibrés.')
    for mot in ('David R.', 'note-maquette', 'MAQUETTE-'):
        if mot in nu:
            refus('« %s » dans la page.' % mot)
    print('blocs : %d scripts retirés, %d notes de maquette, %d témoignage' % (compte['scripts'], compte['notes'], compte['temoignage']))
    return t


def feuille():
    css = '/* ' + ENTETE + ' */\n'
    for f in ('vente.css', 'scenarios.css', 'metier-a.css', 'telephone.css', 'chat.css'):
        css += '\n/* ===== sources/' + f + ' ===== */\n' + generer.lire(DOSSIER, 'sources', f).strip() + '\n'
    # L'aperçu du PDF est une image dans la maquette, un canevas dans l'application (lecteur PDF) : mêmes règles.
    css, n = re.subn(r'(\.feuille-pdf[^{},]*?) img\b', r'\1 :is(img,canvas)', css)
    if n < 4:
        refus('règles de l\'aperçu du PDF introuvables dans la feuille (%d).' % n)
    if 'url(' in css or '@import' in css or 'MAQUETTE-' in css:
        refus('la feuille cite un fichier : le copier et corriger son chemin dans integrer.py.')
    return css


def donnees():
    metiers = json.loads(generer.lire(DOSSIER, 'sources', 'metiers.json'))
    couche = json.loads(generer.lire(DOSSIER, 'sources', 'metier-a.json'))
    couche.pop('_note', None)
    ecart = sorted(set(metiers) ^ set(couche))
    if ecart:
        refus('métiers présents d\'un seul côté (metiers.json, metier-a.json) : ' + ', '.join(ecart))
    return metiers, couche


def script_donnees(metiers, couche):
    js = '// ' + ENTETE + '\n'
    for nom, v in (('DICTA_METIERS', metiers), ('DICTA_COUCHE', couche)):
        js += 'window.' + nom + ' = ' + json.dumps(v, ensure_ascii=False, separators=(',', ':')) + ';\n'
    return js


def script_metier():
    js = generer.lire(DOSSIER, 'sources', 'metier-a.js')
    js = une(js, 'var M = /*@METIERS@*/{};', 'var M = window.DICTA_METIERS || {};', 'métiers')
    js = une(js, 'var X = /*@COUCHE@*/{};', 'var X = window.DICTA_COUCHE || {};', 'couche')
    js = une(js, "var PLACE = /^(haut|phrase|bande)$/.test(q.get('place') || '') ? q.get('place') : 'haut';", "var PLACE = 'haut';", 'placement du bouton')
    js = une(js, "lc = q.get('liste') || 'lien';", "lc = 'lien';", 'liste des autres métiers')
    # Le métier vient de l'adresse rendue par le serveur (/metiers/peintre), ou de ?metier= pour les anciens liens.
    js = une(js, "var actuel = PAR_NOM[(q.get('metier') || '').toLowerCase()] || null;",
             "var actuel = PAR_NOM[(q.get('metier') || d.documentElement.dataset.pageMetier || '').toLowerCase()] || null;", 'métier de départ')
    js = une(js, "    q.set('metier', X[k].url);\n    try { history.replaceState(null, '', location.pathname + '?' + q.toString()); } catch (e) {}",
             "    q.delete('metier');\n    try { history.replaceState(null, '', '/metiers/' + X[k].url + (q.toString() ? '?' + q.toString() : '')); } catch (e) {}", 'adresse du métier')
    # CSP fermée : pas d'attribut style écrit dans du HTML. Le rang de chaque mot se pose par le modèle d'objet.
    js = une(js, "'<span class=\"mot\" style=\"--i:' + i + '\">'", "'<span class=\"mot\" data-i=\"' + i + '\">'", 'rang des mots')
    js = une(js, '      mots.innerHTML = h;\n', "      mots.innerHTML = h;\n      $$('.mot', mots).forEach(function (s) { s.style.setProperty('--i', s.dataset.i); });\n", 'pose du rang')
    js = une(js, "doc.src = 'MAQUETTE-site-vente-img/pdf-' + k + '-dicte.jpg';", "doc.src = '/img/vente/pdf-' + k + '-dicte.jpg';", 'image du PDF')
    js = couche_chat.metier(js)
    if 'MAQUETTE-' in js or '/*@' in js or 'style="' in js:
        refus('metier.js : reste de maquette.')
    return '// ' + ENTETE + '\n' + js


def metiers_site(metiers, couche):
    source = generer.lire(DOSSIER, 'sources', 'metier-a.js')
    if GROUPES_JS not in source:
        refus('les groupes de métiers de metier-a.js ont changé : corriger EXTERIEUR et PRESTATIONS.')
    for a in ACTIVITES.values():
        for phrase in (a['h1'], a['groupe']):
            if phrase.replace("'", "\\'") not in source:
                refus('« %s » n\'est plus dans metier-a.js : corriger ACTIVITES.' % phrase)
    for phrase in ("'Vous décrivez la prestation, l\\'offre arrive chiffrée avec vos tarifs.'", "'Vous parlez ' + w.groupe + ', l\\'offre arrive chiffrée avec vos prix.'",
                   "'Une application pour les ' + pour + '. ' + intro", "d.title = 'Dicta, pour les ' + pour;"):
        if phrase not in source:
            refus('la phrase d\'introduction de metier-a.js a changé : %s' % phrase)
    site = {}
    for k, x in couche.items():
        a = 'exterieur' if k in EXTERIEUR else ('prestations' if k in PRESTATIONS else 'batiment')
        pour = x.get('pour') or x['pl']
        intro = 'Vous décrivez la prestation, l\'offre arrive chiffrée avec vos tarifs.' if a == 'prestations' else 'Vous parlez %s, l\'offre arrive chiffrée avec vos prix.' % ACTIVITES[a]['groupe']
        if not re.fullmatch(r'[a-z]+(-[a-z]+)*', x['url']):
            refus('adresse de métier inattendue : ' + x['url'])
        if x['url'] in site:
            refus('adresse de métier en double : ' + x['url'])
        site[x['url']] = {'cle': k, 'libelle': metiers[k]['libelle'], 'titre': 'Dicta, pour les ' + pour, 'h1': ACTIVITES[a]['h1'],
                          'intro': 'Une application pour les ' + pour + '. ' + intro}
    return json.dumps(site, ensure_ascii=False, indent=2) + '\n'


def copier(source, relatif):
    if not os.path.isfile(source):
        refus('fichier absent : ' + source)
    cible = os.path.join(CIBLE, relatif)
    os.makedirs(os.path.dirname(cible), exist_ok=True)
    shutil.copyfile(source, cible)
    return os.path.getsize(cible)


def demonstration():
    """La démonstration du haut de page passe à « Vérifier » après 11,5 s : une dictée parlée de 28 à 37 mots (02.12)."""
    chemin = os.path.join(CIBLE, 'public', 'js', 'site.js')
    js = generer.lire(chemin)
    if 'D=[11500,7600,6000]' in js:
        return
    with io.open(chemin, 'w', encoding='utf-8', newline='\n') as f:
        f.write(une(js, 'D=[7400,7600,6000]', 'D=[11500,7600,6000]', 'temps de la démonstration'))
    print('public/js/site.js : démonstration à 11,5 s')


def main():
    if not os.path.isdir(os.path.join(CIBLE, 'templates')):
        refus('copie de code introuvable : ' + CIBLE)
    metiers, couche = donnees()
    ecrire('templates/presentation.html.twig', gabarit())
    ecrire('public/css/vente.css', feuille())
    ecrire('public/js/vente-donnees.js', script_donnees(metiers, couche))
    ecrire('public/js/metier.js', script_metier())
    ecrire('config/metiers-site.json', metiers_site(metiers, couche))
    demonstration()
    octets = sum(copier(os.path.join(DOSSIER, IMG, 'pdf-%s-dicte.jpg' % k), 'public/img/vente/pdf-%s-dicte.jpg' % k) for k in metiers)
    for f in ('video-affiche.jpg', 'video-affiche-v.jpg'):
        octets += copier(os.path.join(DOSSIER, IMG, f), 'public/img/vente/' + f)
    print('public/img/vente/ : %d images, %d Ko' % (len(metiers) + 2, octets // 1024))
    octets = sum(copier(os.path.join(DOSSIER, IMG, f), 'public/video/' + f) for f in ('dicta-video-a.mp4', 'dicta-video-a-v.mp4'))
    print('public/video/ : 2 vidéos muettes, %d Ko' % (octets // 1024))


if __name__ == '__main__':
    main()
