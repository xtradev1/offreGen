---
chantier: Parcours d'achat, du compte gratuit à l'abonnement
slug: 2026-12-06_parcours-achat
phase: 8
statut: gate_ouvert
gate_attendu: prod
profil: .claude/atoz-profile.md
---

## Suivi Origin

- Projet 44 (offreGen). Tâche 673 : « Parcours d'achat depuis les offres gratuites : le moins de clics possible ».
  Conversation rattachée le 2026-12-05.
- Liées : 469 (paiement par carte et TWINT, Payrexx), 462 (abonnement par QR-facture), 464 (mesure du tunnel).

## Prochaine action

Attendre la recette de Xavier sur le site de test (`RECETTE.md`), puis traiter ses retours sur la branche `parcours-achat`.
Rien ne part en production sans son accord ; la branche du test (`test-assemblage`) ne va jamais vers la branche commune.

## En attente de toi

- Faire les scénarios 1 à 6 de `RECETTE.md` sur `https://easy-offres.xtradev.ch` (comptes `achat-2`, `achat-4`, `achat-5@exemple.ch`, mots de passe dans `~/.offregen-test-achat-comptes`).
- Confirmer ou changer les décisions prises par défaut (tableau « Décisions »).
- Page des formules (06.12 au soir) : dire si le retrait de « à vie » et de « Catalogue adapté à votre métier » convient, et trancher les quatre lignes laissées à ton choix (l'accroche, « davantage de collaborateurs », la note sur la TVA, « arrive très prochainement »).
- Dire si le nom du titulaire du compte postal est bien « XtraDev, Xavier Freléchoz ».

## Journal

- 2026-12-05 : deux maquettes cliquables dans la copie SynologyDrive (trois versions, puis la version retenue).
  Réponses de Xavier collées depuis les maquettes : version 2, leviers un à un, quatre courriels, mois présélectionné,
  boutons « dès CHF 39 par mois », liste pour ses appels, suppression à 6 mois.
- 2026-12-06 : Xavier choisit l'objet du dernier courriel (« partons sur A »), valide la liste et le courriel avant
  suppression, puis demande le parcours « fonctionnel de bout en bout » sur le test, avec une QR-facture à son IBAN
  tant que Payrexx n'est pas en place, et : « une fois que tu as tout push sur le test, tu me dis et je ferai le
  parcours ». Chantier ouvert, branche `parcours-achat` depuis `origin/chantier-voix-offre` (9b75b2c).
- 2026-12-06 : phase 0, le profil existe. Phase 1, `SPEC.md` écrit d'après ses réponses ; le gate d'intention est
  tenu pour franchi par ses messages du jour, cités ci-dessus. Phase 2 sautée : un seul chantier, trois lots
  délégués. Phase 3 : la maquette validée est recopiée ici (`MAQUETTE.html`) ; l'écran de la facture, décrit par
  Xavier en mots, n'a pas de maquette et se juge à la recette. Phase 4, `PLAN.md` écrit.
- 2026-12-06 : textes neufs de la QR-facture relus par `relecteur-xtradev`, « Prêt » au second tour.
- 2026-12-06 : base de test `offregen_parcoursachat_test` créée.
- 2026-12-06 : lots 0 à 4 livrés par un agent (commits e357553, 58003a5, 96cdc91, ccf951e, 3e63ac6 ; détail dans `RAPPORT-lots-0-4.md`). Erreur de la session principale : la base de test avait été créée avec tous les droits pour l'utilisateur d'application, l'agent a dû écarter deux tests de `SchemaTest`. Droits alignés sur ceux d'une base de test saine, suite complète rejouée sans rien écarter : verte (preuve plus bas).
- 2026-12-06 : `BilanGratuit` écrit par la session principale (e918876), commun à la carte (lot 5) et au rappel de deux jours (lot 6). Lots 5 et 6 lancés en parallèle : copies `~/offreGen-parcours-ecrans` (branche `parcours-achat-ecrans`) et `~/offreGen-parcours-rappels` (branche `parcours-achat-rappels`).
- 2026-12-06 : relecture du contrôleur, du dépôt et du droit de dicter par la session principale. Défaut probable signalé à l'agent des écrans : « Compte d'essai : 0 offre restante » sur la liste d'un abonné (`essai()` prend le relais de `compte_gratuit()`).

- 2026-12-06 : lot 6 (rappels) livré par un agent (`154f1b2`), relu, fusionné (`d11e1d4`). Lot 5 (écrans) livré par un agent, huit captures regardées, fusionné en un commit sans ses captures (`c574dd3`) ; elles sont dans la copie SynologyDrive, `docs/plans/2026-11-17_mise-en-production/CAPTURES-parcours-achat-lot-5/`.
- 2026-12-06 : phase 6, suite complète verte sur la branche assemblée (2183 tests). Phase 7, trois relectures indépendantes (`REVUE.md`) : un bloquant (la dictée avant paiement rejouable sans fin), corrigé avec treize autres points par un agent (`abd8c6b`, `781ef6a`, `c3b61a2`), puis deux retouches de la session principale (`a0f18d0`).
- 2026-12-06 : Xavier recette en même temps le lot 1 de l'audit UX sur le test et demande les deux au même endroit. Branche `test-assemblage` (`68191ee`) : `audit-ux-retours` plus `parcours-achat`, deux conflits résolus (`public/js/app.js`, `tests/Http/IsolationRoutesTest.php`). Déployée sur le test, sonde verte ; réglages `VENTE_*` posés dans le `.env` du test ; cinq comptes inventés semés (trois pour Xavier, deux pour la recette de la session).
- 2026-12-06 : phase 8, recette au navigateur sur le test par la session principale (15 constats verts, téléphone et ordinateur), captures et PDF de la facture regardés. `RECETTE.md` écrit. Gate « prod » ouvert.
- 2026-12-06 (soir) : retours de Xavier pendant sa recette sur le test. (1) « Est-ce qu'on peut réduire à 5 pour qu'il paye directement? » : l'échéance passe de 10 à 5 jours (`Abonnement::JOURS_POUR_PAYER`), la dictée s'ouvre toujours dès la demande ; les factures déjà émises gardent leur échéance. (2) Une image de la page des formules « que tu peux reprendre, bien sûr en gardant aussi ce qui fait l'unicité du site » : page refaite (`templates/formules.html.twig`, `public/css/formules.css`), captures regardées à 390 px clair et sombre et à 1440 px. (3) « on ne peut pas prendre l'abonnement équipe, est-ce normal? » : oui, décision du tableau, expliquée. (4) Les courriels « Abonnement demandé » : voir le tableau.
- 2026-12-06 (soir) : textes de la page relus par `relecteur-xtradev`, « Pas prêt » puis « Prêt » au second tour. Corrigés : « à vie » retiré de la pastille, « Catalogue adapté à votre métier » redevenu « Lignes et prix d'exemple pour votre métier », garantie « Sur votre premier abonnement. », « Prix de lancement » dans la pastille et la note. Laissés au choix de Xavier, signalés : l'accroche, « davantage de collaborateurs », « Prix en CHF. TVA en sus dès l'assujettissement. », « arrive très prochainement ».
- 2026-12-06 (soir) : commit `95d58f6` poussé sur `parcours-achat`, assemblage `00a9972` déployé sur le test (suite 2271 verts, sonde verte), recette au navigateur sur le test verte (11 constats, captures regardées). Non vérifié sur le test : la variante « Choisissez votre formule » (compte avec des offres restantes), vue en local seulement.

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-12-06 | L'abonnement s'ouvre dès la demande, avec 10 jours pour payer ; passé ce délai, la dictée se referme. | Xavier n'a pas tranché. Un artisan qui vient de s'abonner veut dicter tout de suite ; l'avis par courriel et l'échéance bornent le risque. |
| 2026-12-06 | Équipe reste sur « Réserver un appel ». | Un compte client n'a qu'une personne : vendre « 3 comptes » d'un bouton serait faux. Question posée à Xavier le 06.12, sans réponse. |
| 2026-12-06 | Pas de renouvellement automatique : à la fin de la période, le compte retrouve le parcours d'achat. | Xavier : le paiement en ligne « arrive très prochainement ». |
| 2026-12-06 | La suppression à 6 mois sort de ce chantier. | Validée, mais hors du tunnel de vente ; elle supprime des comptes et mérite sa propre recette. |
| 2026-12-06 | La sortie des rappels passe par l'interrupteur des réglages et le pied existant des courriels. | Mécanisme déjà en service pour trois courriels ; un lien à jeton serait un second système. |
| 2026-12-06 | L'IBAN et l'adresse du créancier vivent dans le `.env` (`VENTE_*`). Sans eux, la vente reste fermée. | Aucun IBAN dans le dépôt ; la production ne vend rien tant que Xavier ne l'a pas réglée. |
| 2026-12-06 | La phrase « Vous êtes abonné à Dicta Solo » en haut de la liste n'est pas reprise. | L'écran de la facture (« Votre abonnement est ouvert ») la remplace. |
| 2026-12-06 | Les deux filtres neufs de l'administration sont réservés à l'administrateur. | C'est l'outil de Xavier pour ses appels et ses encaissements. |
| 2026-12-06 | 5 jours pour payer, au lieu de 10. | Xavier, pendant sa recette. Remplace le délai de la première ligne du tableau ; le reste de cette ligne tient. Limite dite à Xavier : le délai court jusqu'à ce qu'il marque « payé », pas jusqu'au virement. |
| 2026-12-06 | La page des formules suit l'image de Xavier : ce qui est inclus se dit une fois sous les cartes, « Sur mesure » devient « Besoin de plus ? ». | Son image. Remplace Q-4 du 2026-11-30 (les points répétés sur chaque carte). |
| 2026-12-06 | « à vie » et « Catalogue adapté à votre métier » de l'image ne sont pas repris. | Relecture : la note borne déjà le prix de lancement ; le produit pose des lignes et des prix d'exemple. Signalé à Xavier, qui tranche. |
| 2026-12-06 | L'avis « Abonnement demandé » à Xavier reste tant que le paiement est une QR-facture ; avec Payrexx, plus de courriel par abonnement. | Xavier : « j'ai pas besoin de recevoir à chaque fois un mail de quelqu'un qui s'abonne ». Tant qu'il marque « payé » à la main, cet avis est son seul signal. À reprendre dans le chantier Payrexx (Origin 469). |
| 2026-12-06 | Les lots sont délégués à des agents sous Opus, chacun dans sa copie, diff relu par la session principale. | Règle du `CLAUDE.md` global (délégation), qui prime sur le skill ; accord de Xavier du 04.12 pour les sous-agents. |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `SPEC.md` | 1 | écrit |
| `MAQUETTE.html`, `MAQUETTE-app/` | 3 | validée par Xavier les 5 et 6 décembre (hors écran de la facture) |
| `PLAN.md` | 4 | écrit |
| `RAPPORT-lots-0-4.md`, `RAPPORT-lot-5.md`, `RAPPORT-lot-6.md`, `RAPPORT-corrections-revue.md` | 5 et 7 | rapports des agents |
| `REVUE.md` | 7 | écrit |
| `RECETTE.md` | 8 | écrit, recette de Xavier attendue |

## Preuves

### Lots 0 à 4, rejoués par la session principale (tête 3e63ac6, base `offregen_parcoursachat_test`)

```
$ APP_ENV=test vendor/bin/doctrine-migrations migrations:up-to-date
 [OK] Up-to-date! No migrations to execute.
$ vendor/bin/phpstan analyse --no-progress
 [OK] No errors
$ APP_ENV=test vendor/bin/phpunit
Time: 05:58.928, Memory: 200.50 MB
OK (2145 tests, 18405 assertions)
```

### Branche `parcours-achat` après les corrections de la revue (agent, tête c3b61a2)

```
 [OK] No errors
OK (2202 tests, 19072 assertions)
```

### Assemblage `test-assemblage`, rejoué par la session principale (tête 68191ee, base `offregen_auditretours_test`)

```
$ vendor/bin/phpstan analyse --no-progress
 [OK] No errors
$ APP_ENV=test vendor/bin/phpunit
Time: 05:51.428, Memory: 208.50 MB
OK (2271 tests, 19725 assertions)
```

### Déploiement du test

```
[notice] finished in 57.4ms, used 10M memory, 2 migrations executed, 3 sql queries
en service : releases/68191eeeef529c0456a9c2540acbf2b2e5498b06 ; précédente : releases/32c33240e147976afa5383c00a9838baeef1b4c6
LU     /sante : {"commit":"68191eeeef529c0456a9c2540acbf2b2e5498b06","base":"ok","migrations":"ok"}
SONDE VERTE
```

### Recette au navigateur sur le test (Chromium, 390 × 844 puis 1440 × 900, comptes `achat-claude-2` et `achat-claude-5`)

```
OK     tél : ruban, jauge et carte
OK     tél : rien ne dépasse à 390 px
OK     tél : fenêtre d'abonnement, mois présélectionné, phrase du paiement, garantie
OK     tél : écran de la facture
OK     tél : code QR, montant 44.00, numéro, IBAN du .env : {"qr":true,"montant":true,"numero":"DICTA-2026-0001"}
OK     tél : la facture ne dépasse pas à 390 px
OK     tél : le PDF de la facture se télécharge : 200 application/pdf 25125 octets
OK     tél : abonné, plus de ruban ni de carte, le micro dicte
OK     tél : rubrique « Abonnement » dans les réglages
OK     tél : aucune erreur de script
OK     pc : ruban des offres faites, cadenas, carte
OK     pc : le cadenas ouvre la fenêtre d'abonnement
OK     pc : à l'année, le bouton dit CHF 468
OK     pc : page des formules (Choisir Solo, garantie, Équipe sur appel)
OK     pc : aucune erreur de script
RECETTE VERTE
```

Non vérifié : l'administration au navigateur (aucun compte administrateur pour la session sur le test), les courriels dans une vraie messagerie, un vrai iPhone, les rappels de 2 et 7 jours, le quota mensuel et la fin de période (tests seulement).

### Retours du 2026-12-06 (soir), copie `~/offreGen-parcours-achat`, base `offregen_parcoursachat_test`

```
copie /home/xavie/offreGen-parcours-achat ; branche parcours-achat ; tete d764cdb ; modifs non commitees : 15
base de test : offregen_parcoursachat_test
[OK] Up-to-date! No migrations to execute.
[OK] No errors
Time: 05:52.175, Memory: 204.50 MB
OK (2203 tests, 19141 assertions)
duree de la suite : 352 s
```

### Assemblage `test-assemblage` redéployé après les retours du 2026-12-06 (soir), recette au navigateur sur le test

```
parcours-achat : 95d58f6 Parcours d'achat : 5 jours pour payer, page des formules refaite ; non commité : 0
test-assemblage : 00a9972 ; conflits : 0 ; marqueurs : 0
OK (2271 tests, 19786 assertions)
analyse statique : sans erreur
en service : releases/00a9972c10acd8c3fcca5d935fd01a3ab3a16087 ; précédente : releases/c3eee90592117ffb9f8b6bc1cec412438e15251f
SONDE VERTE
DÉPLOYÉ : 00a9972c10acd8c3fcca5d935fd01a3ab3a16087 sur https://easy-offres.xtradev.ch
santé du test : {"commit":"00a9972c10acd8c3fcca5d935fd01a3ab3a16087","base":"ok","migrations":"ok"} ; attendu : 00a9972c10acd8c3fcca5d935fd01a3ab3a16087
recette au navigateur sur le test (compte achat-claude-5, 390 px tactile et 1440 px) :
OK    tel formules au mois : Vous avez utilisé vos 5 offres gratuites Elles restent dans votre compte : vous 
OK    tel sans défilement de côté : 390/390
OK    tel formules à l'année : Dicta Solo Pour les artisans indépendants. au lieu de CHF 55 CHF 39 / mois C
OK    tel fenêtre d'abonnement : 5 jours : 20 offres par mois, 1 utilisateur. Au mois CHF 44 par mois au lieu
OK    tel sans erreur JavaScript
OK    pc formules au mois : Vous avez utilisé vos 5 offres gratuites Elles restent dans votre compte : vous p
OK    pc sans défilement de côté : 1440/1440
OK    pc boutons des deux cartes alignés : 577 / 577
OK    pc formules à l'année : Dicta Solo Pour les artisans indépendants. au lieu de CHF 55 CHF 39 / mois CH
OK    pc fenêtre d'abonnement : 5 jours : 20 offres par mois, 1 utilisateur. Au mois CHF 44 par mois au lieu 
OK    pc sans erreur JavaScript
RECETTE VERTE : 11 constats
```
