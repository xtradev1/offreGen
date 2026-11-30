# -*- coding: utf-8 -*-
"""Assemble MAQUETTE-compte-gratuit.html (chantier onboarding, 2026-11-28) : le compte gratuit ouvert par un commercial.
Version d'après les réponses G-1 à G-8 de Xavier : elles s'affichent comme réglées, quatre choix restent (H-1 à H-4).
Les textes proposés vivent ici, une seule fois : ils servent à la page et aux captures « après »
(_controle/compte-gratuit-captures.js lit compte-gratuit-retouches.json, écrit par ce script).

Usage : python3 _controle/compte-gratuit-assembler.py, puis les captures, puis l'injecteur du kit de maquette.
Ne pas éditer la page à la main."""
import json
import pathlib

ICI = pathlib.Path(__file__).resolve().parent
PAGE = ICI.parent / 'MAQUETTE-compte-gratuit.html'

# ---------- Les textes proposés (relus par relecteur-xtradev ; la copie à coder est TEXTES-compte-gratuit.md) ----------
A_TEXTE = "<b>Votre compte gratuit vous attend.</b> Un catalogue et deux offres d'exemple (peintre) s'y trouvent déjà. Vous avez 5&nbsp;offres gratuites à dicter, sans carte bancaire."
A_AIDE = "C'est l'adresse de votre compte. Vous y recevez un lien pour choisir votre mot de passe. Nina Rey, qui vous a présenté Dicta, reçoit aussi cette adresse pour vous recontacter."
A_BOUTON = "Créer mon compte gratuit"
A_ACCEPTE = "En créant votre compte, vous acceptez les <a href=\"/conditions\">conditions d'utilisation</a> et confirmez avoir lu la page <a href=\"/protection-des-donnees\">Protection des données</a>."
C_RUBAN = "<b>Compte gratuit</b> · 5&nbsp;offres restantes"
C_BOUTON = "Voir les formules"
D_CARTE = "<h2>Vous avez utilisé vos 5 offres gratuites</h2><p>Elles restent dans votre compte&nbsp;: vous pouvez toujours les corriger et les envoyer. Pour continuer à dicter vos offres comme jusqu'ici, choisissez votre formule.</p>"
D_SUITE = "<div class=\"card\"><h6>Dicta Solo</h6><p>20&nbsp;offres par mois<br><b>CHF&nbsp;44 par mois</b> au lieu de CHF&nbsp;55</p><a class=\"btn primary\" href=\"#\">Choisir Solo</a></div><div class=\"card\"><h6>Dicta Équipe</h6><p>100&nbsp;offres par mois, pour 3&nbsp;personnes<br><b>CHF&nbsp;88 par mois</b> au lieu de CHF&nbsp;110</p><a class=\"btn primary\" href=\"#\">Choisir Équipe</a></div><p class=\"muted\">Prix de lancement, réservé aux 50&nbsp;premiers abonnés. Vous le gardez tant que vous restez abonné. Au mois, sans engagement.</p>"
E_TITRE = "Nouveau compte gratuit"
E_CHAMP = "Courriel du client <span class=\"facultatif\">facultatif</span>"
E_AIDE = "Laissé vide&nbsp;: votre client le tape en créant son compte."
E_BOUTON = "Préparer le compte"
F_SOUS = "Compte gratuit · Peintre"
F_TEXTE = "Faites scanner ce code avec l'appareil photo du téléphone de votre client. Il est valable 1&nbsp;heure et sert une seule fois. C'est votre client qui crée son compte, sur son téléphone."

