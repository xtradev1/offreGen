"""Couche « Chat » de la page de vente (Xavier, 2026-12-04) : la maquette MAQUETTE-chat.html portée dans l'application.

Appelée par integrer.py sur le gabarit Twig, après la typographie : textes et blocs de la maquette validée section par
section (planche MAQUETTE-chat-planche.html, puis ses demandes du 04.12 après-midi), sans toucher à la dictée.
Le style vit dans sources/chat.css, le comportement (menu, vidéo en fenêtre, contact déplié) dans public/js/vente.js.
Chaque remplacement doit trouver son texte une seule fois, sinon refus. Les ancres tolèrent les blancs entre deux
balises et l'espace insécable écrit en entité ou en caractère.
"""
import re
import sys

NB = '(?:&nbsp;|\xa0)'
ICO = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%s</svg>'
LECTURE = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5z"/></svg>'
AGENDA = ICO % '<rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>'
BULLE = ICO % '<path d="M20 11.5a8 8 0 0 1-11.6 7.1L4 20l1.4-4.1A8 8 0 1 1 20 11.5z"/>'
MENU = ICO % '<path d="M4 9h16M8 15h12"/>'
FERMER = ICO % '<path d="M6 6l12 12M18 6L6 18"/>'
CHEVRON = ICO % '<path d="M9 6l6 6-6 6"/>'
# Ce qui change pour l'artisan connecté, comme dans la bande et la barre du bas d'origine.
ENTRER = '{%% endverbatim %%}{%% if connecte %%}<a%s href="/">Mes offres</a>{%% else %%}<a%s href="/connexion">Se connecter</a>{%% endif %%}{%% verbatim %%}'
# Un bouton d'essai vu par un artisan connecté ouvre Dicta (vente.js) : son libellé le dit dès le serveur.
LIBELLE = '<span class="libelle-essai">{% endverbatim %}{% if connecte %}Ouvrir Dicta{% else %}Dicter ma première offre{% endif %}{% verbatim %}</span>'
SANS_COMPTE = '{% endverbatim %}{% if not connecte %}<p class="rassure-c">Gratuit · Sans compte</p>{% endif %}{% verbatim %}'


def refus(message):
    sys.exit('REFUS : couche Chat, ' + message)


def motif(ancien):
    morceaux = [re.escape(p).replace(re.escape('&nbsp;'), NB) for p in ancien.split('> <')]
    return r'>\s*<'.join(morceaux)


class Page:
    def __init__(self, t):
        self.t = t

    def un(self, ancien, neuf, quoi=None):
        m = list(re.finditer(motif(ancien), self.t))
        if len(m) != 1:
            refus('%s trouvé %d fois.' % (quoi or ancien[:70], len(m)))
        self.t = self.t[:m[0].start()] + neuf + self.t[m[0].end():]

    def re(self, expr, neuf, quoi, compte=1):
        self.t, n = re.subn(expr, neuf, self.t, flags=re.S)
        if n != compte:
            refus('%s trouvé %d fois (attendu %d).' % (quoi, n, compte))

    def section(self, ident, neuf):
        m = list(re.finditer(r'<section id="%s"[^>]*>.*?</section>' % ident, self.t, flags=re.S))
        if len(m) != 1:
            refus('section %s trouvée %d fois.' % (ident, len(m)))
        if '{%' in m[0].group(0) or '{{' in m[0].group(0):
            refus('la section %s porte du Twig.' % ident)
        self.t = self.t[:m[0].start()] + neuf + self.t[m[0].end():]

    def extrait(self, expr, quoi):
        m = re.findall(expr, self.t, flags=re.S)
        if len(m) < 1:
            refus(quoi + ' introuvable.')
        return m[0]


