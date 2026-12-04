# RECETTE : le site de vente branché sur l'application

Phase 8. À jouer par Xavier sur le site de test, `https://easy-offres.xtradev.ch`, depuis son iPhone (Safari), puis
depuis un ordinateur. Rien n'est encore déployé : le code est dans `~/offreGen-vente-code` (WSL), non commité.

## Préalables

1. Ton accord pour : commiter le code et le dossier du chantier, pousser sur `chantier-voix-offre`, déployer sur le
   test (`outils/deployer-test.sh`). Confirme aussi que le test ne porte toujours que des données inventées.
2. Le déploiement joue deux migrations additives : `Version20261203120001` (tables `essai_site` et
   `essai_site_courriel`) et `Version20261203120002` (table `contact_site`). Rien à faire à la main.
3. Aucun réglage neuf n'est exigé dans le `.env` du test. Facultatif : `EMPREINTES_CLE` (sinon la clé du second
   facteur sert de clé aux empreintes d'adresse IP).
4. Les courriels du test restent redirigés vers ton adresse : l'offre et le courriel de bienvenue t'arrivent avec
   « [pour …] » dans l'objet.
5. Ouvre le site dans une fenêtre de navigation privée : connecté, « / » montre tes offres, pas la page de vente.
6. Autorise le micro quand Safari le demande.

## Scénarios

Chaque scénario dit quoi faire, ce que tu dois voir, et où regarder s'il échoue.

### 1. La page

1. Ouvre `https://easy-offres.xtradev.ch/`.
2. Touche « Choisissez votre métier », puis « Carreleur ».

Attendu : la page A (bandeau « dès 39 », vidéo muette, fil d'une offre, calculette, tarifs, questions, contact).
Après le choix, le bouton dit « Pour les carreleurs », l'adresse devient `/metiers/carreleur`, le fil nomme Monsieur Favre.
Pas de témoignage de « David R. », aucune note « Maquette ».
S'il échoue : console de Safari (refus de CSP), `public/js/metier.js`, `config/metiers-site.json`.

### 2. L'essai, de la dictée au compte (critères 1 et 2 de la SPEC)

1. Touche « Dicter ma première offre ». Dicte 20 secondes, par exemple : « Madame Lachat, à Delémont. Au salon, trois
   murs de dix mètres carrés, on rebouche et on ponce, puis deux couches à vingt-six francs. »
2. Touche « J'ai fini ». Tape « Peinture Test » comme entreprise, puis touche « Peintre ».
3. Sur l'offre : change un prix, ajoute une unité à une ligne, mets une quantité à zéro puis touche « Annuler ».
4. Touche « Voir mon offre en PDF ». Tape d'abord `essai@yopmail.com` et touche « Recevoir mon offre » : refus attendu.
   Donne ensuite ton adresse et touche « Recevoir mon offre ».
5. Ouvre le courriel reçu, touche « Créer mon compte gratuit ». Sur l'écran qui s'ouvre, essaie d'abord un mot de
   passe de 5 caractères (refus attendu), puis choisis-en un de 10 caractères au moins et touche « Créer mon compte
   gratuit ».
6. Déconnecte-toi. Sur l'accueil, touche le micro de la démonstration.
7. Ferme la fenêtre, touche « Se connecter » et reconnecte-toi avec ton adresse et ce mot de passe.

Attendu : l'écran du métier montre « Dictée transcrite » et tes premiers mots ; l'offre arrive en moins d'une minute,
avec ton client, tes lignes et un total ; le total suit chaque changement ; l'aperçu montre le haut du PDF avec
« Peinture Test » et s'arrête au-dessus des totaux ; l'adresse jetable est refusée par « Dicta n'accepte pas les
adresses jetables. Indiquez votre adresse habituelle. » ; après l'envoi, la fenêtre dit « Pour créer votre compte,
ouvrez le courriel reçu et touchez « Créer mon compte gratuit ». » et ne porte aucun bouton qui crée le compte ; le
courriel « Votre offre pour Madame Lachat » arrive avec `Offre-1.pdf`, dont le total égale celui de la fenêtre et porte
ton prix ; l'écran du lien montre ton adresse, que tu ne peux pas changer, et un champ « Mot de passe » ; trop court,
le navigateur retient l'envoi avec son propre message (10 caractères au moins) et le lien reste bon ; le compte créé,
l'application s'ouvre ; aucun courriel « Créez votre mot de passe » n'arrive ; déconnecté, le bouton de la page dit
« Dicter ma première offre » et le micro ouvre une dictée, jamais la connexion (2 dictées par jour et par
navigateur : la troisième affiche la limite) ; la reconnexion marche avec le mot de passe choisi ; le compte affiche 5
offres restantes.
S'il échoue : le message de la fenêtre ; `partage/var/log/cron.log` ; table `essai_site` (une ligne par dictée) ;
`/admin/dictees` pour l'état de la dictée.

### 3. Les limites (critère 3)

1. Dans la même fenêtre privée, refais deux essais complets jusqu'à l'offre (un seul si le scénario 2 vient d'y être
   joué).
2. Touche de nouveau le bouton de la page.

Attendu : au troisième essai du jour, l'écran « Vous avez dicté vos deux offres d'essai du jour. » ; « Reprendre mon
offre » rouvre la dernière.
S'il échoue : `essai_site.metier_le` (deux lignes datées du jour pour ton navigateur).

### 4. Fermer, recharger, reprendre

1. Pendant un essai, à l'écran de l'offre, change un prix puis ferme la fenêtre par la croix.
2. Recharge la page. Touche « Reprendre mon offre ».

Attendu : le bouton de la page dit « Reprendre mon offre » ; l'offre revient avec le prix changé.
S'il échoue : `POST /essai/offre` dans l'onglet réseau ; `essai.js`, fonctions `quitter` et `synchroniser`.

### 5. Le lien du courriel

1. Refais un essai jusqu'à « Recevoir mon offre » avec une première adresse. Touche « Corriger l'adresse » et donne
   une seconde adresse à toi.
2. Dans le premier courriel reçu, touche « Créer mon compte gratuit ». Puis fais de même dans le second.
3. Rouvre le lien du second courriel.

Attendu : le lien du premier courriel dit qu'il ne vaut plus (l'adresse a changé) ; celui du second ouvre l'écran
« Créer mon compte gratuit » avec la seconde adresse, figée, et crée le compte une fois le mot de passe choisi. Rouvert, il ne vaut plus : il sert une
fois, pendant 7 jours.
S'il échoue : table `jeton_acces`, motif `demo_site`.

