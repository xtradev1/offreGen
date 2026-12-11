---
chantier: Suivi des affiches par code QR
slug: 2026-12-11_affiches-qr
phase: 8
statut: gate_ouvert
gate_attendu: prod
profil: ~/offreGen/.claude/atoz-profile.md
---

## Prochaine action

Attendre la recette de Xavier sur le test (`RECETTE.md`). Ensuite : fusion de `affiches-qr` dans `chantier-voix-offre` sur son accord (règle des branches), puis production par `outils/deployer-production.sh` sur son accord, avant de poser les affiches ; un lot de production se prépare sur dicta.ch (les codes portent l'adresse du site qui les crée).

## En attente de toi

- La recette de `RECETTE.md` sur le test, avec ton iPhone.
- Rallonger la tâche Origin 705 à 18 h.

## Journal

- 2026-12-11 : chantier ouvert. Phase 0 sautée : profil présent (`~/offreGen/.claude/atoz-profile.md`), mais daté du 07.11 (commandes « à créer », test « à créer ») : périmé, à rafraîchir en phase 4.
- 2026-12-11 : relevé sur `origin/chantier-voix-offre` (a9db736) : aucune lecture de `source` ni `utm_` ; `QrLien::svg` et endroid/qr-code présents ; `essai_site` sans origine, rangée créée dans `DepotEssaisSite` (lignes 35 et 45) ; témoin de l'essai posé par `EssaiControleur` ; page de protection des données : paragraphe « Témoins » sans finalité statistique.
- 2026-12-11 : code QR actuel de l'affiche relu : 29 modules (`flyer-src/qr-dicta.svg`, viewBox 0 0 29 29).
- 2026-12-11 : SPEC écrite, gate intention ouvert.
- 2026-12-11 : réponses de Xavier aux boutons : Q1 appareil photo, Q2 un code par exemplaire, Q3 une phrase dans la page de protection des données, Q5 tâche Origin. Registre : D-0251. Origin : tâche 705, sous-tâches 706 à 709 ; conversation rattachée à 706. Le hors périmètre n'a pas été confirmé à part : il sera rappelé sur la maquette.
- 2026-12-11 : branche `affiches-qr` créée (worktree `~/offreGen-affiches-qr`, depuis `origin/chantier-voix-offre` a9db736) ; CSS, polices et logos exportés dans `MAQUETTE-affiches-app/`.
- 2026-12-11 : chantier mis en pause pour la variante « logo en bas » de l'affiche demandée par Xavier (journal du chantier de l'affiche).
- 2026-12-11 : affiche validée (D-0258), épreuve PDF A4 et A3 faite ; reprise du chantier.
- 2026-12-11 : deux messages de Xavier pendant la maquette : combien de personnes à chaque étape, quel client et jusqu'où, l'heure de chaque étape (D-0259). SPEC complétée (« Évolution du 11.12 »), estimation passée de 9 à 15 h.
- 2026-12-11 : prototype cliquable `MAQUETTE-affiches.html` + `MAQUETTE-affiches-app/` (ecran.html, proto.js, proto.css, CSS réel de la branche). Écrans : remise A et B (neuve, déjà remise, nouveau lieu, faite), tableau A et B, vide, menu Plus, lieu (entonnoir, parcours, affiches), parcours (tableau à l'ordinateur, frise au téléphone), préparer des codes. Joué par Playwright (`jouer-affiches.js` dans le scratchpad) : 21 écrans, 0 débordement, 0 erreur JS ; bouton « Remettre ici » inactif avant le choix, actif après ; clic réel dans un cadre de la page : remise A menée jusqu'à « fait ». `check.js` : OK au bureau et au téléphone. Corrigé après lecture des captures : frise du parcours au téléphone (le tableau de trois colonnes était coupé), bouton « Préparer des codes » aligné sur le tableau, entonnoir d'un lieu limité à 480 px.
- 2026-12-11 : gate visuel ouvert.
- 2026-12-11 : réponses de Xavier à la maquette (D-0262) ; demande de fabriquer le PDF des affiches dans l'administration (D-0263). SPEC complétée, estimation 18 h. Maquette réduite à ce qui reste ouvert : écrans « Préparer des affiches » et « 20 affiches prêtes », question du fond perdu. Rejouée : 0 débordement, 0 erreur ; `check.js` OK.
- 2026-12-11 : gate visuel passé : écran « Préparer des affiches » validé, impression X (format exact, sans fond perdu) (D-0265). Conversation rattachée à Origin 707.
- 2026-12-11 : phase 4. Règles relues (`CODING_RULES.md`, `docs/SECURITE.md`, `docs/DEPLOIEMENT.md`) ; maillons relevés dans le code (`Route`, `Noyau`, `Garde`, `EssaiControleur`, `EssaisSite`, `DepotEssaisSite`, migrations `offre`, `abonnement`, `paiement_abonnement`). Worktree équipé : `.env`, `.env.test.local`, `composer install`. Essai FPDI réussi (preuve ci-dessous). `composer.json` et `composer.lock` du worktree portent déjà `setasign/fpdi` et `setasign/fpdf` (non commité, lot 3). `PLAN.md` écrit : contrat technique, signatures, trois décisions fragiles, lots 0 à 8.
- 2026-12-11 : affiche sans code produite par le chantier de l'affiche : page `hie r02v`, PDF recoupés au format exact (297 × 210 et 420 × 297 mm), gardés dans le scratchpad pour le lot 3 (`affiche-A4.pdf`, `affiche-A3.pdf`).
- 2026-12-11 : phase 5 commencée. Bases créées : `offregen_affiches_test` (suites), `offregen_affiches_vue` (recette locale), à supprimer à la clôture. Suite de départ verte : 2427 tests.
- 2026-12-11 : lot 0 (traceur) fait : `/a/{code}`, `/affiches/etape`, `/admin/affiches` en dur, `essai.js` lit `?p=`, l'efface de l'adresse et envoie l'étape `page`. Joué dans Chromium : 302, adresse revenue à `/`, POST 204.
- 2026-12-11 : lot 1 (migration `Version20261211100001`) fait. `parcours.essai_id` retiré du plan : `essai_site.parcours_id` suffit, deux clés étrangères croisées auraient fait doublon. `BaseDeTest::vider` connaît les six tables.
- 2026-12-11 : lot 2 (codes et lots) fait. Route `/A/{code}` ajoutée : le code QR porte l'adresse en capitales et le routage distingue les casses. Codes tirés dans des listes de chaînes (un code tout en chiffres deviendrait un entier en clé de tableau).
- 2026-12-11 : lot 3 (PDF) fait : `setasign/fpdi` 2.6 et `setasign/fpdf` 1.8 (composer audit : aucune alerte), fonds `templates/affiche/affiche-A4.pdf` et `-A3.pdf` (sha256 9356694503cb6f7b… et 72b99e52aa8db4f5…), `PdfAffiches`, `PdfDessin`. Test écrit après le code : prouvé capable d'échouer (code décalé de 1 mm : 2 échecs). PDF téléchargé par le bouton de l'écran : 20 pages, 164 Ko ; décodage OpenCV page par page, aucun code faux.
- 2026-12-11 : la ligne de justification des deux dépendances au roadmap de la branche reste à écrire au commit.
- 2026-12-11 : Xavier, « continue avec les lots 4 à 8 » ; sa question sur les présentoirs retirée par lui (« oublie mon point sur les présentoirs »).
- 2026-12-11 : lot 4 (remise) fait : écran de remise en variante B pour toute l'équipe sur `/a/{code}` et `/A/{code}`, nouveau lieu, « Annuler » (dernière remise seulement, 10 minutes), même lieu deux fois sans nouvelle remise, message « Annuler » ajouté au gabarit de l'administration.
- 2026-12-11 : lot 5 (parcours) fait : `Parcours`, `DepotParcours`, jeton de 256 bits dont seule l'empreinte est en base, valable 24 heures ; robots des aperçus de liens écartés (un navigateur sans tête ne l'est pas) ; étapes de la page envoyées par `essai.js` (page, essai, micro, micro refusé, offre), dictée, métier, courriel et compte notés dans `EssaisSite` ; une dictée refaite après un rechargement retrouve le parcours par le témoin de l'essai.
- 2026-12-11 : lot 7 (conservation) fait avec le lot 5 : `Parcours::purger` dans `bin/supprimer-demos`.
- 2026-12-11 : lot 6 (suivi) fait : tableau par lieu (A), lieu (entonnoir, parcours, affiches), frise d'un parcours, ligne « Affiches » du « Plus » de l'administrateur. Corrigé en route : « abonné » compte aussi l'abonnement payé par QR-facture (`abonnement.paye_le`), pas seulement Payrexx ; la liste d'un lieu tient compte de la première offre et du paiement pour dire « jusqu'à ».
- 2026-12-11 : recette de bout en bout dans Chromium (serveur local, IA factice) : remise à un nouveau lieu, scan d'un visiteur, essai avec le faux micro, frise lue dans l'administration.
- 2026-12-11 : lot 8 écrit dans le worktree : puce « Mesurer l'effet des affiches » et phrase des témoins (le témoin de l'essai retrouve l'affiche d'une dictée refaite après un rechargement), version du 11 décembre 2026. Relecteur XtraDev : trois tours, « Prêt ». Diff montré à Xavier, son accord attendu avant tout commit.
- 2026-12-11 : suite complète verte, 2463 tests. Une première passe rouge (252 erreurs) venait de deux suites lancées sur la même base : une commande d'arrière-plan que je croyais morte tournait encore.
- 2026-12-11 : textes de la page de protection des données validés par Xavier (D-0275). Dossier du chantier recopié dans la branche : il fait foi ici désormais. Commit `0824354` sur `affiches-qr`, poussé.
- 2026-12-11 : intégration avec le test. `test-affiches` = `origin/test-refonte` + `affiches-qr`, fusion sans conflit ; seuls `config/routes.php` et `Conteneur.php` avaient bougé des deux côtés. Suite complète sur le code fusionné : 2512 tests verts, 2 sautés (de la refonte). Premier déploiement arrêté pendant l'attente du verrou : deux autres sessions déployaient, et le script aurait remplacé leur version sans prévenir (il ne s'arrête que si la version en service contient le commit). Le test servait ensuite `2d99ccc` (test-refonte, test-payrexx compris), fusionné à son tour (`7599832`), vérifié en service juste avant de relancer.
- 2026-12-11 : déploiement de `7599832` : tests du déploiement verts (2517), migration jouée, sonde verte. Sur le site : code inconnu 302 vers `/`, étape sans jeton 403, tableau 404 sans session, page de protection des données à la nouvelle version ; écrans d'administration vus en lecture seule (téléphone et ordinateur), aucune erreur JavaScript. Relevé en passant : la pastille « ADMIN » est blanche sur crème à l'ordinateur sur toutes les pages de l'administration de la refonte (défaut de la refonte). Registre : D-0288.

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-12-11 | Dossier du chantier dans la copie SynologyDrive, à côté de celui de l'affiche, jusqu'au gate ; il passe dans la branche `affiches-qr` en phase 4. | Xavier ouvre les liens de cette copie dans VS Code, pas ceux de WSL. |
| 2026-12-11 | Pas de témoin de suivi ; l'origine voyage dans l'adresse (`?o=`) jusqu'à la première dictée. | Aucune nouvelle finalité de témoin dans la page de protection des données. |
| 2026-12-11 | Remise ouverte à toute l'équipe ; chiffres, parcours et lots à l'administrateur seul. | Un commercial peut poser des affiches ; les parcours montrent des courriels de prospects de tous les commerciaux, et `PorteeEquipe` limite un commercial à ses propres artisans. |
| 2026-12-11 | PDF de l'affiche rangés dans `templates/affiche/`. | Gabarit hors de la racine web ; un dossier `ressources/` s'écarterait de l'arborescence de CODING_RULES. |
| 2026-12-11 | Code dessiné en un seul chemin rempli, niveau de correction Q, 25 modules. | Un remplissage par module laisse des filets clairs (essai) ; Q tient en 25 modules avec l'adresse en capitales. |
| 2026-12-11 | Première offre : la première offre du compte postérieure à sa création. | L'offre d'essai appartient déjà au compte du visiteur. |
| 2026-12-11 | Une dictée refaite sans le jeton (page rechargée) retrouve son parcours par le témoin de l'essai, et la page de protection des données le dit. | Sinon le suivi perd l'essai à chaque rechargement ; si Xavier refuse la phrase des témoins, `Parcours::rattacherEssai` perd ce repli. |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `SPEC.md` | 1 | validé par les réponses du 11.12 (D-0251) |
| `MAQUETTE-affiches.html`, `MAQUETTE-affiches-app/` | 3 | validé (D-0262, D-0265) |
| `PLAN.md` | 4 | écrit le 11.12 |

