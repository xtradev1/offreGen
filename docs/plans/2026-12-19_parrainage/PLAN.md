# PLAN : le code de parrainage (lot 1 du chantier)

Écrit le 2026-12-21. Entrées : `SPEC.md` (règles P1 à P14, tableaux 4.1 à 4.3), `MAQUETTE-parrainage.html` (versions retenues, D-0536). Code lu dans `origin/main` (f3aa82f). Le code s'écrit dans une copie WSL neuve partie de `origin/main`, avec sa propre base de test.

## 1. Contrat technique

### 1.1 Flux, de bout en bout

Chaque maillon existe au chemin cité, ou porte « à créer ».

1. **Le code arrive.** Par un lien `GET /p/{code}` (à créer) : un témoin `parrain` de 90 jours, puis retour à l'accueil. Ou tapé dans la fenêtre d'abonnement.
2. **La fenêtre.** `AbonnementControleur::nouveau` puis `::fenetre` (`src/Http/Controleur/AbonnementControleur.php`) rendent `templates/abonnement_nouveau.html.twig`. Le code voyage dans l'adresse (`?code=`). Aujourd'hui `::codePour` ne lit que `DepotCodesPromo::parCode`. À changer : un code inconnu des promotions est cherché chez les parrains (`DepotParrainages::parCode`, à créer).
3. **La demande.** `AbonnementControleur::creer` relit le code, puis `::creerPayrexx` ou `::creerSimule` appellent `DepotAbonnements::ouvrirPayrexx($formule, $rythme, $maintenant, $reprise, $reduction, $passage)`. La réduction du filleul passe par `$reduction` avec `code_id` nul, comme le passage de Solo à Équipe : `montant_centimes` réduit, `prix_normal_centimes`, `reduit_restant = 1`. À ajouter : le parrain et sa nature sur la ligne `abonnement`.
4. **Le premier paiement.** Webhook ou page simulée, `TraitementPayrexx::traiter` : `appliquer` rend `ouvert` si le montant reçu égale `DepotPayrexx::montantDu`, puis `DepotPayrexx::noterPaiement` écrit la ligne de facture, `compterPeriodeReduite` ramène `reduit_restant` à 0, et la fermeture `apresPaiement` du conteneur (`Conteneur::traitementPayrexx`) appelle `PrixNormalPayrexx::apresPaiement`, qui remet le prix normal. À ajouter : à `ouvert`, la ligne `parrainage` est écrite ; `noterPaiement` garde le rabais du parrainage sur la facture.
5. **Le deuxième paiement du filleul.** `bin/prelever` (chaque minute) lance `PrelevementPayrexx::preleverTout` ; `DepotPayrexx::aPrelever` attend la fin de la garantie de 30 jours pour le premier renouvellement. Le webhook rend `renouvele`. À ajouter dans `apresPaiement` : le parrainage du compte est confirmé (`confirme_le`).
6. **Le filleul à l'année.** Aucun webhook 30 jours après le paiement. À ajouter : une lecture au début de `bin/prelever` confirme les parrainages annuels de plus de 30 jours, sans remboursement.
7. **Le mois du parrain.** À créer : `Parrainages::poser` écrit le rabais sur l'abonnement du parrain par la même place que la réduction (`montant_centimes`, `prix_normal_centimes`, `reduit_restant = 1`), seulement si l'abonnement est payé, sans réduction en cours, sans passage à Solo programmé et sans essai de prélèvement pour l'échéance en cours. Sinon le mois attend.
8. **Le prélèvement du parrain.** `aPrelever` lit `montant_centimes` : le montant réduit part chez Payrexx. À la confirmation, les étapes du point 4 remettent le prix normal ; `apresPaiement` marque le mois pris, puis pose le mois suivant s'il y en a un.
9. **Les écrans.** Rubrique `GET /reglages/parrainage` (à créer) dans `templates/refonte/reglages_cadre.html.twig`, liste dans `templates/refonte/_reglages_liste.html.twig` et `_reglages_cases.html.twig`. Facture : `FactureAbonnement::pdfPayee` et `templates/document/abonnement_paye.html.twig`. Administration : `GET /admin/parrains` (à créer), sur le modèle de `templates/admin/codes.html.twig`, entrée dans `templates/admin/plus.html.twig`.
10. **Le récapitulatif.** `bin/recapituler`, `RecapitulatifAdmin::contenu`, `DepotRecapitulatif`. À ajouter : les paliers franchis dans la fenêtre du récapitulatif.

### 1.2 Routes

