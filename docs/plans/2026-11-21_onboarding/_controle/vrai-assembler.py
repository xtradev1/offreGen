# -*- coding: utf-8 -*-
"""Assemble MAQUETTE-parcours-commercial.html à partir des écrans de la vraie application capturés par vrai-capturer.js.
Chaque écran garde son HTML et la feuille de style de la branche ; les scripts de l'application sont retirés (sauf
l'animation de la bienvenue et la calculette), la colle (vrai-colle.js) relie les écrans et pose les textes du lot 14.
Usage : python vrai-assembler.py <dossier des captures>   (puis l'injecteur du kit sur la page produite)"""
import json, pathlib, re, shutil, sys

ICI = pathlib.Path(__file__).resolve().parent
CHANTIER = ICI.parent
PUBLIC = CHANTIER.parents[2] / 'public'
CAPT = pathlib.Path(sys.argv[1])
SORTIE = CHANTIER / 'MAQUETTE-parcours-commercial.html'
APP = CHANTIER / 'MAQUETTE-parcours-commercial-app'
GARDER = ('animation-demo.js', 'calculette-gain.js')

# L'ordre du parcours, l'acte, qui tient le téléphone, et la note à côté.
PARCOURS = [
    ('courriel-acces', 1, 'Nina, sa messagerie', "Tu viens d'ajouter Nina à l'équipe. Elle reçoit ce courriel. Touche le bouton."),
    ('a1', 1, 'Nina', "Elle crée son mot de passe. Le code du téléphone s'installera à sa connexion suivante."),
    ('b1', 1, 'Nina', "La bienvenue redessinée d'après ta maquette du 06.12, sans le menu du bas. Touche « Découvrir mon rôle »."),
    ('b2', 1, 'Nina', "L'animation d'un rendez-vous, gardée. Étiquette et bouton à l'image des autres écrans : « Votre rôle », « Voir les arguments »."),
    ('b3', 1, 'Nina', "Tes trois raisons, tes deux arguments pour rassurer, le conseil terrain. Touche « Découvrir les tarifs »."),
    ('b4', 1, 'Nina', "Les tarifs : prix de lancement sans prix barré, prix à l'année, « 50 premiers clients ». Puis le calculateur : bouge les curseurs. Touche « Passer à la pratique »."),
    ('b5', 1, 'Nina', "« À vous de jouer » et les quatre étapes de l'entraînement. Touche « Commencer l'entraînement »."),
    ('g1', 1, 'Nina, guidée', "Le guide : un anneau, une bulle, un geste. Touche ce que l'anneau entoure."),
    ('g2', 1, 'Nina, guidée', "Ses clients : les filtres « En attente » et « Comptes gratuits », le bouton « Nouveau compte gratuit »."),
    ('g3', 1, 'Nina, guidée', "Le compte d'entraînement : le même formulaire qu'au rendez-vous. Touche « Peintre »."),
    ('g4', 1, 'Nina, guidée', "Touche « Préparer le compte »."),
    ('g5', 1, 'Nina, guidée', "Au rendez-vous, c'est le client qui scanne. Pour s'entraîner, Nina ouvre le compte sur son téléphone. La bulle passe sous le bouton : le code reste visible."),
    ('g6', 1, 'Nina, à la place du client', "Elle voit ce que verra son client : « Compte gratuit · entraînement ». Touche le micro."),
    ('g7', 1, 'Nina, à la place du client', "Les trois conseils de la première dictée."),
    ('g8', 1, 'Nina, à la place du client', "La dictée tourne. Touche « Terminer »."),
    ('g9', 1, 'Nina, à la place du client', "L'offre se prépare."),
    ('g10', 1, 'Nina, à la place du client', "L'offre est prête. Touche « Revenir à mon espace »."),
    ('g11', 1, 'Nina', "Fin du guide. La carte rappelle les gestes du rendez-vous avec les nouveaux mots. Touche « Plus »."),
    ('p1', 2, 'Nina, la veille du rendez-vous', "« Plus » du commercial : « Votre prénom », obligatoire, que ses clients lisent quand ils demandent un appel. Touche « Aide à la vente »."),
    ('p2', 2, 'Nina', "L'aide à la vente, en compte gratuit : « Le rendez-vous », « Conclure » (« Voir les formules »), les objections avec le prix à l'année et « Et après le lancement ? ». Ouvre aussi « Ce que le client y gagne »."),
    ('p3', 2, 'Nina', "« Vos questions » : compte gratuit, 5 offres, ce qui se passe après. Puis « Écran suivant », à droite."),
    ('c0', 3, 'Nina, chez Luc Morelet, peintre', "Au rendez-vous. Touche « Nouveau compte gratuit »."),
    ('c1', 3, 'Nina', "Un métier, le nom si elle le connaît. Touche « Préparer le compte »."),
    ('c2', 3, 'Nina', "Luc scanne ce code avec son téléphone. Touche le code QR."),
    ('k1', 3, 'Luc, sur son téléphone', "Un champ, un bouton. Il sait que Nina le recontactera."),
    ('k2', 3, 'Luc', "Ses offres, vides. Touche le micro."),
    ('k3', 3, 'Luc', "Les trois conseils, une seule fois."),
    ('k4', 3, 'Luc', "Il dicte une pièce du chantier. Touche « Terminer »."),
    ('k5', 3, 'Luc ; Nina montre une offre de son espace', "Pendant l'attente, Nina montre une offre de son propre espace et son PDF."),
    ('k6', 3, 'Luc et Nina', "Ils relisent l'offre. Nina montre « Voir les formules » en haut. Touche « Offres »."),
    ('k7', 3, 'Luc', "Fin du rendez-vous : 4 offres restent. Puis « Écran suivant »."),
    ('courriel-offre', 4, 'Luc, le soir, sa messagerie', "Le courriel part quand sa première offre est prête. Touche le bouton."),
    ('m2', 4, 'Luc', "Un seul champ, puis son offre."),
    ('o1', 4, 'Luc', "Il veut l'envoyer à Madame Rochat. Touche « Envoyer »."),
    ('o2', 4, 'Luc', "Sans son entreprise, rien ne part."),
    ('e1', 4, 'Luc', "Le registre du commerce, en direct. Son entreprise n'y est pas : touche « Elle n'est pas au registre »."),
    ('e1b', 4, 'Luc', "Il tape son nom et son adresse."),
    ('e2', 4, 'Luc', "Pour le joindre, et la TVA en pastilles."),
    ('e3', 4, 'Luc', "Son logo, facultatif."),
    ('e4', 4, 'Luc', "Le modèle et la couleur."),
    ('e5', 4, 'Luc', "Son catalogue, facultatif."),
    ('e6', 4, 'Luc', "L'offre porte son entreprise et peut partir. Touche « Envoyer »."),
    ('s1', 5, 'Nina, le lendemain', "Son suivi : « Comptes en attente », « Comptes gratuits ». Touche la ligne de Luc."),
    ('s2', 5, 'Nina', "La fiche de Luc : jamais le contenu d'une offre. Puis « Écran suivant »."),
    ('d5', 6, 'Luc, trois semaines plus tard', "Sa 5e offre est prête. Touche « Voir les formules »."),
    ('f1', 6, 'Luc', "Les formules, cartes à l'image de l'accueil. Luc pourrait choisir Solo ; il veut en parler : touche « Réserver un appel »."),
    ('ap1', 6, 'Luc', "La demande va à Nina, qui suit son compte."),
    ('ap2', 6, 'Luc', "C'est noté. Puis « Écran suivant »."),
    ('courriel-appel', 6, 'Nina, sa messagerie', "Le courriel que reçoit Nina : « Compte gratuit, 5 offres dictées »."),
    ('r1', 6, 'Nina', "Fin du parcours : Luc est sous « À rappeler ». « Recommencer » remet tout à zéro."),
]