## Preuves

### Phase 1

```
$ git grep -n -iE "utm_|'source'|\"source\"|source=|origine_" origin/chantier-voix-offre -- src public/js config templates
(aucune ligne hors public/js/vendor et des clés 'source' du catalogue : Integration.php:56, Regroupement.php:170 et 178)
$ grep -o 'viewBox="[^"]*"' flyer-src/qr-dicta.svg
viewBox="0 0 29 29"
```

### Phase 4 : essai FPDI

```
$ php ~/spike.php        (FPDI 2.6 + endroid Bacon\MatrixFactory, niveau Q, un seul chemin rempli)
A4 K7F3Q : 25 modules, module 1.42 mm      (idem M2R8T, B6T2M)
A3 K7F3Q : 25 modules, module 2.008 mm     (idem M2R8T, B6T2M)
$ python (PyMuPDF + OpenCV QRCodeDetector, chaque page à 72, 150 et 300 dpi)
A4 3 pages, 297.0 x 210.0 mm, images: 0 ; A3 3 pages, 420.0 x 297.0 mm, images: 0
décodés 18 sur 18     (page 1 'HTTPS://DICTA.CH/A/K7F3Q', page 2 '…/M2R8T', page 3 '…/B6T2M')
$ boîte du code mesurée dans l'épreuve validée (bord coupé)
A4 code QR : x 8.934 y 166.230, 35.588 x 35.522 mm   →  centre (26.728 ; 183.991)
A3 code QR : x 12.627 y 235.090, 50.330 x 50.236 mm  →  centre (37.792 ; 260.208)
```