| Route | Verbe | Droit | Entrée | Sortie |
|---|---|---|---|---|
| `/abonnement/nouveau` (existe) | GET | `Route::ARTISAN` | `rythme`, `formule`, `code` | la fenêtre ; champ toujours visible ; `promo.parrain` : le nom à afficher |
| `/abonnement` (existe) | POST | `Route::ARTISAN` | `_csrf`, `formule`, `rythme`, `code` | 303 vers Payrexx, ou la fenêtre en 422 |
| `/p/{code}` (à créer) | GET | `Route::PUBLIC` | le code dans l'adresse | 303 vers `/`, témoin `parrain` (HttpOnly, SameSite=Lax, 90 jours) si le code a la bonne forme |
| `/reglages/parrainage` (à créer) | GET | `Route::ARTISAN`, titulaire seulement | rien | la rubrique : code, lien, filleuls, résumé |
| `/admin/parrains` (à créer) | GET | `Route::ADMIN` | `min` : 0, 5 ou 10 | la liste |
| `/admin/parrains/{id}/arreter` (à créer) | POST | `Route::ADMIN` | `_csrf` | 303 vers la liste, message avec « Annuler » |
| `/admin/parrains/{id}/rouvrir` (à créer) | POST | `Route::ADMIN` | `_csrf` | 303 vers la liste |

### 1.3 Structures

Migration additive (`docs/DEPLOIEMENT.md`) : une table neuve, des colonnes nullables ou avec valeur par défaut.

| Table | Colonne | Type | Rôle |
|---|---|---|---|
| `artisan` | `code_parrainage` | `CHAR(6) NULL`, unique | le code du compte, créé à la première lecture |
| `artisan` | `code_parrainage_arrete_le` | `DATETIME NULL` | arrêté par l'administrateur |
| `artisan` | `code_recu` | `CHAR(6) NULL` | le code arrivé par un lien, gardé sur le compte |
| `abonnement` | `parrain_id` | `INT UNSIGNED NULL` | le compte dont le code a été saisi |
| `abonnement` | `parrain_nature` | `VARCHAR(10) NULL` | `parrain` ou `commercial`, figée à la saisie |
| `paiement_abonnement` | `parrainage` | `VARCHAR(10) NULL` | `filleul` ou `parrain` : la ligne de rabais de la facture |
| `paiement_abonnement` | `parrainage_mois` | `TINYINT UNSIGNED NULL` | parrain à l'année : le nombre de mois offerts |
| `parrainage` (neuve) | `id` | `INT UNSIGNED`, clé | |
| | `filleul_id` | `INT UNSIGNED NOT NULL`, unique, vers `artisan` | un seul parrain par compte (P2) |
| | `parrain_id` | `INT UNSIGNED NOT NULL`, vers `artisan` | |
| | `nature` | `VARCHAR(10) NOT NULL` | `parrain` ou `commercial` |
| | `code` | `CHAR(6) NULL` | nul pour un compte créé par un commercial dans la console |
| | `abonnement_id` | `INT UNSIGNED NOT NULL` | l'abonnement du filleul |
| | `paye_le` | `DATETIME NOT NULL` | le premier paiement du filleul |
| | `confirme_le` | `DATETIME NULL` | deuxième mois payé, ou 30 jours à l'année |
| | `pose_abonnement_id` | `INT UNSIGNED NULL` | l'abonnement du parrain qui porte ce mois |
| | `pris_le` | `DATETIME NULL` | le prélèvement réduit du parrain est confirmé |
| | `pris_centimes` | `INT UNSIGNED NULL` | le rabais donné au parrain |
| | `regarder` | `TINYINT(1) NOT NULL DEFAULT 0` | même moyen de paiement que le parrain (P14) |

L'état d'un filleul se calcule à la lecture : « acquis » si `confirme_le` ; « sans suite » si l'abonnement du filleul est annulé, fini ou son premier paiement remboursé ; sinon « en attente ».

### 1.4 Existant réutilisé

