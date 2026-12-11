# ETAT : suites de l'audit d'ergonomie du 5 décembre 2026

Chantier ouvert le 2026-12-05. Branche `audit-ux`, copie de travail `~/offreGen-audit-ux` (WSL). Aucun code : la spécification seule.

## Où on en est

- Lot 1 validé par Xavier le 07.12 et en production le même jour (`12cf9e4`, d'après la mémoire du projet). Codé le 05.12 sur `audit-ux`, déployé sur le test le 05.12 (`9f8a4ac`), retours de Xavier du 06.12 corrigés sur `audit-ux-retours` (`RAPPORT-retours-2026-12-06.md`), fusionné dans `chantier-voix-offre` le 07.12 (`ee6d2e6`).
- Lots 2 et 3 de la SPEC : ni plan ni code.
- `RECETTE.md` : cinq parcours pour Xavier, à jouer sur le test. Compte de recette du test : `audit-versions@exemple.ch`.
- Recette locale : base `offregen_auditux_vue`, compte `recette-audit@exemple.ch` (mot de passe dans `~/.offregen-auditux-compte`, WSL), serveur `DB_NOM=offregen_auditux_vue PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8111 -t public public/index.php`. Suite : base `offregen_auditux_test` (`.env.test.local`). Les deux bases se suppriment à la clôture du chantier.
- Non vérifié : un vrai iPhone (partage réel), Safari.

## Suivi Origin

- Projet 44 (offreGen). Aucune tâche pour ce chantier : la question a été posée quatre fois à Xavier le 05.12, sans réponse. Conversation rattachée au projet seul.
- Tâche 676 « Courriels : choisir de quoi être prévenu et à quel rythme être relancé », 6 h (estimation de Claude), créée le 05.12 : hors de ce chantier.

## Mots de Xavier

Collés tels quels (dictée et réponses copiées du prototype, 2026-12-05).

- Sur la planche : « j'aimerais bien, dans l'interface, pouvoir cliquer les deux interfaces et voir la différence, même si c'est que du simulé ».
- Sur « Chaque changement est enregistré aussitôt » : il n'en voit pas la plus-value, à retirer partout.
- Sur les réglages : « ta proposition, je la trouve vraiment mieux. C'est bien, les séparer, c'est clair ».
- Sur le client : cliquer la carte du client menait au PDF, « une erreur de ta part ».
- Sur les questions sous une ligne : une seule ligne, « je ne veux pas un gros bouton, juste un bouton fin », toujours deux choix, « le 2, c'est bien ».
- Deuxième tour : « Vérifier dans l'offre, sans écran de relecture : À discuter (que fais le bouton changer ? sinon c'est bien) » ; « Premier client et « Partager le PDF » : Valider (je dois cliquer 2 fois pour enregistrer sinon top) » ; « Réglages : états, groupes, courriels : Valider (il faut juste vérifier que l'iban est valide et c'est bon) ».
- Troisième tour : « Envoi sur PC, suivi, révision : Valider (super propose une version avec regourpement par produit) ».
- Quatrième tour : la note `NOTE-gestion-des-versions.md`, collée en entier.
- Cinquième tour : « Envoi sur PC : versions automatiques : Valider » ; « Vérifier dans l'offre, sans écran de relecture : Valider » ; « Mise en route : entreprise, modèle, première offre : Valider (il faut que sur mobile ont puisse swipe sinon tip top) » ; « Premier client et « Partager le PDF » : Valider » ; « Mes offres vides sur PC : Sans doublon » ; « Réglages : états, groupes, courriels : Valider » ; « c'est tip top avec une remarques ».
- Puis : « oui écris la spécification ».
- Sur les sept points de la SPEC : « oui pour les sept points, écris le plan du lot 1 ». Point 1 : « pas besoin, on par du principe que c'est la dernière version qui est accepté meme si elle a pas été considéré comme envoyé car les gens peuvent discuter et valier au téléphone. et si maintenant on facture, le client peut changer l'offre l'augementer et facturer plus cher si y'a eu un imprévu. Ce n'est pas le job de l'application de fliquer les utilisateurs juste de mettre a disposition, ça doit rester simple. » Point 2 : « pas sur d'avoir comrpis explique mieux. » Points 3, 4 : « ok ». Point 5 : « ça veut dire quoi ». Point 6 : « oui ». Point 7 : « c'est revenir a une ancienne version ? »
- Sur le plan : « Si c'est dans le PDF, ça va. Ouais, tu peux garder ça. Pour le point 5, tu peux garder prêt. […] aujourd'hui, Informaniac, ça couvre la base, mais aussi les fichiers. […] tu peux faire tous les lots de 0 à J. Une fois que tu as tout fini, tu peux tester en local, du coup sur le VSL. Et puis ensuite, si les tests passent, tu peux me proposer de pousser au test. » Sa question restée ouverte : « est-ce que c'est possible de mettre offre numéro 1, point, ou variante A […] plutôt que juste un numéro mise à jour ? »

