# PLAN : suivi des affiches par code QR

Entrées : `SPEC.md` (avec ses deux évolutions du 11.12), maquette validée `MAQUETTE-affiches.html`, registre D-0251, D-0259, D-0262, D-0263, D-0265.
Branche `affiches-qr` (worktree `~/offreGen-affiches-qr`), depuis `origin/chantier-voix-offre` a9db736.

## Essai préalable (fait le 11.12, preuve dans ETAT.md)

FPDI 2.6 (lecteur gratuit) relit l'affiche validée sans code (`hie r02v`, recoupée au format exact par PyMuPDF, enregistrée sans flux d'objets). Trois codes dessinés en un seul chemin rempli (opérateurs `re` puis un `f`) : 18 rendus sur 18 décodés par OpenCV (A4 et A3, 72, 150 et 300 dpi), le bon code sur chaque page, aucune image dans le PDF. Un remplissage par module laissait des filets clairs, même avec 0,03 mm de recouvrement : écarté.

## Contrat technique

### Routes

| Route | Verbe | Droit | Entrée | Sortie |
|---|---|---|---|---|
| `/a/{code}` | GET | PUBLIC | `code` : 5 signes de `ABCDEFGHJKLMNPQRSTUVWXYZ23456789`, casse ignorée | Membre de l'équipe connecté : écran de remise (200). Sinon : code connu, parcours ouvert et étape `scan` notée, 302 vers `/?p=<jeton>` ; robot connu ou code inconnu, 302 vers `/` sans rien noter |
| `/A/{code}` | GET | PUBLIC | idem | idem : le code QR porte l'adresse en capitales, et le routage distingue les casses (ajout du lot 2) |
| `/a/{code}/remise` | POST | EQUIPE | `_csrf`, `lieu` (identifiant) ou `nom` (1 à 120) et `localite` (1 à 80) | 303 vers `/a/{code}`, message « Remise à {nom}. » avec « Annuler » |
| `/a/{code}/remise/annuler` | POST | EQUIPE | `_csrf`, `remise` (identifiant) | 303 vers `/a/{code}` ; seule la dernière remise de l'affiche, faite il y a moins de 10 minutes, s'annule |
| `/affiches/etape` | POST | PUBLIC | `_csrf`, `p` (jeton), `etape` ∈ {`page`, `essai`, `micro`, `micro_refuse`, `offre`} | 204 dans tous les cas (rien ne dit si le jeton existe) ; écrit seulement pour un parcours de moins de 24 heures |
| `/admin/affiches` | GET | ADMIN | aucune | tableau par lieu (variante A) |
| `/admin/affiches/lieux/{id}` | GET | ADMIN | `id` | entonnoir du lieu, ses parcours, ses affiches |
| `/admin/affiches/parcours/{id}` | GET | ADMIN | `id` | frise horodatée |
| `/admin/affiches/lots` | GET | ADMIN | aucune | « Préparer des affiches » et lots déjà faits |
| `/admin/affiches/lots` | POST | ADMIN | `_csrf`, `nombre` (1 à 200), `format` ∈ {`A4`, `A3`} | 303 vers `/admin/affiches/lots/{id}` |
| `/admin/affiches/lots/{id}` | GET | ADMIN | `id` | « {n} affiches prêtes », aperçu, « Télécharger le PDF » |
| `/admin/affiches/lots/{id}.pdf` | GET | ADMIN | `id` | PDF, une page par code, `Content-Disposition: attachment; filename="affiches-dicta-{AAAA-MM-JJ}-{format}.pdf"` |
| `/admin/plus` | GET | EQUIPE (existe) | | ligne « Affiches » pour l'administrateur seulement |
| `/essai/dictee` | POST | PUBLIC (existe) | champ ajouté : `parcours` (jeton, facultatif) | inchangée |

### Tables (une migration additive)