def appliquer(t):
    p = Page(t)
    mic = p.extrait(r'<span class="mic" aria-hidden="true">(<svg.*?</svg>)</span>', 'micro')
    logo = p.extrait(r'(<svg class="logo".*?</svg>)', 'logo')
    coche = p.extrait(r'<ul class="inclus">\s*<li>(<svg.*?</svg>)', 'coche')

    # 1. Bandeau de lancement et bande (captures de Xavier, 2026-12-04) : bandeau foncé, phrase courte sur téléphone ;
    # bande claire, quatre liens (« Questions fréquentes » devenu « FAQ », Xavier, 2026-12-04), « Se connecter », le bouton d'essai avec son micro ; sur téléphone, « Se connecter »
    # et un menu à chevrons qui ajoute « Contact ». Les libellés ne suivent plus le métier : « Comment ça marche ».
    p.re(r'(<div class="bande"><div class="in">)(<svg class="logo".*?</svg>)',
         r'\1<a class="logo-lien" href="#" aria-label="Dicta, haut de la page">\2</a>', 'logo de la bande')
    p.un('<div class="lancement"><div class="in"><p>5&nbsp;offres gratuites, puis Solo dès 39&nbsp;francs par mois.</p><a href="#tarifs">Voir les tarifs</a></div></div>',
         '<div class="lancement"><div class="in"><p><span class="l-long">5&nbsp;offres gratuites, puis dès 39&nbsp;francs par mois.</span>'
         '<span class="l-court">5&nbsp;offres gratuites · Dès 39&nbsp;francs / mois</span></p><a href="#tarifs">Voir les tarifs</a></div></div>', 'bandeau de lancement')
    p.un('<nav><a href="#fil">Du chantier à la signature</a><a href="#gain">Faites le compte</a><a href="#tarifs">Tarifs</a><a href="#questions">Questions</a><a href="#appel">Contact</a></nav>',
         '<nav><a href="#fil">Comment ça marche</a><a href="#gain">Simulateur</a><a href="#tarifs">Tarifs</a><a href="#questions">FAQ</a></nav>', 'liens de la bande')
    p.un('<button type="button" class="btn" data-essai><span class="libelle-essai">Dicter ma première offre</span></button>',
         '<button type="button" class="btn" data-essai><span class="mic-b" aria-hidden="true">' + mic + '</span><span class="libelle-essai">Dicter ma première offre</span></button>', 'bouton de la bande')
    liens = ''.join('<a href="#%s"><span>%s</span>%s</a>' % (a, t, CHEVRON) for a, t in (
        ('fil', 'Comment ça marche'), ('gain', 'Simulateur'), ('tarifs', 'Tarifs'), ('questions', 'FAQ'), ('appel', 'Contact')))
    p.un('{% endverbatim %}{% endif %}{% verbatim %}</div></div> <main>',
         '{% endverbatim %}{% endif %}{% verbatim %}'
         '<button type="button" class="burger" aria-expanded="false" aria-controls="menu-m" aria-label="Menu"><span class="b-ouvrir">' + MENU + '</span><span class="b-fermer">' + FERMER + '</span></button></div>'
         '<div class="menu-m" id="menu-m" hidden>' + liens + '</div></div> <main>', 'fin de la bande')

    # 2. Haut de page : la description de Chat remplace la phrase par métier (Xavier a validé, en sachant qu'elle ne suit
    # plus le métier) ; la réassurance en une ligne et les 5 offres du compte.
    p.un('<p class="sous">Dicter, vérifier, envoyer.</p><p class="intro">{% endverbatim %}{{ intro }}{% verbatim %}</p>',
         '<p class="desc-c">Dictez, vérifiez, envoyez. Vos offres sont chiffrées avec vos prix, directement depuis votre téléphone.</p>', 'phrase du haut de page')
    p.un('<p class="intro apres">{% endverbatim %}{{ intro }}{% verbatim %}</p>', '', 'phrase sous la démonstration')
    p.re(r'<ul class="note coches">.*?</ul>',
         '<p class="rassure-c">Gratuit · Sans compte · Sans installation</p><p class="ensuite-c">Puis vos 5&nbsp;premières offres gratuites, avec votre compte.</p>', 'réassurance')
    p.re(r'<a class="video-lien" href="#video">(<svg.*?</svg>)Voir Dicta en 70' + NB + 'secondes</a>',
         r'<a class="video-lien" href="#video" data-video-ouvrir>\1Voir la démonstration</a>', 'lien de la vidéo')

    # 3. Vidéo : une ligne qui ouvre la vidéo d'origine dans une fenêtre (Xavier : « sur téléphone, que c'est juste une
    # ligne, on clique et puis ça ouvre la vidéo »).
    video = p.extrait(r'(<video id="video-dicta".*?</video>)', 'vidéo')
    p.section('video',
              '<section id="video" class="obs video-c"><div class="in"><button type="button" class="video-ligne" data-video-ouvrir>'
              '<span class="vl-vignette"><img src="/img/vente/video-affiche.jpg" alt="" width="1280" height="720" loading="lazy"></span>'
              '<span class="vl-play">' + LECTURE + '</span>'
              '<span class="vl-texte"><b>70&nbsp;secondes pour comprendre Dicta.</b><span class="vl-desc">Découvrez comment une simple dictée devient une offre prête à envoyer.</span></span>'
              '<span class="vl-action">Voir la démonstration</span><span class="vl-duree">1:07</span></button>'
              '</div><dialog class="video-d" id="video-d" aria-label="Dicta en 70 secondes"><button type="button" class="fermer-c" data-video-fermer aria-label="Fermer">×</button>'
              '<div class="video-vraie">' + video + '</div></dialog></section>')

    # 4. Le fil de Madame Lachat : textes de Chat, durée de la dictée. metier.js les réécrit aussi (couche_chat.metier).
    p.re(r'(<span class="onde-f" aria-hidden="true">(?:\s*<i></i>)+\s*</span>)', r'\1<span class="duree-f">0:42</span>', 'onde de la dictée')
    p.un('Mardi après-midi, chez Madame Lachat, à Delémont.', 'Mardi après-midi chez Madame Lachat, à Delémont.')
    p.un('Votre offre se prépare pendant la visite.', 'Votre offre prend forme.')
    p.un('Mardi, 16&nbsp;h&nbsp;40, chez la cliente', 'Mardi à 16&nbsp;h&nbsp;40, chez la cliente')
    p.un('Mardi, 16&nbsp;h&nbsp;45, dans la camionnette', 'Mardi à 16&nbsp;h&nbsp;45, dans la camionnette')
    p.un('<h3>Vous dictez la visite.</h3><p>Pièce par pièce, comme à un collègue.</p>', '<h3>Vous dictez la visite.</h3><p>Comme à un collègue, pièce par pièce.</p>')
    p.un("<h3>Vous vérifiez, l'offre part.</h3>", "<h3>L'offre part après votre vérification.</h3>")
    p.un("<p>Dicta calcule les quantités et applique les prix de votre catalogue. Vous ajustez si besoin, puis envoyez l'offre.</p>",
         '<p>Dicta calcule les quantités et applique vos prix. Vous vérifiez et envoyez.</p>')
    p.un("<p>Madame Lachat n'a pas encore répondu&nbsp;? Dicta vous le rappelle et prépare un message de relance. Un geste suffit pour l'envoyer.</p>",
         '<p>Dicta vous rappelle les offres en attente et prépare votre message de relance.</p>')
    p.un("Moins d'oublis, plus d'offres signées.", 'Chaque offre mérite un suivi.')
    p.un("<h3>De l'offre à la facture, en un clic.</h3><p>Madame Lachat accepte votre offre. Vous la transformez directement en facture, avec son QR-code de paiement.</p>",
         "<h3>De l'offre à la facture.</h3><p>Madame Lachat accepte. Vous créez votre facture directement depuis l'offre.</p>")

    # 5. Les études entrent dans la section du fil, en bandeau anthracite (Xavier : elles « viennent appuyer ce point à
    # cet endroit-là »). Sans « clients » après le chiffre ; le mot reste celui du groupe, que metier.js règle.
    p.section('clients', '')
    p.un('</ol> </div></section>',
         '</ol><div id="clients" class="clients-c"><div class="bloc-c"><h2>Vos clients attendent de vos nouvelles.</h2><div class="chiffres-c">'
         '<div><p class="n-c">2&nbsp;sur&nbsp;3</p><p>aimeraient avoir leur offre au plus tard le lendemain de la visite.</p>'
         '<p class="src-c"><a href="https://1608094.fs1.hubspotusercontent-na1.net/hubfs/1608094/2022HomeownerSurvey.pdf#page=5" target="_blank" rel="noopener">Étude ArcSite</a></p></div>'
         '<div><p class="n-c">4&nbsp;sur&nbsp;10</p><p>disent qu\'un artisan les a laissés sans nouvelles.</p>'
         '<p class="src-c"><a href="https://www.homeserve.co.uk/about/homeserve-media-centre/Ghosted-Tradespeople" target="_blank" rel="noopener">Sondage HomeServe</a></p></div>'
         '</div><p class="conclu-c">Envoyez vos offres rapidement. Gardez le contact avec vos clients.</p></div></div></div></section>', 'fin du fil')

    # 6. Calculette : le tarif annuel dit, le bouton d'essai dans le bilan. Xavier, 2026-12-04 au soir : titre plus explicite,
    # « Calculez le gain », et les heures montrées comme un calcul (offres × minutes), que vente.js remplit.
    p.un('<h2>Faites le compte avec vos chiffres.</h2>', '<h2>Ce que Dicta vous fait gagner.</h2>')
    p.un('<p class="reg-titre">Et pour votre entreprise&nbsp;?</p>', '<p class="reg-titre">Calculez le gain pour votre entreprise.</p>')
    p.un('<p class="kpi-s">Chaque mois, soit <b><span data-v-out="temps-fr">700&nbsp;francs</span></b> de votre temps.</p>',
         '<p class="kpi-s">Chaque mois&nbsp;: <span data-v-out="offres">20</span>&nbsp;offres × <span data-v-out="minutes">30&nbsp;min</span> gagnées sur chacune, '
         'soit <b><span data-v-out="temps-fr">700&nbsp;francs</span></b> de votre temps.</p>')
    p.un('<p class="bilan-prix">Chaque mois, dès <span data-v-out="abo">39</span>&nbsp;francs.</p>',
         '<p class="bilan-prix">Chaque mois, dès <span data-v-out="abo">39</span>&nbsp;francs avec l\'abonnement annuel.</p>'
         '<button type="button" class="btn clair-c bilan-essai" data-essai><span class="mic" aria-hidden="true">' + mic + '</span>' + LIBELLE + '</button>')

    # 7. « Ce que Dicta fait pour vous » part (Xavier : « c'est déjà donné, donc ça sert à rien de le remettre »).
    p.section('produit', '')

    # 8. Personnalisation : titre de Chat, vignettes des vrais modèles, sans la phrase « Touchez un modèle… » (Xavier).
    p.un('<h2>Une offre à votre image</h2></div><p class="chapo">Personnalisez vos offres&nbsp;: votre logo, votre couleur, votre modèle. Vos factures les reprennent.</p>',
         '<h2>Vos offres avec votre identité.</h2></div><p class="chapo">Retrouvez votre logo, vos couleurs et votre identité visuelle sur chacune de vos offres et factures.</p>')
    p.re(r'<p class="note">Touchez un modèle ou une couleur' + NB + r': l(?:&#x27;|\')offre change\.</p>', '', 'phrase « Touchez un modèle »')
    p.re(r'<button type="button" data-m="([a-z]+)" aria-pressed="(true|false)">([^<]+)</button>',
         r'<button type="button" data-m="\1" aria-pressed="\2"><img src="/img/presentation/\1.jpg" alt="" width="560" height="792" loading="lazy"><span>\3</span></button>',
         'boutons de modèle', 12)

    # 9. Suisse : titre de Chat, arguments raccourcis par Xavier (2026-12-04), la carte d'origine, le contact humain.
    p.un('<h2>Votre voix, vos prix, vos clients&nbsp;: traités et stockés en Suisse.</h2>', '<h2>Votre voix, vos prix, vos clients&nbsp;: tout reste en Suisse.</h2>')
    p.un('<p class="chapo seule rv">Dicta est l&#x27;une des seules applications de ce genre dont l&#x27;IA tourne en Suisse.</p>',
         '<p class="chapo seule rv">De votre dictée à votre offre, vos données sont traitées et hébergées en Suisse.</p>')
    p.un('<b>Hébergée en Suisse</b><p>Vos offres, vos clients et vos prix sont stockés dans des centres de données en Suisse.</p>',
         '<b>Hébergement suisse</b><p>Chez Infomaniak.</p>')
    # Infomaniak est dit dans l'argument : la ligne sous la carte part (Xavier, 2026-12-04).
    p.re(r'<p class="legende hote-f">Hébergeur' + NB + r': Infomaniak, entreprise suisse\.</p>', '', 'ligne de l\'hébergeur sous la carte')
    p.un('<b>L&#x27;IA tourne sur des serveurs en Suisse</b><p>Votre voix est transcrite et l&#x27;offre rédigée sur des serveurs en Suisse.</p>',
         '<b>Intelligence artificielle en Suisse</b><p>Traitement de vos dictées en Suisse.</p>')
    p.un('<b>Aucun entraînement de l&#x27;IA sur vos dictées</b><p>Vos dictées ne sont ni conservées ni utilisées pour entraîner des modèles.</p>',
         "<b>Vos dictées restent privées</b><p>Aucun entraînement de l'IA sur vos dictées.</p>")
    p.un('<b>Conçue en Suisse, dans le Jura</b><p>Dicta est pensée et développée à Delémont par Xavier Freléchoz, XtraDev.</p></li></ul>',
         '<b>Développée dans le Jura</b><p>À Delémont, par XtraDev.</p></li></ul>'
         '<p class="humain-c"><b>Une entreprise suisse, un interlocuteur direct.</b>Dicta est développée par Xavier Freléchoz, XtraDev, à Delémont.</p>')

    # 10. Abonnements : textes de Chat, phrases des formules par Xavier (2026-12-04), une liste commune sous les cartes.
    p.un('<p class="chapo">Toutes les fonctionnalités, sans carte bancaire pour commencer.</p>', '<p class="chapo">Découvrez Dicta avec toutes ses fonctionnalités, sans carte bancaire.</p>')
    p.un("Satisfait ou remboursé pendant 30&nbsp;jours après la souscription, au mois comme à l'année.", '30&nbsp;jours satisfait ou remboursé après votre premier abonnement.')
    p.un("À l'année · Économisez plus de&nbsp;10&nbsp;%", "À l'année · Plus de&nbsp;10&nbsp;% d'économie")
    p.un('<p class="pour">Pour une gestion individuelle de vos offres.</p>', '<p class="pour">Une personne pour gérer vos offres.</p>')
    p.un('<p class="pour">Pour créer et gérer vos offres à plusieurs.</p>', '<p class="pour">Gérez vos offres à plusieurs.</p>')
    p.un('<p class="pour">Pour aller plus loin, au rythme de votre entreprise.</p>', '<p class="pour">Dicta s\'adapte à vos besoins.</p>')
    p.un('<span class="mesure-x">Une offre adaptée à votre activité.</span>', '<span class="mesure-x">Un abonnement adapté à votre activité.</span>')
    p.un("<span>Volume d'offres adapté</span>", "<span>Nombre d'offres adapté</span>")
    p.re(r'<p class="compris-f">Tout est inclus</p>\s*<ul class="inclus">.*?</ul>', '', 'listes « Tout est inclus »', 3)
    commun = ("Dictées jusqu'à 30&nbsp;minutes", 'Offres PDF avec votre en-tête', 'Rappels et relances', 'Facturation avec QR-facture', 'Données hébergées en Suisse', 'Assistance par e-mail')
    p.re(r'(</article>\s*</div>)(\s*<p class="note">Prix en francs suisses)',
         r'\1<div class="commun-c"><h3>Toutes les fonctionnalités comprises dans chaque abonnement.</h3><ul class="inclus">'
         + ''.join('<li>' + coche.replace('\\', '\\\\') + '<span>' + x + '</span></li>' for x in commun) + r'</ul></div>\2', 'fin des cartes de tarif')

    # 11. Questions : titre à gauche, questions à droite, une seule réponse ouverte ; l'encadré de contact part dans le
    # bloc final (Xavier : « on regroupe les deux invitations au contact dans une seule section »).
    p.un('<div class="tete"><h2>Vos questions, avant de commencer.</h2></div> <div class="faq-zone">', '<div class="faq-zone faq-c"><h2 class="faq-t">Vos questions.</h2>')
    p.un("Dicta marche aussi sur l'ordinateur.", 'Dicta fonctionne aussi sur ordinateur.')
    p.re(r'<details class="q-f"', '<details class="q-f" name="faq"', 'questions', 8)
    p.re(r'<aside class="faq-appel">.*?</aside>', '', 'encadré de contact de la FAQ')

    # 12. L'invitation et le contact en un bloc (capture de Xavier) : l'essai, puis deux boutons qui déplient le vrai
    # formulaire sur l'onglet voulu.
    agenda = p.extrait(r'(<div class="carte-form agenda" id="agenda">.*?<p class="reponse ok" id="rdv-ok" role="status" hidden></p>\s*</div>)', 'formulaire de contact')
    p.section('appel',
              '<section id="appel" class="obs fin-c"><div class="in"><div class="fin-carte">'
              '<span class="fin-ico">' + mic + '</span>'
              '<h2>Votre prochaine offre commence par votre voix.</h2><p class="fin-chapo">Découvrez Dicta avec votre propre dictée.</p>'
              '<button type="button" class="btn clair-c" data-essai>' + LIBELLE + '</button>' + SANS_COMPTE +
              '<div class="fin-contact"><p>Vous souhaitez en discuter avant de commencer&nbsp;?</p><div class="fin-voies">'
              '<button type="button" data-onglet-vers="question" aria-pressed="false">' + BULLE + '<span>Poser une question</span></button>'
              '<button type="button" data-onglet-vers="moment" aria-pressed="false">' + AGENDA + '<span>Réserver une démo</span></button></div>'
              '<div class="fin-form" hidden>' + agenda + '</div></div></div></div></section>')

    # 13. Pied de page : marque, trois groupes de liens.
    p.re(r'<footer><div class="in"><p>Dicta est développée à Delémont par Xavier Freléchoz, XtraDev\.</p>.*?</footer>',
         lambda m: '<footer class="pied-c"><div class="in"><div class="pied-marque">' + logo
         + '<p>Dicta vous rend du temps.</p><p>Développée à Delémont, en Suisse.</p></div>'
         '<nav aria-label="Navigation"><h3>Navigation</h3><a href="#fil">Comment ça marche</a><a href="#gain">Simulateur</a><a href="#tarifs">Tarifs</a><a href="#questions">FAQ</a></nav>'
         '<nav aria-label="Contact"><h3>Contact</h3><a href="#appel" data-onglet-vers="question">Poser une question</a><a href="#appel" data-onglet-vers="moment">Réserver une démonstration</a>'
         + (ENTRER % ('', '')) + '</nav>'
         '<nav aria-label="Informations légales"><h3>Informations légales</h3><a href="/mentions-legales">Mentions légales</a><a href="/protection-des-donnees">Protection des données</a><a href="/conditions">Conditions</a></nav>'
         '<p class="pied-bas">Dicta est développée par Xavier Freléchoz, XtraDev.</p></div></footer>', 'pied de page')

    # 14. Barre du bas : le sous-texte sous le bouton d'essai.
    p.re(r'(<div class="pouce">.*?)<span class="libelle-essai">Dicter ma première offre</span>',
         r'\1<span class="pile-c"><span class="libelle-essai">Dicter ma première offre</span><small>Gratuit · Sans compte</small></span>', 'barre du bas')

    for parti in ('id="produit"', 'faq-appel', 'Touchez un modèle', 'compris-f', '{{ intro }}'):
        if parti in p.t:
            refus('« %s » est encore dans la page.' % parti)
    return p.t


