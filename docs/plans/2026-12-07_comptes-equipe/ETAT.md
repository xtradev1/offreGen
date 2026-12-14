---
chantier: Comptes Équipe à 3 utilisateurs
slug: 2026-12-07_comptes-equipe
phase: 7
statut: en_cours
gate_attendu: aucun
profil: .claude/atoz-profile.md
---

## Suivi Origin

- Projet 44 (offreGen). Tâche 677 « Comptes Équipe à 3 utilisateurs : acheter Équipe dans l'application ».
- Sous-tâches : 678 conception, 679 maquette, 680 plan, 681 utilisateurs et invitation, 682 achat et passage depuis
  Solo, 683 vérification et revue, 684 recette. Conversation rattachée à 678 le 2026-12-07.

## Prochaine action

Code fini et vérifié en local, revue faite (`REVUE.md`). Avec l'accord de Xavier : commit sur `comptes-equipe-2`,
fusion de `origin/test-refonte` (D-0366 : test à `6a270da`), déploiement par `outils/deployer-test.sh`, migrations
`Version20261214200001`, `Version20261214210001`, `Version20261215080001` sur la base du test, puis `RECETTE.md`
(phase 8) et recette par l'interface, paiement de passage par carte de test compris.

## En attente de toi

- Répondre aux questions restantes du prototype (A2, C3, E1, F2, F3, I1, I2). I1 et I2 sont codés comme proposés :
  ordre des rubriques (Équipe après Mon entreprise), un membre n'a que Courriels et Mot de passe, pas de Mes prix.
- Dire si je commite et déploie sur le test (commit, fusion de `origin/test-refonte`, `outils/deployer-test.sh`).
- Le paiement réel par Payrexx du passage de Solo à Équipe (56.35 puis 79) ne se prouve que sur le test : à essayer
  avec une carte de test (décision fragile 2 du plan).

## Journal

- 2026-12-07 : Xavier, après sa recette du parcours d'achat : Équipe doit s'acheter ; « 3 utilisateurs d'abord » ;
  chacun voit tout, le titulaire seul gère, passage de Solo à Équipe dès la demande. « oui crée la tâche et ouvre le
  chantier ». Branche `comptes-equipe` depuis `origin/chantier-voix-offre` (`12cf9e4`), copie `~/offreGen-comptes-equipe`.
- 2026-12-07 : phase 0, le profil existe. Phase 1 : inventaire de l'existant par un agent `Explore` (Sonnet), points
  clés vérifiés dans le code (`Authentification.php:21`, `Equipe::inviter`, `LiensAcces`, `Abonnement::EN_LIGNE`,
  `DroitDeDicter`). `SPEC.md` écrit. Phase 2 sautée : un chantier, découpé en lots au plan. Gate intention ouvert.
