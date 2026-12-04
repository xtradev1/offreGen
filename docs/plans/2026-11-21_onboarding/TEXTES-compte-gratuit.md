# Textes du compte gratuit ouvert par un commercial (lot 13)

Arrêtés le 2026-11-28 après les réponses G-1 à G-8 de Xavier, relus par le relecteur XtraDev (« Prêt »). Ils se copient tels quels dans `config/textes-onboarding.json` ; le code pose les espaces insécables (avant `: ; ! ? »`, après `«`). Les mots entre accolades sont des variables.

Règle : un compte gratuit a 5 offres en tout, celle du rendez-vous comprise. Aucun texte ne parle d'une offre « offerte » ou « non comptée ».

À tenir dans le code, hors des textes :
- « (peintre) » reprend le métier choisi par le commercial, en minuscules.
- « Nina Rey » est le nom de la personne qui a préparé le compte.
- Une réponse au courriel de confirmation arrive à l'adresse de contact de XtraDev.
- La phrase des 50 premiers et les « au lieu de » doivent pouvoir s'éteindre au 50e abonné (avec le paiement).

## A. Écran du client après avoir scanné le code QR

Texte : **Votre compte gratuit vous attend.** Un catalogue et deux offres d'exemple ({metier}) s'y trouvent déjà. Vous avez 5 offres gratuites à dicter, sans carte bancaire.

Champ : Votre courriel

Sous le champ : C'est l'adresse de votre compte. Vous y recevez un lien pour choisir votre mot de passe. {presente_par}, qui vous a présenté Dicta, reçoit aussi cette adresse pour vous recontacter.

Si le site n'envoie pas de courriels, la deuxième phrase devient : Vous choisissez votre mot de passe juste après.

Puis, avec deux liens (`/conditions`, `/protection-des-donnees`) : En créant votre compte, vous acceptez les conditions d'utilisation et confirmez avoir lu la page Protection des données.

Bouton : Créer mon compte gratuit

Courriel déjà pris : Un compte existe déjà avec ce courriel. Connectez-vous, ou indiquez un autre courriel.

## B. Courriel de confirmation

Objet : Votre compte Dicta est créé

Bonjour,

Votre compte gratuit Dicta est créé à cette adresse.

Choisissez votre mot de passe : {lien}
Ce lien est valable 7 jours et sert une seule fois. Passé ce délai, touchez « Mot de passe oublié » sur la page de connexion.

Votre compte comprend 5 offres gratuites, sans carte bancaire.

Sans mot de passe choisi, le compte et ses offres sont supprimés après 30 jours. Vous n'avez pas créé ce compte ? Ne faites rien.

{presente_par} vous a présenté Dicta. Une question ? Répondez à ce courriel, je vous réponds moi-même.

Xavier Freléchoz, XtraDev, Delémont, +41 78 893 46 26

## C. Ruban du compte gratuit

**Compte gratuit** · 5 offres restantes (puis 4, 3, 2)
**Compte gratuit** · 1 offre restante
À zéro : **Compte gratuit** · 5 offres utilisées
Bouton : Voir les formules

## D. Page des formules

Titre quand les 5 offres sont utilisées : Vous avez utilisé vos 5 offres gratuites
Texte sous ce titre : Elles restent dans votre compte : vous pouvez toujours les corriger et les envoyer. Pour continuer à dicter vos offres comme jusqu'ici, choisissez votre formule.

Titre quand il reste des offres (ouverte par le ruban) : Les formules

Carte 1 : Dicta Solo · 20 offres par mois · CHF 44 par mois au lieu de CHF 55 · bouton « Choisir Solo »
Carte 2 : Dicta Équipe · 100 offres par mois, pour 3 personnes · CHF 88 par mois au lieu de CHF 110 · bouton « Choisir Équipe »

Sous les cartes : Prix de lancement, réservé aux 50 premiers abonnés. Vous le gardez tant que vous restez abonné. Au mois, sans engagement.

Boutons du bas : Demander un appel · Voir mes offres

Les boutons « Choisir Solo » et « Choisir Équipe » ne sont rendus que si une route de paiement existe (aucune au lot 13).

Refus de dicter au plafond : Vous avez utilisé vos 5 offres gratuites. Pour continuer, choisissez votre formule.

## E. Écran du commercial : préparer le compte

Titre : Nouveau compte gratuit
Champs : Métier · Entreprise (facultatif) · Courriel du client (facultatif)
Sous le champ du courriel : Laissé vide : votre client le tape en créant son compte.
Bouton : Préparer le compte

## F. Écran du commercial : le code QR

Sous-titre : Compte gratuit · {metier}
Texte : Faites scanner ce code avec l'appareil photo du téléphone de votre client. Il est valable 1 heure et sert une seule fois. C'est votre client qui crée son compte, sur son téléphone.
Bouton : Envoyer par message

## Au choix de Xavier (non appliqué)

- « Pour 3 personnes » remplace « 3 comptes » sur la page des formules ; le site dit encore « 3 comptes ».
- « Demander un appel » : « Être rappelé par {presente_par} », ou par Xavier.
- Courriel : « 5 offres gratuites à dicter ».
- Sous les formules : « Prix final, sans TVA. »
- « Envoyer le lien par message », « une heure » en lettres, « Informaticien indépendant » dans la signature.