ecrans = {e['id']: e for e in json.loads((CAPT / 'ecrans.json').read_text(encoding='utf-8'))}
if APP.exists():
    shutil.rmtree(APP)
(APP / 'ecrans').mkdir(parents=True)
actifs = set()


def actif(m):
    chemin = m.group(2).split('?')[0]
    if re.match(r'(css|js|img|fonts|video)/', chemin) and (PUBLIC / chemin).is_file():
        actifs.add(chemin)
        return m.group(1) + '../' + chemin
    # Une adresse de page garde sa valeur : le guide et la colle trouvent leurs cibles par elle ; la colle bloque la navigation.
    return m.group(0)


def traiter(html, e, courriel):
    # Les scripts de l'application partent, sauf ceux qui font vivre un écran sans rien envoyer.
    def script(m):
        src = re.search(r'src="([^"]+)"', m.group(0))
        if src and src.group(1).split('?')[0].endswith(GARDER):
            return m.group(0)
        return ''
    html = re.sub(r'<script\b[^>]*>.*?</script>', script, html, flags=re.S)
    html = re.sub(r'<link[^>]+rel="(manifest|preload|modulepreload|icon|apple-touch-icon)"[^>]*>', '', html)
    # Les courriels appellent leurs images par l'adresse complète du site local.
    html = re.sub(r'((?:href|src)=")https?://localhost:\d+/((?:img|css|fonts)/[^"]*)', actif, html)
    if not courriel:
        html = re.sub(r'((?:href|src)=")/([^"]*)', actif, html)
        html = re.sub(r'(url\([\'"]?)/([^)\'"]+)', actif, html)
    tete = '<link rel="stylesheet" href="../colle.css">'
    corps = ('<script>window.ECRAN=%s;</script><script src="../textes.js"></script><script src="../colle.js"></script>'
             % json.dumps({'id': e['id'], 'clic': e.get('clic'), 'auto': e.get('auto'), 'defile': e.get('defile') or 0}, ensure_ascii=False))
    if courriel:
        bandeau = '<div class="mq-mail-tete"><span>De : Dicta</span><b>%s</b></div>' % (e.get('objet') or '')
        html = re.sub(r'(<body[^>]*>)', lambda m: m.group(1) + bandeau, html, count=1) if '<body' in html else bandeau + html
    html = html.replace('</head>', tete + '</head>', 1) if '</head>' in html else tete + html
    return html.replace('</body>', corps + '</body>', 1) if '</body>' in html else html + corps