### Phase 5 : lots 0 à 3

```
$ php vendor/bin/phpunit            (avant tout changement, base offregen_affiches_test)
OK (2427 tests, 20848 assertions)
$ php vendor/bin/phpunit tests/Http/AffichesTraceurTest.php     (avant le code)
Tests: 3, Assertions: 5, Failures: 3
$ node traceur.js                   (Chromium, serveur local 8111)
adresse finale : /
réponses : 302 /a/K7F3Q | 204 /affiches/etape
$ php vendor/bin/phpunit tests/Donnees/ColonnesAffichesTest.php (avant la migration)
Tests: 4, Assertions: 8, Failures: 4
$ php vendor/bin/phpunit            (après les lots 0 à 2)
OK (2441 tests, 22974 assertions)
$ php vendor/bin/phpunit tests/Http/AffichesLotsTest.php tests/Http/DroitsEquipeTest.php tests/Affiche
OK (20 tests, 2333 assertions)
$ mutation : $x0 = $cx - $cote / 2 + 1.0 ; php vendor/bin/phpunit tests/Affiche/PdfAffichesTest.php
Tests: 3, Assertions: 17, Failures: 2        (source restaurée : OK, 3 tests)
$ php vendor/bin/phpstan analyse
[OK] No errors
$ node lot2.js                      (téléphone 390 px et ordinateur 1440 px)
tel après « Préparer le PDF » : /admin/affiches/lots/1 | h1 : 20 affiches prêtes | bouton : 1 | erreurs JS : 0
pc après « Préparer le PDF » : /admin/affiches/lots/2 | h1 : 20 affiches prêtes | bouton : 1 | erreurs JS : 0
$ node lot3.js ; décodage OpenCV de chaque page, comparé aux codes de la base dans l'ordre
A4 lot 3 : 20 pages, 297 x 210 mm, 19 justes à 100 dpi ; la page 19 (5L2TP) se lit à 200 et 300 dpi, pas en dessous
A3 lot 4 : 20 pages, 420 x 297 mm, 19 justes à 100 dpi ; la page 12 (66VEJ) se lit à 72, 150, 200, 300 dpi, pas à 100
aucun code lu de travers ; le dessin du code en échec est net (capture regardée)
```

