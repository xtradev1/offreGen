# Parcours d'achat : plan

Entrées : `SPEC.md`, `MAQUETTE.html` et `MAQUETTE-app/achat.js` (version `retm`, et `admin` pour la liste).
Copie de travail : `~/offreGen-parcours-achat`, branche `parcours-achat`, base de test `offregen_parcoursachat_test`.

## Contrat technique

### Structures

Table `abonnement` (à créer, migration additive) :

| Colonne | Type | Rôle |
|---|---|---|
| `id` | INT UNSIGNED, clé | |
| `artisan_id` | INT UNSIGNED, clé étrangère | le compte ; toute lecture passe par la portée du compte |
| `formule` | VARCHAR(16) | `solo` |
| `rythme` | VARCHAR(8) | `mois` ou `an` |
| `montant_centimes` | INT UNSIGNED | 4400 ou 46800 |
| `numero` | VARCHAR(20), unique | `DICTA-AAAA-NNNN` |
| `reference` | VARCHAR(32) NULL | figée à la demande (`QrFacture::reference`) |
| `demande_le` | DATETIME | UTC |
| `debut` , `fin` | DATE | période, de date à date |
| `echeance` | DATE | demande plus 10 jours |
| `statut` | VARCHAR(8) | `attente`, `paye`, `annule` |
| `paye_le` | DATETIME NULL | |
| `marque_par` | INT UNSIGNED NULL | membre de l'équipe qui a marqué payé ou annulé |
| `annule_le` | DATETIME NULL | |

Colonnes ajoutées à `artisan` (migration additive, toutes NULL ou à valeur par défaut) :
`rappel_gratuit_4_le`, `rappel_gratuit_5_le`, `rappel_gratuit_j2_le`, `rappel_gratuit_j7_le`, `avis_plafond_le`
(avis à Xavier), `plafond_vu_le` (« Vu » de l'administration), `rappel_offre_vu` (rang de la dernière offre dont la
fenêtre « Offre prête » a été montrée). L'interrupteur des rappels suit le rangement des trois interrupteurs existants
(`DepotReglages::courrielSuivi`).

Réglages du `.env` (à déclarer dans `.env.example`, vides) : `VENTE_IBAN`, `VENTE_CREANCIER`, `VENTE_RUE`,
`VENTE_NPA`, `VENTE_LOCALITE`.

### Routes

| Route | Verbe | Droit | Entrée | Sortie |
|---|---|---|---|---|
| `/abonnement/nouveau` | GET | artisan | `rythme=mois\|an` (défaut `mois`) | la fenêtre d'abonnement, en feuille ou en page |
| `/abonnement` | POST | artisan, CSRF | `rythme` | crée l'abonnement, courriels, 303 vers `/abonnement` |
| `/abonnement` | GET | artisan | | l'écran de la facture si un abonnement existe, sinon l'état sans abonnement |
| `/abonnement/{id}/facture.pdf` | GET | artisan, propriétaire | | le PDF ; 404 pour l'abonnement d'un autre compte |
| `/abonnement/{id}/annuler` | POST | artisan, propriétaire, CSRF | | statut `annule` si `attente`, 303 vers `/abonnement` |
| `/admin/artisans` | GET | équipe (existant) | `type=offres_faites` ou `type=paiements`, administrateur seul | les deux filtres |
| `/admin/artisans/{id}/vu` | POST | administrateur, CSRF | | pose `plafond_vu_le`, 303 |
| `/admin/abonnements/{id}/paye` | POST | administrateur, CSRF | | statut `paye`, courriel à l'artisan, 303 vers la fiche |
| `/admin/abonnements/{id}/annuler` | POST | administrateur, CSRF | | statut `annule`, 303 vers la fiche |
| `/admin/abonnements/{id}/facture.pdf` | GET | administrateur | | le PDF |
| `/reglages/courriels` | POST (existant) | artisan | champ en plus `rappels_gratuits` | |

Chaque route neuve entre dans `tests/Http/IsolationRoutesTest.php` et dans le test qui parcourt les droits.

### Signatures (à créer, sans corps)

