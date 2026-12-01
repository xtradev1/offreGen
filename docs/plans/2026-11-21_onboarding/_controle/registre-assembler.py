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
# Cinq étapes depuis le 01.12 (Xavier : « fait le logo sur une étape, tu rajoutes une étape pour le modèle », « rajoute à la
# fin un point pour soit finir, soit importer les offres »).
ETAPES = 5


def traits(n):
    return '<div class="progression" aria-hidden="true">%s</div>' % ''.join('<i class="fait"></i>' if i < n else '<i></i>' for i in range(ETAPES))


def rang(n):
    return '<p class="muted petit">Étape %d sur %d</p>' % (n, ETAPES)


def entete(n, titre, sous):
    return traits(n) + rang(n) + '<h2 class="etape-titre">%s</h2><p class="etape-sous">%s</p>' % (titre, sous)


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

# Étapes 3 et 4 (Xavier, 01.12 : « fait le logo sur une étape, tu rajoutes une étape pour le modèle ») : les écrans
# d'aujourd'hui, renumérotés. Étape 5 (« soit finir, soit importer les offres, en un clic, et après ça lui propose où
# c'est ») : l'import d'anciennes offres en PDF, en service (/import-catalogue), ou Terminer ; le texte reprend celui du catalogue.
SUIVANT = '<button class="btn primary" type="button">Suivant</button>'
F1 = (entete(5, 'Votre catalogue', 'Vos anciennes offres en PDF : Dicta y lit vos produits et vos prix.')
      + '<div class="card" style="display:grid;gap:12px"><a class="btn primary" href="#">Importer mes anciennes offres</a>'
        '<p class="muted petit" style="margin:0">Plus tard : menu Plus, « Importer d\'anciennes offres ».</p></div>')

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
              '<p>Ajoutez le nom, l\'adresse et la TVA de votre entreprise, puis envoyez.</p>'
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
    'l1': {'page': '/bienvenue/logo', 'retirer': ['.passer-guide'],
           'remplacer': [['.progression', traits(3)], ['main > p.muted.petit', rang(3)]],
           'barre': PLUS_TARD + SUIVANT},
    'm1': {'page': '/bienvenue/marque', 'attente': 600, 'retirer': ['.passer-guide'],
           'remplacer': [['.progression', traits(4)], ['main > p.muted.petit', rang(4)]],
           'barre': PLUS_TARD + SUIVANT},
    'f1': {'main': F1, 'barre': '<button class="btn" type="button">Terminer</button>'},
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
<p class="meta">1er décembre 2026, troisième tour. Tes réponses de ce matin sont notées comme réglées sous chaque image. Trois choix restent : O-2 (la ligne de TVA non définie), Z-1 (le libellé d'une ligne hors TVA, sans réponse ce matin) et F-1 (l'étape 5, neuve). Les écrans « proposés » sont les vraies pages de l'application, sur le serveur local, leur contenu remplacé : rien n'est codé. Toutes les données sont inventées.</p>

<div class="cadre">
<p><b>Ce qui cloche</b></p>
<ul>
<li><b>« Dans tous les cas » défait ton O7 du 21.11.</b> L'avertissement d'une démo au nom provisoire laissait « Envoyer quand même » (« c'est l'utilisateur qui gère ses envois »). Avec ta règle de ce matin, aucun compte n'envoie sans nom, adresse et TVA : démo, essai, compte gratuit, abonné. Section 8.</li>
<li><b>Le parcours repasse à cinq écrans.</b> P-5 l'avait ramené à trois ; logo, modèle et catalogue en ajoutent deux. Chacun a son « Plus tard », mais personne ne l'a chronométré.</li>
<li><b>L'import d'anciennes offres appelle l'IA.</b> Je n'ai vérifié ni son coût en centimes par PDF, ni s'il est plafonné pour un compte gratuit. Proposé en un clic à la fin de la mise en route, il sera plus utilisé qu'aujourd'hui.</li>
<li><b>Je me suis trompé le 30.11 sur la lenteur du registre.</b> Mes 9,5 secondes venaient d'une recherche mal écrite ; son index répond en 0,25 seconde. Réglé : M-5.</li>
<li><b>Sans localité, l'offre se signe « Peinture Morel, le 30.11.2026 ».</b> Le blocage de l'envoi l'empêche de partir ; l'aperçu l'écrit encore ainsi. Section 8.</li>
<li><b>Je lis la loi, je ne suis pas juriste.</b> Ce que j'en tire pour M-2 et pour l'IDE est à confirmer.</li>
</ul>
</div>