- 2026-12-07 : Xavier tranche les cinq points (arrondi aux 5 centimes au lieu du franc) et ajoute : aucune limite de
  personnes, 3 places par défaut réglables en quelques clics, formules sur mesure créées par lui. `SPEC.md` : point 9
  (formules en base), hors périmètre et critères réécrits. Charge en hausse : environ 8 h de plus que les 30 h
  estimées (table des formules, écran d'administration, attribution sur mesure). Gate intention rouvert sur ces ajouts.
- 2026-12-07 : Xavier : arrondi en faveur du client ; titulaire Solo invité ailleurs : fermer son compte (30 jours)
  ou autre adresse par le lien ; fermeture par lui dans l'administration ; formules réglables sur une branche à part,
  changements programmés. Les formules partent dans la tâche 685 (`formules-reglables`, `docs/plans/2026-12-07_formules-reglables`),
  qui passe avant. Ajout du point 10 (fermeture d'un compte), estimé à 3 h de plus sur la tâche 677.

- 2026-12-14 (chat refonte PC) : gate intention passé (Q3), Q1 A (effet au paiement), Q2 validé (sans formules
  réglables, 3 places en constante), D-0355. Nouvelle branche `comptes-equipe-2` depuis `522c7fb`, copie
  `~/offreGen-equipe`. `SPEC.md` : section « Mise à jour du 2026-12-14 ». Conversation rattachée à la tâche 677.

- 2026-12-14 (chat refonte PC) : phase 3. Prototype cliquable des huit parcours (achat, passage depuis Solo, invitation,
  arrivée, adresse déjà utilisée, vue de l'invité, retrait, fermeture par Xavier), deux versions côte à côte et PC.
  Moteur à part (`PROTOTYPE-comptes-equipe-app/equipe.js`) sur la feuille du prototype de la refonte. Joué par
  Playwright au téléphone et sur PC (73 captures relues en planches), page contrôlée par `check.js`. Textes passés
  au relecteur. Gate visuel ouvert.

- 2026-12-14 : réponses de Xavier au prototype, inscrites au registre (D-0356 à D-0362). Gate visuel passé : « tu peux
  déjà avancer ». Prototype repris : carrousel des formules et prix à l'année en petit, « Annuler l'invitation »
  visible, refus de l'adresse d'un autre compte au moment d'inviter (parcours 5 refait, état « Prise entre-temps »),
  sélecteur « Mes offres » / « Toutes », message « Abonnement non payé, dictée fermée. Voir avec Camille Test. »,
  nouveau parcours 9 (ordre des réglages, accès de l'invité), lien expiré sans bouton. Joué par Playwright au
  téléphone et sur PC (88 captures, glissement au doigt compris), page contrôlée. Relecteur : deux corrections
  appliquées (« gérés par », « Vous n'avez encore dicté aucune offre. ») ; son bloquant sur les prix écarté (fiche
  périmée, D-0308 fixe 39 et 420). Phase 4 ouverte, conversation rattachée à la sous-tâche Origin 680.

- 2026-12-14 : phase 4. Relevé du code par un agent `Explore` (Sonnet), points repris dans le plan relus à la source
  (`FORMULES`, `EN_LIGNE`, `'solo'` en dur aux lignes 254 et 316 d'`AbonnementControleur`, facture à une ligne, aucune
  colonne d'auteur sur `offre`, `compterPeriodeReduite` appelé aussi à l'ouverture). Proposition I1 corrigée dans le
  prototype : « Phrases du document » manquait. `PLAN.md` écrit : contrat technique, signatures, trois décisions
  fragiles, lots 0 à 10, environ 34 h.

- 2026-12-14 : Xavier, « Ok pour Solo à l'année, seulement Équipe à l'année » (D-0364). SPEC et PLAN (lot 6) à jour.

- 2026-12-14 : phase 5, « go enchaîne tous les lots jusqu'au blocage » (Xavier). Base de test à part créée
  (`offregen_equipe_test`, droits recopiés de `offregen_test`), suite de référence verte (2550 tests). Lot 0 : rubrique
  Équipe, profil corrigé. Avant le lot 1, modèle revu (PLAN, « Le modèle ») : le titulaire reste la ligne `artisan`,
  `personne` ne porte que membres et invitées, aucune reprise. Lot 1 : migration additive, annulée puis rejouée. Lot 2 :
  connexion, mot de passe et lien d'oubli d'un membre, session par personne, rôle de l'équipe de Dicta jamais hérité,
  adresse unique sur les deux tables. Lot 3 : `ReserveAuTitulaire` (404 pour un membre), `/reglages` mène un membre à
  ses courriels. Lot 4 : inviter, renvoyer, annuler, retirer, rejoindre, message de retrait à la connexion, écrans rangés
  dans `docs/ecrans/ecrans.json`. Une suite lancée pendant que j'écrivais le code n'a pas été retenue comme preuve.

- 2026-12-14 (soir) : lots 5 à 10. Lot 5 : Équipe s'achète en ligne (`EN_LIGNE`, plus de délai de grâce, D-0269 ;
  quatre tests qui encodaient l'ancien délai de grâce ou « Équipe sur appel » mis à jour). Lot 6 : passage de Solo à
  Équipe par le mécanisme des codes de promotion, Solo résilié par `ReprisePayrexx` (déjà en place : `PassageEquipe`
  prévu au plan inutile), facture à trois lignes ; colonnes `deduction_*` (migration `Version20261214210001`). Lot 7 :
  qui a dicté (`enregistrement.personne_id`, `offre.dicte_par`), sélecteur « Mes offres » / « Toutes », courriels de
  dictée au membre. Lot 8 : vue du membre (pas de Mes prix, réglages à lui, bandeau D-0361, ruban de paiement caché).
  Lot 9 : formules au téléphone en carrousel, montant facturé sous le prix ; styles des écrans neufs ; captures en
  local (base `offregen_equipe_vue`, comptes inventés, port 8031) relues au téléphone et sur PC, glissement au doigt
  joué dans l'application. Lot 10 : administration (utilisateurs, fermer, rouvrir, changer de titulaire), effacement
  30 jours après (migration `Version20261215080001`, `bin/supprimer-demos`). Défauts trouvés et corrigés en route :
  un membre ne pouvait pas atteindre « Mot de passe » au téléphone (page Réglages du membre ajoutée) ; les dictées en
  préparation ignoraient « Mes offres ».

- 2026-12-14 (nuit) : phase 6 et 7. Revue par trois relecteurs Opus (`REVUE.md`) : deux bloquants confirmés à la source
  et corrigés (effacement d'un compte payant fermé, liens ouverts au changement de titulaire), plafond des invitations
  refait, rattrapage du passage, facture du courriel, fermeture de tous les abonnements. Un test de performance existant
  (`DroitDeDicterTest`) a attrapé une requête de trop ajoutée par le rattrapage : limitée au Solo payé par Payrexx. Point
  laissé à Xavier : `contact_nom` change avec le titulaire.

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-12-07 | Les données restent rangées par entreprise (`Portee`, `_artisan`) ; seule la personne sort de `artisan`. | 376 usages de `artisan_id` dans `src` : les garder évite de toucher l'isolation de chaque requête. |
| 2026-12-07 | L'invitation réutilise `jeton_acces` et `LiensAcces`. | Lien à usage unique, empreinte stockée, 7 jours : déjà en service pour l'équipe de Dicta. |
| 2026-12-14 | La déduction du passage passe par le mécanisme des codes de promotion (`reduit_restant`, `prix_normal_centimes`, `PrixNormalPayrexx`). | Premier paiement réduit puis prix normal par `PUT Subscription`, essayé sur le test le 11.12 : aucune fonction neuve à demander à Payrexx. |
| 2026-12-14 | Départ du sélecteur : « Mes offres » pour un membre, « Toutes » pour le titulaire, retenu par personne. | Xavier : le membre « dans sa vue à elle » ; le titulaire suit l'entreprise. À contredire par F2. |
| 2026-12-14 | Lien d'invitation expiré : aucun bouton. | Choix laissé par le relecteur ; « Aller à la connexion » ne mène nulle part sans mot de passe. |
| 2026-12-14 | `artisan.courriel` reste l'adresse de l'entreprise ; la connexion passe par `personne.courriel`. | Évite de toucher les 79 classes qui lisent `courriel` ; décision fragile 1 du plan. |
| 2026-12-14 | Modèle revu : le titulaire reste `artisan`, `personne` ne porte que membres et invitées. | Rien ne change pour les comptes existants ; plus de reprise de données (SPEC, risque 1). Unicité de l'adresse contrôlée dans le code (`DepotArtisans::adressePrise`). |
| 2026-12-14 | Inviter et retirer s'ouvrent en page (`/equipe/inviter`, `/equipe/{id}/retirer`), pas en fenêtre. | La fenêtre de l'application (`_feuille`, app.js) est liée aux listes qui se rechargent ; une page marche sans JavaScript. Écart avec le prototype, à montrer à Xavier. |
| 2026-12-14 | Pas de page « adresse prise entre-temps ». | Une invitée réserve son adresse dès l'invitation : aucun compte ne peut la prendre avant son arrivée. |
| 2026-12-14 | Les routes du titulaire restent `Route::ARTISAN`, réservées par nom (`ReserveAuTitulaire`). | Un nouveau droit les aurait sorties des contrôles d'isolation, qui filtrent sur `Route::ARTISAN`. |
| 2026-12-14 | Passage : mécanisme des codes de promotion (`reduit_restant` = 1, `prix_normal_centimes`), Solo résilié par `ReprisePayrexx`. | Tout existait et était essayé sur le test ; aucune classe `PassageEquipe`. |
| 2026-12-14 | Compte fermé : la connexion répond comme pour un mauvais mot de passe. | Aucun texte validé pour ce cas ; rien n'est dit sur l'existence du compte. À revoir si Xavier veut un message. |
| 2026-12-14 | L'effacement des comptes fermés a sa propre méthode (`SuppressionDemos::supprimerFermes`). | Le bilan de `supprimer()` est lu tel quel par plusieurs tests ; même tâche de nuit (`bin/supprimer-demos`). |
| 2026-12-14 | « Mes prix » (catalogue) réservé au titulaire ; un membre peut encore « mettre à jour le catalogue » depuis une ligne d'offre. | I2 proposé ; la ligne d'offre est une modification d'offre (D-0109). À trancher par Xavier avec I2. |
| 2026-12-07 | Places et quota lus en direct sur la formule ; le prix est figé sur chaque facture. | `abonnement.montant_centimes` existe déjà : changer un prix ne touche pas une facture émise, changer les places profite tout de suite aux abonnés. |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `SPEC.md` | 1 | gate intention passé (14.12) |
| `PLAN.md` | 4 | écrit (14.12), modèle revu en phase 5 ; lots 0 à 10 faits |
| `PROTOTYPE-comptes-equipe.html` (dossier Windows du dépôt) | 3 | gate visuel passé (14.12), repris ; A2 à I2 en attente |

## Preuves

### Phase 1

Inventaire vérifié à la source :

```
src/Compte/Authentification.php:21  private const CLE_SESSION = 'artisan_id';
src/Compte/Equipe.php:39            public function inviter(int $acteurId, string $nom, string $courriel, Role $role, int $offres): array
src/Compte/Abonnement.php:26        'solo' => ['mois' => 4400, 'an' => 46800, 'plein' => 5500, 'offres' => 20],
src/Compte/Abonnement.php:31        public const EN_LIGNE = ['solo'];
src/Compte/DroitDeDicter.php:107    $faites = (new DepotEnregistrements($this->base, $portee))->recus($depuis, $fenetre['suivante']);
```

### Phase 5, lots 0 à 4 (2026-12-14)

```
$ php vendor/bin/phpunit   (~/offreGen-equipe, base offregen_equipe_test)
Time: 06:22.708, Memory: 246.50 MB
OK, but some tests were skipped!
Tests: 2580, Assertions: 24234, Skipped: 2.

$ php vendor/bin/phpstan analyse --memory-limit=2G
 [OK] No errors

$ controles.sh (BOM, CRLF, tirets longs sur les fichiers touchés)
fichiers controles : 41, defauts : 0
```

Avant les lots : 2550 tests verts (référence). Lot 1 : `migrations:execute --down` puis `SchemaPersonneTest` rouge
(« Table 'offregen_equipe_test.personne' doesn't exist »), puis migration rejouée et vert.

### Phase 6 et 7, après la revue (2026-12-14)

```
$ php vendor/bin/phpunit   (~/offreGen-equipe, base offregen_equipe_test)
Time: 07:50.701, Memory: 254.50 MB
OK, but some tests were skipped!
Tests: 2613, Assertions: 24434, Skipped: 2.

$ php vendor/bin/phpstan analyse --memory-limit=2G
 [OK] No errors

$ controles.sh (BOM, CRLF, tirets longs sur les fichiers touchés)
fichiers controles : 94, defauts : 0
```

Recette visuelle locale (base `offregen_equipe_vue`, comptes inventés, `php -S 127.0.0.1:8031`, Payrexx simulé) :
captures relues au téléphone (390 px) et sur PC (1440 px) de la rubrique Équipe, de l'invitation refusée, de l'encart,
de l'arrivée, des offres et réglages d'un membre, du passage, des formules ; aucun défilement de côté, aucune erreur
JavaScript ; carrousel des formules joué au doigt : 0 → 306 px, second point allumé, carte gardée au changement de
rythme, cartes de 471 px au mois comme à l'année.