Non vérifié : le scan par un vrai téléphone. OpenCV rate parfois à basse résolution ; l'appareil photo de l'iPhone se juge à la recette, sur une épreuve imprimée.

### Phase 5 : lots 4 à 7

```
$ php vendor/bin/phpunit tests/Http/AffichesRemiseTest.php
OK (6 tests, 53 assertions)
$ php vendor/bin/phpunit tests/Affiche tests/Http/AffichesRemiseTest.php tests/Http/EssaiSiteTest.php
OK (54 tests, 2880 assertions)
$ mutation : accroche noterCompte retirée ; --filter testUnScanSuitLeVisiteurJusquASonCompte
Tests: 1, Assertions: 14, Failures: 1        (source restaurée : OK, 19 assertions)
$ php vendor/bin/phpunit tests/Http/AffichesSuiviTest.php
OK (5 tests, 44 assertions)
$ php vendor/bin/phpstan analyse
(aucune erreur)
$ node recette.js                   (Chromium, faux micro, serveur local 8111, TRANSCRIPTION=factice EXTRACTION=factice)
2. après « Remettre ici » : /a/5DCKH | sous-titre : Chez Comptoir du bâtiment, Delémont, depuis le 11.12. | message : Remise à Comptoir du bâtiment.
3. visiteur arrivé sur : /
   écran de l'essai : metier | étapes envoyées par la page : page, essai, micro
4. en base : scan,page,essai,micro,dictee
erreurs JS : aucune
```