<h2 id="offre" data-toc="L'offre">1. Sur l'offre : la carte qui propose</h2>
<p>La carte se montre en tête de chaque offre tant que le nom, l'adresse ou la TVA manquent.</p>
@@PAIRE-O@@
@@P-3@@
@@C-1@@

<h2 id="entreprise" data-toc="Étape 1">2. Étape 1 : trouver l'entreprise</h2>
<p>Le nom tapé par le commercial au rendez-vous remplit déjà le champ : la recherche part à l'ouverture de l'écran, dans le registre en direct, par son index. La ligne « Source » est demandée par la licence du registre.</p>
@@PAIRE-E@@
@@M-5@@
@@REP-M1@@
<h3>Il a touché la sienne</h3>
<div class="seule">@@IMG-E2@@</div>
@@M-2@@
<h3>Elle n'est pas au registre</h3>
<div class="seule">@@IMG-E3@@</div>
<p class="meta">Les suggestions d'adresse de swisstopo, déjà en service sur ce champ, restent : il tape « Rue du » et choisit. Ce qu'il tape n'est pas contrôlé au-delà d'un champ rempli : « si la personne veut mettre n'importe quoi, ça c'est son problème ».</p>
@@E-3@@
@@P-4@@

<h2 id="joindre" data-toc="Étape 2">3. Étape 2 : pour le joindre, et la TVA</h2>
<p>Les taux en pastilles, sans explication. La ligne du numéro de TVA n'apparaît qu'avec un taux ; quand l'entreprise vient du registre, elle est déjà remplie (le numéro IDE suivi de « TVA »).</p>
@@PAIRE-T@@
<h3>Non assujetti : la ligne du numéro disparaît</h3>
<div class="seule">@@IMG-T1B@@</div>
@@T-1@@

<h2 id="logo" data-toc="Étape 3">4. Étape 3 : le logo</h2>
<p>L'écran d'aujourd'hui, seul sur son étape, renuméroté.</p>
@@PAIRE-L@@

<h2 id="modele" data-toc="Étape 4">5. Étape 4 : le modèle</h2>
<p>L'écran « Modèle et couleur » d'aujourd'hui, renuméroté. Le modèle proposé pour son métier est déjà coché : « Suivant » suffit à qui ne veut pas choisir.</p>
@@PAIRE-M@@
@@L-1@@

<h2 id="catalogue" data-toc="Étape 5">6. Étape 5 : le catalogue, ou terminer</h2>
<p>Un clic pour importer ses anciennes offres en PDF : l'import en service depuis le 20.11 (« Importer d'anciennes offres », dans Plus) lit ses produits et ses prix et remplit son catalogue. « Terminer » ramène à l'offre d'où il venait, qui porte maintenant son entreprise. La ligne du bas lui dit où retrouver l'import.</p>
<div class="seule">@@IMG-F1@@</div>
@@F-1@@

<h2 id="tva-offre" data-toc="TVA de l'offre">7. La TVA de la première offre</h2>
<p>Un compte gratuit neuf n'a plus de taux. L'offre est calculée sans TVA et le dit à la place de la ligne de TVA. « + TVA » ouvre les mêmes pastilles qu'à l'étape 2 ; le choix vaut pour l'entreprise, donc pour toutes ses offres.</p>
@@PAIRE-O2@@
<h3>Il touche « + TVA »</h3>
<div class="seule">@@IMG-O3@@</div>
@@M-4@@
@@O-2@@
@@V-1@@

