# -*- coding: utf-8 -*-
"""Assemble MAQUETTE-mise-en-route-registre.html (chantier onboarding, 2026-11-30) : la mise en route de l'entreprise
par le registre du commerce, pour un compte gratuit, après la première offre (P-3 A, P-4 A, P-5 A du prototype).

Les textes proposés vivent ici, une seule fois : ils servent à la page et aux captures « après »
(_controle/registre-captures.js lit registre-retouches.json, écrit par ce script). Le style et le script des choix
sont repris de compte-gratuit-gabarit.html, sans copie à la main.

Usage : python3 _controle/registre-assembler.py, puis les captures, puis l'injecteur du kit de maquette.
Ne pas éditer la page à la main."""
import json
import pathlib
import re

ICI = pathlib.Path(__file__).resolve().parent
PAGE = ICI.parent / 'MAQUETTE-mise-en-route-registre.html'
IMG = 'MAQUETTE-mise-en-route-registre-img'
NB = ' '


def fr(t):
    """Espaces insécables de la typographie française, dans le texte (aucun attribut n'a d'espace avant « : »)."""
    t = re.sub(r' ([:;?!%])', NB + r'\1', t)
    return t.replace('« ', '«' + NB).replace(' »', NB + '»')


# ---------- Les écrans proposés : du HTML avec les classes de l'application ----------
def entete(n, titre, sous):
    traits = ''.join('<i class="fait"></i>' if i < n else '<i></i>' for i in range(3))
    return ('<div class="progression" aria-hidden="true">%s</div><p class="muted petit">Étape %d sur 3</p>'
            '<h2 class="etape-titre">%s</h2><p class="etape-sous">%s</p>') % (traits, n, titre, sous)


def adresse(rue, no, npa, lieu, badge=False):
    b = ' <span class="badge manque">à compléter</span>' if badge else ''
    return ('<fieldset class="adresse"><legend>Adresse%s</legend>'
            '<div class="rue-numero"><div class="champ"><label for="r">Rue</label><input id="r" value="%s"></div>'
            '<div class="champ"><label for="n">N°</label><input id="n" value="%s"></div></div>'
            '<div class="npa-localite"><div class="champ"><label for="p">NPA</label><input id="p" value="%s" inputmode="numeric"></div>'
            '<div class="champ"><label for="l">Localité</label><input id="l" value="%s"></div></div></fieldset>') % (b, rue, no, npa, lieu)


def resultat(nom, ou):
    return '<li><button type="button"><b>%s</b><br><span class="muted petit">%s</span></button></li>' % (nom, ou)


PLUS_TARD = '<a class="btn" href="#">Plus tard</a>'
CONTINUER = '<button class="btn primary" type="button">Continuer</button>'

O1_CARTE = ('<div class="card" style="display:grid;gap:12px;margin:0 0 12px">'
            '<p style="margin:0"><b>Votre entreprise n\'est pas sur vos offres.</b></p>'
            '<a class="btn primary" href="#">Ajouter mon entreprise</a></div>')

E1 = (entete(1, 'Votre entreprise', 'Trouvez-la dans le registre du commerce : Dicta reprend son nom et son adresse.')
      + '<div class="card"><div class="champ"><label for="cherche">Nom de l\'entreprise</label>'
        '<input id="cherche" type="search" value="Peinture Morel" autocomplete="off"></div>'
        '<ul class="suggestions" style="margin:0" aria-label="Entreprises du registre du commerce">'
      + resultat('Peinture Morel Sàrl', 'Rue du Stand 12, 2800 Delémont')
      + resultat('Morel Peinture et Plâtrerie SA', 'Route de Lausanne 40, 1950 Sion')
      + resultat('Luc Morel, Peinture', 'Rue de la Gare 3, 2950 Courgenay')
      + '</ul><p class="muted petit">Source : registre du commerce (Zefix)</p></div><p><button class="lien" type="button">Elle n\'est pas au registre</button></p>')

