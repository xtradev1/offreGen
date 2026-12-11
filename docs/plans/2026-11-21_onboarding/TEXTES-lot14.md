# Lot 14 : textes du commercial pour le compte gratuit

Proposition du 06.12.2026, relue par `relecteur-xtradev`. Les mêmes paires (texte d'aujourd'hui, texte proposé) font la bascule du prototype : `_controle/vrai-textes.js`. Variables entre accolades, remplies par le code.

Faits sur lesquels les textes s'appuient (lus dans le code de `9b75b2c`, puis vus en jouant le parcours sur la branche) :
- Un compte gratuit a 5 offres, la dictée du rendez-vous comprise (`CompteGratuit::OFFRES`), 10 au plus si le commercial en offre (R17).
- Pas de durée : sans mot de passe créé, le compte est supprimé 30 jours après sa création (R9). La règle des 12 mois sans connexion arrive avec ce lot.
- Le code QR vaut 1 heure et sert une fois. Le client tape son courriel, le compte s'ouvre, il dicte.
- Les offres d'exemple sont effacées à la création (R11) : le commercial montre une offre de son espace.
- Le paiement n'existe pas : la page des formules n'a aucun bouton pour choisir (R7).
- « Demander un appel » est dans « Plus » et sur la page des formules ; la demande va au commercial qui suit le compte ; le formulaire écrit « Nina, de Dicta, vous rappelle. »
- Le code range un compte gratuit avec les essais (compte à plafond, `DepotEquipe::artisans`, filtre `essais`) : d'où « À l'essai » dans le suivi, la carte « À rappeler » et son courriel.
- L'import lit d'anciennes offres en PDF (`import_catalogue`), jamais essayé sur des factures.

## Bienvenue et animation

| Id | Aujourd'hui | Proposé |
|---|---|---|
| c.b1.p1 | Vous créez la démo du client pendant le rendez-vous. | Vous préparez le compte gratuit du client pendant le rendez-vous. |
| c.b1.p2 | Vous suivez les démos et les essais de vos clients. | Vous suivez les comptes de vos clients et les offres qu'ils dictent. |
| c.an.titre | Une démo, du début à la fin | Un rendez-vous, du début à la fin |
| c.g.texte | Parlez de son temps et de son argent. Chaque gain se montre pendant la démo. | Parlez de son temps et de son argent. Chaque gain se montre pendant le rendez-vous. |
| c.b3.texte | Un guide vous montre chaque geste : créer la démo, l'ouvrir, dicter, relire l'offre. … | Un guide vous montre chaque geste : préparer le compte, l'ouvrir, dicter, relire l'offre. Vous verrez ce que verra le client. |
| c.b3.note | Cette démo d'entraînement ne compte ni dans vos démos ni dans vos clients. | Cette démo d'entraînement ne compte pas dans vos clients. |
| animation, bouton dessiné | Créer une démo | Nouveau compte gratuit |

## Guide de l'entraînement

| Id | Aujourd'hui | Proposé |
|---|---|---|
| g.clients | Vos clients et leurs démos sont ici. Touchez « Clients ». | Vos clients et leurs comptes sont ici. Touchez « Clients ». |
| g.rond | Touchez « Créer une démo » pour commencer. | Touchez « Nouveau compte gratuit » pour commencer. |
| g.creer | Touchez « Créer la démo ». | Inchangé : pendant l'entraînement, le bouton reste « Créer la démo ». |
| g.attente | … Au rendez-vous, montrez pendant ce temps l'offre d'exemple. | Dicta rédige l'offre en quelques minutes. Au rendez-vous, montrez pendant ce temps une offre de votre espace et son PDF. |
| g.fin.texte | … « Clients », « Créer une démo », choisir le métier, « Créer la démo ». … | Au rendez-vous, vous refaites les mêmes gestes : « Clients », « Nouveau compte gratuit », le métier, « Préparer le compte ». Le client scanne ensuite le code QR. |
| g.fin.vide | Aucune démo ouverte. Votre démo d'entraînement n'apparaît pas ici. | Aucun compte en attente. Votre démo d'entraînement n'apparaît pas ici. |

## Aide à la vente

