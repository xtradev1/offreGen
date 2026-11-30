# SPEC : suivi et relance des offres

Écrite le 2026-11-30, après trois tours de maquette. Elle relève ce que Xavier a tranché (R1 à R11 le 29.11, retour dicté et W1 à W9, V7 à V12 le 30.11) et dit ce que le chantier livre. Référence visuelle : `MAQUETTE-relances-v4.html`. Journal et mots exacts de Xavier : `ETAT.md`.

## Problème

Constaté dans le dépôt (`origin/chantier-voix-offre`, commit `72c58ca`) :

- Une offre envoyée reste « Prête » dans « Mes offres ». La date d'envoi (`offre.envoyee_le`) n'apparaît que dans l'offre (`templates/offre.html.twig`, ligne 33).
- Aucun état « acceptée », « refusée » ou « sans réponse ». Rien ne signale une offre qui attend depuis trois semaines, ni une offre prête et jamais partie.
- Chaque renvoi écrase `envoyee_le` (`DepotOffres::marquerEnvoyee`) : la date du premier envoi se perd, et un envoi noté à tort ne se retire pas.
- L'envoi lui-même n'est jamais prouvé : `POST /offres/{id}/envoyee` part quand le partage du téléphone se ferme sur un succès. Xavier, le 30.11 : « je peux pas savoir si j'ai envoyé ou si j'ai pas envoyé ».
- L'artisan n'a aucun chiffre : ni ce qui attend une réponse, ni ce qu'il a fait accepter.

L'idée de départ de Xavier (28.11) : une offre non relancée est un contrat possible qui se perd ; montrer à l'artisan ce qu'il peut gagner, et l'aider dans le suivi.

## Utilisateurs

- **L'artisan** (droit `Route::ARTISAN`), sur son téléphone, « sans aucune notion d'informatique » (Xavier, 30.11). Il voit et modifie ses offres, jamais celles d'un autre compte.
- **Le compte d'essai** : comme un compte normal.
- **Le compte de démonstration d'un commercial** : l'envoi y est bloqué (existant), donc ni suivi ni courriel.
- **Le visiteur du site public** : lit la page « Suivi des offres ».
- L'équipe (administration) n'a aucun écran nouveau.

## Périmètre

Chaque phrase se vérifie à l'écran ou par un test.

### La liste « Mes offres »

1. Chaque carte garde sa forme. Sa pastille dit l'état en un ou deux mots : « N à relire » (inchangé), Prête, À envoyer, À renvoyer, Envoyée, Relancée, À relancer, Acceptée, Refusée, Classée.
2. Une offre « À relancer » a une bordure rouge entière. Une offre « À envoyer » (prête depuis 2 jours, pas envoyée) ou « À renvoyer » (modifiée depuis son envoi) a une bordure jaune entière. Les jaunes sont en tête, puis les rouges, puis le reste dans l'ordre d'aujourd'hui (W2 et son commentaire ; lecture à confirmer, X1).
3. Un filtre à quatre cases remplace la rangée des tris : Toutes, À faire (avec le nombre), En attente, Acceptées. « À faire » réunit les offres jaunes, les rouges et celles à relire. Les tris existants passent derrière « Trier ».
4. La ligne « N offres ce mois » devient l'aperçu des chiffres : Acceptées, En attente de réponse, et la ligne verte « CHF … acceptés après une relance » quand le montant dépasse zéro. L'aperçu mène à « Mes chiffres » (W3).
5. Aucun courriel, aucune fenêtre d'alerte ne s'affiche dans l'application : la couleur des cartes suffit (commentaire de W2).

### L'offre

6. Toucher une carte ouvre l'offre, sur l'écran d'aujourd'hui, inchangé (« quand je clique sur une offre, je sais que je suis sur une offre »).
7. Une offre envoyée porte deux onglets sous son titre : « Offre » et « Suivi » (W1, B). On arrive toujours sur « Offre ». « Suivi » porte un point rouge quand une relance est due, jaune quand l'offre est à renvoyer. Une offre jamais envoyée n'a pas d'onglets.
8. L'onglet « Suivi » montre : la phrase d'état, « Acceptée » et « Refusée », « Relancer », « Renvoyer l'offre », l'historique (cinq dernières lignes, la plus récente en haut), et selon le cas « Je ne l'ai pas envoyée » ou « Remettre en attente ».
9. Le bandeau « Modifiée depuis l'envoi » et son bouton « Renvoyer » restent où ils sont.

### Relancer

