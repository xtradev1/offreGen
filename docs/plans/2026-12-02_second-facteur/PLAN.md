# PLAN : second facteur des comptes d'équipe et chemins de réinitialisation

Entrées : `SPEC.md` (gate intention du 02.12, points 1 à 15) et `MAQUETTE-second-facteur.html` (gate visuel du 02.12 : C1 A un seul champ, S1 A « Sécurité » dans « Plus » de l'administration, M2 A un simple bouton, K1 bandeau et marque pour les seuls administrateurs).

Copie de travail : `~/offreGen-2fa`, détachée sur `5e82fcf`. Base de test à soi : `offregen_2fa_test` (lot 1). Les tests tournent en local, dans WSL : chaque lot se vérifie ici, rien n'est `non_verifie` par manque d'environnement, sauf la recette du lot 9.

Une seule couche (PHP et gabarits Twig rendus par le serveur, aucun appel en JavaScript) : pas de lot traceur. Ordre : schéma, puis logique, puis écrans.

## 1. Contrat technique

### 1.1 Routes

Toutes les routes s'écrivent dans `config/routes.php`. Les routes publiques contrôlent elles-mêmes l'attente du code (section 1.2) : sans attente valable, elles renvoient à `/connexion`.

| Route (nom) | Verbe | Droit | Entrée | Sortie |
|---|---|---|---|---|
| `/connexion/code` (`connexion_code`) | GET | PUBLIC | session en attente | page du code (écran e3), ou 303 vers `/connexion/installer` si le compte n'a pas de clé |
| `/connexion/code` (`connexion_code_verifier`) | POST | PUBLIC | `code` (6 chiffres, espaces tolérés), `retenir` (`1` ou absent), `_csrf` | 303 vers la page d'arrivée ; 422 code faux ; 429 frein |
| `/connexion/secours` (`connexion_secours`) | GET | PUBLIC | session en attente | page du code de secours (écran e4) |
| `/connexion/secours` (`connexion_secours_verifier`) | POST | PUBLIC | `code` (10 caractères, tirets et espaces tolérés), `retenir`, `_csrf` | 303 arrivée ; 422 ; 429 |
| `/connexion/installer` (`connexion_installer`) | GET | PUBLIC | session en attente, compte sans clé | écran e1 : QR code en SVG dans la page, clé en texte |
| `/connexion/installer` (`connexion_installer_confirmer`) | POST | PUBLIC | `code`, `_csrf` | 303 vers `/admin/securite/codes` (session ouverte) ; 422 |
| `/admin/securite` (`admin_securite`) | GET | EQUIPE | | écran e5 : état, codes restants, rappel à 2 ou moins, trois gestes |
| `/admin/securite/codes` (`admin_securite_codes`) | GET | EQUIPE | codes à montrer dans la session | écran e2, une seule fois ; sans codes à montrer, 303 vers `/admin/securite` |
| `/admin/securite/codes` (`admin_securite_codes_regenerer`) | POST | EQUIPE | `code` (application), `_csrf` | 303 vers `/admin/securite/codes` ; 422 |
| `/admin/securite/telephone` (`admin_securite_telephone`) | GET | EQUIPE | | étape 1 : code de l'ancien téléphone ou de secours |
| `/admin/securite/telephone` (`admin_securite_telephone_verifier`) | POST | EQUIPE | `code` (application ou secours), `_csrf` | 200 étape 2 (QR de la nouvelle clé, gardée en session) ; 422 |
| `/admin/securite/telephone/nouveau` (`admin_securite_telephone_confirmer`) | POST | EQUIPE | `code` (nouvelle application), `_csrf` | 303 vers `/admin/securite` ; 422 |
| `/admin/securite/appareils` (`admin_securite_appareils`) | POST | EQUIPE | `_csrf` | 303 vers `/admin/securite` |
| `/admin/equipe/{id}/second-facteur` (`admin_membre_second_facteur`) | POST | ADMIN | `_csrf` | 303 vers la fiche ; 404 sur soi-même |
| `/admin/equipe/{id}/appareils` (`admin_membre_appareils`) | POST | ADMIN | `_csrf` | 303 vers la fiche |
| `/admin/equipe/{id}/administrateur` (`admin_membre_administrateur`) | POST | ADMIN | `droit` (`oui` ou `non`), `code`, `_csrf` | 303 vers la fiche ; 422 code faux ; 404 sur soi-même |

### 1.2 Structures

**Session** (`Symfony\Component\HttpFoundation\Session`) :

| Clé | Type | Posée par | Lue par |
|---|---|---|---|
| `artisan_id`, `version_session` | int, int | `Authentification::ouvrirSession` (existant), seulement quand le second facteur est passé ou pas exigé | `Authentification::artisanConnecte` (existant, inchangé) |
| `second_facteur_attente` | `array{id: int, version: int, depuis: int, apres: string\|null, cle_neuve: string\|null}` | `ouvrirSession` quand le code est exigé ; `cle_neuve` posée par la page d'installation | contrôleur `SecondFacteurControleur` |
| `second_facteur_codes` | `list<string>` | installation confirmée, régénération | `/admin/securite/codes`, puis effacée |
| `second_facteur_telephone` | `array{cle: string, depuis: int}` | étape 1 du changement de téléphone | étape 2 |

`depuis` : horodatage Unix. Une attente de plus de 10 minutes est jetée (`SecondFacteur::ATTENTE_MINUTES`).

**Témoin de l'appareil retenu** : nom `dicta_appareil`, valeur `<selecteur>.<validateur>` (12 et 32 octets aléatoires, base64url), `HttpOnly`, `Secure` si la requête est en HTTPS, `SameSite=Lax`, chemin `/`, expiration 60 jours. Un seul témoin par navigateur : le dernier compte d'équipe qui l'a posé.

**Base** (migration du lot 1) :

| Table, colonne | Type | Rôle |
|---|---|---|
| `artisan.second_facteur_cle` | `VARBINARY(255) NULL` | nonce et clé TOTP chiffrés (`sodium_crypto_secretbox`) |
| `artisan.second_facteur_le` | `DATETIME NULL` | installation confirmée |
| `artisan.second_facteur_pas` | `BIGINT NULL` | dernier pas de 30 secondes accepté (rejeu) |
| `artisan.second_facteur_dispense` | `TINYINT(1) NOT NULL DEFAULT 0` | dispense (SPEC 13) |
| `code_secours` | `id`, `artisan_id` (FK `ON DELETE CASCADE`), `empreinte CHAR(64)`, `utilise_le DATETIME NULL`, `cree_le DATETIME` ; index `(artisan_id, utilise_le)` | 10 codes par compte, empreinte HMAC-SHA256 avec la clé du `.env` |
| `appareil_retenu` | `id`, `artisan_id` (FK `ON DELETE CASCADE`), `selecteur CHAR(16) UNIQUE`, `empreinte CHAR(64)`, `version_session INT UNSIGNED`, `expire_le DATETIME`, `cree_le DATETIME` | appareils retenus |
| `interrupteur` | `nom VARCHAR(40) PRIMARY KEY`, `allume TINYINT(1) NOT NULL`, `change_le DATETIME NULL` ; ligne `('second_facteur', 0, NULL)` | interrupteur général (SPEC 12) |

Requêtes de Xavier, à écrire telles quelles dans `docs/DEPLOIEMENT.md` (lot 8) :

```sql
UPDATE interrupteur SET allume = 0, change_le = UTC_TIMESTAMP() WHERE nom = 'second_facteur'; -- couper
UPDATE interrupteur SET allume = 1, change_le = UTC_TIMESTAMP() WHERE nom = 'second_facteur'; -- rallumer
UPDATE artisan SET second_facteur_dispense = 1 WHERE courriel = '...'; -- dispenser un compte
```

**`.env`** : `SECOND_FACTEUR_CLE` (32 octets en base64, propre à chaque site, générée par `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`) ; `CONTACT_ALERTE_SECURITE` (texte libre, vide permis). Clé absente ou de mauvaise longueur : `SecondFacteur` lève une exception au premier usage, le message dit quoi poser dans le `.env`. L'interrupteur coupé ne lit pas la clé : un site sans clé reste ouvert au mot de passe seul.

### 1.3 Flux

La règle commune : `Authentification::ouvrirSession` décide. Elle vide la session (existant), puis demande à `SecondFacteur::exige()` si le compte doit passer le code. Non : elle pose `artisan_id` et `version_session` comme aujourd'hui. Oui : elle pose `second_facteur_attente` et rien d'autre, donc `artisanConnecte()` rend `null` et le noyau ferme toutes les pages (renvoi à `/connexion` sur les routes artisan, 404 sur les routes réservées). `/connexion` en attente renvoie à `/connexion/code`.

`SecondFacteur::exige(int $artisanId, Request $requete)` vaut vrai si les quatre tiennent : le compte est d'équipe (`Authentification::role()` non nul), l'interrupteur est allumé, le compte n'est pas dispensé, aucun témoin valable ne le retient sur cet appareil.

1. **Connexion** : `ConnexionControleur::soumettre` (existant) appelle `Authentification::connecter` (existant) ; le mot de passe juste mène à `ouvrirSession`. Nouveau : `connecter` rend `ResultatConnexion::CodeAttendu` (cas à créer) quand l'attente est posée ; le contrôleur renvoie à `/connexion/code`. `apres` = `Arrivee::page()` (existant, `src/Http/Arrivee.php`), calculée après le code.
2. **Lien du mot de passe oublié et lien d'accès d'un nouveau membre** : `MotDePasseControleur::choisir` (existant, ligne 75) appelle `ouvrirSession`. Nouveau : il lit son résultat ; en attente, `apres` = l'adresse qu'il aurait donnée, et il renvoie à `/connexion/code`. Le mot de passe est déjà enregistré par `LiensAcces::utiliser` (existant) : il fait avancer `version_session` (`DepotArtisans::remplacerMotDePasse`, existant, ligne 69), ce qui invalide les appareils retenus (point 6 ci-dessous). Le second facteur reste en place.
3. **Retour d'une démo d'entraînement** : `DemoControleur::retourEspace` (existant, ligne 169). Le marqueur de `RetourEquipe` (existant) n'est posé que par un membre connecté, donc passé par le code. Nouveau : il appelle `ouvrirSession(..., secondFacteurPasse: true)`.
4. **Démo ouverte, compte gratuit, passage à l'essai** : `DemoControleur` lignes 95, 147, 212 (existant). Comptes d'artisans : `exige()` rend faux, rien ne change. Un test le prouve pour chacun (lot 3).
5. **Code** : `SecondFacteurControleur::verifier` (à créer) lit l'attente, contrôle le frein (`JournalConnexions::echecsRecents`, existant), vérifie le code (`SecondFacteur::verifierCode`), note l'échec dans `journal_connexion` (`JournalConnexions::noter`, existant). Juste : `ouvrirSession(..., secondFacteurPasse: true)`, pose du témoin si `retenir`, 303 vers `apres` ou `Arrivee::page()`.
6. **Appareil retenu** : la ligne `appareil_retenu` porte la `version_session` du moment. Un changement de mot de passe (réglages ou lien d'oubli) fait avancer la version : le témoin ne vaut plus rien (SPEC 7, réponse 1), sans code de plus.
7. **Installation** : `exige()` vrai et `second_facteur_cle` vide : `/connexion/code` renvoie à `/connexion/installer`. La clé neuve vit dans l'attente (`cle_neuve`) jusqu'au premier code juste ; alors seulement elle est chiffrée et écrite, les 10 codes de secours sont tirés, la session s'ouvre, les codes vont dans `second_facteur_codes` et la page `/admin/securite/codes` les montre une fois.
8. **Interrupteur et dispense** : lus en base à chaque `ouvrirSession` (pas de cache) : effet à la connexion suivante, sans déploiement. Les sessions déjà ouvertes restent ouvertes.
9. **Bandeau** : fonction Twig `second_facteur_coupe()` (à créer, enregistrée dans `Conteneur`, à côté de `role_equipe`, ligne 511), lue par `templates/admin/base.html.twig` et affichée si `role.value == 'administrateur'` (K1).
10. **Courriels et journal** : chaque geste appelle `AlertesSecondFacteur::prevenir()` (à créer) après la réponse (`ApresReponse`, existant), qui écrit le courriel (`Courriel`, existant, nouveaux constructeurs) et la ligne `JournalAdmin::noter` (existant).

### 1.4 Existant réutilisé

| Élément | Chemin |
|---|---|
| Ouverture de session, frein, rôle | `src/Compte/Authentification.php` |
| Journal des connexions (frein) | `src/Donnees/JournalConnexions.php` |
| Journal des gestes de l'équipe | `src/Donnees/JournalAdmin.php` (`noter(int $acteurId, ?int $artisanId, string $geste, ?string $detail, DateTimeImmutable $quand)`, `geste VARCHAR(32)`) |
| Noyau (droits, renvoi à la connexion, 404 des pages réservées) | `src/Http/Noyau.php` |
| Page d'arrivée | `src/Http/Arrivee.php` |
| Retour d'une démo d'entraînement | `src/Compte/RetourEquipe.php` |
| Liste et fiche de l'équipe | `src/Donnees/DepotEquipe.php` (`MEMBRES`, `membres()`, `membre()`), `src/Http/Controleur/AdminControleur.php` (`membre`, `membreModifiable`, `pageEquipe`), `templates/admin/equipe.html.twig` |
| Droit administrateur | `DepotArtisans::changerAdministrateur`, `Comptes::changerAdministrateur`, `bin/administrateur` |
| Courriels | `src/Systeme/Courriel.php` (modèle : `motDePasseChange`), `Messagerie`, `ApresReponse` |
| QR code | `endroid/qr-code` 6.2, déjà tiré par `sprain/swiss-qr-bill` |
| Tests | `tests/Outils/Navigateur.php`, `Monde.php` (horloge `MockClock`), `Jeu.php`, `BaseDeTest.php`, `Dossiers::courriels()` |

## 2. Signatures

Nouvelles classes et méthodes, sans corps.

```php
// src/Compte/Ouverture.php
enum Ouverture { case Ouverte; case CodeAttendu; }

// src/Compte/ResultatConnexion.php : un cas de plus
case CodeAttendu;

// src/Compte/Authentification.php (constructeur : + SecondFacteur $secondFacteur)
public function ouvrirSession(Request $requete, int $artisanId, int $versionSession, bool $secondFacteurPasse = false, ?string $apres = null): Ouverture;
public function attente(Request $requete): ?array; // array{id: int, version: int, depuis: int, apres: string|null, cle_neuve: string|null}

// src/Compte/SecondFacteur.php
final class SecondFacteur {
    public const PAS_SECONDES = 30;
    public const ECART_PAS = 1;
    public const CODES_SECOURS = 10;
    public const JOURS_APPAREIL = 60;
    public const ATTENTE_MINUTES = 10;
    public const RAPPEL_CODES = 2;
    public function __construct(DepotSecondFacteur $depot, DepotArtisans $artisans, Coffre $coffre, ClockInterface $horloge);
    public function exige(int $artisanId, Request $requete): bool;
    public function interrupteurAllume(): bool;
    public function installe(int $artisanId): bool;
    public function nouvelleCle(): string;                                    // base32
    public function lienApplication(string $cle, string $courriel): string;   // otpauth://totp/...
    public function qrSvg(string $lienApplication): string;                   // <svg> à mettre tel quel dans la page
    public function confirmerInstallation(int $artisanId, string $cle, string $code): ?array; // list<string> les codes de secours, null si code faux
    public function verifierCode(int $artisanId, string $code): bool;         // rejeu refusé
    public function verifierCodeAvecCle(string $cle, string $code): bool;     // installation, nouveau téléphone (pas de rejeu : clé pas encore en base)
    public function utiliserCodeSecours(int $artisanId, string $code): bool;
    public function codesRestants(int $artisanId): int;
    public function regenererCodes(int $artisanId): array;                    // list<string>
    public function changerCle(int $artisanId, string $cle, string $code): bool;
    public function retenirAppareil(int $artisanId, int $versionSession): Cookie;
    public function appareilRetenu(Request $requete, int $artisanId, int $versionSession): bool;
    public function oublierAppareils(int $artisanId): int;
    public function reinitialiser(int $artisanId): void;                      // clé, codes, appareils effacés ; version_session + 1
    public function dispenser(int $artisanId, bool $dispense): void;
    public function basculer(bool $allume): void;
}

// src/Compte/Coffre.php : chiffrement de la clé TOTP et empreinte des codes
final class Coffre {
    public function __construct(string $cleBase64);
    public function chiffrer(string $clair): string;
    public function dechiffrer(string $chiffre): string;   // \RuntimeException si la clé du .env a changé
    public function empreinte(string $code): string;       // HMAC-SHA256, hexadécimal
}

// src/Donnees/DepotSecondFacteur.php
final class DepotSecondFacteur {
    public function __construct(Base $base);
    public function etat(int $artisanId): ?array;          // array{cle: string|null, le: string|null, pas: int|null, dispense: int}
    public function poserCle(int $artisanId, string $cleChiffree, \DateTimeImmutable $quand): void;
    public function avancerPas(int $artisanId, int $pas): bool; // UPDATE ... WHERE second_facteur_pas IS NULL OR second_facteur_pas < :p ; false si un autre l'a pris
    public function remplacerCodes(int $artisanId, array $empreintes, \DateTimeImmutable $quand): void;
    public function utiliserCode(int $artisanId, string $empreinte, \DateTimeImmutable $quand): bool;
    public function codesRestants(int $artisanId): int;
    public function retenir(int $artisanId, string $selecteur, string $empreinte, int $version, \DateTimeImmutable $expire, \DateTimeImmutable $quand): void;
    public function appareil(string $selecteur): ?array;   // array{artisan_id: int, empreinte: string, version_session: int, expire_le: string}
    public function oublierAppareils(int $artisanId): int;
    public function effacer(int $artisanId): void;         // transaction : clé, pas, codes, appareils, version_session + 1
    public function dispenser(int $artisanId, bool $dispense): void;
    public function interrupteur(): bool;
    public function basculer(bool $allume, \DateTimeImmutable $quand): void;
}

// src/Compte/AlertesSecondFacteur.php
final class AlertesSecondFacteur {
    public const INSTALLE = 'second_facteur_installe';
    public const TELEPHONE = 'second_facteur_telephone';
    public const SECOURS = 'second_facteur_secours';
    public const CODES = 'second_facteur_codes';
    public const APPAREILS = 'second_facteur_appareils';
    public const REMIS_A_ZERO = 'second_facteur_reinitialise';
    public const DISPENSE = 'second_facteur_dispense';
    public const SOUMIS = 'second_facteur_soumis';
    public const ADMIN_DONNE = 'droit_admin_donne';
    public const ADMIN_RETIRE = 'droit_admin_retire';
    public function __construct(DepotArtisans $artisans, JournalAdmin $journal, Messagerie $messagerie, ClockInterface $horloge, string $nomApplication, string $adresseApplication, string $contact);
    public function prevenir(string $geste, int $artisanId, int $acteurId, ?string $detail = null): void;
}

// src/Systeme/Courriel.php : un constructeur par geste
public static function secondFacteur(string $geste, \DateTimeInterface $quand, string $contact, string $lienSecurite): self;

// src/Http/Controleur/SecondFacteurControleur.php (pages de connexion)
public function code(Request $requete): Response;
public function verifier(Request $requete): Response;
public function secours(Request $requete): Response;
public function verifierSecours(Request $requete): Response;
public function installer(Request $requete): Response;
public function confirmerInstallation(Request $requete): Response;

// src/Http/Controleur/SecuriteControleur.php (rubrique « Sécurité », SPEC 5 à 7)
public function page(Request $requete): Response;
public function codes(Request $requete): Response;
public function regenerer(Request $requete): Response;
public function telephone(Request $requete): Response;
public function verifierTelephone(Request $requete): Response;
public function confirmerTelephone(Request $requete): Response;
public function oublierAppareils(Request $requete): Response;

// src/Http/Controleur/AdminControleur.php : trois actions de plus
public function membreSecondFacteur(Request $requete, array $p): Response;
public function membreAppareils(Request $requete, array $p): Response;
public function membreAdministrateur(Request $requete, array $p): Response;

// src/Donnees/DepotEquipe.php : MEMBRES lit en plus a.second_facteur_dispense, a.second_facteur_le ; type Membre complété
```

Gabarits à créer : `templates/connexion_code.html.twig` (e3, un seul champ, `inputmode="numeric"`, `autocomplete="one-time-code"`), `connexion_secours.html.twig` (e4), `connexion_installer.html.twig` (e1), `admin/securite.html.twig` (e5), `admin/securite_codes.html.twig` (e2), `admin/securite_telephone.html.twig`. À modifier : `templates/admin/equipe.html.twig` (e6, e7, e8, marque « Dispensé »), `templates/admin/base.html.twig` (bandeau e9), `templates/admin/plus.html.twig` (lien « Sécurité »). Le CSS nouveau de la maquette (bloc `NOUVEAU` de `sources-maquette/generer_ecrans.py`) passe dans `public/css/connexion.css` et `public/css/admin.css`.

## 3. Décisions fragiles

1. **J'ai supposé que retenir le seul dernier compte par navigateur suffit** (un témoin `dicta_appareil`). Si deux membres de l'équipe partagent un ordinateur, ils se redemanderont le code à tour de rôle. Si c'est un usage réel, le lot 4 passe à un témoin par compte (nom suffixé de l'identifiant).
2. **J'ai supposé que les comptes du jeu de test (`tests/Outils/Jeu.php`) peuvent être dispensés par défaut**, pour que les 22 fichiers de tests qui donnent un rôle d'équipe à un compte puis le connectent restent verts sans réécriture ; seuls les tests du chantier lèvent la dispense. Si une régression de la dispense passait par là, les tests du lot 3 (dispense à 0 explicitement) la verraient. Si Xavier veut que toute la suite passe par le code, le lot 3 doit apprendre à `Navigateur` à installer et à taper un code, et l'horloge des tests doit avancer de 30 secondes entre deux connexions (rejeu).
3. **J'ai supposé que la migration pose l'interrupteur coupé** (`allume = 0`) et qu'on l'allume par `bin/second-facteur --tous allumer` après le déploiement, une fois les comptes de recette dispensés. Déployé allumé, tous les comptes d'équipe du test (et Xavier en production) tombent sur l'installation dès la connexion suivante, avant toute vérification. Le bandeau rouge rappelle l'interrupteur coupé tant qu'on ne l'a pas allumé. Si Xavier préfère l'allumage par la migration, la migration change d'une valeur et la recette perd une étape.

Autres décisions, tranchées ici (au journal de `ETAT.md`) :
- La fiche d'un autre administrateur s'ouvre (aujourd'hui `membreModifiable` la refuse) avec les seuls gestes de sécurité : remise à zéro du second facteur, oubli des appareils, retrait du droit administrateur. Le rôle et les offres restent refusés. Sans ça, SPEC 8 et 14 ne s'appliquent pas à un administrateur.
- Interrupteur coupé ou administrateur dispensé : donner le droit administrateur ne redemande pas de code (le mot de passe seul vaut partout, comme le veut l'interrupteur).
- Les codes de secours ne s'acceptent pas pour donner le droit administrateur ni pour régénérer les codes : seul le code de l'application. Ils s'acceptent pour entrer et pour changer de téléphone (le téléphone perdu est leur raison d'être).
- Le code `TOTP` se compare par `hash_equals` sur les pas `t-1`, `t`, `t+1` ; `otphp` sert à produire le code d'un pas (`at()`) et le lien `otpauth://`. Le rejeu se bloque par `avancerPas` atomique (`UPDATE ... WHERE pas < :p`), ce qui couvre aussi deux onglets qui envoient le même code en même temps.
- Les codes de secours : 10 caractères dans `ABCDEFGHJKLMNPQRSTUVWXYZ23456789` (sans `0 O 1 I`), affichés en deux groupes `XXXXX-XXXXX`, comparés sans tiret ni espace, en majuscules.

## 4. Lots

Commandes à lancer dans WSL, depuis `~/offreGen-2fa`. La base `offregen_2fa_test` est désignée par le `.env.test.local` de la copie (lot 1) : aucune commande ne la répète.

### Lot 1 : base de test, dépendance, migration

**Objectif** : la base porte les colonnes et les tables du second facteur ; `spomky-labs/otphp` est installé.

**Fichiers** :
- Créer : `migrations/Version20261202120001.php` (colonnes et tables de la section 1.2 ; `down()` les retire).
- Modifier : `composer.json`, `composer.lock` (`spomky-labs/otphp`, version 11 si elle accepte PHP 8.5, sinon arrêt et décision au journal), `.env.example` (`SECOND_FACTEUR_CLE=`, `CONTACT_ALERTE_SECURITE=`), `.env.test.local` (copie, non versionné : `DB_NOM=offregen_2fa_test`, `SECOND_FACTEUR_CLE=<32 octets de test>`), `tests/Outils/BaseDeTest.php` (`env()` : clé de test fixe si absente).
- Modifier : `PROJECT_ROADMAP.md` (une ligne : `otphp` déjà retenue par `CODING_RULES.md`, rien à justifier ; `endroid/qr-code` passe de dépendance indirecte à directe dans `composer.json`, justifiée en une ligne).
- Test : `tests/Donnees/ColonnesSecondFacteurTest.php`.

**Étapes** :
- [ ] `composer install` dans la copie (le dossier `vendor/` n'y existe pas encore).
- [ ] Créer la base en root, droits recopiés de `offregen_test` (mémoire « Base de test partagée ») ; `.env.test.local`.
- [ ] Écrire le test (il échoue : colonnes absentes) :

```php
final class ColonnesSecondFacteurTest extends TestCase
{
    public function testLesColonnesEtTablesExistent(): void
    {
        $pdo = BaseDeTest::pdo();
        $colonnes = $pdo->query("SHOW COLUMNS FROM artisan LIKE 'second_facteur_%'")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertEqualsCanonicalizing(['second_facteur_cle', 'second_facteur_le', 'second_facteur_pas', 'second_facteur_dispense'], $colonnes);
        foreach (['code_secours', 'appareil_retenu', 'interrupteur'] as $table) {
            self::assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '$table'")->fetchColumn(), $table);
        }
    }

    public function testLInterrupteurEstPoseCoupe(): void
    {
        self::assertSame('0', (string) BaseDeTest::pdo()->query("SELECT allume FROM interrupteur WHERE nom = 'second_facteur'")->fetchColumn());
    }

    public function testUnCompteNeufNEstPasDispense(): void
    {
        // Lu dans le schéma, pas sur un compte de Jeu : Jeu dispense ses comptes à partir du lot 3.
        self::assertSame('0', (string) BaseDeTest::pdo()->query("SELECT COLUMN_DEFAULT FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'artisan' AND column_name = 'second_facteur_dispense'")->fetchColumn());
    }
}
```

- [ ] Écrire la migration ; `APP_ENV=test vendor/bin/doctrine-migrations migrations:migrate --no-interaction`.
- [ ] Jouer `down()` puis `up()` une fois pour prouver le retour arrière.

**Vérification** : `vendor/bin/phpunit tests/Donnees/ColonnesSecondFacteurTest.php tests/Donnees/SchemaTest.php` : `OK`. `vendor/bin/phpunit` complet : même nombre d'échecs qu'avant le lot (relevé au début du lot, collé au journal).

**Dépend de** : rien.

### Lot 2 : Coffre, dépôt et SecondFacteur, sans écran

**Objectif** : vérifier un code TOTP (écart d'un pas, rejeu refusé), chiffrer la clé, tirer et consommer les codes de secours, retenir un appareil, couper l'interrupteur, sans toucher à la connexion.

**Fichiers** :
- Créer : `src/Compte/Coffre.php`, `src/Donnees/DepotSecondFacteur.php`, `src/Compte/SecondFacteur.php`.
- Modifier : `src/Http/Conteneur.php` (méthodes `coffre()`, `depotSecondFacteur()`, `secondFacteur()`, construites paresseusement par `une()` comme les autres).
- Tests : `tests/Compte/CoffreTest.php`, `tests/Compte/SecondFacteurTest.php`.

**Tests à écrire d'abord** (noms et assertions ; le code produit le pas avec `OTPHP\TOTP::createFromSecret($cle)->at($horloge->now()->getTimestamp())`) :

```php
// CoffreTest
testCeQuiEstChiffreSeDechiffre()            // dechiffrer(chiffrer('ABC')) === 'ABC'
testLeChiffreNeContientPasLeClair()         // !str_contains(chiffrer($cle), $cle)
testUneAutreCleNeDechiffrePas()             // RuntimeException, message qui nomme SECOND_FACTEUR_CLE
testUneCleDeMauvaiseLongueurEstRefusee()    // new Coffre(base64_encode('court')) : InvalidArgumentException
testLEmpreinteEstStableEtDependDeLaCle()

// SecondFacteurTest (Monde::conteneur() avec MockClock, compte de Jeu passé administrateur, dispense à 0)
testUnCodeJusteEstAccepte()
testUnCodeDuPasPrecedentOuSuivantEstAccepte()
testUnCodeDeDeuxPasDEcartEstRefuse()
testUnCodeDejaUtiliseEstRefuse()             // même code, même pas : false au second appel
testUnCodePlusAncienQueLeDernierAccepteEstRefuse()
testLaCleEnBaseEstChiffree()                 // second_facteur_cle ne contient pas la clé base32
testLInstallationRendDixCodesDeSecours()
testUnCodeDeSecoursSertUneFois()
testUnCodeDeSecoursSeTapeAvecOuSansTiretEnMinuscules()
testRegenererTueLesAnciensCodes()
testLAppareilRetenuPasseLeCode()             // exige() faux avec le témoin
testLAppareilRetenuExpireAuSoixanteEtUniemeJour() // horloge +60 jours : vrai ; +60 jours +1 minute : faux (exige)
testLeTemoinDUnAutreCompteNeVautRien()
testUnChangementDeMotDePasseOublieLesAppareils() // version_session + 1 : exige() vrai
testInterrupteurCoupeNExigePlusRien()
testUnCompteDispenseNEstPasExige()
testUnArtisanNEstJamaisExige()
testLaRemiseAZeroEffaceToutEtFermeLesSessions() // clé, codes, appareils vides ; version_session + 1
testSansCleDuEnvLInterrupteurCoupeNePlantePas()
```

**Vérification** : `vendor/bin/phpunit tests/Compte/CoffreTest.php tests/Compte/SecondFacteurTest.php` : `OK` ; `vendor/bin/phpstan analyse --memory-limit=512M` : `[OK] No errors`.

**Dépend de** : lot 1.

### Lot 3 : la session attend le code, sur tous les chemins

**Objectif** : un compte d'équipe exigé n'ouvre aucune page avant le code, quel que soit le chemin ; les artisans ne voient aucune différence.

**Fichiers** :
- Créer : `src/Compte/Ouverture.php`.
- Modifier : `src/Compte/ResultatConnexion.php`, `src/Compte/Authentification.php` (`ouvrirSession`, `attente`, `connecter`), `src/Http/Controleur/ConnexionControleur.php` (`soumettre` : `CodeAttendu` vers `/connexion/code` ; `afficher` : en attente, 303 vers `/connexion/code`), `src/Http/Controleur/MotDePasseControleur.php` (`choisir`), `src/Http/Controleur/DemoControleur.php` (`retourEspace` : `secondFacteurPasse: true`), `src/Http/Conteneur.php` (`authentification()` reçoit `secondFacteur()`), `tests/Outils/Jeu.php` (comptes dispensés par défaut, décision fragile 2).
- Pour que le lot 3 se vérifie avant les écrans du lot 4, `/connexion/code` existe déjà en GET avec une page minimale (le code du lot 4 la remplace) : la route vit dans `config/routes.php` dès ce lot.
- Test : `tests/Http/SecondFacteurCheminsTest.php`.

**Tests** (interrupteur allumé et dispense levée dans `setUp`, par SQL) :

```php
testLaConnexionDUnMembreMeneAuCode()                       // POST /connexion : 303 /connexion/code
testEnAttenteAucunePageArtisanNeSOuvre()                  // GET / : 303 /connexion ; GET /connexion : 303 /connexion/code
testEnAttenteAucunePageDEquipeNExiste()                   // GET /admin/suivi, /admin/equipe : 404
testLeLienDuMotDePasseOublieMeneAuCode()                  // lien d'oubli d'un membre : 303 /connexion/code, mot de passe changé
testLeLienDAccesDUnNouveauMembreMeneAuCode()
testLeRetourDUneDemoDEntrainementGardeLeCodePasse()       // membre passé par le code, entre dans sa démo, revient : 303 /admin/suivi
testUnArtisanSeConnecteCommeAvant()                       // POST /connexion : 303 vers / , GET / : 200
testUneDemoUnCompteGratuitEtUnPassageALEssaiNeDemandentRien()
testInterrupteurCoupeLeMembreEntreAuMotDePasse()
testUnMembreDispenseEntreAuMotDePasse()
testUneAttenteDePlusDeDixMinutesEstJetee()                // horloge +11 minutes : GET /connexion/code : 303 /connexion
```

**Vérification** : `vendor/bin/phpunit tests/Http/SecondFacteurCheminsTest.php` : `OK` ; puis la suite complète : aucun échec nouveau par rapport au relevé du lot 1 (sortie collée) ; PHPStan `[OK]`.

**Dépend de** : lot 2.

### Lot 4 : écrans du code, du secours, de l'installation ; appareil retenu

**Objectif** : écrans e1, e2 (côté connexion), e3, e4 ; le témoin de 60 jours ; le frein.

**Fichiers** :
- Créer : `src/Http/Controleur/SecondFacteurControleur.php`, `templates/connexion_code.html.twig`, `templates/connexion_secours.html.twig`, `templates/connexion_installer.html.twig`.
- Modifier : `config/routes.php` (six routes de connexion de la section 1.1), `public/css/connexion.css` (bloc `NOUVEAU` de la maquette).
- Test : `tests/Http/SecondFacteurEcransTest.php`.

**Tests** :

```php
testLeBonCodeOuvreLaSessionEtMeneALArrivee()
testUnCodeFauxRend422EtLeDit()                            // texte « Code incorrect » (écran e3 erreur)
testCinqCodesFauxBloquentQuinzeMinutes()                  // 6e essai : 429, même avec le bon code
testLesCodesFauxEtLesMotsDePasseFauxSAdditionnent()       // 3 mots de passe faux + 2 codes faux : bloqué
testSeSouvenirPoseLeTemoinSoixanteJours()                 // Set-Cookie dicta_appareil, HttpOnly, SameSite=Lax, Max-Age 5184000
testAvecLeTemoinLeMembreEntreSansCode()                   // nouvelle connexion, même Navigateur : 303 arrivée
testUnCodeDeSecoursOuvreUneFoisPasDeux()
testLInstallationMontreUnQrEtLaCle()                      // <svg dans la page, clé groupée par 4
testLaCleNeuveNEstEcriteQuApresLePremierCode()            // GET /connexion/installer : second_facteur_cle toujours NULL
testLInstallationConfirmeeMontreLesDixCodesUneFois()      // /admin/securite/codes : 10 codes ; second GET : 303 /admin/securite
testLaPageDuCodeNeSeMetPasEnCache()                       // Cache-Control: no-store
```

**Vérification** : `vendor/bin/phpunit tests/Http/SecondFacteurEcransTest.php` : `OK`. Contrôle visuel (skill `recette-visuelle`) : serveur local sur une base `offregen_2fa_vue`, captures au téléphone (390 px) et au PC des écrans e1, e3, e4 comparées à la maquette, images ouvertes avant de déclarer le lot fait.

**Dépend de** : lot 3.

### Lot 5 : rubrique « Sécurité »

**Objectif** : écran e5 dans « Plus » de l'administration (S1 A) : codes restants et rappel, régénérer, changer de téléphone, oublier mes appareils.

**Fichiers** :
- Créer : `src/Http/Controleur/SecuriteControleur.php`, `templates/admin/securite.html.twig`, `templates/admin/securite_codes.html.twig`, `templates/admin/securite_telephone.html.twig`.
- Modifier : `config/routes.php` (sept routes `admin_securite*`), `templates/admin/plus.html.twig` (lien), `public/css/admin.css`.
- Test : `tests/Http/SecuriteEcranTest.php`.

**Tests** :

```php
testLaRubriqueSeVoitDansPlusPourTouteLEquipe()           // commercial, modérateur, administrateur : lien présent
testUnArtisanNeLaVoitPas()                                // GET /admin/securite : 404
testLaPageDitCombienDeCodesRestent()
testADeuxCodesOuMoinsLeRappelSAffiche()
testRegenererDemandeLeCodeDeLApplication()                // code de secours refusé : 422
testRegenererMontreDixNouveauxCodesEtTueLesAnciens()
testChangerDeTelephoneAvecLAncienCode()                   // étape 1 code ancien, étape 2 code nouveau : nouvelle clé en base
testChangerDeTelephoneAvecUnCodeDeSecours()
testLaNouvelleCleNeRemplaceRienAvantSonPremierCode()
testOublierMesAppareilsRedemandeLeCodePartout()           // ligne appareil_retenu effacée ; témoin rejeté
```

**Vérification** : `vendor/bin/phpunit tests/Http/SecuriteEcranTest.php` : `OK` ; PHPStan `[OK]` ; captures e5 téléphone et PC ouvertes.

**Dépend de** : lot 4.

### Lot 6 : fiche du membre, droit administrateur, bandeau, marque

**Objectif** : écrans e6, e7, e8, e9 : remise à zéro (M2 A, un bouton), oubli des appareils d'un membre, donner ou retirer le droit administrateur avec un code tapé, bandeau de l'interrupteur coupé et marque « Dispensé » pour les seuls administrateurs (K1).

**Fichiers** :
- Modifier : `src/Http/Controleur/AdminControleur.php` (`membreSecondFacteur`, `membreAppareils`, `membreAdministrateur` ; `membreModifiable` garde son refus, une nouvelle méthode `membreSecurite(int $id): array` accepte un autre administrateur et refuse soi-même), `src/Donnees/DepotEquipe.php` (`MEMBRES`, type `Membre`), `src/Compte/Equipe.php` (`donnerAdministrateur(int $acteurId, int $membreId, bool $droit): void`, journalisée), `src/Http/Conteneur.php` (fonction Twig `second_facteur_coupe`), `config/routes.php` (trois routes), `templates/admin/equipe.html.twig`, `templates/admin/base.html.twig`, `public/css/admin.css`.
- Test : `tests/Http/SecondFacteurAdminTest.php`.

**Tests** :

```php
testLaRemiseAZeroRemetLeMembreALInstallation()           // sa session tombe ; sa connexion suivante : /connexion/installer
testUnAdministrateurNeSeRemetPasAZeroLuiMeme()            // POST sur son propre id : 404
testOublierLesAppareilsDUnMembre()
testDonnerLeDroitAdministrateurExigeUnCodeTape()          // sans code : 422, droit inchangé ; code juste : administrateur = 1
testLeCodeEstExigeMemeSurUnAppareilRetenu()
testUnCodeDeSecoursNeDonnePasLeDroit()
testLeNouvelAdministrateurVoitLAdministrationAuClicSuivant()
testUnAdministrateurNeRetireNiNeSeRetireSonPropreDroit()  // 404
testRetirerLeDroitDUnAutreAdministrateur()
testLaFicheDUnAutreAdministrateurNOffreQueLaSecurite()    // pas de formulaire de rôle ni d'offres
testLeBandeauSAfficheAuxAdministrateursQuandLInterrupteurEstCoupe()
testLeBandeauNeSAffichePasAuModerateurNiAuCommercial()    // K1
testLaMarqueDispenseSeVoitDansLaListeEtSurLaFiche()
testInterrupteurCoupeLeDroitSeDonneSansCode()
```

**Vérification** : `vendor/bin/phpunit tests/Http/SecondFacteurAdminTest.php tests/Http/DroitAdministrateurTest.php tests/Http/DroitsEquipeTest.php tests/Compte/EquipeTest.php` : `OK` ; PHPStan `[OK]` ; captures e6, e7, e8, e9 au téléphone et au PC ouvertes.

**Dépend de** : lot 5.

### Lot 7 : courriels et journal

**Objectif** : un courriel à la personne et une ligne `journal_admin` pour chaque geste du SPEC 10 ; le contact vient de `CONTACT_ALERTE_SECURITE`.

**Fichiers** :
- Créer : `src/Compte/AlertesSecondFacteur.php`.
- Modifier : `src/Systeme/Courriel.php` (`secondFacteur()`), `src/Http/Conteneur.php` (`alertesSecondFacteur()`), les contrôleurs des lots 4 à 6 (un appel `apresReponse()->ajouter(...)` par geste).
- Tests : `tests/Compte/AlertesSecondFacteurTest.php`, `tests/Systeme/CourrielTest.php` (cas ajoutés).

**Tests** :

```php
testChaqueGesteEcritUnCourrielEtUneLigneDeJournal()       // fournisseur de données : les dix gestes de AlertesSecondFacteur
testLeCourrielNommeLeContactDuEnv()                       // CONTACT_ALERTE_SECURITE='079 000 00 00' : présent dans le texte
testSansContactLeCourrielRenvoieAUnAdministrateur()       // « un administrateur de Dicta »
testLaRemiseAZeroNoteLAuteur()                            // acteur_id = l'administrateur, artisan_id = le membre
testLeCourrielNeContientNiCleNiCode()                     // aucun des 10 codes ni la clé base32 dans le texte
testUnCourrielQuiEchoueNeBloquePasLeGeste()               // Messagerie qui lève : le geste est fait, l'erreur est journalisée
```

**Vérification** : `vendor/bin/phpunit tests/Compte/AlertesSecondFacteurTest.php tests/Systeme/CourrielTest.php` : `OK`. Les courriels écrits par `MessagerieFichier` (dossier de test, `Dossiers::courriels()`) relus à l'œil, un par geste, longs tirets absents.

**Dépend de** : lot 6.

### Lot 8 : commande serveur et documentation

**Objectif** : `bin/second-facteur` (SPEC 9, 12, 13) et la manipulation écrite pour Xavier (SPEC 15).

**Fichiers** :
- Créer : `bin/second-facteur` (usage : `<courriel> reinitialiser|dispenser|soumettre|etat`, `--tous couper|allumer|etat`), `tests/Systeme/CommandeSecondFacteurTest.php`.
- Modifier : `docs/DEPLOIEMENT.md` (section « Second facteur » : générer `SECOND_FACTEUR_CLE` une fois par site et ne jamais la changer, sinon toutes les clés deviennent illisibles et il faut remettre tout le monde à zéro ; requêtes SQL de la section 1.2 ; ordre au déploiement : migration, dispenses des comptes de recette, `--tous allumer`), `docs/SECURITE.md` (une ligne : où vit la clé, ce que couvre l'interrupteur), `.claude/atoz-profile.md` (commandes de tests réelles, site de test : le profil date du 07.11).

**Tests** :

```php
testReinitialiserRemetAZeroEtPrevient()                   // code 0, sortie « ... remis à zéro », courriel écrit
testDispenserEtSoumettre()
testCouperEtAllumerLInterrupteur()
testUnCourrielInconnuRendUneErreur()                      // code 1, message sur STDERR
testUnArtisanNePeutPasEtreDispense()                      // « n'est pas un compte d'équipe », code 1
testEtatDitToutEnUneLigne()                               // « interrupteur : coupé ; dispensés : 2 »
```

Les tests lancent la commande par `proc_open` avec `DB_NOM` de la base de test, comme les autres tests de `bin/` s'il en existe (à vérifier au début du lot par `grep -rl "proc_open" tests` ; sinon, la logique vit dans une classe `src/Compte/CommandeSecondFacteur.php` testée directement et `bin/second-facteur` ne fait que lire `argv`).

**Vérification** : `vendor/bin/phpunit tests/Systeme/CommandeSecondFacteurTest.php` : `OK` ; `bin/second-facteur --tous etat` sur la base `offregen_2fa_vue` : sortie collée ; contrôle des tirets longs (commande du `CLAUDE.md` global) sur chaque fichier touché : 0.

**Dépend de** : lot 7.

### Lot 9 : revue, déploiement sur le test, recette (phases 7 et 8)

Pas un lot de code. Revue de phase 7 : surface sensible (authentification) ; revue lourde (trois lentilles et OWASP, skill `owasp-security`) justifiée. Avant le déploiement sur le test, avec l'accord de Xavier : relever les comptes d'équipe inventés dont se servent les scripts de recette des autres sessions (`grep -rl` des courriels dans `~/offreGen-*/` et `~/.offregen-*-compte`), les dispenser par `bin/second-facteur`, puis `--tous allumer`. `RECETTE.md` : les gestes de la recette du test, puis les quatre gestes de la production (SPEC 15).

## 5. Couverture du SPEC

| SPEC | Lots |
|---|---|
| 1 installation | 4 |
| 2 code à la connexion | 3, 4 |
| 3 tous les chemins | 3 |
| 4 appareil retenu 60 jours | 2, 4 |
| 5 codes de secours | 2, 4, 5 |
| 6 changer de téléphone | 5 |
| 7 oublier mes appareils, changement de mot de passe | 2, 5, 6 |
| 8 remise à zéro par l'administrateur | 6 |
| 9 commande serveur | 8 |
| 10 courriel et journal | 7 |
| 11 frein, rejeu | 2, 4 |
| 12 interrupteur | 1, 2, 3, 6, 8 |
| 13 dispense | 1, 2, 3, 6, 8 |
| 14 droit administrateur depuis l'interface | 6 |
| 15 test et production identiques | 1, 8, 9 |
