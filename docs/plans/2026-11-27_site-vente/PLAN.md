# PLAN : le site de vente branché sur l'application

Phase 4. Entrées : `SPEC.md`, la page A (`MAQUETTE-site-vente-a.html`). Code dans `~/offreGen-vente-code` (WSL),
sur `origin/chantier-voix-offre` (`1fb372a`). Tests : `vendor/bin/phpunit`, base `offregen_vente_test` ; analyse :
`vendor/bin/phpstan analyse`. Tout chemin ci-dessous est vérifié dans cette copie, ou marqué « à créer ».

## Contrat technique

### Témoin et jeton

- Témoin `dicta_essai` : 43 caractères tirés au sort (32 octets en base64 pour adresse), `HttpOnly`, `SameSite=Lax`,
  `Secure` en HTTPS, chemin `/`, 30 jours. Il désigne le navigateur. La base ne garde que son empreinte SHA-256.
- Tout POST porte `_csrf` (`Garde::jetonValide`, `src/Http/Garde.php`). La page le donne dans
  `<meta name="csrf" content="{{ csrf() }}">`, hors des blocs `verbatim`.

### Endpoints

Tous `Route::PUBLIC`, réponses JSON, `Cache-Control: no-store`. L'essai visé est le dernier du navigateur.

| Route | Verbe | Entrée | Sortie |
|---|---|---|---|
| `/essai/dictee` | POST | multipart : `_csrf`, `audio` (fichier, 2 Mo au plus), `duree_ms`, `metier` (clé de `CatalogueFictif`, facultatif : le métier de la page) | 201 `Essai` et le témoin ; 422 `{erreur}` ; 429 `{erreur, limite: "envois"}` |
| `/essai/etat` | GET | rien | 200 `Essai` ; sans essai, 200 `{etat: "aucun"}` (un 404 salirait la console de chaque visiteur) |
| `/essai/metier` | POST | `_csrf`, `metier`, `entreprise` (40 caractères au plus) | 200 `Essai` ; 422 ; 429 `{erreur, limite: "essais"}` |
| `/essai/offre` | POST | `_csrf`, `entreprise`, `lignes` (JSON, liste de `LigneSaisie`) | 200 `Essai` ; 422 |
| `/essai/apercu.pdf` | GET | rien | 200 `application/pdf` et l'en-tête `X-Dicta-Coupe` (où arrêter le dessin) ; 404 ; 429 au-delà de 40 par essai |
| `/essai/courriel` | POST | `_csrf`, `courriel` | 200 `Essai` ; 422 ; 429 |
| `/essai/compte` | | | retirée le 03.12 (décision de Xavier) : 404 ; le compte se crée par `/d/{jeton}` seul |
| `/d/{jeton}` | GET, POST | existant (`DemoControleur`) : le bouton du courriel, seul chemin vers le compte | écran « Créer mon compte gratuit », adresse figée (celle qui a reçu le lien `demo_site`) et mot de passe choisi sur l'écran (03.12 au soir), puis `/` |
| `/question` | POST | `_csrf`, `courriel`, `question` (1000 caractères au plus) | 200 `{ok: true}` ; 422 ; 429 |
| `/demo-reserver` | POST | `_csrf`, `jour` (AAAA-MM-JJ), `heure` (HH:MM), `nom`, `telephone` | 200 `{ok: true}` ; 409 créneau pris ; 422 |
| `/demo-creneaux` | GET | rien | 200 `{jours: [{jour, heures: [{heure, libre}]}]}` |
| `/metiers/{metier}` | GET | l'une des 13 adresses de `config/metiers-site.json` (à créer) | la page réglée sur ce métier |

L'ancienne route `POST /essai` (`demande_essai`) est retirée avec son contrôleur : la page ne la montre plus.

### Structures