```php
namespace OffreGen\Compte;

final class Abonnement            // règles pures, sans base
{
    public const FORMULES = ['solo' => ['mois' => 4400, 'an' => 46800, 'offres' => 20]];
    public const JOURS_POUR_PAYER = 10;
    public static function periode(string $rythme, \DateTimeImmutable $debut): array;      // ['debut' => date, 'fin' => date]
    public static function echeance(\DateTimeImmutable $demande): \DateTimeImmutable;
    /** @return 'actif'|'retard'|'termine'|'annule' */
    public static function etat(array $abonnement, \DateTimeImmutable $maintenant): string;
    /** Début de la fenêtre mensuelle qui contient $maintenant, et début de la suivante. */
    public static function fenetreDuMois(array $abonnement, \DateTimeImmutable $maintenant): array;
}

final class DroitDeDicter         // ce que tout point d'entrée d'une dictée consulte
{
    /** @return array{ouvert: bool, motif: null|'gratuit'|'retard'|'termine'|'quota', refus: ?string, abonnement: ?array, restantes: ?int} */
    public function pour(int $artisanId): array;
}

final class FactureAbonnement
{
    public function sectionPaiement(array $abonnement, array $compte): \OffreGen\Facture\SectionPaiement|string;
    public function pdf(array $abonnement, array $compte): string;    // contenu du PDF
    public function venteOuverte(): bool;                             // VENTE_IBAN et l'adresse du créancier sont posés
}

final class RappelsGratuits       // bin/rappeler-gratuits, toutes les 10 minutes
{
    /** @return int le nombre de courriels envoyés */
    public function envoyer(): int;
}

namespace OffreGen\Donnees;

final class DepotAbonnements      // porté par compte ; une variante équipe pour l'administration
{
    public function ouvrir(string $formule, string $rythme, \DateTimeImmutable $maintenant): array;   // transaction : numéro, référence
    public function courant(): ?array;        // le dernier non annulé
    public function parId(int $id): ?array;   // null si l'abonnement est à un autre compte
    public function annuler(int $id, \DateTimeImmutable $maintenant): bool;
    public function premierPaiement(): ?\DateTimeImmutable;
}
```

Fonctions Twig : `abonnement()` (l'état du compte connecté, ou null) et `vente_ouverte()`, à côté de `compte_gratuit()`.

### Flux, de bout en bout

1. Un bouton « S'abonner » (ruban `templates/_ruban_demo.html.twig`, carte de `templates/accueil.html.twig`, fenêtres
   de `templates/offre.html.twig`, micro de `templates/_onglets.html.twig`, `templates/formules.html.twig`) ouvre
   `/abonnement/nouveau` en feuille (`data-en-feuille`, `public/js/fluide.js`).
2. Le formulaire de la fenêtre envoie `POST /abonnement` : `DepotAbonnements::ouvrir` (à créer) pose le numéro et la
   référence (`src/Facture/QrFacture.php::reference`), `FactureAbonnement::pdf` (à créer) rend le PDF par
   `DocumentPdf` (`Conteneur::documentPdf`), `Courriel::envoyerAvecPiece` (`src/Systeme/Courriel.php`) l'envoie ; un
   avis part à Xavier (même destinataire que `src/Compte/ContactSite.php`).
3. `GET /abonnement` affiche la section de paiement (`QrFacture::section`, `src/Facture/SectionPaiement.php`).
4. Le micro : `src/Http/Controleur/ImportControleur.php` (ligne 203, `plafondEssai`) et tout autre point d'entrée
   d'une dictée consultent `DroitDeDicter::pour` (à créer), qui lit `Conteneur::plafondEssai`, `DepotAbonnements` et
   `DepotEnregistrements::recus` borné par la fenêtre du mois.
5. L'administration (`src/Http/Controleur/AdminControleur.php`, `templates/admin/artisans.html.twig`,
   `templates/admin/artisan.html.twig`) lit et marque ; `RappelsGratuits` s'arrête dès qu'un abonnement existe.

### Existant réutilisé