<h3>Une ligne hors TVA, ou à un autre taux</h3>
<p>Ta demande de ce matin : « vérifier si on peut mettre d'autres types de TVA et puis si ça monte ». Vérifié par les tests, verts ce matin : une ligne, ou un produit du catalogue, prend 2,6 %, 3,8 % ou « sans TVA » à la place du taux de l'entreprise (<code>tests/Http/TvaTest.php</code>, et <code>tests/Http/TvaHorsTvaTest.php</code> ajouté ce matin). Les totaux suivent : une ligne de TVA par taux, et le total juste. Sur une offre de 231.25 à 8,1 % plus des débours de 100.00 hors TVA, le document affiche aujourd'hui :</p>
<div class="cadre"><p><code>Débours · TVA 0 %</code> sur la ligne, puis dans les totaux :<br><code>TVA 8,1 % sur 231.25 : 18.73</code><br><code>TVA 0 % sur 100.00 : 0.00</code><br><code>Total TTC : CHF 350.00</code></p></div>
@@Z-1@@

<h2 id="envoi" data-toc="L'envoi">8. À l'envoi</h2>
@@PAIRE-A@@
@@M-3@@
@@B-1@@

<h2 id="code" data-toc="Le code">Ce que le lot touchera</h2>
<div class="cadre"><ul>
<li><b>La recherche passe par notre serveur, jamais par le navigateur</b>, comme les adresses de swisstopo aujourd'hui (<code>src/Adresse/RegistreSwisstopo.php</code>). Le serveur s'annonce au registre par un en-tête User-Agent, comme ses règles le demandent. Registre en panne : l'écran ouvre la saisie à la main.</li>
<li><b>Les écrans <code>/bienvenue/…</code> existants sont repris</b> : cinq étapes, « Plus tard » à chacune, l'étape 5 neuve. Les réglages « Votre entreprise » reçoivent la même recherche.</li>
<li><b>Un état « TVA non définie » pour l'entreprise</b> : aujourd'hui le taux vaut 8,1 % dès la création du compte. Une migration additive, et le calcul des offres qui le lit.</li>
<li><b>Le blocage de l'envoi pour tous les comptes</b>, au serveur et à l'écran : sans nom, adresse et TVA, l'envoi est refusé. Il remplace l'avertissement O7.</li>
</ul></div>

<h2 id="non-verifie" data-toc="Non vérifié">Non vérifié</h2>
<div class="cadre"><ul>
<li>Si le registre garde les entreprises radiées. Des raisons sociales « en liquidation » y figurent (relevé du 27.11 pour le Jura).</li>
<li>Le coût d'un import d'anciennes offres, et s'il est plafonné pour un compte gratuit.</li>
<li>Le temps que met un artisan à faire les cinq étapes : aucun chrono sur cet écran-ci.</li>
</ul></div>