| Besoin | Existant | Chemin |
|---|---|---|
| Nettoyer et arrondir | `CodePromo::propre`, `CodePromo::reduit` | `src/Compte/CodePromo.php` |
| Prix d'un mois | `Abonnement::parMois`, `Abonnement::montant` | `src/Compte/Abonnement.php` |
| Réduction d'un abonnement | `ouvrirPayrexx`, colonnes `prix_normal_centimes`, `reduit_restant` | `src/Donnees/DepotAbonnements.php` |
| Retour au prix normal | `PrixNormalPayrexx::apresPaiement` | `src/Paiement/PrixNormalPayrexx.php` |
| Garantie de 30 jours | `DepotPayrexx::finDeLaGarantie`, `GARANTIE_JOURS` | `src/Donnees/DepotPayrexx.php` |
| Facture d'un prélèvement | `noterPaiement`, `pdfPayee` | `src/Donnees/DepotPayrexx.php`, `src/Compte/FactureAbonnement.php` |
| Paiement simulé pour les tests | `PAYREXX_MODE=simule`, `AbonnementControleur::simule` | `tests/Http/PayrexxSimuleTest.php` |
| Outils de test | `Jeu`, `Monde::conteneur`, `Navigateur`, `BaseDeTest`, `MockClock` | `tests/Outils/` |
| Liste d'administration | codes de promotion | `templates/admin/codes.html.twig`, `src/Http/Controleur/CodesPromoControleur.php` |
| Journal de l'administration | `JournalAdmin::noter` | `src/Donnees/JournalAdmin.php` |

## 2. Signatures

Sans corps. Montants en centimes.

```php
// src/Compte/Parrainage.php (à créer) : les règles, sans base.
final class Parrainage
{
    public const LONGUEUR = 6;
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // sans O, 0, I, 1, L
    public const PALIERS = [10, 25, 50, 100];
    public const NON_VALABLE = 'Code non valable.';
    public static function forme(string $code): bool;
    public static function tirer(): string;
    /** Le rabais d'un parrainage : au mois, la moitié arrondie en faveur du client ; à l'année, un douzième. */
    public static function avantage(int $normal, string $rythme): int;
    /** @return array{code_id: null, montant: int, normal: int, periodes: int} */
    public static function reductionFilleul(int $normal, string $rythme): array;
    /** @return array{montant: int, normal: int, mois: int} $mois : les mois posés (1 au mois, 6 au plus à l'année) */
    public static function reductionParrain(int $normal, string $rythme, int $enAttente): array;
    /** Le palier franchi en passant de $avant à $apres filleuls confirmés, ou null. */
    public static function palierFranchi(int $avant, int $apres): ?int;
}

// src/Donnees/DepotParrainages.php (à créer) : dépôt transverse, comme DepotPayrexx.
final class DepotParrainages
{
    public function __construct(private readonly Base $base);
    public function codeDe(int $artisanId): string;
    /** @return array{artisan_id: int, entreprise: string, nature: 'parrain'|'commercial', arrete: bool}|null */
    public function parCode(string $code): ?array;
    public function jamaisPaye(int $artisanId): bool;
    /** Le commercial qui a amené le compte (artisan.apporte_par, rôle commercial), ou null. */
    public function commercialDe(int $artisanId): ?int;
    public function garderCodeRecu(int $artisanId, string $code): void;
    public function codeRecu(int $artisanId): ?string;
    /** Premier paiement confirmé : la ligne parrainage, depuis abonnement.parrain_id. Une fois par filleul. */
    public function noter(int $abonnementId, \DateTimeImmutable $quand): void;
    /** Le filleul du compte de cet abonnement a payé une deuxième fois : le parrain, ou null. */
    public function confirmerApresPaiement(int $abonnementId, \DateTimeImmutable $quand): ?int;
    /** @return list<int> les parrains des filleuls à l'année confirmés à l'instant */
    public function confirmerAnnuels(\DateTimeImmutable $maintenant, int $jours): array;
    public function moisEnAttente(int $parrainId): int;
    /** L'abonnement du parrain qui peut porter un mois, ou null. @return array{id: int, formule: string, rythme: string, montant_centimes: int}|null */
    public function abonnementAPoser(int $parrainId, \DateTimeImmutable $maintenant): ?array;
    public function poser(int $parrainId, int $abonnementId, int $mois, int $montant, int $normal): bool;
    public function liberer(int $parrainId): int;
    public function noterPris(int $abonnementId, \DateTimeImmutable $quand): int;
    /** @return list<array{entreprise: string, etat: 'attente'|'acquis'|'sans'}> */
    public function filleulsDe(int $parrainId): array;
    /** @return list<array{id: int, entreprise: string, code: string, arrete: bool, inscrits: int, payants: int, a_venir: int, pris: int, rabais_centimes: int, regarder: bool}> */
    public function parrains(int $minimum): array;
    public function arreter(int $artisanId, ?\DateTimeImmutable $quand): void;
    /** @return list<array{entreprise: string, palier: int}> */
    public function paliersFranchis(\DateTimeImmutable $de, \DateTimeImmutable $a): array;
}

// src/Compte/Parrainages.php (à créer) : ce qui suit un paiement.
final class Parrainages
{
    public function apresPaiement(int $abonnementId, string $resultat, \DateTimeImmutable $quand): void;
    public function confirmerAnnuels(\DateTimeImmutable $maintenant): int;
    public function poser(int $parrainId, \DateTimeImmutable $maintenant): bool;
    /** @return array{code_id: null, montant: int, normal: int, periodes: int}|null le mois acquis d'un parrain qui s'abonne */
    public function reductionEnAttente(int $artisanId, string $formule, string $rythme): ?array;
}
```

