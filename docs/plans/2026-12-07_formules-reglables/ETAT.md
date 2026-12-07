---
chantier: Formules réglables dans l'administration
slug: 2026-12-07_formules-reglables
phase: 1
statut: gate_ouvert
gate_attendu: intention
profil: .claude/atoz-profile.md
---

## Suivi Origin

- Projet 44 (offreGen). Tâche 685 « Formules réglables dans l'administration ».
- Sous-tâches : 686 conception et maquette, 687 table et versions datées, 688 écran d'administration, 689 vérification,
  revue et recette.

## Prochaine action

Attendre la réponse de Xavier sur `SPEC.md`, puis phase 3 : maquette cliquable de l'écran des formules (liste,
changement programmé, annulation, formule sur mesure, attribution depuis la fiche d'un client).

## En attente de toi

- Relire `SPEC.md`, surtout les points 3 (changement programmé) et 4 (effet sur les abonnés).
- Trancher le point 1 de « Risques et points à trancher » (pastille du prix de lancement).

## Journal

- 2026-12-07 : né du chantier des comptes Équipe. Xavier : aucune limite de personnes, 3 places par défaut réglables,
  formules sur mesure, « une branche à part », changements par « système de réservation », précisé « changement
  programmé ». Branche `formules-reglables` depuis `origin/chantier-voix-offre` (`560e97e`), copie
  `~/offreGen-formules-reglables`. Phase 0 : profil existant. Phase 1 : `SPEC.md`. Phase 2 sautée : chantier d'un lot.

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-12-07 | Des versions datées plutôt qu'une tâche planifiée qui applique le changement. | La lecture prend la version en vigueur : pas de cron qui peut rater minuit, l'historique est gratuit. |
| 2026-12-07 | Date d'effet au plus tôt le lendemain ; la création d'une formule sur mesure vaut tout de suite. | Ce que Xavier veut freiner, c'est le changement qui touche des abonnés ; une formule neuve ne touche personne avant d'être attribuée. |
| 2026-12-07 | Ce chantier passe avant les comptes Équipe (677). | Les places des comptes Équipe se lisent dans cette table. |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `SPEC.md` | 1 | écrit, gate ouvert |

## Preuves

### Phase 1

```
src/Compte/Abonnement.php        public const FORMULES = [ 'solo' => [... 'offres' => 20], 'equipe' => [...] ];
src/Http/Controleur/OffreControleur.php:92        $solo = Abonnement::FORMULES['solo'];
src/Http/Controleur/FormulesControleur.php:35     foreach (Abonnement::FORMULES as $cle => $f) {
src/Http/Controleur/AbonnementControleur.php:218  'plein' => Abonnement::prix(Abonnement::FORMULES['solo']['plein']),
migrations/Version20261206100001.php:37            montant_centimes INT UNSIGNED NOT NULL,
```
