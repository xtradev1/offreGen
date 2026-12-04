# -*- coding: utf-8 -*-
"""Assemble MAQUETTE-arrivee-commercial-v2.html : le gabarit de la page, les textes neufs, et l'animation
de l'application (feuille, script et gabarit Twig rendu à plat). À lancer dans WSL, puis injecter le kit."""
import json
import pathlib
import re
import sys

R = pathlib.Path.home() / 'offreGen-onboarding'
ICI = pathlib.Path(__file__).resolve().parent
SORTIE = R / 'docs/plans/2026-11-21_onboarding/MAQUETTE-arrivee-commercial-v2.html'

O = lambda x: '<span class="ouvert">%s</span>' % x
T = {
    'a.chapeau': "Parlez de son temps et de son argent. Chaque gain se montre pendant la démo.",
    'a.1.t': "Du temps", 'a.1.x': "Il dicte pendant la visite. Dicta rédige l'offre en quelques minutes, avec les prix de son catalogue.",
    'a.2.t': "Des offres en plus", 'a.2.x': "Une offre vite faite peut partir le jour de la visite. Si des visites restent sans offre faute de temps, elles peuvent en recevoir une. Chaque offre envoyée est une chance de vendre.",
    'a.3.t': "De l'argent", 'a.3.x': "Le temps qu'il passe à rédiger ses offres, il ne le facture à personne. Comptez avec lui ce que vaut le temps gagné, à son tarif horaire.",
    'a.4.t': "Des prix contrôlés", 'a.4.x': "Dicta compare chaque prix dicté à son catalogue et lui montre l'écart avant l'envoi.",
    'a.5.t': "De la confiance", 'a.5.x': "L'offre part en PDF à son en-tête, avec son logo. Sa voix et ses données sont traitées et stockées en Suisse, chez Infomaniak.",
    'a.note': "Les phrases à dire et la calculette sont dans l'aide à la vente.",
    'b.lancement': "CHF 44 au lieu de CHF 55, CHF 88 au lieu de CHF 110, pour les 50 premiers abonnés. Le client garde ce prix tant qu'il reste abonné.",
    'b.dire': "44 francs par mois, c'est moins qu'une heure de régie.",
    'c.offres': "Ses offres par mois", 'c.minutes': "Minutes gagnées par offre", 'c.tarif': "Son tarif horaire",
    'c.temps': "Temps gagné par mois", 'c.valeur': "Ce que vaut ce temps",
    'c.note': "Demandez-lui ses chiffres. Ceux de départ sont un exemple.",
    'c.1.p': "Le minuteur de sa dictée, puis l'heure d'arrivée de l'offre.",
    'c.2.p': "Son offre du jour, prête avant la fin du rendez-vous.",
    'c.3.p': "La calculette, avec ses chiffres.",
    'c.4.p': "Dans son offre : le prix dicté à côté du prix du catalogue.",
    'c.5.p': "Le PDF de son offre et la page « Protection des données ».",
    'd.1': "Refaites le calcul avec ses chiffres, sur votre téléphone.",
    'd.2': "Annoncez le prix : CHF 44 par mois pour 20 offres.",
    'd.3': "Dites que c'est le prix de lancement, réservé aux 50 premiers abonnés, et qu'il le garde tant qu'il reste abonné.",
    'd.4': "Proposez-lui de continuer tout de suite, par le bouton « Passer à l'essai » de sa démo.",
    'd.5': "S'il veut réfléchir : sa démo reste ouverte 7 jours. Notez le jour où vous le rappelez.",
    'e.1': "CHF 44 par mois pour 20 offres. C'est le prix de lancement, au lieu de 55 : vous le gardez tant que vous restez abonné.",
    'e.2': "Comptons ensemble : vos offres par mois, le temps gagné sur chacune, votre tarif horaire. Une heure de régie suffit à payer le mois.",
    'e.3': "Votre démo reste ouverte 7 jours : dictez une vraie visite. Le prix de lancement est réservé aux 50 premiers abonnés.",
    'f.1': "Votre espace sert aux démonstrations : ses PDF portent la mention « Démonstration » et rien ne part à un client. Pour votre propre activité, ouvrez un compte à part.",
    'f.2': "CHF 44 par mois pour 20 offres, CHF 88 pour 100. Ce sont les prix de lancement, réservés aux 50 premiers abonnés.",
}
NOTES = {
    'RELECTEUR-A': "<b>Relecteur XtraDev</b> « À corriger » au premier tour : « ce temps » laissait compter toute la rédaction, alors que la calculette compte le temps gagné. Corrigé. Au choix : « Des prix vérifiés » à la place de « contrôlés ».",
    'RELECTEUR-D': "<b>Au choix, selon le relecteur</b> Répondre à « Je vais réfléchir » par la date de fin met de la pression : c'est honnête seulement si la date est arrêtée et tenue. « Une heure de régie suffit à payer le mois » vaut pour Solo, pas pour Équipe à 88 francs.",
}