- `affiche_lieu` : `id`, `nom` VARCHAR(120), `localite` VARCHAR(80), `cree_par` INT UNSIGNED NULL (artisan, SET NULL), `cree_le` DATETIME.
- `affiche_lot` : `id`, `format` CHAR(2), `nombre` SMALLINT UNSIGNED, `cree_par` NULL (SET NULL), `cree_le`.
- `affiche` : `id`, `code` CHAR(5) UNIQUE, `lot_id` (CASCADE), `cree_le`.
- `affiche_remise` : `id`, `affiche_id` (CASCADE), `lieu_id` (CASCADE), `remise_par` NULL (SET NULL), `remise_le`, `annulee_le` NULL. Le lieu d'une affiche est sa dernière remise non annulée.
- `parcours` : `id`, `jeton` CHAR(64) UNIQUE (empreinte SHA-256 du jeton, comme le témoin de l'essai), `affiche_id` NULL (SET NULL), `lieu_id` NULL (SET NULL, le lieu au moment du scan), `artisan_id` NULL (artisan, CASCADE), `courriel` VARCHAR(254) NULL, `commence_le` DATETIME.
- `parcours_etape` : `id`, `parcours_id` (CASCADE), `etape` VARCHAR(16), `detail` VARCHAR(40) NULL, `le` DATETIME, UNIQUE (`parcours_id`, `etape`) : la première fois compte.
- `essai_site.parcours_id` INT UNSIGNED NULL (SET NULL).

### Étapes et leur source

| Étape | Écrite par | Moment |
|---|---|---|
| `scan` | `AffichesControleur::ouvrir` | `/a/{code}` d'un visiteur |
| `page`, `essai`, `micro`, `micro_refuse`, `offre` | `public/js/essai.js` → `/affiches/etape` | page de vente affichée ; fenêtre de l'essai ouverte ; micro accordé ; refusé ; offre d'essai affichée |
| `dictee` (détail : durée) | `EssaisSite::recevoir` | dictée reçue |
| `metier` (détail : métier) | `EssaisSite::choisirMetier` | |
| `courriel` | `EssaisSite::noterCourriel` | copie aussi le courriel dans `parcours.courriel` |
| `compte` | `EssaisSite::compteCree` | pose aussi `parcours.artisan_id` |
| `premiere`, `abonnement` | lus, pas écrits : première `offre.cree_le` du compte postérieure à l'étape `compte` (l'offre d'essai appartient déjà au compte du visiteur), premier `paiement_abonnement.paye_le` de son `abonnement` | à l'affichage |

### Flux, de bout en bout

1. Lot : `POST /admin/affiches/lots` → `Affiches::preparerLot` tire les codes (`random_int`, alphabet sans 0, O, 1, I), écrit `affiche_lot` et `affiche` → `GET …/lots/{id}.pdf` → `PdfAffiches::lot` reprend `templates/affiche/affiche-{format}.pdf` (à créer : gabarit, hors de la racine web, comme les pages Twig) et dessine `HTTPS://DICTA.CH/A/{CODE}`, niveau de correction Q, 25 modules, centré à (26,728 ; 183,991) mm en A4, (37,792 ; 260,208) mm en A3, côté 35,5 et 50,2 mm (mesuré sur l'épreuve validée).
2. Remise : l'appareil photo ouvre `/a/{code}` → `Garde::artisan` + `Garde::role` (existe, `src/Http/Garde.php`) → membre de l'équipe : `admin/affiche_remise.html.twig` (à créer) → `POST …/remise` → `affiche_remise`.
3. Visite : `/a/{code}` → `Parcours::ouvrir` (jeton de 256 bits, empreinte en base) + étape `scan` → 302 `/?p=<jeton>` → `presentation` (existe, `config/routes.php` l. 111) charge `essai.js` → il lit `p`, l'efface de l'adresse (`history.replaceState`), envoie `page` → `/affiches/etape` → `Parcours::noterEtape`.
4. Essai : `essai.js` ajoute `parcours` à la dictée → `EssaiControleur::dictee` (existe, l. 45) → `EssaisSite::recevoir` (existe, `src/Compte/EssaisSite.php` l. 123) → `Parcours::rattacherEssai` pose `essai_site.parcours_id`, note `dictee`. Ensuite `choisirMetier` (l. 166), `noterCourriel` (l. 373), `compteCree` (l. 428) appellent `Parcours::noterDepuisEssai`.
5. Lecture : `/admin/affiches…` → `DepotParcours` (à créer) → `admin/affiches*.html.twig` (à créer).

### Existant réutilisé

`Route`, `Noyau` (droits, 404 des pages réservées, CSRF des POST) ; `Garde::artisan`, `Garde::role` ; `AdminControleur::page` et `admin/base.html.twig` ; `Flash` (messages « Annuler ») ; `QrLien` et endroid/qr-code (`Endroid\QrCode\Bacon\MatrixFactory`) ; `Dates` ; `EssaisSite` et `DepotEssaisSite` ; `bin/supprimer-demos` (chaque nuit) ; `tests/Http/DroitsEquipeTest.php` (routes par rôle) ; `tests/Http/EssaiSiteTest.php`.

## Signatures

```php
// src/Affiche/Codes.php
final class Codes {
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    public static function tirer(): string;
    public static function normaliser(string $saisi): ?string;     // casse, format ; null si invalide
    public static function adresse(string $code, string $base): string; // « HTTPS://DICTA.CH/A/K7F3Q »
}
// src/Affiche/Affiches.php
final class Affiches {
    public function preparerLot(int $nombre, string $format, int $acteurId): int;
    public function remettre(string $code, ?int $lieuId, ?string $nom, ?string $localite, int $acteurId): array; // {remise: int, lieu: string}
    public function annulerRemise(string $code, int $remiseId, int $acteurId): bool;
}
// src/Affiche/Parcours.php
final class Parcours {
    public function ouvrir(string $code, ?string $agent): ?string;           // jeton en clair, ou null (robot, code inconnu)
    public function noterEtape(string $jeton, string $etape): void;
    public function rattacherEssai(string $jeton, int $essaiId, ?int $dureeMs): void;
    public function noterDepuisEssai(int $essaiId, string $etape, ?string $detail = null): void;
    public function noterCompte(int $essaiId, int $artisanId): void;
    public function purger(): int;                                          // parcours sans compte de plus de 12 mois
    public static function estRobot(?string $agent): bool;
}
// src/Affiche/PdfAffiches.php
final class PdfAffiches {
    public function __construct(string $dossierGabarits);
    /** @param list<string> $codes */
    public function lot(array $codes, string $format, string $base): string;  // le PDF, en octets
}
// src/Donnees/DepotAffiches.php, src/Donnees/DepotParcours.php : SQL seulement, signatures écrites au lot qui les crée.
// src/Http/Controleur/AffichesControleur.php
public function ouvrir(Request $r, array $p): Response;
public function remettre(Request $r, array $p): Response;
public function annuler(Request $r, array $p): Response;
public function etape(Request $r): Response;
public function tableau(): Response;
public function lieu(array $p): Response;
public function parcours(array $p): Response;
public function lots(): Response;
public function preparer(Request $r): Response;
public function lot(array $p): Response;
public function pdf(array $p): Response;
// src/Compte/EssaisSite.php, contrat changé
public function recevoir(string $navigateur, string $ip, UploadedFile $audio, ?string $metier, ?int $dureeMs, ?string $agent, ?string $parcours = null): string;
```

## Décisions fragiles

1. **Le jeton du parcours ne vit que dans l'adresse**, jusqu'à la dictée. J'ai supposé qu'un visiteur fait l'essai sur la page où il arrive. S'il navigue d'abord ailleurs sur le site, ses étapes d'avant la dictée se perdent ; si c'est fréquent, le lot 5 doit garder le jeton dans le stockage de session du navigateur, avec une phrase de plus dans la page de protection des données.
2. **Le courriel est copié dans le parcours et gardé 12 mois**, alors que l'essai sans compte est effacé après 30 jours. J'ai supposé que la phrase de protection des données peut le dire. Si Xavier ou le relecteur s'y opposent, l'identité d'un visiteur sans compte disparaît au 30e jour, et la colonne `parcours.courriel` tombe.
3. **L'adresse en capitales (`HTTPS://DICTA.CH/A/K7F3Q`) s'ouvre sur tous les téléphones.** J'ai supposé que les appareils photo d'iPhone et d'Android la suivent comme une autre. Sinon, repli en minuscules au niveau M (même 25 modules), et le lot 3 est à refaire.

Autres choix tranchés sans demander (journal des décisions d'ETAT.md) : la remise est ouverte à toute l'équipe (un commercial peut poser des affiches), les chiffres, les parcours et les lots à l'administrateur seul (ils montrent des courriels de prospects de tous les commerciaux) ; l'aperçu de l'écran « affiches prêtes » est une image fixe de l'affiche.

## Lots

### Lot 0 : traceur

- Objectif : la chaîne entière répond, en dur. `/a/K7F3Q` renvoie vers `/?p=TRACEUR` ; la page de vente envoie `page` à `/affiches/etape`, qui répond 204 sans rien écrire ; `/admin/affiches` affiche un tableau fixe.
- Fichiers : `config/routes.php`, `src/Http/Controleur/AffichesControleur.php` (à créer), `templates/admin/affiches.html.twig` (à créer), `public/js/essai.js`.
- Test : `tests/Http/AffichesTraceurTest.php` : 302 et `Location: /?p=TRACEUR` ; POST sans jeton CSRF : 403 ; avec : 204 ; `/admin/affiches` : 404 sans session, 404 pour un commercial, 200 pour l'administrateur.
- Vérification : `vendor/bin/phpunit tests/Http/AffichesTraceurTest.php` vert ; capture de `/admin/affiches` regardée.
- Dépend de : rien.

### Lot 1 : migration

- Objectif : les sept changements de schéma ci-dessus, additifs.
- Fichiers : `migrations/Version20261211xxxxxx.php` (à créer).
- Test : `tests/Donnees/MigrationAffichesTest.php` : tables et colonnes présentes, `essai_site` d'avant inchangé (colonne nullable), clés étrangères en place.
- Vérification : `migrations:migrate` puis `migrations:up-to-date` sur la base de test du chantier ; la suite complète reste verte.
- Dépend de : rien. Préalable de recette : migration à jouer sur le test, puis en production.

### Lot 2 : codes et lots

- Objectif : « Préparer des affiches » crée un lot et ses codes uniques ; les lots s'affichent.
- Fichiers : `src/Affiche/Codes.php`, `src/Affiche/Affiches.php`, `src/Donnees/DepotAffiches.php`, `src/Http/Conteneur.php`, contrôleur, `templates/admin/affiches_lots.html.twig`, `templates/admin/affiches_lot.html.twig`.
- Tests : `tests/Affiche/CodesTest.php` (alphabet, 5 signes, normalisation, refus de 0, O, 1, I) ; `tests/Http/AffichesLotsTest.php` (200 codes uniques ; nombre hors de 1 à 200 refusé ; format hors A4, A3 refusé ; un commercial reçoit 404).
- Dépend de : 1.

### Lot 3 : le PDF des affiches

- Objectif : le PDF d'un lot, une page par code, l'affiche validée et son code net.
- Fichiers : `composer.json`, `composer.lock` (`setasign/fpdi` ^2.6, `setasign/fpdf` ^1.8, une ligne de justification au roadmap) ; `templates/affiche/affiche-A4.pdf`, `affiche-A3.pdf` (sortis de `hie r02v`, `pdf-format.py`, recoupe au format exact) ; `src/Affiche/PdfAffiches.php` ; route `.pdf`.
- Tests : `tests/Affiche/PdfAffichesTest.php` : autant de pages que de codes, format 297 × 210 et 420 × 297 mm ; sur chaque page, le chemin du code est exactement celui de la matrice de son code (rectangles recalculés et comparés au contenu de la page) ; aucune image.
- Vérification hors suite : décodage de chaque page par OpenCV (script du chantier), sortie collée dans ETAT.md.
- Dépend de : 2.

### Lot 4 : la remise

- Objectif : un membre de l'équipe scanne, touche un lieu, l'affiche est remise ; « Annuler » la défait.
- Fichiers : contrôleur, `Affiches`, `DepotAffiches`, `templates/admin/affiche_remise.html.twig`, routes.
- Tests : `tests/Http/AffichesRemiseTest.php` : écran de remise pour administrateur, modérateur et commercial ; un artisan et un visiteur ne le voient pas (ils partent vers la page de vente) ; remise à un lieu existant, à un nouveau lieu ; « Annuler » de la dernière remise seulement, dans les 10 minutes ; un code inconnu donne 404 à l'équipe ; aucun parcours ouvert par un scan de l'équipe.
- Dépend de : 2.

### Lot 5 : le parcours

- Objectif : chaque scan d'un visiteur ouvre un parcours, chaque étape y est datée, jusqu'au compte.
- Fichiers : `src/Affiche/Parcours.php`, `src/Donnees/DepotParcours.php`, contrôleur (`ouvrir`, `etape`), `src/Compte/EssaisSite.php`, `src/Http/Controleur/EssaiControleur.php`, `src/Donnees/DepotEssaisSite.php`, `public/js/essai.js`.
- Tests : `tests/Affiche/ParcoursTest.php` (robots ignorés, étape notée une fois, jeton de plus de 24 heures refusé, étape hors liste refusée) ; `tests/Http/EssaiSiteTest.php` étendu : un scan puis une dictée avec `parcours` rattache l'essai, puis métier, courriel, compte se notent ; une dictée sans `parcours` reste comme avant.
- Vérification d'interface : Playwright sur le serveur local, scan simulé par l'adresse `/a/{code}`, essai joué avec le faux micro, frise lue dans l'administration.
- Dépend de : 1, 4 (codes remis).

### Lot 6 : les écrans de suivi

- Objectif : tableau par lieu (A), lieu (entonnoir, parcours, affiches), frise d'un parcours, ligne « Affiches » dans « Plus ».
- Fichiers : `DepotParcours`, contrôleur, `templates/admin/affiches.html.twig`, `affiches_lieu.html.twig`, `affiches_parcours.html.twig`, `templates/admin/plus.html.twig`, `public/css/admin.css`.
- Tests : `tests/Http/AffichesSuiviTest.php` : comptes justes sur un jeu de parcours fabriqué (scans, essais, courriels, comptes, abonnés ; « Pas encore remises ») ; première offre et abonnement lus dans `offre` et `paiement_abonnement` ; droits (ADMIN seul) ; ligne « Affiches » absente pour un commercial.
- Vérification : captures au téléphone (390 px) et à l'ordinateur (1440 px), regardées, comparées à la maquette.
- Dépend de : 5.

### Lot 7 : conservation

- Objectif : un parcours sans compte part 12 mois après son scan ; avec un compte, il part avec le compte.
- Fichiers : `Parcours::purger`, `bin/supprimer-demos`.
- Test : `tests/Affiche/ParcoursPurgeTest.php`.
- Dépend de : 5.

### Lot 8 : protection des données

- Objectif : une phrase dans `templates/juridique/protection_donnees.html.twig` : origine de la visite, étapes datées de l'essai, courriel gardé 12 mois pour mesurer les affiches.
- Méthode : texte passé au relecteur XtraDev, nouvelle version et diff par alinéa montrés à Xavier avant le commit (règle des pages juridiques). Ses mots exacts.
- Dépend de : 5.

## Ce qui n'est pas vérifiable ici

- Le scan avec un vrai iPhone et un vrai Android : Xavier, sur l'épreuve d'un lot.
- La production : `/a/` doit y être avant la pose des affiches ; déploiement par `outils/deployer-production.sh`, sur son accord.