### 6. Une dictée ratée

1. Ouvre l'essai et refuse le micro.
2. Autorise-le dans les réglages, touche « Recommencer », puis « J'ai fini » après deux secondes.

Attendu : « Micro refusé » et la marche à suivre ; puis « Parlez 5 secondes au moins, puis touchez « J'ai fini ». »,
la dictée continue.

### 7. Le contact

1. En bas de page, « Poser une question » : donne ton adresse et une question, envoie.
2. « Réserver une démo » : choisis un jour et une heure, donne un nom et un numéro, réserve. Recharge, rouvre l'onglet.

Attendu : deux courriels t'arrivent (la question, avec l'adresse du visiteur en réponse ; la démonstration, avec le
jour, l'heure, le nom et le numéro). Le créneau réservé est grisé.
S'il échoue : table `contact_site`.

### 8. Sur ordinateur, connecté

1. Connecte-toi, puis ouvre `/decouvrir`.

Attendu : la même page, « Mes offres » en haut, pas de fenêtre d'essai ; ses boutons disent « Ouvrir Dicta » et
mènent à tes offres, comme les micros de la page (celui de la démonstration du haut, ceux de « Comment dicter »).
Pour voir ce que voit un visiteur (la fenêtre, le chrono, les barres qui battent), ouvre une fenêtre privée.

## Ce qui n'est PAS couvert

- **Safari sur iPhone n'a pas été essayé** : l'enregistrement (`audio/mp4`), le micro et le champ de quantité avec une
  virgule ne sont prouvés que sur Chromium, avec un faux micro. C'est la première chose que le scénario 2 dira.
- **La vraie transcription et la vraie extraction** n'ont pas tourné : en local, des doublures répondent toujours la
  même offre. La justesse hors bâtiment n'est pas mesurée.
- **Le coût d'un essai** n'est pas mesuré ; la durée d'un audio n'est pas vérifiée par le serveur (2 Mo au plus).
- **SPEC, lot 2, point 10** : passé 30 secondes, la fenêtre dit d'attendre ; elle ne propose pas l'envoi par courriel.
- **Lot 6** (mot de passe à 8 caractères) : pas fait, attend ton mot.
- **Jours fériés** : l'agenda les propose.
- **Suivi des essais dans l'administration** : les dictées de visiteur paraissent dans `/admin/dictees`, sans écran à elles.
- **Textes** : la page de confidentialité porte deux paragraphes neufs à relire ; le courriel de l'offre dit « Un clic
  suffit », il en faut deux.
- **Adresses jetables** : la liste connaît 10 520 domaines ; un service né hier passe. Les alias d'une même boîte
  (`nom+1@…`) donnent encore plusieurs comptes.
- **Production** : rien n'y part. Avant : `noindex`, pages légales, vidéo définitive.