meta = []
for id_, acte, qui, note in PARCOURS:
    e = ecrans[id_]
    courriel = bool(e.get('courriel'))
    html = (CAPT / (id_ + '.html')).read_text(encoding='utf-8')
    (APP / 'ecrans' / (id_ + '.html')).write_text(traiter(html, e, courriel), encoding='utf-8')
    meta.append({'id': id_, 'acte': acte, 'qui': qui, 'note': note, 'geste': bool(e.get('clic')) or bool(e.get('auto'))})

# Les fichiers de la branche que les écrans appellent, et les polices et images que les feuilles appellent.
a_faire = sorted(actifs)
while a_faire:
    chemin = a_faire.pop()
    cible = APP / chemin
    cible.parent.mkdir(parents=True, exist_ok=True)
    if chemin.endswith('.css'):
        css = (PUBLIC / chemin).read_text(encoding='utf-8')
        for ref in re.findall(r'url\([\'"]?/([^)\'"?#]+)', css):
            if (PUBLIC / ref).is_file() and ref not in actifs:
                actifs.add(ref); a_faire.append(ref)
        css = re.sub(r'(url\([\'"]?)/', lambda m: m.group(1) + '../', css)
        cible.write_text(css, encoding='utf-8')
    else:
        shutil.copyfile(PUBLIC / chemin, cible)
shutil.copyfile(ICI / 'vrai-colle.js', APP / 'colle.js')
shutil.copyfile(ICI / 'vrai-colle.css', APP / 'colle.css')
shutil.copyfile(ICI / 'vrai-textes.js', APP / 'textes.js')

page = (ICI / 'vrai-page.html').read_text(encoding='utf-8')
page = page.replace('/*PARCOURS*/', json.dumps(meta, ensure_ascii=False))
SORTIE.write_text(page, encoding='utf-8', newline='\n')
poids = sum(f.stat().st_size for f in APP.rglob('*') if f.is_file())
print(SORTIE.name, len(meta), 'écrans,', len(actifs), 'fichiers de la branche,', poids // 1024, 'Ko')