### Phase 6 : vérification d'ensemble

```
$ php vendor/bin/phpunit            (seule, base offregen_affiches_test)
OK (2463 tests, 23176 assertions)
```

### Phase 8 : intégration et déploiement du test

```
$ git merge --no-edit affiches-qr           (sur origin/test-refonte 9d0a53d, puis 2d99ccc)
(aucun conflit)
$ php vendor/bin/phpunit                     (code fusionné ecfc0f2, base offregen_affiches_test)
Tests: 2512, Assertions: 23684, Skipped: 2.
$ outils/deployer-test.sh                    (7599832)
Tests: 2517, Assertions: 23743, Skipped: 2.
[notice] Migrating up to OffreGen\Migrations\Version20261211100001
LU     /sante : {"commit":"75998320397b904f3011d8a50f5c433f998e1bc2","base":"ok","migrations":"ok"}
SONDE VERTE
$ curl (lecture)
scan code inconnu : 302 -> https://easy-offres.xtradev.ch/ ; etape sans jeton : 403 ; admin affiches sans session : 404
```

## Suivi Origin

Tâche 705 du projet offreGen (44), 9 h dans Origin (18 h estimées depuis le 11.12, à rallonger par Xavier). Sous-tâches : 706 conception et maquette (faite), 707 code et tests (fait), 709 recette (en cours), 708 lot d'affiches, 709 revue, phrase de protection des données, recette.
