"""Pose l'accueil « en blocs » (maquette blocs-12, Xavier, 2026-12-08) dans l'application.

Part de la page d'avant (commit BASE) : en garde l'en-tête, le pied, la barre du téléphone, la fenêtre de l'essai,
le bouton du métier, les réglages du simulateur et le formulaire de contact. Le contenu de <main> vient de
sources/blocs-12.html. Écrit :
  templates/presentation.html.twig, public/css/blocs.css, public/js/blocs.js, public/js/metier.js
Le simulateur compte le prix au mois : la ligne « abo = solo ? 44 : 88 » de public/js/vente.js s'écrit à la main.

Les témoignages (section #avis) ne sont pas posés : leurs noms sont inventés, Xavier les remplace.

Usage : python3 _controle/integrer_blocs.py   (depuis le dossier du chantier ; relançable)
"""
import os
import re
import subprocess
import sys

BASE = "dd172f7"  # la page d'avant les blocs : version du test au 2026-12-08
VARIANTE = "blocs-12"
CHANTIER = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
RACINE = os.path.abspath(os.path.join(CHANTIER, "..", "..", ".."))
V, FV = "{% verbatim %}", "{% endverbatim %}"


def lire(chemin):
    with open(chemin, encoding="utf-8") as f:
        return f.read()


def ecrire(chemin, texte):
    with open(chemin, "w", encoding="utf-8", newline="\n") as f:
        f.write(texte)


def avant(chemin):
    return subprocess.run(["git", "-C", RACINE, "show", BASE + ":" + chemin], check=True, capture_output=True).stdout.decode("utf-8")


def un(motif, texte, quoi, groupe=0):
    m = re.search(motif, texte, flags=re.S)
    if not m:
        sys.exit("introuvable : " + quoi)
    return m.group(groupe)


def remplacer(texte, ancien, nouveau, quoi, fois=1):
    if texte.count(ancien) != fois:
        sys.exit("point d'attache %s : %d occurrence(s)" % (quoi, texte.count(ancien)))
    return texte.replace(ancien, nouveau)


def bloc(texte, debut, fin):
    i = texte.index(debut)
    return texte[i:texte.index(fin, i)]


def twig(code):
    """Du Twig posé dans un passage verbatim."""
    return FV + code + V