```
Essai = {
  etat: "transcription" | "metier" | "redaction" | "pret" | "echec",
  debut: string | null,        // premiers mots de la transcription, 12 mots au plus
  metier: string | null,       // clé choisie ; null tant qu'il ne l'est pas
  restants: int,               // offres d'essai encore permises aujourd'hui à ce navigateur
  courriel: string | null,     // adresse où l'offre est partie
  compte: bool,                // le compte gratuit est créé
  erreur: string | null,       // phrase à montrer quand etat = "echec"
  offre: Offre | null          // seulement quand etat = "pret"
}
Offre = {
  numero: int, entreprise: string, client: string | null, lieu: string | null, titre: string,
  dictee: string,              // la transcription entière
  lignes: [Ligne], total: int  // centimes, hors TVA, hors options et variantes
}
Ligne = {
  id: int, groupe: string | null, designation: string,
  quantite: int,               // millièmes
  unite: string,
  prix: int,                   // centimes, le prix en vigueur
  prix_dicte: int | null, prix_exemple: int | null,
  choix: "dicte" | "exemple" | "mien" | null,   // null : prix dicté à trancher
  nature: "ligne" | "option" | "variante", remplace: string | null,
  retiree: bool
}
LigneSaisie = { id: int, quantite: int, prix: int | null, choix: "dicte" | "exemple" | "mien" | null, retiree: bool }
```

Après la création du compte, `Essai` ne porte plus que `compte: true` : ni offre, ni courriel (revue du 03.12).

États : `transcription` = statut `recu` ou `transcription` ; `metier` = statut `transcrit` et métier pas choisi ;
`redaction` = `transcrit` et métier choisi ; `pret` ; `echec`.

### Flux

1. `public/js/essai.js` (à créer) : `getUserMedia`, `MediaRecorder`, arrêt à 60 s, `FormData` vers `/essai/dictee`.
2. `EssaiControleur::dictee` (à créer) appelle `EssaisSite::recevoir` (à créer) : limites des envois
   (`DepotEssaisSite`, à créer) ; `Comptes::creer` (existant, `demo: true`, sans métier) ; `Comptes::poserMetier`
   (à créer) si un métier est donné ; `ValidateurAudio::valider`, `StockageAudio::ranger`,
   `DepotEnregistrements::creer` (existants) ; ligne `essai_site` ; `Conteneur::programmerTraitement` (existant).
3. `Traiteur::avancer` (existant) : `recu`, `transcription`, `transcrit`. Ajout : tant que
   `FileTraitement::attendLeMetier` (à créer) est vrai, il rend `transcrit` sans rédiger. `FileTraitement::aReprendre`
   et `enAttente` ignorent ces dictées : ni cron ni alerte pour un visiteur parti.
4. `essai.js` interroge `/essai/etat` toutes les 1,5 s. `EssaiControleur::etat` lit `FileTraitement::lire`, puis
   `DepotOffres::parId` et `DepotOffres::lignes` sous la `Portee` du compte de visiteur.
5. `/essai/metier` : `EssaisSite::choisirMetier` : limites des essais, `Comptes::poserMetier`, nom d'entreprise
   (`DepotArtisans`, à compléter), `metier_le`, `programmerTraitement`. `Traiteur::creerOffre` (existant) rédige.
6. `/essai/offre` : `EssaisSite::corriger` : pour chaque ligne, `DepotOffres::corrigerLigne`, `prendrePrixDicte`,
   `oublierPrixDicte`, `supprimerLigne`, `restaurerLigne` (existants) ; un prix tapé va aussi au produit
   (`DepotProduits`, méthode à vérifier au lot 3).
7. `/essai/apercu.pdf` : `OffreControleur::rendrePdf` (existant, statique) sous la `Portee` du visiteur ;
   `public/js/vendor/pdfjs-6.5.438` le dessine (modèle : `public/js/apercu-pdf.js`).