E2 = (entete(1, 'Votre entreprise', 'Repris du registre du commerce. Corrigez l\'adresse si vos offres doivent en porter une autre.')
      + '<div class="card"><div class="champ"><label for="nom">Nom</label><input id="nom" value="Peinture Morel Sàrl" readonly>'
        '<span class="muted petit">Tel qu\'il est inscrit au registre : la loi le demande sur vos offres.</span></div>'
      + adresse('Rue du Stand', '12', '2800', 'Delémont')
      + '<div class="champ"><label for="ide">Numéro IDE</label><input id="ide" value="CHE-123.456.789" readonly></div></div>'
        '<p><button class="lien" type="button">Ce n\'est pas la bonne : chercher à nouveau</button></p>')

E3 = (entete(1, 'Votre entreprise', 'Tapez le nom et l\'adresse de votre entreprise.')
      + '<div class="card"><div class="champ"><label for="nom">Nom</label><input id="nom" value="Luc Morel, peintre"></div>'
      + adresse('', '', '', '', badge=True)
      + '<div class="champ"><label for="ide">Numéro IDE</label><input id="ide" placeholder="Facultatif"></div>'
      + '</div><p><button class="lien" type="button">Chercher à nouveau dans le registre</button></p>')

# La TVA de la première offre (Xavier, 01.12 : « au lieu de mettre TVA, tu mets juste entreprise non définie, pas de TVA.
# Puis là, s'il clique, il doit pouvoir rajouter une TVA »). Un compte gratuit neuf n'a pas de taux : l'offre est sans TVA.
O2_TVA = '<div class="r"><span>Entreprise non définie, pas de TVA</span><a class="lien plus" href="#">+ TVA</a></div>'
O2_TOTAL = '<div class="totalbar" id="total-fixe"><span>Total</span><b>CHF 2’692.00</b></div>'
O3_FEUILLE = ('<link rel="stylesheet" href="/css/avertissement-envoi.css">'
              '<div class="avertissement-envoi"><div class="avertissement-carte" role="dialog" aria-modal="true">'
              '<h2>TVA de l\'entreprise</h2><div class="puces deux">'
              + ''.join('<label class="puce"><input type="radio" name="tva_o" value="%s">%s</label>' % (v, t)
                        for v, t in (('0', 'Non assujetti'), ('810', '8,1 %'), ('260', '2,6 %'), ('380', '3,8 %')))
              + '</div><button class="btn primary" type="button">Enregistrer</button></div></div>')

# Étape 3 (Xavier, 01.12 : « j'ajouterais dans le logo de pouvoir choisir à ce moment-là le type d'offre, le design ») :
# la carte du logo d'aujourd'hui, posée au-dessus de l'écran « Modèle et couleur » d'aujourd'hui.
L1_LOGO = ('<div class="card"><div class="logo-ligne"><label class="btn" for="logo">Ajouter mon logo</label></div>'
           '<p class="muted petit">Une image (PNG ou JPEG), 5 Mo au plus. Sa couleur devient celle de vos documents.</p></div>')

def tva(coche):
    """Étape 2 revue après M-4 C (Xavier, 30.11 : « juste le taux suffit », « la ligne numéro TVA si affilié ») :
    les taux en pastilles, comme les conditions de paiement ; le numéro de TVA n'apparaît qu'avec un taux."""
    puces = ''.join('<label class="puce"><input type="radio" name="tva" value="%s"%s>%s</label>' % (v, ' checked' if v == coche else '', t)
                    for v, t in (('0', 'Non assujetti'), ('810', '8,1 %'), ('260', '2,6 %'), ('380', '3,8 %')))
    numero = ('<div class="champ"><label for="notva">Numéro de TVA</label><input id="notva" value="CHE-123.456.789 TVA"></div>'
              if coche != '0' else '')
    return ('<div class="card"><fieldset class="groupe choix"><legend>TVA</legend><div class="puces deux">%s</div></fieldset>%s</div>') % (puces, numero)


JOINDRE = (entete(2, 'Pour vous joindre', 'Ces coordonnées figurent sur vos offres.')
           + '<div class="card"><div class="champ"><label for="tel">Téléphone</label><input id="tel" value="079 123 45 67" inputmode="tel"></div>'
             '<div class="champ"><label for="mail">Courriel pour vos clients</label><input id="mail" type="email" value="luc@peinture-morel.example"></div>'
             '<div class="champ"><label for="contact">Personne de contact</label><input id="contact" value="Luc Morel"></div></div>')