Contrats qui changent :

```php
// src/Http/Controleur/AbonnementControleur.php : la clé « parrain » s'ajoute au retour.
private function codePour(string $saisi, ?string $rythmeFixe, bool $abonne, int $id, int $normal, string $rythme): array;
// retour : code, refus, reduction, parrain: array{id: int, nom: string, nature: string}|null

// src/Donnees/DepotAbonnements.php : un septième paramètre.
public function ouvrirPayrexx(string $formule, string $rythme, \DateTimeImmutable $maintenant, bool $reprise = false,
    ?array $reduction = null, ?array $passage = null, ?array $parrain = null): array; // $parrain : array{id: int, nature: string}

// src/Http/Conteneur.php : la fermeture apresPaiement appelle aussi Parrainages::apresPaiement.
```

## 3. Décisions fragiles

1. J'ai supposé qu'écrire le rabais du parrain dans `abonnement.montant_centimes` est sûr tant qu'aucune ligne `prelevement` n'existe pour l'échéance en cours. Si un essai peut partir entre ma lecture et mon écriture, le webhook rend `montant_faux` et Xavier est alerté pour rien : les lots 5 et 6 sont à refaire avec le montant figé sur la ligne `prelevement`.
2. J'ai supposé que « le deuxième paiement du filleul » se compte sur le compte entier (deux paiements confirmés et non remboursés depuis le parrainage), tous abonnements confondus. Si un passage à Équipe ou un « Payer » après refus doit remettre le compteur à zéro, le lot 5 est à refaire.
3. J'ai supposé que le lien pose un témoin, recopié sur le compte à la première ouverture de la fenêtre d'abonnement. Si le code doit être sur le compte dès sa création, le lot 8 est à refaire en touchant la création des comptes (`Comptes::creer`, essai du site, compte direct).

Défaut trouvé dans l'existant, à corriger au lot 6 : après un prélèvement refusé, « Payer » rouvre un abonnement au prix que l'abonné payait (`Abonnement::montantDeReprise`), et `DepotAbonnements::inserer` ne reporte une réduction que si elle vient d'un code de promotion (`code_promo_id` non nul). Un parrain refusé pendant son mois à moitié prix paierait la moitié pour toujours.

## 4. Lots

Vérification de chaque lot, dans la copie du chantier : `php vendor/bin/phpunit --filter <Test>` vert, puis `php vendor/bin/phpstan analyse --memory-limit=2G` sans erreur. La suite entière tourne au lot 12.