10. « Relancer » ouvre une fenêtre : le message prêt, « Envoyer ce message », « Appeler » suivi du numéro (absent si le client n'a pas de téléphone), « Pas maintenant, rappel dans 3 jours ».
11. « Envoyer ce message » confie le texte et le PDF au partage du téléphone ; la relance est notée quand le partage aboutit (R3).
12. « Appeler » compose le numéro et ne note rien. Au retour dans l'application, « Résultat de l'appel » propose : Offre acceptée, Offre refusée, Décision plus tard (relance notée), Pas eu au téléphone (aucune relance, rappel le lendemain).
13. Deux messages prêts : première relance, deuxième relance.
14. Dicta n'envoie aucun message au client de l'artisan.

### Le calendrier d'une offre sans réponse

15. Deux rappels et pas plus : 7 jours après l'envoi, puis 7 jours après la première relance (R4 ; X3 : « il relance 1x, 2x puis c'est bon »). Aucun rappel ne dépend de la fin de validité : c'est un délai que l'artisan pose pour se protéger. Une offre qu'il ne relance pas reste rouge jusqu'à son classement.
16. L'offre se range d'elle-même : classée « sans réponse » 14 jours après la fin de sa validité (V7, B). L'artisan peut aussi la classer lui-même à tout moment, par « Classer sans réponse » dans « Suivi ». Il peut la réactualiser à tout moment : « Réactualiser l'offre » la remet à la date du jour, validité comprise, et la passe « À renvoyer » (lecture de X3, à confirmer).
17. Une offre prête et jamais envoyée passe « À envoyer » après 2 jours (R8) et cesse de réclamer après 14 jours.
18. Tout envoi ou renvoi remet l'offre en attente et relance le délai de 7 jours. Une offre refusée ou classée que l'on renvoie repasse en attente. Une offre acceptée que l'on renvoie reste acceptée.

### Envoyer, renvoyer, retirer un envoi

19. « Renvoyer l'offre » est proposé sur toute offre envoyée, acceptée et refusée comprises ; il passe par l'aperçu PDF, comme aujourd'hui (W9).
20. Après un envoi, le message de confirmation porte « Pas envoyée ». L'onglet « Suivi » garde « Je ne l'ai pas envoyée » tant qu'aucune relance ni réponse n'est notée depuis cet envoi. Retirer un envoi rend à l'offre l'état qu'elle avait avant (W4).

### Accepter, refuser, facturer

21. « Acceptée » note l'offre acceptée d'un toucher, avec « Annuler » dans le message. « Refusée » propose trois motifs facultatifs : trop cher, un autre artisan, projet reporté (R6, moins « sans nouvelles », devenu le classement).
22. Une offre acceptée est verrouillée : lignes, prix, rabais, textes, conditions, client et représentant ne s'écrivent plus, côté serveur. Toucher un champ ouvre une fenêtre qui l'explique et propose « Remettre en attente et modifier » (W5 et son commentaire).
23. « Facturer » sur une offre pas encore acceptée ouvre d'abord une fenêtre : « Cette offre n'est pas encore acceptée », bouton « Accepter et facturer » (W6 et son commentaire). Sur une offre acceptée, « Facturer » ouvre la facture comme aujourd'hui.

### Les chiffres

24. « Mes chiffres », ouvert depuis l'aperçu et depuis « Plus » : Acceptées après une relance (en tête, en vert), Acceptées, En attente de réponse, Prêtes et pas envoyées, Refusées ou sans réponse, Part acceptée.
25. Le mot du gain est « Acceptées après une relance » (W8) : une offre acceptée alors qu'au moins une relance était notée depuis son dernier envoi.

### Le courriel

26. Un courriel regroupe les offres à relancer et nomme celles qui viennent d'être classées. Il part deux jours fixes par semaine, le lundi et le mercredi à 7 h, heure de Zurich, seulement si une offre attend ou vient d'être classée (Xavier, 30.11 : « il reçoit 2 mails, ah voilà les relances de la semaine »). Dans l'application, l'offre passe en rouge dès le septième jour, sans attendre le courriel.
27. Une case dans « Réglages, Courriels » le coupe. Elle est cochée par défaut. Le choix des deux jours par l'artisan : Xavier l'a dit deux fois avec « on pourrait » ; à confirmer pour cette version, lundi et mercredi fixes sinon.

### L'accueil de la fonction et la page publique

28. Un écran « Nouveau », montré une fois à chaque artisan à l'arrivée du suivi, avec les deux chiffres retenus et leur source (W7).
29. Une page publique « Suivi des offres » sur le site de Dicta (V12, A), suite de l'onboarding : une page d'explication d'un petit produit, pas une page de vente. Le brouillon `MAQUETTE-page-suivi.html` est refusé en l'état (30.11) ; elle se refait après la validation de l'onboarding, avec ses données et ses chiffres.

## Hors périmètre

- **Tout courriel ou message envoyé par Dicta au client de l'artisan**, la relance automatique, l'acceptation en ligne par le client. Raison : le droit de relancer par courriel reste ouvert (Origin 463), et l'envoi au nom de l'artisan n'existe pas.
- **Les notifications du téléphone.** Une application web ne les reçoit sur iPhone qu'une fois posée sur l'écran d'accueil.
- **Le réglage des délais et du texte des messages.** Les délais sont ceux de R4, R8 et V7, fixes dans cette version ; l'artisan retouche le message dans son application de messagerie avant de l'envoyer. Raison : un outil « simple », aucun réglage demandé.
- **Un onglet « Chiffres »** dans la barre du bas (W3, A).
- **Le suivi des factures impayées** : même mécanique, chantier à part.
- **La statistique d'ensemble** de toutes les offres de tous les artisans (R9) : elle demande une phrase dans la politique de confidentialité (Origin 463) ; les données s'enregistrent dès maintenant, l'écran d'administration viendra après.
- **Les trois visuels de publicité** : leurs textes sont arrêtés (maquette v3, W7), leur fabrication relève de la communication.
- **La reprise de la page d'accueil du site** : chantier « site de vente », autre session.