8. `/essai/courriel` : adresse validée (`Demos::courriel`, existant), notée (`essai_site`, `courriel_saisi`) ; après la
   réponse (`ApresReponse`) : `LiensAcces::emettreDemo` (existant, motif `demo_msg`), `Courriel::offreDuSite` (à créer),
   PDF joint par `MessageriePieces` (à créer, portée par les trois messageries).
9. Compte (03.12, décision de Xavier) : plus de route dans la fenêtre. `/d/{jeton}` (`DemoControleur`) : pour un lien
   `demo_site` (`LiensAcces::estLienDuSite`), l'adresse du compte est `courriel_saisi`, celle qui a reçu le lien ; ce
   que le formulaire envoie n'est pas lu. Le mot de passe vient du même écran (`MotDePasse::erreur`, refus sans
   consommer le lien) et se pose dans la transaction de `CompteGratuit::creer` (`DepotArtisans::remplacerMotDePasse`,
   `acces_en_attente` à 0). Puis `EssaisSite::compteCree`, `Authentification::ouvrirSession`, et `/` ; ni
   `BienvenueGratuite::accueillir` ni lien d'accès pour ce parcours (03.12 au soir). Le lien et l'adresse tiennent ensemble :
   `EssaisSite::lienDuCompte` n'émet le lien que si l'adresse notée est encore celle de l'envoi (ligne du compte
   verrouillée, `DepotEssaisSite::courrielVerrouille`) ; `noterCourriel` ferme les liens partis quand l'adresse change
   (`LiensAcces::fermerLiensDuSite`), dans la même transaction. `DepotEquipe::noterPremiereOffre` pour que le courriel
   « première offre » du cron ne double pas le nôtre.
10. Purge : `SuppressionDemos` (existant) emporte le compte 30 jours après `demo_fin`, posé à la création.

### Existant réutilisé

`src/Audio/{Traiteur,ValidateurAudio,StockageAudio,Uuid}.php`, `src/Donnees/{FileTraitement,DepotEnregistrements,
DepotOffres,DepotProduits,DepotArtisans,DepotEquipe,DepotReglages}.php`, `src/Compte/{Comptes,CompteGratuit,
LiensAcces,BienvenueGratuite,Demos,SuppressionDemos,Marque,Activite}.php`, `src/Catalogue/CatalogueFictif.php`,
`src/Http/{ApresReponse,Garde,Noyau,Route}.php`, `src/Http/Controleur/{OffreControleur,DemoControleur}.php`,
`src/Systeme/{Courriel,Messagerie*}.php`, `templates/compte_gratuit_creer.html.twig`, `public/js/apercu-pdf.js`.

## Signatures

