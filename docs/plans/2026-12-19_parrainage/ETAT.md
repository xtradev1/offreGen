---
chantier: Code de parrainage
slug: 2026-12-19_parrainage
phase: 8
statut: gate_ouvert
gate_attendu: prod
profil: .claude/atoz-profile.md
---

## Suivi Origin

- Projet 44 (offreGen), tâche 763 « Parrainage : un code par compte, moitié prix pour le parrain et le filleul » : 764 SPEC (gate intention), 765 maquette (gate visuel), 766 code et tests, 767 revue de sécurité et recette. Tâche liée : 769 (prime de celui qui forme un commercial, côté onboarding).

## Index des lots

| Lot | Dossier | Dépend de | État |
|---|---|---|---|
| 1. Parrainage (règles P1 à P14, suivi des parrains) | ce dossier | rien | phase 8 : codé, revu, vérifié en local ; gate prod ouvert |
| 2. Statut de commercial (règles C1 à C7) | chat « feuille-commercial » (D-0539) | sorti de ce chantier le 21.12 | transmis : section 6 de `SPEC.md` |

## Prochaine action

Gate prod ouvert : attendre Xavier. À sa réponse : commit et pull request de la branche `parrainage` s'il le demande ; déploiement sur le test sur son accord (fusionner d'abord la branche servie, poser `PARRAINAGE_DELAI_JOURS=0` dans le `.env` du test, lire `PAYREXX_MODE`), créer les comptes de recette, puis il déroule `RECETTE.md`. Ses réponses aux cinq points de `REVUE.md` (« À trancher ») et aux trois questions de la maquette (Q9, Q6, R6) s'inscrivent au registre avant tout autre travail. À transmettre au chat « feuille-commercial » : le code d'un commercial s'écrit dans `parrainage`, pas dans `artisan.apporte_par`. Copie de travail : `~/offreGen-parrainage` (WSL, branche `parrainage`, commit `52d9ea8` poussé, pull request n° 15). À la clôture : supprimer les bases `offregen_parrainage_test` et `offregen_parrainage_vue` et la copie. Le serveur local du port 8137 est arrêté. Sous-tâche Origin 767.

## En attente de toi

Gate prod. Le code est livré dans `~/offreGen-parrainage` (branche `parrainage`), revu et vérifié en local ; rien n'est commité, poussé ni déployé.