| Lot | Objectif | Fichiers touchés | Test écrit dans le lot | Dépend de |
|---|---|---|---|---|
| 1 | La structure existe, l'ancienne version tourne dessus | `migrations/Version2026122110000N.php` (à créer) | `tests/Donnees/ColonnesParrainageTest.php` : les colonnes et la table existent, la migration se rejoue à vide | rien |
| 2 | Les montants du tableau 4.1 sortent au centime | `src/Compte/Parrainage.php` (à créer) | `tests/Compte/ParrainageTest.php` : les 8 lignes de 4.1, le plafond de six mois, les paliers, la forme d'un code | rien |
| 3 | Un filleul tape un code, paie la moitié, puis le prix normal | `AbonnementControleur.php`, `DepotAbonnements.php`, `DepotParrainages.php` (à créer), `Conteneur.php`, `abonnement_nouveau.html.twig` | `tests/Http/AbonnementParrainageTest.php` : champ toujours visible ; code d'un confrère (19.50 puis 39.00, 385.00 à l'année) ; son propre code, un code inconnu, un code arrêté ; compte déjà abonné ; code d'un commercial ; un seul code à la fois | 1, 2 |
| 4 | La facture du filleul montre le rabais | `DepotPayrexx.php` (`noterPaiement`), `FactureAbonnement.php`, `document/abonnement_paye.html.twig` | `tests/Http/FacturesPayrexxTest.php` (ajout) : ligne « Parrainage, code …, premier mois à moitié prix », « un mois offert » à l'année, total | 3 |
| 5 | Le parrain reçoit son mois au deuxième paiement du filleul, et le prend à son prélèvement suivant | `src/Compte/Parrainages.php` (à créer), `DepotParrainages.php`, `Conteneur.php`, `bin/prelever` | `tests/Http/ParrainagePrelevementTest.php`, à l'horloge : cas 1 à 13 et 16 du tableau 4.2 ; triche du tableau 4.3 ; essai en cours : le mois attend | 3 |
| 6 | Un parrain refusé puis qui paie garde son mois une seule fois | `DepotAbonnements.php` (`inserer`) | `tests/Http/AbonnementReprisePayrexxTest.php` (ajout) : refus pendant le mois réduit, « Payer », puis prix normal | 5 |
| 7 | Le titulaire voit son code, son lien et ses filleuls | `src/Http/Controleur/ParrainageControleur.php` (à créer), `config/routes.php`, `templates/reglages_parrainage.html.twig` (à créer), `refonte/_reglages_liste.html.twig`, `refonte/_reglages_cases.html.twig`, `public/css/achat.css`, `docs/ecrans/ecrans.json` | `tests/Http/ReglagesParrainageTest.php` : les quatre états de la maquette, la phrase selon le rythme, un membre d'Équipe refusé, aucun autre champ du filleul que son nom | 5 |
| 8 | Le lien remplit le champ | `ParrainageControleur.php`, `config/routes.php`, `AbonnementControleur.php` | `tests/Http/LienParrainageTest.php` : témoin posé, code gardé sur le compte, champ rempli, code mal formé ignoré | 3 |
| 9 | Xavier cherche les parrains et arrête un code | `src/Http/Controleur/ParrainsControleur.php` (à créer), `config/routes.php`, `templates/admin/parrains.html.twig` (à créer), `templates/admin/plus.html.twig`, `public/css/admin.css`, `docs/ecrans/ecrans.json` | `tests/Http/AdminParrainsTest.php` : colonnes, filtre 5 et 10, « à regarder », arrêter puis annuler, liste vide, 403 pour un commercial et un modérateur | 5 |
| 10 | Le récapitulatif signale 10, 25, 50 et 100 ; le parrain reçoit son courriel | `RecapitulatifAdmin.php`, `DepotRecapitulatif.php`, `CourrielsAbonnement.php` | `tests/Compte/RecapitulatifAdminTest.php` (ajout) : une ligne par palier, une seule fois ; `tests/Compte/CourrielParrainageTest.php` : un courriel au mois acquis | 5 |
| 11 | Dix codes faux de suite ferment la saisie | `AbonnementControleur.php`, modèle `src/Compte/LimiteEssai.php` | `tests/Http/AbonnementParrainageTest.php` (ajout) : le onzième essai est refusé, par compte et par adresse IP | 3 |
| 12 | Rien d'autre ne casse | `tests/Systeme/` (droits des routes, écrans) | `tests/Http/IsolationParrainageTest.php` : le compte A n'atteint rien du compte B par les routes neuves ; suite entière et PHPStan | tous |

Hors code, à part : la clause des conditions générales passe par le circuit des pages juridiques (nouvelle version et diff), après la recette.

## 5. Ce qui n'est pas vérifié à l'écriture du plan

- `bin/prelever`, `ReglagesControleur::sommaire`, `_reglages_cases.html.twig`, le gabarit des courriels et les tests de `tests/Systeme/` n'ont pas été lus : chaque lot commence par les lire.
- Le frein : aucun usage de `symfony/rate-limiter` trouvé dans `src/` ; le lot 11 suit le compteur de `LimiteEssai`.
- Trois textes sans validation : la phrase de la rubrique (Q9), le courriel du mois acquis (Q6), la ligne de rabais sur la facture du parrain (« Parrainage, un mois à moitié prix », jamais montrée). Le code les porte en constantes, à corriger sans toucher à la logique.
- R6 (le mois entier d'un parrain à l'année) : le plan suit la lecture A. La lecture B change `Parrainage::reductionParrain` et trois cas du lot 5.

## 6. Préalables de la recette

- Jouer la migration du lot 1 sur le site de test, puis en production le jour venu.
- Aucun cron nouveau : les confirmations à l'année passent par `bin/prelever`, les alertes par `bin/recapituler`.
- Production après le premier renouvellement réel observé (risque écrit dans `SPEC.md`, section 13), sur accord de Xavier.