## Décisions prises en codant (05.12)

- **Les PDF gardés vivent en base** (`offre_version_pdf`), sur le modèle de `facture_pdf`, et pas dans un dossier comme le disait le plan. Raison : le PDF d'une facture émise est déjà gardé ainsi ; la base est sauvegardée (les fichiers aussi, d'après Xavier, 05.12) ; une clé étrangère en cascade efface les versions avec l'offre et avec le compte ; aucun réglage à ouvrir en production. Le lot H du plan se réduit à une ligne dans `docs/SECURITE.md`.
- **Sur un PC, l'offre se télécharge toujours**, même si le navigateur sait partager un fichier (Chrome et Edge sous Windows le savent : constaté dans la recette locale). Raison : le prototype validé par Xavier montre « Télécharger le PDF » puis « Marquer comme envoyée » sur PC. Le PC se reconnaît comme dans le reste de l'application (largeur de 1024 px, souris). Les factures gardent leur comportement.
- **L'empreinte du contenu ne tient pas aux identifiants des lignes** : une version reprise recrée les lignes, et retrouve quand même l'empreinte de son original.
- **Le contenu exclut** le modèle, le logo, les coordonnées de l'entreprise, la date du document et la catégorie que le catalogue donne à une ligne : les changer ne passe aucune offre « Modifications à envoyer ».
- **Une offre inchangée depuis sa sortie montre le PDF gardé**, même si le modèle ou le logo ont changé depuis : c'est ce que le client a en main.
- **La facture suit la TVA et l'arrondi du compte au jour où elle se fait**, de bout en bout, comme avant le lot (relecture, J1). L'offre déjà sortie garde les siens pour son total et son PDF. Écart possible entre le total de l'offre et celui de la facture si le réglage change entre les deux : à trancher par Xavier.
- **Le panneau du suivi** dit « Votre client a l'offre du … », puis « Montant de cette offre : CHF … » : la phrase de la SPEC (point 16) répétait la date deux fois à l'écran.
- **La mention du PDF** est portée par le bloc commun aux douze modèles (`document/_blocs.html.twig`, macro `annulee`), sous le titre.
- **« Renvoyer l'offre » du panneau « Suivi »** (existant) n'est pas changé : sur un PC dont le navigateur sait partager, il ouvre peut-être la fenêtre de partage du système.
- **L'état « Modifications à envoyer » se lit contre la dernière version envoyée** (`offre.envoyee_empreinte`), pas contre la dernière sortie (relecture, J3) : un PDF téléchargé jamais marqué, un envoi retiré, une acceptation annulée ne changent pas ce que le client a en main.
- **Chaque envoi note la version qu'il envoie** dans l'historique ; « Pas envoyée » défait exactement celle-là (relecture, J4).
- **Une fiche du carnet compte par son identité** dans le contenu : corriger l'adresse d'un client ne passe aucune offre « Modifications à envoyer » (relecture, J5).
- **La mention « Mise à jour du … » ne paraît que si le client a déjà reçu l'offre** ; le fichier qui part porte la référence de sa version (relecture, J8).

## Preuves (05.12)

- Référence avant le lot : `php vendor/bin/phpunit` : `OK (2092 tests, 17914 assertions)` ; `php vendor/bin/phpstan analyse` : `[OK] No errors`.
- Après le lot : `php vendor/bin/phpunit --no-progress` : `OK (2150 tests, 18447 assertions)`, 5 min 23 ; `php vendor/bin/phpstan analyse --no-progress` : `[OK] No errors`.
- Après les corrections de la relecture : `php vendor/bin/phpunit --no-progress` : `OK (2156 tests, 18494 assertions)` ; `php vendor/bin/phpstan analyse --no-progress` : `[OK] No errors` ; recette locale rejouée : 41 contrôles verts, aucun manque, aucune erreur JavaScript.
- Tests ajoutés : `tests/Offre/ContenuTest`, `tests/Offre/EcartsTest`, `tests/Donnees/DepotVersionsTest`, `tests/Http/VersionsSortieTest`, `tests/Http/VersionsSuiviTest`, `tests/Http/VersionsAvanceesTest` ; cas ajoutés à `IsolationRoutesTest`, `VerrouOffreTest`, `SuiviOffreTest`.
- Recette locale par Playwright, en cliquant, téléphone (390 px, tactile, partage simulé) puis PC (1440 px) : 41 contrôles verts, aucune erreur JavaScript, aucune réponse 500, aucun débordement ; captures regardées (écarts, versions, ancienne version, téléchargement sur PC avec la mention sur le PDF).
- Mesuré : le PDF gardé au partage est, à l'octet près, celui que l'aperçu venait de servir (`VersionsSortieTest::testLePartageAboutiGardeLePdfEtNoteLEnvoi`).