- Fait le 21.12 sur ta demande : commit `52d9ea8`, pull request n° 15 (https://github.com/xtradev1/offreGen/pull/15). À toi de la relire et de la fusionner.
- Dire si je mets Twig à jour (3.32.1) dans une pull request à part : sans cela, les contrôles de la CI restent rouges sur toutes les branches, `main` comprise, et ceux de la n° 15 ne tournent pas.
- Donner ton accord pour le déploiement sur le test (les deux migrations `Version20261221100001` et `Version20261221100002` s'y jouent ; j'y pose `PARRAINAGE_DELAI_JOURS=0` et j'y crée les comptes de recette).
- Dérouler `RECETTE.md` (neuf parcours, 30 minutes environ) et dire ce qui casse : « P2-4 : pas OK, … ».
- Trancher les cinq points de `REVUE.md`, section « À trancher par Xavier » : le cas 16 après « Payer » ; les textes sans validation ; un bouton « Rouvrir » pour un code arrêté ; le remboursement d'un prélèvement réduit du parrain ; le commercial qui ne voit pas le client venu par son code (à passer au chat « feuille-commercial »).
- Répondre aux trois questions restées dans `MAQUETTE-parrainage.html` : Q9 (phrase d'explication), Q6 (courriel du mois acquis), R6 (mois entier d'un parrain à l'année pour tout filleul confirmé, suivi par défaut, ou seulement pour un filleul à l'année).
- Production : sur ton accord seulement, et je recommande d'attendre le premier renouvellement réel observé (mi-janvier). Avant : la clause des conditions générales et la mention du témoin dans la page de protection des données.

## Journal

Append-only. Une ligne datée par événement. On ajoute, on ne réécrit pas.

- 2026-12-19 : dossier préparé par le chat « Prochaines étapes pour Dicta » ; existant lu dans `origin/main` (f3aa82f) ; tâches Origin 763 à 767 créées ; décisions D-0505, D-0506 et D-0509 au registre. Aucune phase jouée, aucun code touché.
- 2026-12-19 : phase 1. `CADRE.md`, le registre, le profil, `CODING_RULES.md` et `docs/SECURITE.md` lus dans `origin/main` (f3aa82f, après `git fetch`). Existant vérifié : codes de promotion, prélèvement, garantie, rôles, `apporte_par`, `Equipe::inviter`. `SPEC.md` écrite : règles P1 à P14, tableaux chiffrés, suivi à 5, règles C1 à C8 du « commercial actif ». Gate d'intention ouvert. Aucun code touché, rien de commité.
- 2026-12-19 : gate d'intention, réponses de Xavier inscrites au registre (D-0526 à D-0529) : avantage une fois que la personne a vraiment payé ; un mois offert à l'année ; le code d'un commercial donne l'avantage au filleul, aucun au commercial (remplace D-0304 sur ce point) ; recherche au-dessus de 5 filleuls, alertes à 10, 25 et 50. `SPEC.md` réécrite : montants de l'année recalculés, section 6 alignée sur D-0518 et D-0525 (chat « feuille-commercial »), cinq restes à confirmer. Gate franchi pour le lot 1 ; périmètre et hors périmètre non relevés par Xavier.
- 2026-12-19 : phase 2. Deux lots (index ci-dessus). Signal de découpe : le lot 2 attend une décision de Xavier que le lot 1 n'attend pas. Le lot 1 reste dans ce dossier ; le lot 2 aura le sien quand Xavier aura désigné le chat.
- 2026-12-19 : phase 3. `MAQUETTE-parrainage.html` : quatre parcours cliquables (s'abonner avec un code, « Mon code », courriel du mois acquis, liste « Parrains »), en « aujourd'hui », version A et version B, téléphone et PC ; treize questions sous les cadres. Moteur repris de la maquette « Équipe vers Solo » du 16.12. 62 captures jouées par Playwright et relues ; quatre défauts corrigés (boutons du tableau masqués sur PC, fenêtre qui se réanimait, prix des deux cartes décalés, bloc « Équipe » hors de la ligne de gauche). Gate visuel ouvert.
- 2026-12-21 : gate visuel, réponses de Xavier collées depuis la maquette et inscrites au registre (D-0536 à D-0539) : champ du code toujours visible (Q1 = B), rubrique « Parrainage » (Q4 = B), textes, facture, liste « Parrains » et alerte validés ; « Code non valable. » pour un code inconnu ou son propre code ; deuxième mois (R1 = A), mois offert au parrain à l'année (R2 = A), même bonus pour un compte créé par un commercial (R3 = A), lot 2 dans le chat « feuille-commercial » (R4 = B), palier à 100 (R5 = A). Le courriel (Q6) est resté sans réponse. Maquette reprise (trois points ouverts : Q9, Q6, R6), `SPEC.md` mise à jour, écrans rejoués (62 captures, 0 erreur JavaScript). Gate visuel franchi pour les écrans.
- 2026-12-21 : phase 4. `PLAN.md` écrit : contrat technique tracé dans `origin/main` (f3aa82f : `AbonnementControleur`, `DepotAbonnements::inserer`, `TraitementPayrexx::traiter`, `DepotPayrexx::noterPaiement` et `aPrelever`, `FactureAbonnement::pdfPayee`, `DepotRecapitulatif`), signatures, trois décisions fragiles, douze lots avec leurs tests. Un défaut de l'existant relevé (« Payer » après un refus pendant un mois réduit sans code de promotion), inscrit au lot 6. Aucun code touché.
- 2026-12-21 : phase 5, lots 1 à 3 du plan. Copie `~/offreGen-parrainage` (branche `parrainage`, partie de f3aa82f, sans branche amont), base `offregen_parrainage_test`. Suite de départ : 2696 tests, 2 échecs de `SanteTest` dus à ma migration écrite pendant la passe et pas encore jouée (verts ensuite). Lot 1 : migration `Version20261221100001` jouée sur la base de test. Lot 2 : `src/Compte/Parrainage.php`. Lot 3 : champ toujours visible, code d'un parrain ou d'un commercial, « Code non valable. », parrain porté par l'abonnement, parrainage écrit au premier paiement confirmé. Défaut trouvé et corrigé en route : `Base::valeur` rend `false` sans ligne, `commercialDe` rendait 0. Tests existants mis à jour : `AbonnementCodePromoTest`, `CodePromoTest`, `ColonnesAbonnementTest`, `ColonnesPayrexxTest`. Rien de commité.
- 2026-12-21 : phase 5, lots 4 et 5. Lot 4 : la facture d'un prélèvement dit le rabais du parrainage (`paiement_abonnement.parrainage`, `Parrainage::ligneDeFacture`, gabarit `document/abonnement_paye.html.twig`). Lot 5 : `src/Compte/Parrainages.php`, `DepotParrainages` (confirmation au deuxième paiement ou à 30 jours à l'année, pose du mois sur l'abonnement du parrain hors de la fenêtre de prélèvement, libération), mois marqués pris dans la transaction du webhook (`DepotPayrexx::noterPaiement`), `bin/prelever` confirme les filleuls à l'année, un parrain sans abonnement prend ses mois en s'abonnant. Défaut trouvé par le test du cas 13 et corrigé : un abonnement garde `code_promo_id` après la fin d'un code ; le mois du parrain passait pour une promotion, n'était jamais marqué pris et se reposait sans fin (moitié prix permanente). Non testé : le cas 16 (prélèvement du parrain refusé pendant son mois réduit), le mode simulé ne refuse pas. Rien de commité.
- 2026-12-21 : phase 5, lots 6 et 7. Lot 6 : défaut de l'existant prouvé par le test (un parrain refusé pendant son mois réduit repartait à 19.50 pour toujours par « Payer ») puis corrigé dans `DepotAbonnements::inserer` : le mois est rendu au parrain, la reprise part au prix normal, le mois se pose sur le prélèvement suivant. Lot 7 : rubrique « Parrainage » (`ParrainageControleur`, `reglages_parrainage.html.twig`, `public/js/parrainage.js`, liste et grille des réglages, `achat.css`), route réservée au titulaire par `ReserveAuTitulaire`, `docs/ecrans/ecrans.json` et schéma régénéré (79 écrans rangés, 0 à classer). Textes sans validation portés en constantes de `Parrainage` : `PHRASE_MOIS` et `PHRASE_AN` (Q9), `PHRASE_COMMERCIAL` (jamais montrée). Aucun écran regardé à ce stade. Rien de commité.
- 2026-12-21 : phase 5, lots 8 à 10. Lot 8 : lien public `/p/{code}` (`ParrainageControleur::lien`), témoin `parrain` de 90 jours (HttpOnly, SameSite Lax), même réponse pour un code vrai ou faux, code gardé sur le compte (`artisan.code_recu`) et repris dans le champ. Lot 9 : liste « Parrains » de l'administration (`ParrainsControleur`, `admin/parrains.html.twig`), recherche par paliers, « Arrêter » avec « Annuler », gestes au journal d'administration. Lot 10 : alertes du récapitulatif aux paliers 10, 25, 50 et 100 (`DepotRecapitulatif::paliersParrains`), colonne « code » qui dit « parrainage », courriel du mois acquis (`CourrielsAbonnement::envoyerMoisAcquis`, texte sans validation, Q6). Défaut de test préexistant corrigé : `RecapitulatifAdminTest` échouait lancé deux fois de suite (code de promotion en double). Rien de commité.
- 2026-12-21 : phase 5, lots 11 et 12. Lot 11 : frein de la saisie (SPEC P13), migration `Version20261221100002` (table `parrainage_essai`, jouée sur la base de test), 10 codes refusés par compte ou 30 par empreinte d'adresse IP en une heure ferment la saisie, GET et POST (429) ; l'adresse elle-même n'est jamais gardée (`EssaisSite::empreinteIp`) ; les lignes de plus de deux jours s'effacent au refus suivant. Lot 12 : `tests/Http/IsolationParrainageTest.php` (quatre tests), et trois restes fermés. Un : un code de promotion créé avec le nom d'un code de parrainage le masquait à la saisie (prouvé par accident : mon test rouge a laissé le code promo « KRCH42 » en base et le test d'isolation a échoué) ; `CodesPromoControleur::creer` le refuse (« Ce code existe déjà. »). Deux : l'écran Abonnement dit « Ensuite : CHF 39 » pour un mois de parrainage posé, comme la maquette (`DepotParrainages::moisPosesSur`). Trois : trois tests vident `code_promo` à leur départ, `Jeu` ne le fait pas. Rien de commité.
- 2026-12-21 : phase 6. Suite entière : 2775 tests, 25669 assertions, 0 échec, 2 ignorés (ceux du départ) ; PHPStan sans erreur. Recette visuelle sur une base à part, `offregen_parrainage_vue` (comptes fictifs, serveur local de la copie sur le port 8137, rien ne sort du poste) : sonde `controler.js` de `design-dicta` aux trois largeurs sur la rubrique (vide et remplie), l'écran Abonnement, la liste « Parrains » : 0 défaut. Fenêtre d'abonnement jouée par l'interface (vide, code d'un parrain au mois et à l'année, code refusé, trop d'essais) aux trois largeurs : une ligne de gauche (16, 248 et 456 px), un bouton principal, aucun défilement de côté, 0 erreur JavaScript. Arrêt d'un code par l'administrateur, refus pour un compte gratuit, annulation : joués dans le navigateur. 18 captures relues, copiées dans `captures-reelles/`. Écarts relevés : la sonde compte un défaut de règle 2 sur la fenêtre (titre « Dicta Solo » à 4 px du contenu), dessin d'avant ce chantier (le diff n'ajoute que les classes `.parr*`) ; un code arrêté n'a plus de geste pour le rouvrir une fois le message « Annuler » parti (conforme à la maquette validée, à trancher). Premier passage de la sonde faux : elle mesurait « Les formules », les comptes de vue n'étaient pas gratuits ; refait après correction du jeu. Non vérifié : WebKit (iPhone), courriel du mois acquis dans une vraie messagerie, facture PDF regardée à l'œil.
- 2026-12-21 : phase 7 ouverte. Revue lourde (le diff touche l'argent, les droits et l'isolation) : trois relecteurs indépendants sous Opus, une lentille chacun (argent, sécurité, conformité à la SPEC et qualité des tests), en lecture seule, estimation 10 $.
- 2026-12-21 : phase 6, complément. Cas 16 de la SPEC testé (prélèvement du parrain refusé puis payé sur la même échéance : mois pris une seule fois). Écrans rejoués sous WebKit au format iPhone 13 (rubrique, écran Abonnement, fenêtre avec saisie) : aucun défilement de côté, champ à 16 px, 0 erreur JavaScript. Parcours d'argent joué en local par l'interface, paiement simulé : filleul 19.50 puis 39.00, parrain « 2 mois à moitié prix à venir » et courriel écrit, puis trois prélèvements du parrain à 19.50, 19.50 et 39.00 ; trois factures lues en PDF (lignes du filleul et du parrain justes, la facture d'un autre compte répond 404).
- 2026-12-21 : phase 7, revue lourde. Trois relecteurs indépendants sous Opus (argent, sécurité, conformité à la SPEC), en lecture seule, une dizaine de minutes en parallèle. Hors compteur de `erreurs_delegation.md` (Opus) ; leurs constats hauts et moyens ont été relus à la source par moi et sont justes. Résultat : le moteur des mois du parrain avait des trous réels. Retenus et corrigés (retour en phase 5, test rouge d'abord pour neuf d'entre eux) : cumul des mois d'un parrain à l'année ; passage à Solo programmé avec un mois posé ; « deuxième mois » compté sur le paiement d'un passage à Équipe (désormais : un paiement au moins 27 jours après le premier) ; remboursement après confirmation ; mois bloqué sur un abonnement arrêté ou remplacé ; « Payer » après refus qui changeait le montant d'un essai en attente (défaut de mon lot 6) ; témoin du lien qui contournait le frein ; code d'un compte fermé ou effacé ; exception du parrainage qui arrêtait `bin/prelever` ; rubrique qui annonçait plus de six mois à l'année ; phrase « Votre mois à moitié prix, grâce à … » de la maquette, absente. Hors périmètre, à transmettre au chat « feuille-commercial » : le code d'un commercial ne s'écrit pas dans `artisan.apporte_par`. Détail et verdicts : `REVUE.md`. `SPEC.md` : section 14, écarts constatés. `docs/SECURITE.md` de la copie : paragraphe du parrainage. Variable nouvelle, hors production seulement : `PARRAINAGE_DELAI_JOURS` (`.env.example`).
- 2026-12-21 : phase 6 rejouée après les corrections : suite entière et PHPStan (preuves ci-dessous) ; deux parcours d'argent rejoués par l'interface en local (un parrain sans abonnement s'abonne à 19.50 avec son mois acquis et la phrase « grâce à » ; un nouveau filleul paie 19.50 puis 39.00 et son parrain passe à « 1 mois à moitié prix à venir », « Prochain paiement : …, CHF 19.50 »).
- 2026-12-21 : phase 8. `RECETTE.md` écrite : préalables, neuf parcours sur le site de test, ce qui n'est pas couvert. Gate prod ouvert. Rien de commité, rien de poussé, rien de déployé.
- 2026-12-21 : Xavier : « commite et pousse la branche parrainage ». Dossier du chantier copié dans la copie de travail (comme les chantiers déjà dans `main`), un commit sur la branche `parrainage`, branche poussée, pull request vers `main` ouverte. Le gate prod reste ouvert : accord pour le test, recette, points à trancher.
- 2026-12-21 : commit `52d9ea8` sur `parrainage` (91 fichiers, dossier du chantier compris), poussé ; pull request n° 15 ouverte vers `main`, fusionnable, contrôles de la CI lancés. Cette ligne et les suivantes ne figurent que dans la copie de travail du dossier (SynologyDrive), pas dans le commit.
- 2026-12-21 : contrôles de la pull request n° 15 rouges en 40 secondes, à l'étape « Audit des dépendances » : quatre avis de sécurité sur `twig/twig` publiés le 21.12 à 07:59 UTC (versions avant 3.32.1, installée : 3.31.1). Migrations, PHPStan et tests n'ont pas tourné dans la CI. Sans rapport avec la branche : elle ne touche ni `composer.json` ni `composer.lock`, et `main` (f3aa82f) est rouge pour la même raison depuis son passage de 13:08 UTC (vert le 20.12). Exposition lue dans le code : aucune balise `sandbox`, `autoescape` ni `embed`. Remède : `composer update twig/twig` (3.31.1 vers 3.32.1, essai à blanc fait, rien d'écrit). En attente de l'accord de Xavier pour une branche et une pull request à part.
- 2026-12-23 : Xavier : « tu peux mettre toi a jour dans le test », lu comme l'accord pour Twig et pour le déploiement sur le test. Constaté sur le test avant de déployer : il sert f3aa82f, avec `APP_ENV=prod`, `PAYREXX_MODE=test` et `PAYREXX_INTERVALLE_TEST=P1D`. `PARRAINAGE_DELAI_JOURS` y aurait été ignoré et aucun filleul confirmé avant 27 jours : le délai suit désormais les périodes raccourcies du test (`DepotPayrexx::periodesRaccourcies`), test rouge puis vert, `tests/Paiement` 130 verts, PHPStan sans erreur. `RECETTE.md` corrigée : les parcours 3 et 4 se lisent le lendemain et le surlendemain. Twig 3.32.1 sur la branche `twig-3-32-1`, fusionnée dans `parrainage`.

## Décisions

Ce qui a été tranché sans demander, et pourquoi.

| Date | Décision | Raison |
|---|---|---|
| 2026-12-19 | Profil et règles lus par `git show origin/main:…` dans WSL | la copie de SynologyDrive n'a ni `.claude/atoz-profile.md` ni `CODING_RULES.md` à jour (fiche « Cadrage offreGen ») |
| 2026-12-19 | Existant lu par la session, sans agent `Explore` | une douzaine de fichiers, déjà nommés par `CADRE.md` |
| 2026-12-19 | SPEC écrite d'un trait, questions regroupées au gate (cinq) | Xavier a demandé la SPEC écrite ; fiche « Textes juridiques au minimum » : cinq questions au plus à la fois |
| 2026-12-19 | La proposition 8 de `CADRE.md` (refuser un filleul qui paie avec le moyen du parrain) devient une marque « à regarder » (P14) | Dicta ne garde que la marque et quatre chiffres du moyen (`jeton_marque`, `jeton_fin_carte`) ; la règle P5 rend la triche perdante dans presque tous les cas |
| 2026-12-19 | Le parrain ne s'écrit pas dans `artisan.apporte_par` | `DepotEquipe` compte cette colonne pour la commission d'un commercial |
| 2026-12-19 | Prix pleins à l'année pris dans D-0308 | `Abonnement::FORMULES` ne les porte pas |
| 2026-12-19 | Gate d'intention tenu pour franchi sur le lot 1 | Xavier a répondu à quatre points sur cinq ; les lectures de Claude sont écrites dans les décisions D-0526 et D-0527 et reposées en section 11 |
| 2026-12-19 | Parrain à l'année : plafond de six mois offerts par prélèvement annuel | même règle que le mois : jamais sous la moitié du prélèvement |
| 2026-12-19 | Pas de sous-dossier pour le lot 1 | un seul lot actif ici ; un second fichier d'état ne rendrait rien |
| 2026-12-19 | Lot 2 sans prélèvement à 0.00 | D-0525 : statut retiré, la personne retrouve 5 offres comme un compte gratuit ; le compte offert passe par le statut |
| 2026-12-19 | Maquette sur le moteur de « Équipe vers Solo » (`proto.css`, `equipe.css`), pas sur `app.css` | même écran d'abonnement, dessin déjà validé par Xavier les 14 et 16.12 ; la fenêtre réelle (`abonnement_nouveau.html.twig`) a été lue pour le champ du code |
| 2026-12-19 | Skill `design-dicta` à la place de `frontend-design` (phase 3 du skill chantier) | `design-dicta` : l'originalité visuelle est un défaut dans l'application |
| 2026-12-19 | Sonde `controler.js` de `design-dicta` non lancée ; mesures par le script de jeu | la sonde vise les gabarits de l'application, la maquette tourne sur le moteur du prototype |
| 2026-12-19 | Liste « Parrains » : filtre par paliers (« Tous », « 5 et plus », « 10 et plus ») | D-0529 : « rechercher les gens qui ont plus que 5 » ; un champ de nombre serait plus lourd |
| 2026-12-19 | Administration dessinée dans le style simplifié des maquettes des comptes Équipe | l'écran codé suivra `admin/codes.html.twig` ; dit dans la maquette, sous « Hors maquette » |
| 2026-12-21 | La phrase demandée par Xavier va dans la rubrique « Parrainage », à la place de celle qu'il a validée en Q5 | écrite du point de vue du parrain (« votre filleul ») ; reposée en Q9 |
| 2026-12-21 | Gate visuel tenu pour franchi malgré Q6 sans réponse | les écrans et les versions sont choisis ; un texte de courriel ne bloque ni le plan ni le code |
| 2026-12-21 | R2, lecture retenue par défaut : le mois entier du parrain à l'année vaut pour tout filleul confirmé | lecture la plus proche de « A » ; l'autre lecture est reposée en R6 |
| 2026-12-21 | Skill `writing-plans` non chargée | elle n'est plus dans la liste des skills de la session reprise ; le plan suit `references/phase-4-plan.md` du skill chantier |
| 2026-12-21 | Pas de lot 0 traceur séparé | l'application rend ses pages côté serveur ; le lot 3 monte la chaîne la plus risquée de bout en bout en mode simulé |
| 2026-12-21 | Le code du compte se crée à la première lecture, sans remplissage par la migration | un code ne peut être tapé qu'après avoir été montré à son titulaire ; la migration reste additive et sans donnée |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| CADRE.md | préparation | écrit le 19.12 |
| SPEC.md | 1 | réécrite le 19.12 après les réponses de Xavier ; lot 1 validé dans sa direction |
| MAQUETTE-parrainage.html | 3 | écrite le 19.12, gate visuel ouvert |
| MAQUETTE-parrainage-app/ | 3 | écrans simulés : `ecran.html`, `parrainage.js`, `parrainage.css`, feuilles et polices du prototype |
| MAQUETTE-parrainage.html | 3 | reprise le 21.12 : versions retenues, trois points ouverts |
| SPEC.md | 1 | mise à jour le 21.12 après le gate visuel |
| PLAN.md | 4 | écrit le 21.12 |
| captures-reelles/ | 6 | 22 captures des écrans réels (base de vue locale), le 21.12 |
| REVUE.md | 7 | écrite le 21.12 : 14 trouvailles corrigées, 5 à trancher |
| RECETTE.md | 8 | écrite le 21.12, gate prod ouvert |

## Preuves

Commande exécutée et sortie collée. Pas de résumé.

Phase 1, état de `origin/main` et existant cité par la SPEC (WSL, `~/offreGen`, le 2026-12-19) :

```
$ git rev-parse --short origin/main
f3aa82f
$ git grep -i -c -E "parrain|filleul" origin/main -- src templates migrations | wc -l
0
$ git grep -n "Donne le rôle\|donne le rôle" origin/main -- src/Compte/Equipe.php
origin/main:src/Compte/Equipe.php:35:     * Crée le compte du membre, ou donne le rôle à un compte qui existe déjà (son mot de passe ne change pas).
$ git grep -n "prix_normal_centimes IS NULL" origin/main -- src/Donnees/DepotAbonnements.php
origin/main:src/Donnees/DepotAbonnements.php:188:                 WHERE id = :id AND artisan_id = :a AND statut = :paye AND prix_normal_centimes IS NULL',
```

Phase 1, montants du mois (inchangés par les réponses de Xavier). Script jetable qui charge `src/Compte/Abonnement.php` et `src/Compte/CodePromo.php` de f3aa82f et appelle `CodePromo::reduit` (PHP 8.5.13, WSL). Les colonnes « a l'annee » de cette première sortie sont remplacées par la sortie suivante :

```
abonnement | au mois : normal, moitie, avantage | a l'annee : normal, par mois, avantage, premiere annee
Solo lancement | 39.00, 19.50, 19.50 | 420.00, 35.00, 17.50, 402.50
Equipe lancement | 79.00, 39.50, 39.50 | 852.00, 71.00, 35.50, 816.50
Solo plein | 49.00, 24.50, 24.50 | 528.00, 44.00, 22.00, 506.00
Equipe plein | 99.00, 49.50, 49.50 | 1068.00, 89.00, 44.50, 1023.50

cas
filleul Solo au mois, deux premiers paiements : 58.50
Dicta renonce, Solo et Solo : 39.00 ; Solo et Equipe : 59.00 ; un cote a l'annee : 37.00
trois filleuls : 117.00 ; douze filleuls, parrain paie sur un an : 234.00 au lieu de 468.00
parrain a l'annee, plafond : 210.00 = 12 filleuls
code de promotion 20 % sur Solo : 31.20
premiere annee d'un filleul au mois : 448.50 ; apres l'avantage du parrain : 429.00 ; sans parrainage : 468.00 ; part : 8.3 %
ecart avec la prime du commercial (50) : 11.00 soit 22 %

triche (A parrain, B faux filleul Solo au mois)
avantage immediat, memes formules : B paie 19.50, A gagne 19.50, bilan 0.00
avantage immediat, B rembourse : B paie 0.00, A gagne 19.50, bilan +19.50
avantage immediat, A Equipe : B paie 19.50, A gagne 39.50, bilan +20.00
apres le 2e paiement : B paie 58.50, A gagne 19.50, bilan -39.00
apres le 2e paiement, A Equipe plein tarif : B paie 58.50, A gagne 49.50, bilan -9.00
```

Après le gate, montants avec un mois entier à l'année (D-0527) et le code d'un commercial (D-0528), même méthode :

```
abonnement | au mois : normal, avec l'avantage, avantage | a l'annee : normal, avec l'avantage, avantage (un mois)
Solo lancement | 39.00, 19.50, 19.50 | 420.00, 385.00, 35.00
Equipe lancement | 79.00, 39.50, 39.50 | 852.00, 781.00, 71.00
Solo plein | 49.00, 24.50, 24.50 | 528.00, 484.00, 44.00
Equipe plein | 99.00, 49.50, 49.50 | 1068.00, 979.00, 89.00

cas
cas 4 et 5, un cote a l'annee : Dicta renonce a 54.50
cas 10, parrain Solo a l'annee : plafond 210.00 = 6 mois ; 14 filleuls : Dicta renonce a 763.00
cas 15, code d'un commercial : filleul 19.50 puis 39.00 ; Dicta renonce a 69.50 ; ecart avec la prime seule : +19.50 soit +39 %

triche apres le 2e paiement (B faux filleul Solo au mois, paie 58.50)
A Solo a l'annee : gagne 35.00, bilan -23.50
A Equipe a l'annee, lancement : gagne 71.00, bilan +12.50
A Equipe a l'annee, plein tarif : gagne 89.00, bilan +30.50
plafond Equipe a l'annee, lancement : 426.00 = 6 mois ; gain au plus par an : 75.00 pour 351.00 avances
commercial, faux client Solo au mois : prime 50.00, bilan -8.50
```

Aucun test n'existe : rien n'est codé.

Phase 3, contrôle de la page de maquette (`check.js` du skill `maquette`, Chromium 1243) :

```
bureau : largeur 1440/1440, images 0, cassées 0, kit oui
telephone : largeur 390/390, images 0, cassées 0, kit oui
```

Phase 3, les parcours joués par Playwright (script jetable, 62 captures, téléphone 390 px tactile et PC 1440 px). Lignes choisies de la sortie, la dernière vaut pour tout le jeu ; aucune ligne ne porte `"defilement":true` ni plus d'un bouton principal :

```
tel-filleul-a-parrain-an {"defilement":false,"principaux":1,"sous44":[{"t":"Équipe","h":19},{"t":"Sur mesure","h":19}],"croix":[0,0],"gauches":[0,16,18]}
pc-parrain-a-filleuls {"defilement":false,"principaux":1,"sous44":[{"t":"Arrêter le renouvellemen","h":22}],"croix":null,"gauches":[295]}
pc-admin-rempli {"defilement":false,"principaux":0,"sous44":[{"t":"Arrêter","h":36},{"t":"Arrêter","h":36},{"t":"Arrêter","h":36},{"t":"Arrêter","h":36},{"t":"Arrêter","h":36}],"croix":null,"gauches":[43]}
erreurs JavaScript : 0 []
```

Phase 3, la page elle-même, cadres compris :

```
cadres : 13 ; questions : 13
version A, état du champ : Rochat Peinture verra que vous avez utilisé son code.
version B par un lien, champ : ROCH42 ; bouton : S’abonner · CHF 19.50
réponse gardée : {"Q1":{"c":"A"}}
erreurs : 0
```

Non vérifié en phase 3 : le rendu sous WebKit (Safari) ; les liens de texte de 19 à 22 px de haut (« Équipe », « Sur mesure », « Arrêter le renouvellement ») viennent du prototype validé et restent sous 44 px ; la fidélité au pixel avec l'application réelle (la maquette ne charge pas `app.css`).

Gate visuel, 21.12, après la reprise de la maquette (mêmes scripts) :

```
maquette reprise : 3 questions ouvertes, 8 points réglés
bureau : largeur 1440/1440, images 0, cassées 0, kit oui
telephone : largeur 390/390, images 0, cassées 0, kit oui
erreurs JavaScript : 0 []
```

Phase 5, lots 1 à 3 (WSL, `~/offreGen-parrainage`, base `offregen_parrainage_test`, le 2026-12-21).

Suite de départ, avant tout code (les 2 échecs viennent de la migration du lot 1, écrite pendant la passe et pas encore jouée) :

```
Tests: 2696, Assertions: 24899, Failures: 2, Skipped: 2.
1) OffreGen\Tests\Http\SanteTest::testToutVaBien : Failed asserting that 503 is identical to 200.
2) OffreGen\Tests\Http\SanteTest::testRoutePubliqueEnGetSeulement : Failed asserting that 503 is identical to 200.
```

Lot 2, le test avant la classe, puis après (`php vendor/bin/phpunit tests/Compte/ParrainageTest.php`) :

```
Tests: 22, Assertions: 0, Errors: 22.   (Class "OffreGen\Compte\Parrainage" not found)
OK (22 tests, 250 assertions)
```

Lot 3, le test avant le code, puis après (`php vendor/bin/phpunit tests/Http/AbonnementParrainageTest.php`) :

```
Tests: 9, Assertions: 30, Errors: 1, Failures: 7.
OK (9 tests, 79 assertions)
```

Lots 1 à 3 ensemble, avec les tests des codes de promotion et de la structure, puis PHPStan :

```
$ php vendor/bin/phpunit tests/Http/AbonnementCodePromoTest.php tests/Compte/CodePromoTest.php tests/Http/AbonnementParrainageTest.php tests/Compte/ParrainageTest.php tests/Donnees/ColonnesParrainageTest.php
OK (57 tests, 478 assertions)
$ php vendor/bin/phpstan analyse --memory-limit=2G --no-progress
 [OK] No errors
```

Non vérifié à ce stade : la suite entière après les lots 1 à 3 (prévue au lot 12) ; aucun écran regardé (la fenêtre modifiée n'a pas encore de capture).

Phase 5, lots 4 et 5 (même copie, le 2026-12-21).

Lot 4, les tests avant le code, puis après, avec les factures et les avis existants :

```
Tests: 42, Assertions: 395, Errors: 1, Failures: 2.
$ php vendor/bin/phpunit tests/Compte/FactureAbonnementTest.php tests/Compte/ParrainageTest.php tests/Http/AbonnementParrainageTest.php tests/Http/FacturesPayrexxTest.php tests/Http/AbonnementCodePromoTest.php tests/Donnees/DepotPayrexxTest.php tests/Compte/AvisAbonnementTest.php
OK (74 tests, 622 assertions)
```

Lot 5, le test avant le code, après le premier jet (le cas 13 échoue : le parrain payait 19.50 deux fois), puis après la correction, avec tout `tests/Paiement`, `tests/Compte` et les tests de l'abonnement :

```
Tests: 10, Assertions: 59, Errors: 10.
Tests: 10, Assertions: 122, Failures: 1.   (testLeMoisAttendLaFinDUnCodeDePromotion : attendu 3900, reçu 1950)
$ php vendor/bin/phpunit tests/Paiement tests/Http/AbonnementParrainageTest.php tests/Http/AbonnementCodePromoTest.php tests/Http/PayrexxSimuleTest.php tests/Http/PayrexxWebhookTest.php tests/Donnees/DepotPayrexxTest.php tests/Compte
OK (549 tests, 3487 assertions)
```

Phase 5, lots 6 et 7 (même copie, le 2026-12-21).

Lot 6, le test avant la correction (le défaut de l'existant), puis après, avec la reprise et les codes existants :

```
1) ParrainagePrelevementTest::testApresUnRefusLeParrainGardeSonMoisUneSeuleFois : attendu 3900, reçu 1950
$ php vendor/bin/phpunit tests/Paiement/ParrainagePrelevementTest.php tests/Http/AbonnementReprisePayrexxTest.php tests/Http/AbonnementCodePromoTest.php tests/Http/AbonnementParrainageTest.php
OK (36 tests, 389 assertions)
```

Lot 7, le test avant le code, puis après ; le schéma des écrans ; les tests de système et des routes réservées ; PHPStan :

```
Tests: 7, Assertions: 14, Failures: 7.
OK (7 tests, 41 assertions)
$ python3 outils/schema-ecrans.py
79 écrans rangés, 0 à classer, 34 d'administration
$ php vendor/bin/phpunit tests/Systeme tests/Http/ReserveAuTitulaireTest.php tests/Http/ReglagesParrainageTest.php tests/Http/ColleguesTest.php
OK (77 tests, 416 assertions)
$ php vendor/bin/phpstan analyse --memory-limit=2G --no-progress
 [OK] No errors
```

Phase 5, lots 8 à 12 (même copie, le 2026-12-21).

Lots 8, 9 et 10, le test avant le code puis après :

```
Lot 8  : Tests: 20, Failures: 3.            puis OK (20 tests, 144 assertions)   (lien, fenêtre, rubrique)
Lot 9  : Tests: 4, Errors: 1, Failures: 2.  puis OK (4 tests, 32 assertions)     (tests/Http/AdminParrainsTest.php)
Lot 10 : Errors: 1, Failures: 3.            puis OK (12 tests, 45 assertions)    (récapitulatif et courriel)
```

Lot 11, la migration, le test avant le code puis après, PHPStan :

```
$ APP_ENV=test php vendor/bin/doctrine-migrations migrations:migrate --no-interaction
$ php vendor/bin/phpunit tests/Http/AbonnementParrainageTest.php tests/Donnees/ColonnesParrainageTest.php
Tests: 18, Assertions: 151, Failures: 2.
$ php vendor/bin/phpunit tests/Http/AbonnementParrainageTest.php tests/Donnees/ColonnesParrainageTest.php tests/Http/LienParrainageTest.php tests/Http/AbonnementCodePromoTest.php
OK (32 tests, 296 assertions)
$ php vendor/bin/phpstan analyse --memory-limit=2G --no-progress
 [OK] No errors
```

Lot 12, le test avant le code (trois échecs attendus et une erreur de mon test, corrigée), puis après :

```
$ php vendor/bin/phpunit tests/Http/IsolationParrainageTest.php tests/Http/AbonnementParrainageTest.php tests/Http/AdminParrainsTest.php tests/Http/ReglagesParrainageTest.php
Tests: 29, Assertions: 266, Errors: 1, Failures: 3.
  testLesVieuxEssaisSEffacent : Failed asserting that 1 is identical to 0.
  testUnCodeDePromotionNePrendPasLeNomDUnCodeDeParrainage : Failed asserting that 303 is identical to 422.
  testLEcranAbonnementDitLeMoisPose : « Ensuite : CHF 39 » absent
$ php vendor/bin/phpunit tests/Http/IsolationParrainageTest.php tests/Http/AbonnementParrainageTest.php tests/Http/AdminParrainsTest.php tests/Http/ReglagesParrainageTest.php tests/Http/CodesPromoAdminTest.php tests/Http/AbonnementCodePromoTest.php
OK (45 tests, 437 assertions)
$ php vendor/bin/phpstan analyse --memory-limit=2G --no-progress
 [OK] No errors
```

Phase 6, la suite entière (le 2026-12-21, de 15:47:50 à 15:56:25) :

```
$ php vendor/bin/phpunit
Time: 08:34.141, Memory: 274.50 MB
OK, but some tests were skipped!
Tests: 2775, Assertions: 25669, Skipped: 2.
```

Phase 6, la sonde de `design-dicta` sur les écrans réels (base `offregen_parrainage_vue`, http://localhost:8137, option `--repris`) :

```
$ node controler.js --etat etat-rochat.json --repris /reglages/parrainage /abonnement
parrainage à 390, 1024, 1440 px : rien à signaler ; abonnement à 390, 1024, 1440 px : rien à signaler
0 défaut(s), 0 point(s) à voir.
$ node controler.js --etat etat-vide.json --repris /reglages/parrainage /abonnement "/abonnement/nouveau?code=KRCH42"
0 défaut(s), 0 point(s) à voir.
$ node controler.js --etat etat-admin.json --repris /admin/parrains
0 défaut(s), 0 point(s) à voir.
$ node controler.js --etat etat-vide.json --repris --ouvrir 'a[href="/abonnement/nouveau"]' /abonnement
abonnement à 390 px : DÉFAUT règle 2 : lignes de gauche : 16 px (div.achat) ; 20 px (h2)     (1024 : 248 et 252 ; 1440 : 456 et 460)
3 défaut(s), 0 point(s) à voir.
$ git diff origin/main --stat -- public/css templates/base.html.twig
 public/css/achat.css | 12 ++++++++++++
 public/css/admin.css |  5 +++++
```

Phase 6, la fenêtre jouée par l'interface (`vue-fenetre.js`, compte gratuit, 390, 1024 et 1440 px), une ligne par état à 390 px ; mêmes textes aux deux autres largeurs, lignes de gauche à 248 et 456 px :

```
1-vide       | défile non | principaux ["S'abonner · CHF 39 / mois"] | gauches titre 16, cartes 16, libellé 16, champ 16, bouton 16 | champ 48 px, « Appliquer » 48 px
2-parrain    | principaux ["S'abonner · CHF 19.50"] | état « Rochat Peinture verra que vous avez utilisé son code. » (role status)
               cartes « Au mois CHF 19.50 le premier mois Puis CHF 39 », « À l'année CHF 385 la première année Puis CHF 420 par an »
3-parrain-an | principaux ["S'abonner · CHF 385"]
4-refus      | principaux ["S'abonner · CHF 420 / an"] | état « Code non valable. » (role alert)
5-trop       | après dix codes refusés : état « Trop d'essais. Réessayez dans une heure. », le code juste KRCH42 ne montre plus le nom
erreurs JavaScript : 0 aux trois largeurs
base : parrainage_essai, compte 4 : 10 lignes (la saisie fermée ne compte plus)
```

Phase 6, l'arrêt d'un code joué dans le navigateur (`vue-arret.js`) :

```
après Arrêter : … Rochat Peinture KRCH42 3 1 1 0 0.00 Code arrêté     (message « Code KRCH42 arrêté. » avec « Annuler »)
code arrêté, tapé par un compte gratuit : Code non valable.
après Annuler : … Rochat Peinture KRCH42 3 1 1 0 0.00 Arrêter
journal_admin : code_parrainage_arrete KRCH42, puis code_parrainage_rouvert KRCH42
```

Phase 6, complément (le 2026-12-21) : cas 16, WebKit, parcours d'argent par l'interface.

```
$ php vendor/bin/phpunit tests/Paiement/ParrainagePrelevementTest.php
OK (12 tests, 153 assertions)
$ node vue-webkit.js        (WebKit, iPhone 13, http://localhost:8137, base offregen_parrainage_vue)
rubrique : défile false | bouton : Partager 99x44
abonnement : défile false | Dicta Solo, au mois … Prochain paiement : 10 janvier 2027, CHF 19.50 Ensuite : CHF 39
champ en saisie : taille du texte 16px
fenêtre avec code : défile false | Rochat Peinture verra que vous avez utilisé son code. | S'abonner · CHF 19.50
erreurs JavaScript : 0
$ node vue-argent.js 1, 2, 3, puis 4 trois fois        (Chromium, paiement simulé)
fenêtre : Rochat Peinture verra que vous avez utilisé son code. | S'abonner · CHF 19.50
abonnement du filleul : … Prochain paiement : 21 janvier 2027, CHF 39
2-filleul après : … Prochain paiement : 21 février 2027, CHF 39
rubrique du parrain : … 2 mois à moitié prix à venir. Menuiserie Cuenat Acquis …
4-parrain-a : avant CHF 19.50, Ensuite : CHF 39 ; après CHF 19.50, Ensuite : CHF 39
4-parrain-b : après Prochain paiement : 10 mars 2027, CHF 39
4-parrain-c : page simulée CHF 39
paiement_abonnement : Cuenat 1950 (filleul), 3900 ; Rochat 1950 (parrain, 1 mois), 1950 (parrain, 1 mois), 3900
parrainage : Menuiserie Fleury pris 1950 ; Menuiserie Cuenat pris 1950
courriel : To: rochat@exemple.ch, objet « Votre prochain mois est à moitié prix »
factures (PyMuPDF) :
  cuenat 1 : Dicta Solo | Abonnement mensuel | 39.00 | Parrainage, code KRCH42, premier mois à moitié prix | − 19.50 | Total | CHF 19.50
  rochat 3 : Dicta Solo | Abonnement mensuel | 39.00 | Parrainage, un mois à moitié prix | − 19.50 | Total | CHF 19.50
  rochat 5 : Dicta Solo | Abonnement mensuel | 39.00 | Total | CHF 39.00
  cuenat, paiement 3 (celui de Rochat) -> 404
```

Phase 7, les tests de la revue avant les corrections, puis après (le 2026-12-21) :

```
$ php vendor/bin/phpunit tests/Paiement/ParrainagePrelevementTest.php tests/Http/LienParrainageTest.php tests/Http/IsolationParrainageTest.php tests/Http/AbonnementParrainageTest.php tests/Compte/ParrainageTest.php
Tests: 66, Assertions: 684, Errors: 2, Failures: 10.
  erreurs : Parrainages::rendre() et DepotParrainages::purgerEssais() absentes
  échecs : testApresUnRefusLeParrainGardeSonMoisUneSeuleFois, testUnParrainALAnneeCumuleSesMoisAuFilDeLAnnee,
           testUnPassageASoloProgrammeNeConsommePasLeMois, testLePaiementDUnPassageAEquipeNEstPasUnDeuxiemeMois,
           testUnParrainQuiRevientRetrouveSonMois, testUnFilleulRembourseApresCoupNeDonneRien,
           testLeLienPoseUnTemoinEtRemplitLeChamp, testLeTemoinNeContournePasLeFrein,
           testUnCompteFermeOuEffaceNeSeLitPlus, testLaRubriqueNAnnoncePasPlusDeSixMoisALAnnee
  (testChacunRecoitLAvantageDeSonAbonnement et testUnParrainQuiEstAussiFilleul passaient déjà)
$ php vendor/bin/phpstan analyse --memory-limit=2G --no-progress
 [OK] No errors
$ php vendor/bin/phpunit        (suite entière, de 16:14:27 à 16:23:03)
Time: 08:35.678, Memory: 274.50 MB
OK, but some tests were skipped!
Tests: 2787, Assertions: 25812, Skipped: 2.
```

Phase 6 rejouée après les corrections, par l'interface, en local (`vue-argent2.js`, serveur relancé avec `PARRAINAGE_DELAI_JOURS=0`) :

```
vide fenêtre : Votre mois à moitié prix, grâce à Cuisines Theurillat. | S'abonner · CHF 19.50
vide abonné : … Prochain paiement : 21 janvier 2027, CHF 39
fleury2 fenêtre : Rochat Peinture verra que vous avez utilisé son code. | S'abonner · CHF 19.50
fleury2 après le deuxième prélèvement : … Prochain paiement : 21 février 2027, CHF 39
rochat, rubrique : … 1 mois à moitié prix à venir. Électricité Fleury Acquis …
rochat, abonnement : … Prochain paiement : 10 avril 2027, CHF 19.50 Ensuite : CHF 39
paiement_abonnement : Carrelage Membrez 1950 (parrain, 1 mois) ; Électricité Fleury 1950 (filleul), 3900
parrainage : Cuisines Theurillat -> Carrelage Membrez, pris 1950 ; Électricité Fleury -> Rochat Peinture, confirmé, posé
```