# Retouches des vrais écrans pour les captures « après » : [sélecteur, html ou null, rang, mode].
RETOUCHES = {
    'e': [['.admin-tete h1', E_TITRE], ['label[for="courriel"]', E_CHAMP], ['#courriel + small', E_AIDE],
          ['.actionbar button', E_BOUTON], ['button.pc-seul', E_BOUTON]],
    'f': [['.admin-tete p', F_SOUS], ['.carte-admin > p', F_TEXTE], ['.carte-admin > p.muted', None]],
    'a': [['main.screen > p', A_TEXTE], ['#courriel + small', A_AIDE], ['.actionbar button', A_BOUTON],
          ['form#demo', '<p class="muted"><small>' + A_ACCEPTE + '</small></p>', 0, 'apres']],
    'c': [['.ruban-demo span', C_RUBAN], ['.ruban-demo a.btn', C_BOUTON], ['p.muted.ent', None], ['p.muted.ent', None]],
    'd': [['.card', D_CARTE], ['.card', D_SUITE, 0, 'apres'], ['.actionbar a.btn.primary', None]],
}
(ICI / 'compte-gratuit-retouches.json').write_text(json.dumps(RETOUCHES, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')


def paire(lettre, alt_avant, alt_apres, legende_avant, legende_apres):
    return ('<div class="mk-compare">'
            '<figure><img src="MAQUETTE-compte-gratuit-img/%s-avant.jpg" alt="%s" width="390"><figcaption>Aujourd\'hui : %s</figcaption></figure>'
            '<figure><img src="MAQUETTE-compte-gratuit-img/%s-apres.jpg" alt="%s" width="390"><figcaption>Proposé : %s</figcaption></figure>'
            '</div>') % (lettre, alt_avant, legende_avant, lettre, alt_apres, legende_apres)


def decision(code, question, reco, choix):
    boutons = ''.join('<button type="button" data-r="%s">%s</button>' % (r, t) for r, t in choix)
    return ('<article class="decision" data-code="%s">\n  <header><span class="code">%s</span></header>\n'
            '  <p class="question">%s</p>\n  <p class="reco"><b>Ma recommandation</b> %s</p>\n'
            '  <div class="choix" role="group" aria-label="Réponse %s">%s</div>\n'
            '  <textarea rows="1" placeholder="Commentaire" aria-label="Commentaire %s"></textarea>\n</article>\n') % (code, code, question, reco, code, boutons, code)


def reglee(code, question, reponse):
    return ('<article class="decision reglee" data-code="%s">\n  <header><span class="code">%s</span></header>\n'
            '  <p class="question">%s</p>\n  <p class="regle"><b>Réglé le 28.11 :</b> %s</p>\n</article>\n') % (code, code, question, reponse)


VALIDER = [('Valider', 'Valider'), ('Pas valider', 'Pas valider (commentaire)')]

PAIRES = {
    'E': paire('e', 'Écran actuel du commercial, Nouvelle démo', 'Écran proposé, Nouveau compte gratuit',
               '« Nouvelle démo », bouton « Créer la démo ».', 'le commercial prépare le compte, il ne le crée pas.'),
    'F': paire('f', 'Écran actuel du code QR de la démo', 'Écran proposé du code QR du compte gratuit',
               'un lien permet au commercial d\'ouvrir la démo sur son propre appareil.', 'ce lien disparaît pour un client. Il reste pour la démo d\'entraînement du commercial.'),
    'A': paire('a', 'Écran actuel du client, Votre démo est prête', 'Écran proposé du client, Votre compte gratuit vous attend',
               'un champ, un bouton. Ni conditions, ni protection des données.', 'toujours un champ et un bouton. Les deux liens légaux sous le champ.'),
    'C': paire('c', 'Haut de l\'application aujourd\'hui, ruban Démo, 7 jours restants', 'Haut de l\'application proposé, ruban Compte gratuit, 5 offres restantes',
               'le ruban compte des jours et pousse vers l\'essai.', 'le ruban compte des offres : 5, puis 4, 3, 2, « 1 offre restante ».'),
    'D': paire('d', 'Écran actuel, Votre démo est terminée', 'Écran proposé, Vous avez utilisé vos 5 offres gratuites',
               'les offres sont supprimées 30 jours plus tard.', 'les offres restent, chaque formule a son bouton.'),
}

DECISIONS = {
    'G-1': reglee('G-1', 'L\'écran où ton client crée son compte :', 'A. Le courriel seul, le mot de passe par le lien reçu.'),
    'G-2': reglee('G-2', 'Le commercial « prépare » le compte, le client le crée :', 'validé.'),
    'G-3': reglee('G-3', 'Le courriel de confirmation :', 'validé. La phrase sur la première offre en est retirée (ta remarque de G-4).'),
    'G-4': reglee('G-4', 'Le ruban du compte gratuit :', 'validé, avec ta remarque : « on peut faire plutôt 5 gratuit et c\'est tout ». Le ruban part de « 5 offres restantes ».'),
    'G-5': reglee('G-5', 'Quand les 5 offres sont utilisées :', 'ni A ni B. « Non, il y aura le paiement, au pire ce sera un QR code, il faut améliorer les textes. » L\'écran est refait ci-dessus pour un client qui peut payer (H-1).'),
    'G-6': reglee('G-6', 'Combien de temps garder un compte gratuit qui ne sert plus :', 'A. Supprimé après 12 mois sans connexion, prévenu par courriel 30 jours avant ; jamais confirmé : 30 jours.'),
    'G-7': reglee('G-7', 'Relancer par courriel le client qui a un compte gratuit :', 'A. Aucune relance automatique, le commercial relance.'),
    'G-8': reglee('G-8', 'Les offres et les prix d\'exemple :', 'A. Effacés à l\'abonnement, avec l\'écran actuel.'),
    'H-1': decision('H-1', 'L\'écran de fin, refait :',
                    'Valider. Le titre dit ce qui s\'est passé, la première phrase rassure sur les offres faites, les deux formules et le prix de lancement sont sur l\'écran. <b>Ce que ça coûte</b> « Choisir Solo » et « Choisir Équipe » n\'apparaîtront que le jour où le paiement est codé : d\'ici là, l\'écran montre les formules et « Demander un appel ».', VALIDER),
    'H-2': decision('H-2', 'Ce que donne un code de réduction :',
                    'A. Un pourcentage et une durée couvrent tes cas : « 20 % pendant 3 mois », « 50 % tant qu\'il reste abonné », « un mois gratuit » (100 %, un mois). Un seul réglage à comprendre, une seule ligne sur la facture.',
                    [('A', 'A : un pourcentage, pendant un nombre de mois ou tant que l\'abonnement court'), ('B', 'B : un prix fixe en francs par mois'), ('C', 'C : les deux (commentaire)')]),
    'H-3': decision('H-3', 'Un code et le prix de lancement ensemble :',
                    'A. « 20 % de moins » se comprend sur le prix que le client paie. <b>Ce que ça coûte</b> Les rabais s\'empilent : 20 % sur CHF 44 donne CHF 35.20. C\'est toi qui fixes le pourcentage, en le sachant.',
                    [('A', 'A : le code s\'applique au prix payé (44 pour les 50 premiers)'), ('B', 'B : le code s\'applique au prix plein, le client garde le meilleur des deux'), ('C', 'C : autre (commentaire)')]),
    'H-4': decision('H-4', 'Qui donne les codes :',
                    'A. Un code distribué par un commercial change sa commission et ouvre la porte aux échanges de codes, que le chantier des commerciaux doit déjà repérer.',
                    [('A', 'A : toi seul ; les commerciaux gardent leur code de parrainage'), ('B', 'B : un commercial peut donner un code que tu as créé pour lui'), ('C', 'C : autre (commentaire)')]),
}

gabarit = (ICI / 'compte-gratuit-gabarit.html').read_text(encoding='utf-8')
for cle, bloc in PAIRES.items():
    assert gabarit.count('@@PAIRE-%s@@' % cle) == 1, cle
    gabarit = gabarit.replace('@@PAIRE-%s@@' % cle, bloc)
for cle, bloc in DECISIONS.items():
    assert gabarit.count('@@%s@@' % cle) == 1, cle
    gabarit = gabarit.replace('@@%s@@' % cle, bloc)
assert '@@' not in gabarit, gabarit[gabarit.index('@@'):gabarit.index('@@') + 40]
PAGE.write_text(gabarit, encoding='utf-8')
print('page écrite :', PAGE.name, len(gabarit.encode('utf-8')), 'octets ;', sum('reglee' not in b for b in DECISIONS.values()), 'choix ouverts sur', len(DECISIONS))