T1 = JOINDRE + tva('810')
T1B = JOINDRE + tva('0')

A1_FEUILLE = ('<link rel="stylesheet" href="/css/avertissement-envoi.css">'
              '<div class="avertissement-envoi"><div class="avertissement-carte" role="alertdialog" aria-modal="true">'
              '<h2>Votre entreprise d\'abord</h2>'
              '<p>Ajoutez le nom et l\'adresse de votre entreprise, puis envoyez.</p>'
              '<a class="btn primary" href="#">Ajouter mon entreprise</a><button class="btn" type="button">Revenir à l\'aperçu</button></div></div>')

RETOUCHES = {
    'o1': {'page': '{offre}', 'haut': O1_CARTE},
    'e1': {'main': E1, 'barre': PLUS_TARD},
    'e2': {'main': E2, 'barre': PLUS_TARD + CONTINUER},
    'e3': {'main': E3, 'barre': PLUS_TARD + CONTINUER},
    't1': {'main': T1, 'barre': PLUS_TARD + CONTINUER},
    't1b': {'main': T1B, 'barre': PLUS_TARD + CONTINUER},
    'o2': {'page': '{offre}', 'haut': O1_CARTE,
           'remplacer': [['#totaux > div.r:last-of-type', O2_TVA], ['#total-fixe', O2_TOTAL], ['[data-total-bouton]', '<small>CHF 2’692.00</small>']]},
    'o3': {'page': '{offre}', 'plein': False, 'haut': O1_CARTE, 'fin': O3_FEUILLE,
           'remplacer': [['#totaux > div.r:last-of-type', O2_TVA], ['#total-fixe', O2_TOTAL], ['[data-total-bouton]', '<small>CHF 2’692.00</small>']]},
    'l1': {'page': '/bienvenue/marque', 'attente': 600, 'retirer': ['.passer-guide'],
           'remplacer': [['.progression', '<div class="progression" aria-hidden="true"><i class="fait"></i><i class="fait"></i><i class="fait"></i></div>'],
                         ['main > p.muted.petit', '<p class="muted petit">Étape 3 sur 3</p>'],
                         ['h2.etape-titre', '<h2 class="etape-titre">Votre logo et votre modèle</h2>'],
                         ['p.etape-sous', '<p class="etape-sous">Pour vos offres et vos factures.</p>']],
           'avant': [['#marque', L1_LOGO]],
           'barre': PLUS_TARD + '<button class="btn primary" type="button">Terminer</button>'},
    'a1': {'page': '{offre}/apercu', 'attente': 2500, 'plein': False, 'fin': A1_FEUILLE},
}


def fr_profond(v):
    if isinstance(v, str):
        return fr(v)
    if isinstance(v, list):
        return [fr_profond(x) for x in v]
    if isinstance(v, dict):
        return {k: (x if k in ('page', 'focus') else fr_profond(x)) for k, x in v.items()}
    return v