page = (ICI / 'arrivee-v2-gabarit.html').read_text(encoding='utf-8')


def poser(m):
    if m.group(1) not in T:
        sys.exit('texte inconnu : ' + m.group(1))
    return T[m.group(1)]


page, n = re.subn(r'<!--T:([a-z0-9.]+)-->', poser, page)
for cle, note in NOTES.items():
    if page.count('<!--%s-->' % cle) != 1:
        sys.exit('note introuvable : ' + cle)
    page = page.replace('<!--%s-->' % cle, note)

# ---------- L'animation de l'application, rendue à plat ----------
textes = {t['id']: t['texte'] for t in json.loads((R / 'config/textes-onboarding.json').read_text(encoding='utf-8'))}
h = (R / 'templates/admin/_animation_demo.html.twig').read_text(encoding='utf-8')
h = re.sub(r'\{#.*?#\}\n?', '', h, flags=re.S)
h = re.sub(r"\{\{ fichier\('([^']+)'\) \}\}", lambda m: '../../../public' + m.group(1), h)
h, a = re.subn(r"\{% for n in 1\.\.4 %\}(.*?)\{% endfor %\}",
               lambda m: ''.join(m.group(1).replace("{{ texte('c.an.partie', {n: n, total: 4}) }}", textes['c.an.partie'].replace('{n}', str(i)).replace('{total}', '4')) for i in range(1, 5)), h)
etapes = re.search(r"public const ETAPES = \[(.*?)\];", (R / 'src/Http/Controleur/EnregistrementControleur.php').read_text(encoding='utf-8'), re.S)
libelles = [x.replace("\\'", "'") for x in re.findall(r"'((?:[^'\\]|\\.)*)'", etapes.group(1))]
h, b = re.subn(r"\{% for libelle in constant\([^)]*\) %\}(.*?)\{% endfor %\}",
               lambda m: ''.join(m.group(1).replace('{{ loop.index }}', str(i + 1)).replace('{{ libelle }}', l) for i, l in enumerate(libelles)), h)
dicte = textes['c.an.l3'].replace(' dicte ', ' <span data-v="1">dicte</span> ').replace(' vérifie ', ' <span data-v="2">vérifie</span> ').replace("l'envoie", 'l\'<span data-v="3">envoie</span>')
h, c = re.subn(r"\s*\{% set dicte %\}.*?\{% endset %\}\n", '\n', h, flags=re.S)
h = h.replace('{{ dicte }}', dicte)
h = re.sub(r"\{\{ texte\('([a-z0-9.]+)'\) \}\}", lambda m: textes[m.group(1)], h)
for cle, valeur in {'membre': 'Nina Rey', 'mois': 'Novembre', 'jour': '28.11.2026', 'jour_long': 'samedi 28 novembre'}.items():
    h = h.replace('{{ %s }}' % cle, valeur)
if (a, b, c) != (1, 1, 1) or '{{' in h or '{%' in h:
    sys.exit('gabarit de l\'animation mal rendu : %s %s' % ((a, b, c), re.findall(r'\{[{%].{0,40}', h)[:3]))
h = h.replace('<img ', '<img data-no-zoom ')
css = (R / 'public/css/animation-demo.css').read_text(encoding='utf-8')
js = (R / 'public/js/animation-demo.js').read_text(encoding='utf-8')
for marque, contenu in (('/*DX_CSS*/', css), ('<!--DX_HTML-->', h), ('/*DX_JS*/', js)):
    if page.count(marque) != 1:
        sys.exit('marque introuvable : ' + marque)
    page = page.replace(marque, contenu)
SORTIE.write_text(page, encoding='utf-8')
print(SORTIE.name, len(page.encode('utf-8')), 'octets ;', n, 'textes posés ; étapes :', libelles)