<h2 id="copier" data-toc="Copier">Récapitulatif à copier</h2>
<div class="outils"><button type="button" id="b-copier">Copier le texte</button></div>
<textarea id="texte" readonly aria-label="Texte à coller dans le chat"></textarea>
</main>
'''

BLOC_M1 = (
    '<div class="cadre"><p><b>Ce qui fonde M-5 : les règles du registre</b> (base de connaissances LINDAS, « How to Use LINDAS Efficiently and Responsibly », lue le 01.12)</p><ul>'
    '<li>« Avoid unbounded queries that scan large parts of the dataset. » « Be aware that queries exceeding 120 seconds execution time will be terminated. »</li>'
    '<li>« IP addresses may be temporarily blocked if: A high volume of requests is detected in a short period of time. […] Automated scripts generate sustained load without proper throttling. »</li>'
    '<li>« Identify your application using a meaningful User-Agent header. »</li>'
    '<li>La licence du jeu Zefix : « Open use. Must provide the source. »</li>'
    '<li>Mesuré le 01.12 par l\'index de recherche : 0,23 à 0,72 seconde, trouvé ou non. Une recherche part après trois lettres et une courte pause de frappe : quelques requêtes par artisan.</li>'
    '</ul></div>')

BLOCS = {
    'PAIRE-O': paire(('o-avant', 'Offre aujourd\'hui, sans rien sur l\'entreprise', 'aujourd\'hui : rien ne dit que l\'entreprise manque.'),
                     ('o1', 'Offre proposée, avec la carte Votre entreprise n\'est pas sur vos offres', 'proposé : une phrase, un bouton.')),
    'PAIRE-E': paire(('e-avant', 'Étape Votre entreprise aujourd\'hui, douze champs', 'aujourd\'hui : étape 1 sur 5, douze champs, l\'IBAN dès le départ.'),
                     ('e1', 'Étape proposée, recherche au registre avec trois résultats', 'proposé : étape 1 sur 5, un champ déjà rempli, trois résultats du registre.')),
    'REP-M1': BLOC_M1,
    'IMG-E2': image('e2', 'Entreprise choisie, nom, adresse et IDE repris du registre', 'Nom, adresse et IDE repris. Le nom est figé (M-2 A), l\'adresse se corrige.'),
    'IMG-E3': image('e3', 'Entreprise absente du registre, nom, adresse et IDE à taper', 'Absente du registre : le nom, l\'adresse en grand, l\'IDE s\'il en a un.'),
    'PAIRE-T': paire(('t-avant', 'Étape TVA aujourd\'hui', 'aujourd\'hui : étape 2 sur 5, la TVA seule, et l\'arrondi.'),
                     ('t1', 'Étape proposée, téléphone, courriel et TVA', 'proposé : étape 2 sur 5, 8,1 % touché : le numéro de TVA apparaît, rempli.')),
    'IMG-T1B': image('t1b', 'Étape 2 proposée, Non assujetti touché, sans ligne de numéro', 'Non assujetti touché : pas de numéro à donner.'),
    'PAIRE-L': paire(('l-avant', 'Étape logo aujourd\'hui', 'aujourd\'hui : étape 3 sur 5, « Passer le guide ».'),
                     ('l1', 'Étape 3 proposée, le logo', 'proposé : étape 3 sur 5, « Plus tard » ou « Suivant ».')),
    'PAIRE-M': paire(('m-avant', 'Étape modèle et couleur aujourd\'hui', 'aujourd\'hui : étape 4 sur 5, « Passer le guide ».'),
                     ('m1', 'Étape 4 proposée, modèle et couleur', 'proposé : étape 4 sur 5, le modèle du métier déjà coché.')),
    'IMG-F1': image('f1', 'Étape 5 proposée, importer ses anciennes offres ou terminer', 'Étape 5 sur 5 : importer en un clic, ou terminer ; la ligne du bas dit où retrouver l\'import.'),
    'PAIRE-O2': paire(('o-avant', 'Première offre avec TVA 8,1 % appliquée par défaut', 'aujourd\'hui : TVA 8,1 %, CHF 218.05, sans que personne l\'ait demandé.'),
                      ('o2', 'Première offre proposée, Entreprise non définie, pas de TVA', 'proposé : « Entreprise non définie, pas de TVA », total CHF 2’692.00.')),
    'IMG-O3': image('o3', 'Feuille TVA de l\'entreprise ouverte depuis l\'offre', 'Les pastilles de l\'étape 2, depuis l\'offre.'),
    'PAIRE-A': paire(('a-avant', 'Aperçu de l\'offre aujourd\'hui, en-tête sans adresse', 'aujourd\'hui : l\'aperçu, « Envoyer » part tel quel.'),
                     ('a1', 'Feuille Votre entreprise d\'abord avant l\'envoi', 'proposé : l\'envoi attend le nom, l\'adresse et la TVA, pour tous les comptes.')),
}

VALIDER = [('Valider', 'Valider'), ('Pas valider', 'Pas valider (commentaire)')]
DECISIONS = {
    'P-3': reglee('P-3', 'Le moment où ton client met ses coordonnées :', 'A. Proposé après la première offre, rien au rendez-vous.'),
    'C-1': reglee('C-1', 'Le texte de la carte :', 'ta phrase : « Votre entreprise n\'est pas sur vos offres. » La suite est retirée.', '01.12'),
    'M-5': reglee('M-5', 'Où Dicta cherche l\'entreprise :', 'B, le registre en direct par son index : « on va pas télécharger le registre. Si c\'est 0,25 secondes. » Remplace M-1 A.', '01.12'),
    'M-2': reglee('M-2', 'Le nom repris du registre :', 'A. Nom figé tel qu\'au registre (CO art. 954a), adresse modifiable.'),
    'E-3': reglee('E-3', 'Le numéro IDE hors registre :', 'ajouté, facultatif. Tu avais raison : la LIDE donne un IDE à l\'entreprise individuelle et à l\'assujetti à la TVA qui ne sont pas au registre (art. 3 let. c ch. 2 et 3).', '01.12'),
    'P-4': reglee('P-4', 'La façon de les mettre :', 'A, sans la voix : « beaucoup de risque de mal noté ». Le registre d\'abord, le clavier ensuite.'),
    'T-1': reglee('T-1', 'L\'étape 2, les taux en pastilles :', 'validé : « Laisse comme c\'est là, ça va bien, on reste dans le même style, ça avance plus vite. »', '01.12'),
    'L-1': reglee('L-1', 'Le logo et le modèle :', 'séparés : « fait le logo sur une étape, tu rajoutes une étape pour le modèle. Donc ça c\'est vraiment suivi de bout en bout. » Remplace P-5 A (trois étapes).', '01.12'),
    'F-1': decision('F-1', 'L\'étape 5, importer ses anciennes offres ou terminer :',
                    'Valider. Un clic mène à l\'import en service ; « Terminer » ramène à l\'offre. Le texte est celui du catalogue d\'aujourd\'hui, déjà relu. <b>Ce que ça coûte</b> L\'import appelle l\'IA : son coût et son plafond pour un compte gratuit sont à vérifier avant le code.', VALIDER),
    'M-4': reglee('M-4', 'La TVA de la première offre :', 'ta remarque : « au lieu de mettre TVA, tu mets juste entreprise non définie, pas de TVA. Puis là, s\'il clique, il doit pouvoir rajouter une TVA. »', '01.12'),
    'O-2': decision('O-2', 'La ligne « Entreprise non définie, pas de TVA » et sa feuille, telles que dessinées :',
                    'Valider. Le total affiché est celui que l\'artisan a dicté, sans TVA. « + TVA » est le même geste que « + Rabais » juste au-dessus. <b>Ce que ça coûte</b> Le choix fait ici vaut pour toute l\'entreprise : ses autres offres changent aussi de total.', VALIDER),
    'V-1': reglee('V-1', 'La TVA avant le premier envoi :', 'A : « Oui, il faut demander. »', '01.12'),
    'Z-1': decision('Z-1', 'Le libellé d\'une ligne hors TVA (sans réponse ce matin) :',
                    'A. « hors TVA » se lit ; « TVA 0 % » fait croire à une erreur, et la ligne « TVA 0 % sur 100.00 : 0.00 » des totaux n\'apprend rien au client. <b>Ce que ça coûte</b> Les deux gabarits du document, l\'écran de l\'offre et le test.',
                    [('A', 'A : « hors TVA » sur la ligne, pas de ligne à 0 % dans les totaux'), ('B', 'B : laisser « TVA 0 % »'), ('C', 'C : autre (commentaire)')]),
    'M-3': reglee('M-3', 'Envoyer une offre sans nom ni adresse :', 'A. Envoi bloqué.'),
    'B-1': reglee('B-1', 'Pour quels comptes :', 'tous : « il faut que ce soit dans tous les cas, qu\'on ne puisse pas envoyer si on n\'a pas configuré ces données. Après, si la personne veut mettre n\'importe quoi, ça c\'est son problème. » Le nom, l\'adresse et la TVA ; l\'avertissement O7 disparaît.', '01.12'),
}

gabarit = (ICI / 'compte-gratuit-gabarit.html').read_text(encoding='utf-8')
style = re.search(r'<style>.*?</style>', gabarit, re.S).group(0)
script = re.search(r'<script>.*?</script>', gabarit, re.S).group(0)
assert script.count("'compte-gratuit-v2-2026-11-28'") == 1 and script.count("'Compte gratuit et codes de réduction, choix restants, réponses du '") == 1
script = script.replace("'compte-gratuit-v2-2026-11-28'", "'mise-en-route-registre-2026-11-30'")
script = script.replace("'Compte gratuit et codes de réduction, choix restants, réponses du '", "'Mise en route par le registre, troisième tour, réponses du '")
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