def metier(js):
    """metier.js réécrit le fil et les études par métier au chargement : les textes de la couche y entrent aussi."""
    for expr, neuf in (
            (r"finTexte\(\$\('\.gain-f', et\[0\]\), .*?\);", "finTexte($('.gain-f', et[0]), 'Votre offre prend forme.');"),
            (r"texte\(\$\('\.chapo', fil\), 'Mardi après-midi, chez ' \+", "texte($('.chapo', fil), 'Mardi après-midi chez ' +"),
            (r"finTexte\(\$\('\.quand', et\[0\]\), 'Mardi, 16 h 40, chez ' \+", "finTexte($('.quand', et[0]), 'Mardi à 16 h 40, chez ' +"),
            (r"texte\(\$\('h3 \+ p', et\[0\]\), w\.Groupe \+ ', comme à un collègue\.'\);", "texte($('h3 + p', et[0]), 'Comme à un collègue, ' + w.groupe + '.');"),
            (r"finTexte\(\$\('\.quand', et\[1\]\), 'Mardi, 16 h 45, ' \+ w\.vehicule\);", "finTexte($('.quand', et[1]), 'Mardi à 16 h 45, ' + w.vehicule);"),
            (r"texte\(\$\('h3 \+ p', et\[2\]\), .*?\);", "texte($('h3 + p', et[2]), 'Dicta vous rappelle les offres en attente et prépare votre message de relance.');"),
            (r"texte\(\$\('h3 \+ p', et\[3\]\), .*?\);", "texte($('h3 + p', et[3]), m.client + ' accepte. Vous créez votre facture directement depuis l\\'offre.');"),
            # La bande, le menu et le pied de page disent « Comment ça marche » (Xavier, 2026-12-04 : « la navigation, elle
            # soit à jour en rapport avec le menu ») : plus aucun lien du fil ne suit le métier.
            (r"\s*var lien = \$\('\.bande nav a\[href=\"#fil\"\]'\); if \(lien\) \{ texte\(lien, .*?\); \}", ''),
            # Le bandeau des études. Le mot reste celui du groupe, « artisan » ou « prestataire », jamais le métier
            # (Xavier, 2026-12-04 : « quand il y a une petite critique […] tu mets toujours le groupe »).
            (r"var etudes = \$\$\('#clients \.etude-f > p:nth-child\(2\)'\);", "var etudes = $$('#clients .chiffres-c > div > p:nth-child(2)');")):
        js, n = re.subn(expr, neuf if callable(neuf) else (lambda m, s=neuf: s), js)
        if n != 1:
            refus('metier.js, %s trouvé %d fois.' % (expr[:40], n))
    return js