RETOUCHES = fr_profond(RETOUCHES)
(ICI / 'registre-retouches.json').write_text(json.dumps(RETOUCHES, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')


# ---------- La page ----------
def image(nom, alt, legende):
    return '<figure><img src="%s/%s.jpg" alt="%s" width="390"><figcaption>%s</figcaption></figure>' % (IMG, nom, alt, legende)


def paire(avant, apres):
    return '<div class="mk-compare">%s%s</div>' % (image(*avant), image(*apres))


def decision(code, question, reco, choix):
    boutons = ''.join('<button type="button" data-r="%s">%s</button>' % (r, t) for r, t in choix)
    return ('<article class="decision" data-code="%s">\n  <header><span class="code">%s</span></header>\n'
            '  <p class="question">%s</p>\n  <p class="reco"><b>Ma recommandation</b> %s</p>\n'
            '  <div class="choix" role="group" aria-label="Réponse %s">%s</div>\n'
            '  <textarea rows="1" placeholder="Commentaire" aria-label="Commentaire %s"></textarea>\n</article>\n') % (code, code, question, reco, code, boutons, code)


def reglee(code, question, reponse, date='30.11'):
    return ('<article class="decision reglee" data-code="%s">\n  <header><span class="code">%s</span></header>\n'
            '  <p class="question">%s</p>\n  <p class="regle"><b>Réglé le %s :</b> %s</p>\n</article>\n') % (code, code, question, date, reponse)


CORPS = '''
<nav id="mk-toc"></nav>
<main>
<h1>La mise en route par le registre du commerce</h1>
<p class="meta">1er décembre 2026, deuxième tour. Tes réponses du 30.11 et tes remarques de ce matin sont notées comme réglées sous chaque image. Cinq choix restent : M-5 (où chercher, avec un fait nouveau), O-2 et V-1 (la TVA de la première offre), Z-1 (une ligne hors TVA), L-1 (l'étape 3). Les écrans « proposés » sont les vraies pages de l'application, sur le serveur local, leur contenu remplacé : rien n'est codé. Toutes les données sont inventées.</p>

<div class="cadre">
<p><b>Ce qui cloche</b></p>
<ul>
<li><b>Je me suis trompé hier sur la lenteur du registre.</b> Mes 9,5 secondes venaient d'une recherche mal écrite, qui lisait tout le registre. Le registre a un index de recherche sur les noms : 0,25 seconde ce matin, que le nom existe ou non. Ton choix M-1 reposait sur ma mesure fausse : M-5.</li>
<li><b>Les règles du registre déconseillent le téléchargement complet par requêtes</b>, et bloquent l'adresse IP d'un script qui charge le service sans retenue. Citations sous M-1.</li>
<li><b>Aujourd'hui, une offre de compte gratuit part sans adresse, et sans rien dire.</b> L'avertissement avant l'envoi (ton O7) ne vise que le nom provisoire d'une démo, « Démo Peintre ». Section 7.</li>
<li><b>La première offre est calculée avec 8,1 % de TVA sans que personne ait posé la question.</b> Ta remarque de ce matin le corrige : « Entreprise non définie, pas de TVA ». Section 4.</li>
<li><b>Une ligne hors TVA se calcule juste, mais s'affiche « TVA 0 % ».</b> Vérifié ce matin par un test neuf : Z-1.</li>
<li><b>Sans localité, l'offre se signe « Peinture Morel, le 30.11.2026 ».</b> La ligne de date prend le nom de l'entreprise quand l'adresse manque : en bas de l'aperçu, section 7.</li>
<li><b>Je lis la loi, je ne suis pas juriste.</b> Ce que j'en tire pour M-2 et pour l'IDE est à confirmer.</li>
</ul>
</div>

<h2 id="offre" data-toc="L'offre">1. Sur l'offre : la carte qui propose</h2>
<p>La carte se montre en tête de chaque offre tant que le nom et l'adresse manquent.</p>
@@PAIRE-O@@
@@P-3@@
@@C-1@@

<h2 id="entreprise" data-toc="Étape 1">2. Étape 1 : trouver l'entreprise</h2>
<p>Le nom tapé par le commercial au rendez-vous remplit déjà le champ : la recherche part à l'ouverture de l'écran. La ligne « Source » sous les résultats est demandée par la licence du registre.</p>
@@PAIRE-E@@
@@M-1@@
@@REP-M1@@
@@M-5@@
<h3>Il a touché la sienne</h3>
<div class="seule">@@IMG-E2@@</div>
@@M-2@@
<h3>Elle n'est pas au registre</h3>
<div class="seule">@@IMG-E3@@</div>
<p class="meta">Les suggestions d'adresse de swisstopo, déjà en service sur ce champ, restent : il tape « Rue du » et choisit.</p>
@@E-3@@
@@P-4@@

<h2 id="joindre" data-toc="Étape 2">3. Étape 2 : pour le joindre, et la TVA</h2>
<p>Les taux en pastilles, sans explication. La ligne du numéro de TVA n'apparaît qu'avec un taux ; quand l'entreprise vient du registre, elle est déjà remplie (le numéro IDE suivi de « TVA »).</p>
@@PAIRE-T@@
<h3>Non assujetti : la ligne du numéro disparaît</h3>
<div class="seule">@@IMG-T1B@@</div>
@@T-1@@

<h2 id="tva-offre" data-toc="TVA de l'offre">4. La TVA de la première offre</h2>
<p>Un compte gratuit neuf n'a plus de taux. L'offre est calculée sans TVA et le dit à la place de la ligne de TVA. « + TVA » ouvre les mêmes pastilles qu'à l'étape 2 ; le choix vaut pour l'entreprise, donc pour toutes ses offres.</p>
@@PAIRE-O2@@
<h3>Il touche « + TVA »</h3>
<div class="seule">@@IMG-O3@@</div>
@@M-4@@
@@O-2@@
@@V-1@@

<h2 id="hors-tva" data-toc="Hors TVA">5. Une ligne hors TVA</h2>
<p>Ta question : « un article qui était hors TVA, ou à un autre statut TVA, si ça fonctionne toujours ». Oui. Une ligne, ou un produit du catalogue, prend un autre taux que l'entreprise : 2,6 %, 3,8 % ou « sans TVA ». Les tests existants couvraient 2,6 et 3,8 % ; j'ai ajouté ce matin celui d'une ligne hors TVA (<code>tests/Http/TvaHorsTvaTest.php</code>, vert). Sur une offre de 231.25 à 8,1 % plus des débours de 100.00 hors TVA, le document affiche aujourd'hui :</p>
<div class="cadre"><p><code>Débours · TVA 0 %</code> sur la ligne, puis dans les totaux :<br><code>TVA 8,1 % sur 231.25 : 18.73</code><br><code>TVA 0 % sur 100.00 : 0.00</code><br><code>Total TTC : CHF 350.00</code></p></div>
<p>Le calcul est juste (349.98, arrondi aux 5 centimes). Le libellé, lui, se discute.</p>
@@Z-1@@

<h2 id="logo" data-toc="Étape 3">6. Étape 3 : le logo et le modèle</h2>
<p>La carte du logo d'aujourd'hui, posée au-dessus de l'écran « Modèle et couleur » d'aujourd'hui. Le modèle proposé pour son métier est déjà coché. « Terminer » ramène à l'offre d'où il venait, qui porte maintenant son entreprise.</p>
@@PAIRE-L@@
@@P-5@@
@@L-1@@

<h2 id="envoi" data-toc="L'envoi">7. À l'envoi</h2>
@@PAIRE-A@@
@@M-3@@

<h2 id="code" data-toc="Le code">Ce que le lot touchera</h2>
<div class="cadre"><ul>
<li><b>La recherche passe par notre serveur, jamais par le navigateur</b>, comme les adresses de swisstopo aujourd'hui (<code>src/Adresse/RegistreSwisstopo.php</code>). Le nom tapé ne part pas chez un tiers depuis le téléphone de ton client. Le serveur s'annonce au registre par un en-tête User-Agent, comme ses règles le demandent.</li>
<li><b>Les écrans <code>/bienvenue/…</code> existants sont repris</b> : trois étapes au lieu de cinq pour un compte gratuit, « Plus tard » à chacune. Les réglages « Votre entreprise » reçoivent la même recherche.</li>
<li><b>Un état « TVA non définie » pour l'entreprise</b> : aujourd'hui le taux vaut 8,1 % dès la création du compte. Une migration additive, et le calcul des offres qui le lit.</li>
</ul></div>

<h2 id="non-verifie" data-toc="Non vérifié">Non vérifié</h2>
<div class="cadre"><ul>
<li>Si le registre garde les entreprises radiées. Des raisons sociales « en liquidation » y figurent (relevé du 27.11 pour le Jura).</li>
<li>La durée réelle d'un téléchargement complet : estimée, jamais mesurée, pour ne pas charger le registre (règles citées sous M-1).</li>
<li>Si le registre fournit un export complet sur demande : ses règles disent « We might be able to provide a dump ».</li>
<li>Le temps que met un artisan à faire les trois étapes : aucun chrono sur cet écran-ci.</li>
</ul></div>

<h2 id="copier" data-toc="Copier">Récapitulatif à copier</h2>
<div class="outils"><button type="button" id="b-copier">Copier le texte</button></div>
<textarea id="texte" readonly aria-label="Texte à coller dans le chat"></textarea>
</main>
'''

REGLES = ('https://cognizone.atlassian.net/wiki/external/MjI3MmMwZjVmM2ViNGE2OTgyY2MzNzY1M2I4YTg4ZGU')
BLOC_M1 = (
    '<div class="cadre"><p><b>Tes questions : la place, les différences, le temps, le blocage, les conditions</b></p><ul>'
    '<li><b>La place : environ 200 Mo, sur 267 Go libres.</b> Mesuré sur le Jura : 7 279 entreprises, 83 octets utiles chacune. Pour les 798 098 de Suisse, 66 Mo de données, 150 à 250 Mo estimés avec l\'index.</li>'
    '<li><b>Les différences seules : impossible chez ce fournisseur.</b> Le registre date son jeu de données (mis à jour chaque jour), aucune entreprise ne porte de date de modification.</li>'
    '<li><b>Le temps : 5 à 10 minutes estimées, jamais mesurées.</b> 26 requêtes, un canton à la fois, compressées : 30 Mo environ, d\'après le Jura (3,8 secondes, 275 Ko). Je ne l\'ai pas lancé pour mesurer : ses règles le déconseillent.</li>'
    '<li><b>Le blocage : ses règles, lues ce matin</b> (base de connaissances du registre, page « How to Use LINDAS Efficiently and Responsibly »). « Avoid unbounded queries that scan large parts of the dataset. » « Be aware that queries exceeding 120 seconds execution time will be terminated. » « IP addresses may be temporarily blocked if: A high volume of requests is detected in a short period of time. Queries repeatedly consume excessive computational resources. Automated scripts generate sustained load without proper throttling. » Elles demandent aussi : « Identify your application using a meaningful User-Agent header. »</li>'
    '<li><b>Les conditions : usage permis, commercial compris, en citant la source.</b> La licence du jeu Zefix : « Open use. Must provide the source. » D\'où la ligne « Source : registre du commerce (Zefix) » sous les résultats.</li>'
    '<li><b>Pour une copie, la voie propre est de demander l\'export :</b> « For heavy or repeated workloads, consider storing subsets of data locally instead of querying the endpoint repeatedly. We might be able to provide a dump. » La demande passe par leur service desk ; c\'est à toi de l\'envoyer.</li>'
    '</ul></div>')

BLOCS = {
    'PAIRE-O': paire(('o-avant', 'Offre aujourd\'hui, sans rien sur l\'entreprise', 'aujourd\'hui : rien ne dit que l\'entreprise manque.'),
                     ('o1', 'Offre proposée, avec la carte Votre entreprise n\'est pas sur vos offres', 'proposé : une phrase, un bouton.')),
    'PAIRE-E': paire(('e-avant', 'Étape Votre entreprise aujourd\'hui, douze champs', 'aujourd\'hui : étape 1 sur 5, douze champs, l\'IBAN dès le départ.'),
                     ('e1', 'Étape proposée, recherche au registre avec trois résultats', 'proposé : étape 1 sur 3, un champ déjà rempli, trois résultats du registre.')),
    'REP-M1': BLOC_M1,
    'IMG-E2': image('e2', 'Entreprise choisie, nom, adresse et IDE repris du registre', 'Nom, adresse et IDE repris. Le nom est figé (M-2 A), l\'adresse se corrige.'),
    'IMG-E3': image('e3', 'Entreprise absente du registre, nom, adresse et IDE à taper', 'Absente du registre : le nom, l\'adresse en grand, l\'IDE s\'il en a un.'),
    'PAIRE-T': paire(('t-avant', 'Étape TVA aujourd\'hui', 'aujourd\'hui : étape 2 sur 5, la TVA seule, et l\'arrondi.'),
                     ('t1', 'Étape proposée, téléphone, courriel et TVA', 'proposé : étape 2 sur 3, 8,1 % touché : le numéro de TVA apparaît, rempli.')),
    'IMG-T1B': image('t1b', 'Étape 2 proposée, Non assujetti touché, sans ligne de numéro', 'Non assujetti touché : pas de numéro à donner.'),
    'PAIRE-O2': paire(('o-avant', 'Première offre avec TVA 8,1 % appliquée par défaut', 'aujourd\'hui : TVA 8,1 %, CHF 218.05, sans que personne l\'ait demandé.'),
                      ('o2', 'Première offre proposée, Entreprise non définie, pas de TVA', 'proposé : « Entreprise non définie, pas de TVA », total CHF 2’692.00.')),
    'IMG-O3': image('o3', 'Feuille TVA de l\'entreprise ouverte depuis l\'offre', 'Les pastilles de l\'étape 2, depuis l\'offre.'),
    'PAIRE-L': paire(('l-avant', 'Étape logo aujourd\'hui', 'aujourd\'hui : étape 3 sur 5, le logo seul ; le modèle vient à l\'étape 4.'),
                     ('l1', 'Étape 3 proposée, logo puis modèle et couleur', 'proposé : étape 3 sur 3, le logo, puis la couleur et les douze modèles.')),
    'PAIRE-A': paire(('a-avant', 'Aperçu de l\'offre aujourd\'hui, en-tête sans adresse', 'aujourd\'hui : l\'aperçu, « Envoyer » part tel quel.'),
                     ('a1', 'Feuille Votre entreprise d\'abord avant l\'envoi', 'proposé (M-3 A) : l\'envoi attend le nom et l\'adresse.')),
}

VALIDER = [('Valider', 'Valider'), ('Pas valider', 'Pas valider (commentaire)')]
DECISIONS = {
    'P-3': reglee('P-3', 'Le moment où ton client met ses coordonnées :', 'A. Proposé après la première offre, rien au rendez-vous.'),
    'C-1': reglee('C-1', 'Le texte de la carte :', 'ta phrase : « Votre entreprise n\'est pas sur vos offres. » La suite est retirée.', '01.12'),
    'M-1': reglee('M-1', 'Où Dicta cherche l\'entreprise :', 'A. Une copie du registre sur le serveur de Dicta, refaite chaque semaine. Rouvert ce matin : M-5.'),
    'M-5': decision('M-5', 'Où Dicta cherche l\'entreprise, avec ce que j\'ai appris ce matin :',
                    'B. L\'index de recherche du registre répond en 0,25 seconde, trouvé ou pas, dès les premières lettres, tous les mots exigés : « peint morel » donne « Morel peinture Sàrl » en 0,27 seconde. Un artisan fait trois ou quatre recherches : aucune charge pour le registre, rien à télécharger ni à stocker, toujours à jour. La copie hebdomadaire lit tout le registre chaque semaine, ce que ses règles déconseillent. <b>Ce que ça coûte</b> Registre en panne, recherche en panne : l\'artisan tape au clavier, comme celui qui n\'est pas inscrit.',
                    [('A', 'A : une copie chaque semaine (ton choix d\'hier)'), ('B', 'B : le registre en direct, par son index de recherche'), ('C', 'C : autre (commentaire)')]),
    'M-2': reglee('M-2', 'Le nom repris du registre :', 'A. Nom figé tel qu\'au registre (CO art. 954a), adresse modifiable.'),
    'E-3': reglee('E-3', 'Le numéro IDE hors registre :', 'ajouté, facultatif. Tu avais raison : la LIDE donne un IDE à l\'entreprise individuelle et à l\'assujetti à la TVA qui ne sont pas au registre (art. 3 let. c ch. 2 et 3, lu sur Fedlex ce matin).', '01.12'),
    'P-4': reglee('P-4', 'La façon de les mettre :', 'A, sans la voix : « beaucoup de risque de mal noté ». Le registre d\'abord, le clavier ensuite.'),
    'T-1': reglee('T-1', 'L\'étape 2, les taux en pastilles :', 'validé : « Laisse comme c\'est là, ça va bien, on reste dans le même style, ça avance plus vite. »', '01.12'),
    'M-4': reglee('M-4', 'La TVA de la première offre :', 'revu, ta remarque remplace C : « au lieu de mettre TVA, tu mets juste entreprise non définie, pas de TVA. Puis là, s\'il clique, il doit pouvoir rajouter une TVA. »', '01.12'),
    'O-2': decision('O-2', 'La ligne « Entreprise non définie, pas de TVA » et sa feuille :',
                    'Valider. Le total affiché est celui que l\'artisan a dicté, sans TVA. « + TVA » est le même geste que « + Rabais » juste au-dessus. <b>Ce que ça coûte</b> Le choix fait ici vaut pour toute l\'entreprise, comme à l\'étape 2 : ses autres offres changent aussi de total.', VALIDER),
    'V-1': decision('V-1', 'La TVA avant le premier envoi :',
                    'A. La feuille « Votre entreprise d\'abord » demande aussi la TVA tant qu\'elle n\'est pas définie : un toucher. Sans elle, un artisan assujetti qui a passé l\'étape 2 enverrait une offre 8,1 % sous son prix. <b>Ce que ça coûte</b> Un toucher de plus, une seule fois.',
                    [('A', 'A : la TVA est demandée avant le premier envoi'), ('B', 'B : l\'offre peut partir « pas de TVA »'), ('C', 'C : autre (commentaire)')]),
    'Z-1': decision('Z-1', 'Le libellé d\'une ligne hors TVA :',
                    'A. « hors TVA » se lit ; « TVA 0 % » fait croire à une erreur, et la ligne « TVA 0 % sur 100.00 : 0.00 » des totaux n\'apprend rien au client. <b>Ce que ça coûte</b> Les deux gabarits du document et l\'écran de l\'offre, plus le test.',
                    [('A', 'A : « hors TVA » sur la ligne, pas de ligne à 0 % dans les totaux'), ('B', 'B : laisser « TVA 0 % »'), ('C', 'C : autre (commentaire)')]),
    'P-5': reglee('P-5', 'Ce qui sort de la mise en route :', 'A. Trois étapes ; l\'IBAN à la première facture, les prix au fil des offres. Le modèle rejoint l\'étape 3, à ta demande de ce matin : « j\'ajouterais dans le logo de pouvoir choisir à ce moment-là le type d\'offre, le design de l\'offre ».'),
    'L-1': decision('L-1', 'L\'étape 3, le logo puis le modèle :',
                    'Valider, avec une réserve : c\'est l\'étape la plus longue du parcours, douze modèles à faire défiler. Le modèle proposé pour son métier est déjà coché : « Terminer » suffit à qui ne veut pas choisir. <b>Ce que ça coûte</b> Le carrousel de « Ma marque » (ton O23) prendrait moins de place ; je reprends l\'écran d\'aujourd\'hui pour aller plus vite, comme tu l\'as dit pour la TVA.', VALIDER),
    'M-3': reglee('M-3', 'Envoyer une offre sans nom ni adresse :', 'A. Envoi bloqué jusqu\'au nom et à l\'adresse. L\'avertissement O7 reste pour le nom provisoire d\'une démo.'),
}

gabarit = (ICI / 'compte-gratuit-gabarit.html').read_text(encoding='utf-8')
style = re.search(r'<style>.*?</style>', gabarit, re.S).group(0)
script = re.search(r'<script>.*?</script>', gabarit, re.S).group(0)
assert script.count("'compte-gratuit-v2-2026-11-28'") == 1 and script.count("'Compte gratuit et codes de réduction, choix restants, réponses du '") == 1
script = script.replace("'compte-gratuit-v2-2026-11-28'", "'mise-en-route-registre-2026-11-30'")
script = script.replace("'Compte gratuit et codes de réduction, choix restants, réponses du '", "'Mise en route par le registre, deuxième tour, réponses du '")
style = style.replace('</style>', '.seule { margin:12px 0; }\ncode { font-size:14px; }\n</style>')

corps = CORPS
for cle, bloc in list(BLOCS.items()) + list(DECISIONS.items()):
    assert corps.count('@@%s@@' % cle) == 1, cle
    corps = corps.replace('@@%s@@' % cle, bloc)
assert '@@' not in corps, corps[corps.index('@@'):corps.index('@@') + 40]
page = ('<!doctype html>\n<html lang="fr">\n<head>\n<meta charset="utf-8">\n<meta name="viewport" content="width=device-width, initial-scale=1">\n'
        '<title>La mise en route par le registre du commerce</title>\n' + style + '\n</head>\n<body>' + fr(corps) + script + '\n</body>\n</html>\n')
PAGE.write_text(page, encoding='utf-8')
print('page écrite :', PAGE.name, len(page.encode('utf-8')), 'octets ;', sum('reglee' not in b for b in DECISIONS.values()), 'choix ouverts sur', len(DECISIONS))