def gabarit():
    src = avant("templates/presentation.html.twig")
    i, j = src.index("<main>"), src.index("</main>") + len("</main>")
    tete, queue = src[:i], src[j:]
    for nom, part in (("tête", tete), ("tête et corps", src[:j])):
        if part.count(V) - part.count(FV) != 1:
            sys.exit("le gabarit n'est pas en verbatim à la borne : " + nom)

    corps = lire(os.path.join(CHANTIER, "sources", VARIANTE + ".html"))
    corps = corps[corps.index('<main class="bl">'):]
    if "{%" in corps or "{{" in corps or " style=" in corps or "<script" in corps or "data:" in corps:
        sys.exit("le corps porte du Twig, un style en ligne, un script ou une image en ligne")
    corps = re.sub(r"<!-- [^>]*? -->\n", lambda m: m.group(0) if re.match(r"<!-- (regle:\w+|croix|mic|metier|contact) -->", m.group(0)) else "", corps)

    # Les témoignages : noms inventés, jamais en ligne.
    avis = un(r'<section id="avis" class="bl-bloc">.*?</section>\n\n', corps, "témoignages")
    corps = remplacer(corps, avis, "", "témoignages")

    croix = un(r'<p class="surtitre">(<svg.*?</svg>)', src, "croix suisse", 1)
    mic = un(r'<span class="mic" aria-hidden="true">(<svg.*?</svg>)</span>', src, "micro", 1)
    metier = bloc(src, '<div class="mt-choix" id="mt-choix">', "<h1>")
    contact = un(r'<div class="fin-form" hidden>.*?<p class="reponse ok" id="rdv-ok" role="status" hidden></p>\s*</div></div>', src, "formulaire de contact")
    if contact.count(V) != contact.count(FV) or "{" in croix + mic + metier:
        sys.exit("pièce reprise du gabarit : Twig inattendu")
    gain = bloc(src, '<section id="gain"', "<!-- « Décrivez")
    plafonds = {"minutes": ('data-max="120"', 'data-max="60"'), "offres": ('data-max="100"', 'data-max="60"'),
                "sans": ('data-max="10"', 'data-max="5"'), "rappel": ('data-max="10"', 'data-max="3"')}
    for cle in ("offres", "minutes", "heure", "montant", "sans", "rappel"):
        rangee = [r for r in re.findall(r'<div class="regle-c">.*?</button></span></div>', gain, flags=re.S) if 'data-c="%s"' % cle in r]
        if len(rangee) != 1:
            sys.exit("réglage du simulateur : " + cle)
        r = rangee[0]
        # Réglages de départ de Xavier (2026-12-08) : 35 minutes gagnées par offre, 75 francs de l'heure.
        if cle == "minutes":
            r = remplacer(r, 'data-v="30" data-min="5" data-max="120" data-u="min">30&nbsp;min', 'data-v="35" data-min="5" data-max="120" data-u="min">35&nbsp;min', "35 minutes")
        if cle == "heure":
            r = remplacer(r, 'data-v="70" data-min="40" data-max="200" data-u="CHF">70&nbsp;CHF', 'data-v="75" data-min="40" data-max="200" data-u="CHF">75&nbsp;CHF', "75 francs")
        if cle in plafonds:
            r = remplacer(r, plafonds[cle][0], plafonds[cle][1], "plafond " + cle)
        corps = remplacer(corps, "<!-- regle:%s -->" % cle, r, "réglage " + cle)
    corps = remplacer(corps, "<!-- croix -->", croix, "croix", fois=2)
    corps = remplacer(corps, "<!-- mic -->", mic, "micro", fois=6)
    corps = remplacer(corps, "<!-- metier -->", metier, "bouton du métier")
    corps = remplacer(corps, "<!-- contact -->", contact, "contact")
    corps = remplacer(corps, 'src="../../../public/img/', 'src="/img/', "images des modèles", fois=5)

    # Connecté, les boutons ouvrent Dicta et la page ne promet plus un essai sans compte.
    corps = remplacer(corps, '<span class="libelle-essai">Dicter ma première offre</span>',
                      '<span class="libelle-essai">' + twig("{% if connecte %}Ouvrir Dicta{% else %}Dicter ma première offre{% endif %}") + "</span>", "libellé des boutons", fois=5)
    for note, fois in (('<p class="rassure-c">Essai gratuit · Sans compte · Sans installation</p>', 1),
                       ('<p class="bl-note">Essai gratuit · Sans compte · Sans installation</p>', 2),
                       ('<p class="bl-note">Sans carte bancaire.</p>', 1)):
        corps = remplacer(corps, note, twig("{% if not connecte %}") + note + twig("{% endif %}"), "note d'essai", fois=fois)
    # Une page de métier garde son grand titre (référencement) ; l'accueil porte celui de la maquette.
    h1 = un(r"<h1>(.*?)</h1>", corps, "grand titre", 1)
    corps = remplacer(corps, "<h1>" + h1 + "</h1>", "<h1>" + twig("{% if metier %}{{ h1 }}{% else %}") + h1 + twig("{% endif %}") + "</h1>", "grand titre")

    lancement = bloc(tete, '<div class="lancement">', '<div class="bande">')
    tete = remplacer(tete, lancement, '<div class="lancement"><div class="in"><p>Essai sans compte · Puis 5&nbsp;offres gratuites</p></div></div>\n', "bandeau")
    tete = remplacer(tete, '<a href="#fil">Comment ça marche</a>', '<a href="#marche">Comment ça marche</a>', "navigation")
    tete = remplacer(tete, '<a href="#fil"><span>Comment ça marche</span>', '<a href="#marche"><span>Comment ça marche</span>', "menu")
    queue = remplacer(queue, '<a href="#fil">Comment ça marche</a>', '<a href="#marche">Comment ça marche</a>', "pied")
    tete = remplacer(tete, """  <link rel="stylesheet" href="{{ fichier('/css/vente.css') }}">""",
                     """  <link rel="stylesheet" href="{{ fichier('/css/vente.css') }}">\n  <link rel="stylesheet" href="{{ fichier('/css/blocs.css') }}">""", "feuilles")
    # site.js suppose la démonstration animée, la feuille des modèles et la carte : aucun des trois n'est dans cette page.
    tete = remplacer(tete, """  <script src="{{ fichier('/js/site.js') }}"></script>\n""", "", "script du site")
    # Balises de partage (retour d'audit, 2026-12-08) : un lien collé dans WhatsApp montre un titre, une phrase, une image.
    partage = "".join('\n  <meta property="og:%s" content="%s">' % p for p in (
        ("type", "website"), ("site_name", "Dicta"), ("locale", "fr_CH"), ("title", "{{ titre }}"),
        ("description", "{{ description }}"), ("url", "{{ canonique }}"), ("image", "{{ image_partage }}")))
    tete = remplacer(tete, '  <meta name="description" content="{{ description }}">',
                     '  <meta name="description" content="{{ description }}">' + partage + '\n  <meta name="twitter:card" content="summary">', "balises de partage")
    tete = remplacer(tete, "docs/plans/2026-11-27_site-vente/_controle/integrer.py depuis les sources de la maquette",
                     "docs/plans/2026-11-27_site-vente/_controle/integrer_blocs.py depuis sources/blocs-12.html", "mention du générateur")
    queue = remplacer(queue, """<script src="{{ fichier('/js/metier.js') }}"></script>\n""",
                      """<script src="{{ fichier('/js/metier.js') }}"></script>\n<script src="{{ fichier('/js/blocs.js') }}"></script>\n""", "script des blocs")
    # Fenêtre de l'essai : l'écran de la dictée s'ouvre à l'arrêt, sur le bouton qui lance l'enregistrement (D-0104),
    # avec la ligne qui annonce la question du navigateur (Xavier, 2026-12-09).
    queue = remplacer(queue, '<div class="rec on" id="rec">', '<div class="rec pret" id="rec">', "dictée à l'arrêt")
    queue = remplacer(queue, '<p class="rec-etat"><i></i><span id="rec-etat">Enregistrement</span></p>',
                      '<p class="rec-etat"><i></i><span id="rec-etat">Prêt</span></p>', "état de la dictée")
    queue = remplacer(queue, '<button type="button" class="rec-fin" id="rec-fin">',
                      '<button type="button" class="rec-go" id="rec-go"><span class="mic" aria-hidden="true">' + mic + '</span>Commencer l\'enregistrement</button>\n'
                      '<p class="rec-aide" id="rec-aide">Votre navigateur va vous demander l\'accès au micro.</p>\n'
                      '<button type="button" class="rec-fin" id="rec-fin">', "bouton de départ")
    # Barre du téléphone : la gratuité dite comme sous les boutons (D, Xavier, 2026-12-09).
    queue = remplacer(queue, '<small>Gratuit · Sans compte</small>', '<small>Essai gratuit · Sans compte</small>', "barre du téléphone")
    page = tete + corps + queue
    if page.count(V) != page.count(FV):
        sys.exit("verbatim déséquilibré")
    return page


