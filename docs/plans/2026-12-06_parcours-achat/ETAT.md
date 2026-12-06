---
chantier: Parcours d'achat, du compte gratuit à l'abonnement
slug: 2026-12-06_parcours-achat
phase: 5
statut: en_cours
gate_attendu: null
profil: .claude/atoz-profile.md
---

## Suivi Origin

- Projet 44 (offreGen). Tâche 673 : « Parcours d'achat depuis les offres gratuites : le moins de clics possible ».
  Conversation rattachée le 2026-12-05.
- Liées : 469 (paiement par carte et TWINT, Payrexx), 462 (abonnement par QR-facture), 464 (mesure du tunnel).

## Prochaine action

Lire les rapports des lots 5 (`RAPPORT-lot-5.md`, branche `parcours-achat-ecrans`) et 6 (`RAPPORT-lot-6.md`, branche
`parcours-achat-rappels`), relire leurs diffs, les fusionner dans `parcours-achat`, rejouer la suite et l'analyse, puis la revue.
Avant de déployer le test : réponse de Xavier sur le lot 1 de l'audit UX que le test sert (9f8a4ac).

## En attente de toi

Rien pour l'instant. À la fin : faire le parcours sur le site de test (`RECETTE.md`, à écrire en phase 8).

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
| 2026-12-06 | Les lots sont délégués à des agents sous Opus, chacun dans sa copie, diff relu par la session principale. | Règle du `CLAUDE.md` global (délégation), qui prime sur le skill ; accord de Xavier du 04.12 pour les sous-agents. |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `SPEC.md` | 1 | écrit |
| `MAQUETTE.html`, `MAQUETTE-app/` | 3 | validée par Xavier les 5 et 6 décembre (hors écran de la facture) |
| `PLAN.md` | 4 | écrit |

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
