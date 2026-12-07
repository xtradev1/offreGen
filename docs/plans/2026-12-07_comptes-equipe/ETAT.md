---
chantier: Comptes Équipe à 3 utilisateurs
slug: 2026-12-07_comptes-equipe
phase: 1
statut: gate_ouvert
gate_attendu: intention
profil: .claude/atoz-profile.md
---

## Suivi Origin

- Projet 44 (offreGen). Tâche 677 « Comptes Équipe à 3 utilisateurs : acheter Équipe dans l'application ».
- Sous-tâches : 678 conception, 679 maquette, 680 plan, 681 utilisateurs et invitation, 682 achat et passage depuis
  Solo, 683 vérification et revue, 684 recette. Conversation rattachée à 678 le 2026-12-07.

## Prochaine action

Attendre la réponse de Xavier sur `SPEC.md` (périmètre, hors périmètre, cinq points à trancher), puis phase 3 :
maquette cliquable des quatre parcours (achat d'Équipe, passage depuis Solo, invitation et arrivée de l'invité,
gestion des utilisateurs).

## En attente de toi

- Relire les points 4 (autre adresse par le lien) et 10 (fermeture par toi, 30 jours) de `SPEC.md`.
- Ce chantier attend celui des formules réglables (tâche 685) : réponds d'abord à sa `SPEC.md`.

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

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-12-07 | Les données restent rangées par entreprise (`Portee`, `_artisan`) ; seule la personne sort de `artisan`. | 376 usages de `artisan_id` dans `src` : les garder évite de toucher l'isolation de chaque requête. |
| 2026-12-07 | L'invitation réutilise `jeton_acces` et `LiensAcces`. | Lien à usage unique, empreinte stockée, 7 jours : déjà en service pour l'équipe de Dicta. |
| 2026-12-07 | Places et quota lus en direct sur la formule ; le prix est figé sur chaque facture. | `abonnement.montant_centimes` existe déjà : changer un prix ne touche pas une facture émise, changer les places profite tout de suite aux abonnés. |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `SPEC.md` | 1 | écrit, gate ouvert |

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