```php
// migrations/Version20261203120001.php : table essai_site
// id INT UNSIGNED AI PK, navigateur CHAR(64), ip CHAR(64), artisan_id INT UNSIGNED NULL, uuid CHAR(36) NULL,
// cree_le DATETIME, metier_le DATETIME NULL, courriel VARCHAR(254) NULL, courriel_le DATETIME NULL,
// compte_le DATETIME NULL ; index (navigateur, cree_le), (ip, cree_le), (cree_le), (uuid), (artisan_id)
// migrations/Version20261203120002.php : tables question_site et demo_site (lot 4)

namespace OffreGen\Donnees;
final class DepotEssaisSite {
    public function __construct(Base $base);
    public function creer(string $navigateur, string $ip, int $artisanId, string $uuid, \DateTimeImmutable $quand): int;
    /** @return array{id:int, artisan_id:int|null, uuid:string|null, metier_le:string|null, courriel:string|null, compte_le:string|null}|null */
    public function dernier(string $navigateur): ?array;
    /** @return array{navigateur:int, ip:int, tous:int} envois depuis $depuis */
    public function envois(string $navigateur, string $ip, \DateTimeImmutable $depuis): array;
    /** @return array{navigateur:int, ip:int, tous:int} métiers choisis depuis $depuis */
    public function essais(string $navigateur, string $ip, \DateTimeImmutable $depuis): array;
    public function noterMetier(int $id, \DateTimeImmutable $quand): void;
    public function noterCourriel(int $id, string $courriel, \DateTimeImmutable $quand): void;
    public function noterCompte(int $id, \DateTimeImmutable $quand): void;
    public function courrielsVers(string $courriel, \DateTimeImmutable $depuis): int;
}
// FileTraitement
public function attendLeMetier(string $uuid): bool;

namespace OffreGen\Compte;
// Comptes
public function poserMetier(int $artisanId, string $metier): void;   // catalogue chiffré aux prix d'exemple, marque, activité
final class EssaisSite {
    public const PAR_NAVIGATEUR = 2; public const PAR_IP = 3; public const PAR_JOUR = 300;
    public const ENVOIS_PAR_NAVIGATEUR = 6; public const ENVOIS_PAR_IP = 9; public const ENVOIS_PAR_JOUR = 600;
    public const OCTETS_MAX = 2_000_000; public const COURRIELS_PAR_ADRESSE = 3;
    /** @throws LimiteEssai @throws AudioRefuse */
    public function recevoir(string $navigateur, string $ip, UploadedFile $audio, ?string $metier, ?int $dureeMs, ?string $agent): string; // uuid
    /** @throws LimiteEssai @throws \InvalidArgumentException */
    public function choisirMetier(string $navigateur, string $ip, string $metier, string $entreprise): void;
    /** @param list<array{id:int, quantite:int, prix:int|null, choix:string|null, retiree:bool}> $lignes */
    public function corriger(string $navigateur, string $entreprise, array $lignes): void;
    /** @return array<string, mixed>|null la structure Essai */
    public function etat(string $navigateur): ?array;
    public function pdf(string $navigateur): ?string;
    /** @throws LimiteEssai @throws \InvalidArgumentException */
    public function noterCourriel(string $navigateur, string $courriel): void;
    public function envoyerOffre(string $navigateur): void;              // après la réponse
    /** @return string|null null si l'adresse a changé depuis la demande */
    public function lienDuCompte(int $artisanId, string $courriel): ?string;   // 03.12 : remplace creerCompte
    public function compteCree(int $artisanId): void;                          // appelé par DemoControleur
}
final class LimiteEssai extends \RuntimeException { public function __construct(public readonly string $genre, string $message); }

namespace OffreGen\Systeme;
interface MessageriePieces extends MessagerieMiseEnForme {
    public function envoyerAvecPiece(string $destinataire, string $sujet, string $texte, string $html, string $nomPiece, string $contenu, ?string $repondreA = null): void;
}
// Courriel
public static function offreDuSite(string $client, string $lienCompte, bool $prixGardes): self;
public function envoyerAvecPiece(Messagerie $m, string $destinataire, string $nomApplication, string $adresseApplication, string $nomPiece, string $contenu): void;
```

## Décisions fragiles

1. J'ai supposé que le navigateur d'un iPhone enregistre par `MediaRecorder` un `audio/mp4` que `ValidateurAudio`
   accepte, comme la dictée de l'application. Si c'est faux, le lot 2 marche sur Chromium et pas sur le téléphone
   de Xavier.
2. J'ai supposé qu'un compte `demo = 1` sans `cree_par`, avec `demo_fin`, traverse `/d/{jeton}`, `CompteGratuit::creer`
   et `SuppressionDemos` sans passer par `Demos::creer`. Si une de ces trois étapes exige un créateur, le lot 3
   doit créer le compte autrement.
3. J'ai supposé que retenir une dictée au statut `transcrit` ne déclenche ni tentative comptée ni alerte, une fois
   exclue de `aReprendre` et de `enAttente`. Si un autre lecteur de la file existe, des essais abandonnés
   sonneraient chez Xavier.

## Lots

Chaque lot laisse la suite verte. `[ ]` à faire, `[x]` fait avec preuve dans `ETAT.md`.

### [x] Lot 0 : traceur