## Constats du code (05.12, `origin/chantier-voix-offre` à `1330a7a`)

- `Offre\PdfGarde` : cache du dernier PDF d'une offre, clé par empreinte du HTML et de la version du code ; aucun PDF envoyé n'est gardé.
- `SuiviOffre::etat` : « À renvoyer » quand `modifiee_le > envoyee_le` ; `DepotOffres` avance `modifiee_le` à chaque écriture.
- `DepotSuiviOffres::acceptee` et `SuiviOffreControleur::verrouiller` : l'offre acceptée refuse toute écriture.
- `OffreControleur::envoyee` : noté après un partage abouti ; « sans partage possible, le PDF se télécharge et rien n'est noté ».
- `Totaux::calculer` reçoit la TVA et l'arrondi du compte : un changement de réglage change les offres existantes.
- `Compte\Iban::lire` contrôle déjà l'IBAN (CH ou LI, 21 caractères, modulo 97).
- Aucune route publique pour le client d'une offre ; l'acceptation en ligne est hors périmètre du suivi.
- Non vérifié : l'existence d'un lien « nom dicté vers produit » en base ; le texte montré quand `Iban::lire` refuse.

## Journal

Append-only. Une ligne datée par événement. On ajoute, on ne réécrit pas.

- 2026-12-05 : audit lu, planche avant / après de 16 propositions (copie SynologyDrive).
- 2026-12-05 : prototype cliquable, six parcours, deux versions par parcours ; cinq tours de retours de Xavier.
- 2026-12-05 : note de Xavier sur les versions ; parcours 1 refait en versions automatiques ; les six parcours validés.
- 2026-12-05 : `SPEC.md` écrite après lecture du code du suivi, du PDF et de la relecture. Branche `audit-ux` créée.
- 2026-12-05 : réponses de Xavier aux sept points ; point 18 de la SPEC réécrit (acceptation sans fenêtre). `PLAN-lot1.md` écrit.
- 2026-12-05 : accord de Xavier sur le plan, lots 0 à J. Lot 0 : les factures émises gardent leur PDF en base, les versions suivent ce modèle.
- 2026-12-05 : lots A à D commités (`78b1b1f`), lots E à I (`1502485`), puis recette locale, `RECETTE.md` et relecture indépendante.
- 2026-12-05 : relecture indépendante (un agent Opus) : rien en sécurité, cinq défauts de justesse, tous vérifiés ; quatre corrigés, le cinquième en partie (`REVUE.md`). Phase 7 : une lentille au lieu des trois du profil, revue lourde non faite.
- 2026-12-05 : accord de Xavier (« oui, déploie sur le test »). Branche commune reprise dans `audit-ux` (`9f8a4ac`), poussée, déployée sur le test : suite du script verte, migration jouée, `SONDE VERTE`, `/sante` : commit `9f8a4ac`, base et migrations « ok ». Le test portait `1330a7a`, base de la branche : aucun travail d'une autre branche retiré.
- 2026-12-05 : compte de recette `audit-versions@exemple.ch` créé sur le test par `bin/creer-compte --demo --metier=peintre` (SSH), entreprise remplie et accueil passé par l'interface ; offres d'exemple 270 et 271. Contrôle sur le test, session unique : aperçu de l'offre 271 avec « Partager le PDF », envoi permis, aucune erreur JavaScript ni réponse 500. Recette de Xavier attendue (`RECETTE.md`).
- 2026-12-06 et 07 (autre conversation, d'après la mémoire `projet-audit-ux`) : retours de recette de Xavier corrigés (« Terminé » de « + Ligne », vue du suivi refaite, `3fe7a4f`) ; « je te valide le suivi », puis « selon moi tu peux valider audit-ux-retours » ; fusion `ee6d2e6` ; production `12cf9e4` sur son accord.
- 2026-12-08 : `/roadmap-sync` : lot 1 sous « Done » du roadmap, lots 2 et 3 sous « Next ». Vérifié dans git : `origin/audit-ux`, `ee6d2e6`, `3fe7a4f` et `2b275a0` sont dans `chantier-voix-offre` et dans `main`.