## Critères de succès

- Sur le site de test, avec des données inventées, Xavier joue sans aide les sept gestes de la démo v4 : ouvrir une offre et la reconnaître, relancer par message, relancer par appel et noter le résultat, accepter, toucher un prix d'une offre acceptée, facturer une offre en attente, envoyer puis « Pas envoyée ».
- Accepter une offre à relancer depuis la liste : 3 touchers. Relancer par message : 5 touchers, puis l'application de messagerie.
- À l'ouverture d'une offre envoyée, sur un téléphone de 740 pixels de haut, au moins 170 pixels de lignes sont visibles (mesure de la maquette : 175).
- Les règles du calendrier sont prouvées jour par jour par des tests, autour de chaque seuil et autour de minuit à Zurich.
- Un artisan ne lit ni n'écrit le suivi d'un autre (test d'isolation sur chaque route nouvelle).
- Une offre acceptée refuse toute écriture de ligne par un appel direct (test).
- Le cron joué deux fois le même matin n'envoie qu'un courriel ; un matin sans offre à faire n'en envoie aucun.
- La suite complète, PHPStan et la sonde d'exposition sont verts ; le guide de la démo est rejoué.

## Contraintes

- `CODING_RULES.md`, `docs/SECURITE.md`, `docs/DEPLOIEMENT.md` : accès aux données par `src/Donnees/` avec l'identifiant de l'artisan, droit déclaré sur chaque route, jeton CSRF, migration additive.
- Réutiliser : les morceaux de page (`Http\Morceaux`, `fluide.js`), la fenêtre `_feuille.html.twig`, les messages avec « Annuler » (`Flash::dire(..., 'annuler', ...)`), la file des gestes à clé unique (`DepotEnvois`), `Systeme\Courriel` et la redirection du site de test, le modèle de cron `bin/rappeler-demos`.
- Ne pas casser : l'écran de l'offre et la hauteur des lignes (remontées le 26.11), le bandeau « Modifiée depuis l'envoi », la facturation, le guide de la démo, la suite existante.
- Carte : bordure de couleur entière ou aucune (règle du projet).
- Production fermée à Claude ; site de test ouvert tant qu'il ne porte que des données inventées ; déploiement sur le test après accord de Xavier, redirection des courriels vérifiée avant tout envoi.
- Dates en base en UTC, jours comptés à Zurich.
- La fin de validité du suivi est celle du PDF : la date de l'offre plus la validité de ses conditions (Xavier, 30.11 : « c'est quand le PDF a été créé »).

## Risques

À trancher par Xavier :

1. **Ma lecture de X3.** X1, X2 et X4 sont répondus. X3 refuse les rappels liés à la validité ; j'en ai tiré deux gestes que Xavier n'a pas nommés tels quels : « Classer sans réponse » et « Réactualiser l'offre » (point 16).
2. **La période de « Mes chiffres ».** La maquette écrit « Depuis le 1er novembre ». Un compte au mois remettrait tout à zéro chaque 1er du mois. Retenu par défaut : l'année civile (« Depuis le 1er janvier ») pour les offres acceptées, refusées et classées ; « En attente » et « Prêtes » comptent tout ce qui est ouvert, sans période.
3. **Le nombre de rappels** est réglé par X3 : deux. Reste l'offre que l'artisan ne relance jamais : elle est rouge du septième jour à son classement.
4. **Le + 10 % dans l'accueil de la fonction.** Il mesure des rappels automatiques au client, entre entreprises ; Dicta prépare une relance que l'artisan envoie lui-même à un particulier (réserve du relecteur, W7 tranché en connaissance de cause).

Incertains, portés par le chantier :

5. **L'envoi reste une déclaration.** Une relance « je vous ai envoyé mon offre le 19 » peut arriver chez un client qui n'a rien reçu. « Pas envoyée » et « Renvoyer l'offre » sont les parades.
6. **Faux rouges.** Un artisan qui ne note jamais « Acceptée » verra tout « À relancer ». Le classement à 14 jours borne le défaut.
7. **Le retour d'un appel.** La fenêtre « Résultat de l'appel » s'appuie sur le retour dans l'application (`visibilitychange`), jamais prouvé sur un vrai iPhone.
8. **Le courriel groupé** est un envoi de masse deux fois par semaine : délivrabilité (Origin 600) et plafond de la messagerie à vérifier avant la production.
9. **Les données.** Motif de refus et dates de relance sont des données d'affaires de l'artisan sur ses clients : à ajouter à la politique de confidentialité (Origin 463).
10. **Le calendrier.** La mise en production n'est pas finie et rien n'est recetté par Xavier ; ce chantier ajoute une recette à la pile. Estimation : 46 heures (`PLAN.md`).