def feuille():
    css = lire(os.path.join(CHANTIER, "sources", VARIANTE + ".css"))
    lignes = css.split("\n")
    gardees = [l for l in lignes if not l.startswith(".mq-")]
    if len(lignes) - len(gardees) != 4 or "mq-" in "\n".join(gardees[3:]):
        sys.exit("règles de la maquette : %d retirées" % (len(lignes) - len(gardees)))
    if "url(" in css:
        sys.exit("la feuille des blocs appelle un fichier")
    css = "\n".join(gardees)
    if not css.startswith("/*"):
        sys.exit("feuille : en-tête introuvable")
    css = ("/* Accueil en blocs (classes bl-). Généré par docs/plans/2026-11-27_site-vente/_controle/integrer_blocs.py :\n"
           "   ne pas éditer à la main. */" + css[css.index("*/") + 2:])
    if "aquette" in css:
        sys.exit("feuille : reste de maquette")
    return css


def script():
    js = lire(os.path.join(CHANTIER, "sources", VARIANTE + "-maquette.js"))
    debut = js.index("(function () {")
    a = js.index("  var note = d.createElement('p');")
    b = js.index("  // Les exemples :")
    if not debut < a < b:
        sys.exit("script : repères introuvables")
    tete = ("// Accueil en blocs : exemples réglés sur le métier, modèles en grand et leur couleur, verdict du simulateur.\n"
            "// Généré par docs/plans/2026-11-27_site-vente/_controle/integrer_blocs.py : ne pas éditer à la main.\n")
    js = tete + js[debut:a] + js[b:]
    for interdit in ("mq-", "Maquette", "dire("):
        if interdit in js:
            sys.exit("script : reste de maquette (%s)" % interdit)
    return js


def metier():
    js = avant("public/js/metier.js")
    js = remplacer(js, "texte($('.hero h1'), w.h1);", "/* accueil en blocs : le grand titre ne suit plus le métier touché */", "grand titre")
    return remplacer(js, "d.title = 'Dicta, pour les ' + pour;", "", "titre de l'onglet")


def main():
    vente = lire(os.path.join(RACINE, "public", "js", "vente.js"))
    if vente.count("abo = solo ? 44 : 88") != 1:
        sys.exit("public/js/vente.js : le simulateur doit compter le prix au mois (abo = solo ? 44 : 88)")
    sorties = {"templates/presentation.html.twig": gabarit(), "public/css/blocs.css": feuille(),
               "public/js/blocs.js": script(), "public/js/metier.js": metier()}
    for chemin, texte in sorties.items():
        if re.search("[" + chr(0x2013) + chr(0x2014) + "]|&mdash;|&ndash;", texte):
            sys.exit("tiret long dans " + chemin)
        ecrire(os.path.join(RACINE, chemin), texte)
        print("écrit : %s (%d octets)" % (chemin, len(texte.encode("utf-8"))))


if __name__ == "__main__":
    main()