- État, 2026-12-03 : fait sans traceur : le serveur réel d'abord, puis le script, puis le parcours au navigateur (journal du 03.12).

- Objectif : la page A s'affiche à `/` depuis l'application, sa fenêtre d'essai parle à `/essai/etat`, qui répond
  une offre en dur ; on voit cette offre dans la fenêtre.
- Fichiers : `_controle/integrer.py` (à créer, dossier du chantier) ; `templates/presentation.html.twig` ;
  `public/css/vente.css`, `public/js/{vente,essai,metier,vente-donnees}.js`, `public/img/vente/`, `public/video/`
  (à créer) ; `config/routes.php` ; `src/Http/Controleur/EssaiControleur.php` (à créer).
- Test : `tests/Http/PageVenteTest.php` (à créer) : `/` rend 200, porte `id="essai"`, `meta name="csrf"`, aucun
  `<script>` sans `src`, aucun attribut `style=`, ni « David R. » ni « Maquette » ; `/essai/etat` rend la structure.
- Vérification : `vendor/bin/phpunit --filter PageVenteTest` vert ; `php -S` puis `node voir.js` : 0 erreur de
  console à 1360 et 390 px, captures regardées.
- Dépend de : rien.

### [x] Lot 1 : migration `essai_site`

- État, 2026-12-03 : fait ; la migration porte aussi `essai_site_courriel` ; tests du dépôt par les routes (`EssaiSiteTest`).

- Objectif : la table existe, additive, avec son retour arrière.
- Fichiers : `migrations/Version20261203120001.php` ; `tests/Donnees/SchemaTest.php` s'il liste les tables.
- Test : `tests/Donnees/DepotEssaisSiteTest.php` (à créer) : créer, dernier, comptes d'envois et d'essais par
  navigateur, par adresse IP et en tout.
- Vérification : `APP_ENV=test vendor/bin/doctrine-migrations migrate` puis `--filter DepotEssaisSiteTest`.
- Dépend de : rien.

### [x] Lot 2 : de la dictée à l'offre

- État, 2026-12-03 : fait ; point 10 de la SPEC (envoi par courriel après 30 secondes) non fait.

- Objectif : un audio envoyé devient une offre lue par `/essai/etat`, après le choix du métier, dans les limites.
- Fichiers : `src/Donnees/{DepotEssaisSite,FileTraitement}.php`, `src/Audio/Traiteur.php`,
  `src/Compte/{Comptes,EssaisSite,LimiteEssai}.php`, `src/Http/{Conteneur.php,Controleur/EssaiControleur.php}`,
  `config/routes.php`, `public/js/essai.js`.