| Id | Aujourd'hui | Proposé |
|---|---|---|
| k.r1 | La démo au rendez-vous | Le rendez-vous |
| k.r1.2 | Créez la démo de son métier et montrez le code QR. … et sa démo s'ouvre. | Préparez son compte gratuit, avec son métier, et montrez le code QR. Il le scanne avec l'appareil photo de son téléphone, tape son courriel, et son compte s'ouvre. |
| k.r1.4 | … montrez l'offre d'exemple et son PDF. | Dicta rédige en quelques minutes. Pendant ce temps, montrez une offre de votre espace et son PDF. |
| k.r1.6 | Laissez-lui la démo, {jours} jours et {offres} offres. … | Son compte a {offres} offres gratuites en tout, celle d'aujourd'hui comprise. Notez le jour où vous le rappelez. |
| k.r5 | Le message de démo | Le lien par message |
| message (gabarit) | Bonjour, voici votre démo Dicta : [le lien de la démo] | Bonjour, voici votre compte gratuit Dicta : [le lien] |
| k.z4 | Proposez-lui de continuer tout de suite, par le bouton « Passer à l'essai » de sa démo. | Montrez-lui les formules : dans son compte, « Voir les formules ». |
| k.z5 | S'il veut réfléchir : sa démo reste ouverte {jours} jours. … | S'il veut réfléchir : proposez-lui de dicter sa prochaine visite, et notez le jour où vous le rappelez. |
| k.o4.r | Vous pouvez facilement importer depuis vos dernières factures … | Importez quelques anciennes offres en PDF : Dicta y lit vos produits et vos prix. |
| k.o7.r | Votre démo reste ouverte {jours} jours : dictez une vraie visite. Le prix de lancement … | Gardez votre compte et dictez votre prochaine visite avec les offres gratuites qui vous restent. Le prix de lancement est réservé aux 50 premiers abonnés. |

## Vos questions

| Id | Aujourd'hui | Proposé |
|---|---|---|
| q.2.r | … À la création d'une démo, vous choisissez le métier … | Aux artisans qui rédigent eux-mêmes leurs offres. En préparant son compte, vous choisissez le métier du client dans la liste. |
| q.3.q | Que faut-il pour une démo ? | Que faut-il pour un rendez-vous ? |
| q.4.q | Combien de démos puis-je créer ? | Combien de comptes puis-je préparer ? |
| q.5.q | Que se passe-t-il après les {jours} jours ? | Que se passe-t-il après ses {offres} offres gratuites ? |
| q.5.r | La démo se ferme. … | Ses offres restent dans son compte : il peut les corriger et les envoyer. Pour dicter la suivante, il demande un appel. Sans mot de passe créé, le compte est supprimé {gardee} jours après sa création. |
| q.6.r | Non. Vous voyez que sa démo est ouverte, … | Non. Vous voyez son courriel, son métier, combien d'offres il a dictées et la date de la dernière. |
| q.7.r | Vous. Dans sa démo, il touche « Plus », … | Vous. Dans son compte, il touche « Plus », puis « Demander un appel », et laisse son numéro. Vous recevez un courriel, et sa demande s'affiche dans votre suivi, sous « À rappeler ». |
| q.10.r | Une démo de {jours} jours, avec {offres} offres … | Un compte gratuit à son nom : {offres} offres, celle du rendez-vous comprise, et des lignes et prix d'exemple pour son métier. Il scanne le code QR, tape son courriel et dicte. Ensuite, il crée son mot de passe depuis le courriel reçu et ajoute son entreprise : sans elle, il ne peut rien envoyer. |
| q.11.r | Chaque client dont vous créez la démo reste noté comme amené par vous. | Chaque compte que vous préparez reste noté comme amené par vous. |

## Écrans du commercial (gabarits, textes écrits en dur)

| Où | Aujourd'hui | Proposé |
|---|---|---|
| suivi, clients, prospect : bouton | Créer une démo | Nouveau compte gratuit |
| suivi : titre de groupe | Démos en cours | Comptes en attente |
| suivi : chiffre | À l'essai | Comptes gratuits |
| clients : filtres | Démos · Essais | En attente · Comptes gratuits |
| suivi, carte « À rappeler », et courriel au commercial | À l'essai, 5 offres dictées. | Compte gratuit, 5 offres dictées. |
| « Plus » : titre du champ | Votre prénom dans les courriels | Votre prénom |
| « Plus » : note sous le champ | Il signe le courriel qu'un prospect reçoit après une démo, avec Dicta dessous. | Vos clients le lisent quand ils demandent un appel : « Nina, de Dicta, vous rappelle. » |

## Courriel neuf (G-6 A, lot 14)

Envoyé 30 jours avant la suppression d'un compte gratuit resté 12 mois sans connexion.

- Objet : Votre compte Dicta sera supprimé le {date}
- Texte : Votre dernière connexion à Dicta date de bientôt un an. Sans connexion d'ici le {date}, votre compte et vos offres seront supprimés.
- Bouton : Garder mon compte (mène à la connexion)
- Pied : Rien à faire si vous ne l'utilisez plus.