`CompteGratuit::est`, `Conteneur::etatCompteGratuit`, `PlafondEssai`, `MoisGratuit` (fin de mois), `BienvenueGratuite`
(modèle des courriels, signature, pied), `RappelsDemo` et `bin/rappeler-demos` (modèle de la commande planifiée),
`ReglagesCourrielsControleur`, `QrFacture`, `SectionPaiement`, `DocumentPdf`, `Courriel`, `fin_gratuite` de
`OffreControleur` (fenêtre montrée une fois), `outils/deployer-test.sh` et `outils/deployer-production.sh` (lignes de cron).

## Décisions fragiles

1. J'ai supposé que `QrFacture::section` sert XtraDev comme créancier sans passer par les réglages d'un compte. Si
   elle en dépend, le lot 3 se construit autour d'un autre point d'entrée de la bibliothèque.
2. J'ai supposé que `DocumentPdf` rend un gabarit neuf de `templates/document/`. Sinon le PDF de la facture demande
   son propre appel à dompdf, et le lot 3 grossit.
3. J'ai supposé que la dictée entre par `ImportControleur` seul. S'il existe un autre chemin (enregistrement dans
   l'application, import progressif, reprise d'une dictée gardée sur le téléphone), `DroitDeDicter` doit y passer
   aussi, sinon un compte fermé dicte encore.

## Lots

Chaque lot : le test d'abord, constaté rouge, puis le code. Vérification commune à tous :
`APP_ENV=test vendor/bin/phpunit` (suite complète verte) et `vendor/bin/phpstan analyse --no-progress` (aucune erreur).

| # | Objectif | Fichiers | Test écrit dans le lot | Dépend de |
|---|---|---|---|---|
| 0 | Traceur : la chaîne ruban, fenêtre, `POST /abonnement`, écran de la facture répond en dur | routes, `AbonnementControleur`, deux gabarits | `tests/Http/AbonnementTest.php` (parcours 303 puis 200) | |
| 1 | Migration : table `abonnement`, colonnes de `artisan` | `migrations/Version2026120610000N.php` | la suite reconstruit la base ; `migrations:up-to-date` | |
| 2 | Règles : période, échéance, état, fenêtre du mois, droit de dicter, quota | `src/Compte/Abonnement.php`, `DroitDeDicter.php`, `src/Donnees/DepotAbonnements.php`, `ImportControleur.php`, `Conteneur.php` | `tests/Compte/AbonnementTest.php`, `tests/Http/DroitDeDicterTest.php` | 1 |
| 3 | QR-facture : section, PDF, écran, courriels, annulation, vente fermée sans `VENTE_IBAN` | `src/Compte/FactureAbonnement.php`, `templates/abonnement*.html.twig`, `templates/document/abonnement.html.twig` | `tests/Http/AbonnementTest.php`, `tests/Compte/FactureAbonnementTest.php` (charge utile validée) | 2 |
| 4 | Administration : deux filtres, « Vu », bloc de la fiche, « Marquer payé », avis de la 5e offre | `AdminControleur.php`, `templates/admin/*.twig`, `DepotEquipe.php` | `tests/Http/AdminAbonnementsTest.php`, droits et isolation | 3 |
| 5 | Parcours : ruban, carte, fenêtre après l'offre, dernière offre, cadenas, fenêtre d'abonnement, formules, rubrique des réglages | gabarits cités au flux, `public/css/`, `public/js/app.js`, `config/textes-onboarding.json` | `tests/Http/ParcoursAchatTest.php` (un test par écran et par état) | 3 |
| 6 | Rappels : quatre courriels, interrupteur, commande planifiée, lignes de cron | `src/Compte/RappelsGratuits.php`, `bin/rappeler-gratuits`, `ReglagesCourrielsControleur.php`, `outils/deployer-*.sh` | `tests/Compte/RappelsGratuitsTest.php` | 2 |
| 7 | Vérification, revue, recette au navigateur, déploiement du test | | preuves dans `ETAT.md` | tous |

Répartition : lots 0 à 4 par un premier agent ; lots 5 et 6 par deux agents, chacun dans sa copie, sur le résultat
relu du premier ; lot 7 par la session principale.