- Tests : `tests/Compte/EssaisSiteTest.php` (à créer) : dictée reçue, attente du métier (le traiteur ne rédige pas),
  métier choisi puis offre aux prix d'exemple, troisième essai refusé, septième envoi refusé, audio trop gros refusé,
  isolation (le navigateur B ne lit pas l'essai de A) ; `tests/Audio/TraiteurTest.php` : une dictée d'artisan ne
  s'arrête pas à `transcrit` ; `tests/Http/EssaiRoutesTest.php` (à créer) : CSRF exigé, 404 sans témoin.
- Vérification : suite complète verte ; parcours au navigateur local avec le faux micro et les doublures de la
  transcription et de l'extraction.
- Dépend de : lots 0 et 1.

### [x] Lot 3 : corriger, recevoir, créer le compte

- État, 2026-12-03 : fait ; tests regroupés dans `tests/Http/EssaiSiteTest.php`.

- Objectif : les corrections arrivent dans l'offre et dans le PDF ; le courriel part avec le PDF ; le compte gratuit
  s'ouvre avec l'offre et 5 offres de plus.
- Fichiers : `src/Compte/EssaisSite.php`, `src/Systeme/{MessageriePieces,MessagerieSmtp,MessagerieFichier,
  MessagerieRedirigee,Courriel}.php`, `src/Http/Controleur/EssaiControleur.php`, `public/js/essai.js`.
- Tests : `tests/Compte/EssaisSiteTest.php` : quantité, prix tapé (ligne et produit), prix dicté pris, ligne retirée
  puis remise, ligne d'un autre compte refusée, total ; `tests/Compte/EssaiCompteTest.php` (à créer) : courriel noté,
  PDF joint, quatrième courriel vers la même adresse refusé, compte créé (6 offres, session, offre présente),
  adresse prise refusée ; `tests/Systeme/MessageriePiecesTest.php` (à créer).
- Vérification : suite complète verte ; parcours local jusqu'à « Ouvrir Dicta » ; courriel lu dans `var/courriels`.
- Dépend de : lot 2.

### [x] Lot 4 : contact

- État, 2026-12-03 : fait ; `tests/Http/ContactSiteTest.php`.

- Objectif : la question part à Xavier ; une démonstration se réserve sur un créneau libre.
- Fichiers : `migrations/Version20261203120002.php`, `src/Donnees/DepotContactSite.php`,
  `src/Compte/ContactSite.php`, `src/Http/Controleur/ContactControleur.php` (à créer), `config/routes.php`,
  `public/js/vente.js`.
- Test : `tests/Compte/ContactSiteTest.php` (à créer) : question envoyée, limite par heure, créneau pris refusé,
  samedi refusé.
- Vérification : `--filter ContactSiteTest` ; parcours local des deux formulaires.
- Dépend de : lot 0.

### [x] Lot 5 : une adresse par métier

- État, 2026-12-03 : fait, sauf le plan du site.

- Objectif : `/metiers/peintre` et les douze autres rendent la page réglée par le serveur.
- Correction du 2026-12-03 au soir : les adresses étaient à la racine (`/peintre`). Xavier avait tranché
  `/metiers/peintre` le jour même dans le plan de référencement, que je n'avais pas relu avant de coder.
- Fichiers : `config/metiers-site.json` (écrit par `integrer.py`), `config/routes.php`, `templates/presentation.html.twig`.
- Test : `tests/Http/PageVenteTest.php` : `/metiers/jardinier` porte son titre et son titre principal ; adresse inconnue, adresse courte et `/metiers` seul : 404 ;
  aucune adresse de métier ne masque une route existante.
- Vérification : `--filter PageVenteTest` ; parcours local.
- Dépend de : lot 0.

### [x] Lot 3 bis : compte par le courriel seul, adresses jetables (2026-12-03, décision de Xavier)

- Retiré : `POST /essai/compte`, `EssaiControleur::compte`, `EssaisSite::creerCompte`, le bouton et l'état « compte créé »
  de la fenêtre (`_controle/integrer.py` les coupe dans le bloc de la maquette).
- Ajouté : `LiensAcces::emettreLienDuSite`, `fermerLiensDuSite`, `estLienDuSite` ; `EssaisSite::lienDuCompte` (lien lié
  à l'adresse), `compteCree` ; `DepotEssaisSite::courrielVerrouille` ; adresse figée dans `compte_gratuit_creer.html.twig`.
- Ajouté : `AdressesJetables` et `config/courriels-jetables.txt` (10 520 domaines) ; `Demos::courrielDuVisiteur` à
  l'essai, à la question, à l'écran du compte gratuit et au passage à l'essai.
- Tests : `EssaiSiteTest` (29 tests), `CompteGratuitTest`, `ContactSiteTest`, `PageVenteTest` ; sept mutations attrapées.

### [ ] Lot 6 : mot de passe à 8 caractères

- Objectif : `MotDePasse::LONGUEUR_MIN` vaut 8 ; les textes qui citent 10 suivent.
- Test : `tests/Compte/MotDePasseTest.php` (existant, à adapter).
- Dépend de : rien. À faire en dernier, sauf contrordre de Xavier (risque 4 de la SPEC).
