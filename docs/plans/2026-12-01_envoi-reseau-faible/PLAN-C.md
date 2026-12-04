# Plan, deuxième partie : envoyer pendant qu'on parle (C)

Entrée : `SPEC.md` section 3 C (C1 à C7). Règle de Xavier (C7) : la transcription ne part qu'après « Terminer » et la réception complète.

## Contrat technique

### Endpoints

| Route | Verbe | Droit | Entrée | Sortie |
|---|---|---|---|---|
| `/dictees/{cle}/tranches` (à créer) | POST | artisan, CSRF | `debut` (entier ≥ 0), `tailles` (liste d'entiers séparés par des virgules, 1 à 60 valeurs, chacune 1 à 1 Mo), `paquet` (un fichier, somme des tailles) | 200 JSON `{"recues": int}` (nombre de tranches reçues d'affilée depuis 0) ; 422 entrée fausse ; 413 plafond dépassé |
| `/import` | POST | artisan, CSRF | en plus : `progressif=1`, `cle` (obligatoire alors), `tranches` (total), `parties` (débuts des parties, `0` ou `0,412`), `debit_ko_s` (mesuré par le téléphone sur ses paquets) ; aucun fichier | comme aujourd'hui (303, ou la page d'erreur) ; 409 si une tranche manque |

`{cle}` suit le format déjà contrôlé par `/import` : `/^\d{10,16}-[a-z0-9]{1,12}$/`.

### Structures

- Rangement des tranches : `<AUDIO_DOSSIER>/en-cours/<artisan_id>/<cle>/<n>` (n sur 5 chiffres), hors de `public/`, dossiers en 0700, fichiers en 0600. Une tranche déjà là n'est pas réécrite.
- Plafonds : 60 tranches et 8 Mo par paquet ; 4 000 tranches et 60 Mo par dictée ; 3 dictées en cours par artisan.
- `enregistrement.debit_ko_s` : `SMALLINT UNSIGNED NULL` (migration additive), le débit mesuré par le téléphone pour une dictée envoyée par paquets.
- Ligne du rapport : `debit` = transfert au serveur si mesurable, sinon `enregistrement.debit_ko_s`.

### Flux

1. Enregistreur (`public/js/app.js`, `dataavailable`, existant) : chaque tranche entre dans `morceaux` et l'abri (existant), puis `pousser(rec)` (à créer).
2. `pousser` : dès 5 tranches en attente, un paquet (au plus 60 tranches) part en `fetch` vers `/dictees/{cle}/tranches` ; la réponse donne `recues`. Échec réseau : nouvel essai avec un délai croissant (5 s, 10 s, jusqu'à 30 s). Refus du serveur (4xx, 5xx) : l'envoi par paquets s'arrête pour cette dictée.
3. Plus de 10 tranches en attente (10 s de dictée) : « Réseau lent » sur l'écran d'enregistrement.
4. « Terminer » (`finir`, existant) puis `envoyer` : si l'envoi par paquets est actif, vider ce qui reste, puis `/import` avec `progressif=1`. Sinon, ou en cas d'échec (409, refus, réseau), l'envoi entier d'aujourd'hui (C3).
5. `ImportControleur::envoyer` (à découper) : `progressif` : `TranchesEnCours::assembler` (à créer) rend un fichier par partie, validé par `ValidateurAudio::validerFichier` (à créer), puis la suite commune (plafonds, durée, rangement, enregistrement, traitement). Le dossier des tranches est effacé après la création de l'enregistrement.
6. `bin/traiter-file` (existant, chaque minute) : `TranchesEnCours::purger` efface les dictées en cours de plus de 24 h.
7. Rapport : `RapportDictees::ligne` prend `debit_ko_s` quand le transfert ne mesure rien.

### Existant réutilisé

`abri` et `morceaux` (`public/js/app.js`), `ImportControleur::envoyer` (plafonds, durée, rangement), `ValidateurAudio`, `StockageAudio::ranger` (déplace un `File`), `DepotEnregistrements::creer`, `uuidParCle` (réponse perdue), `bin/traiter-file`, `ChronoEnvoiTest`, `tests/Outils/Navigateur`.

## Signatures

```php
// src/Audio/TranchesEnCours.php (à créer)
final class TranchesEnCours {
    public const PAR_PAQUET = 60; public const OCTETS_PAQUET = 8 * 1024 * 1024; public const OCTETS_TRANCHE = 1024 * 1024;
    public const PAR_DICTEE = 4000; public const OCTETS_DICTEE = 60 * 1024 * 1024; public const DICTEES_PAR_ARTISAN = 3;
    public function __construct(string $racine);
    /** @param list<int> $tailles @return int tranches reçues d'affilée depuis 0 @throws TrancheRefusee */
    public function recevoir(int $artisanId, string $cle, int $debut, array $tailles, string $cheminPaquet): int;
    public function recues(int $artisanId, string $cle): int;
    /** @param list<int> $parties débuts des parties @return list<string> un fichier temporaire par partie @throws TrancheRefusee si une tranche manque */
    public function assembler(int $artisanId, string $cle, int $total, array $parties): array;
    public function oublier(int $artisanId, string $cle): void;
    /** @return int dictées effacées */
    public function purger(\DateTimeImmutable $avant): int;
}
// src/Audio/TrancheRefusee.php (à créer) : exception, code HTTP (409, 413, 422)
// src/Audio/ValidateurAudio.php
public function validerFichier(File $fichier): AudioValide; // AudioValide::$fichier devient un File
```

## Décisions fragiles

1. J'ai supposé que les tranches de `MediaRecorder` mises bout à bout redonnent le fichier que l'application envoie aujourd'hui : c'est exactement ce que fait `new File(morceaux, …)`. Si un navigateur réécrit l'en-tête à la fin (MP4 non fragmenté), le fichier assemblé n'est pas lisible : le lot 5 compare les octets à ceux de l'envoi entier sur Chromium, et la recette de Xavier le prouve sur iPhone.
2. J'ai supposé qu'un paquet perdu en route (réponse jamais reçue) se renvoie sans risque : une tranche déjà rangée n'est pas réécrite. Si deux onglets envoyaient la même dictée, le verrou de l'abri (existant) l'empêche déjà.
3. J'ai supposé que le débit mesuré par le téléphone sur ses paquets suffit au suivi : il compte les octets sur la durée des requêtes, réponse comprise. Il surestime un peu le temps sur un réseau à forte latence ; il sert aux statistiques, pas à une décision.

## Lots

### Lot 1 : migration `enregistrement.debit_ko_s`

- Fichiers : `migrations/Version20261202…`, `tests/Donnees/SchemaTest.php`.
- Vérification : test de schéma rouge puis vert ; `migrations:migrate` puis retour arrière sur la base du chantier.

### Lot 2 : `TranchesEnCours` (rangement, assemblage, purge)

- Tests : `tests/Audio/TranchesEnCoursTest.php` : paquet découpé selon les tailles ; tranche déjà là gardée ; `recues` d'affilée (un trou s'arrête au trou) ; assemblage par parties identique à l'original octet pour octet ; tranche manquante refusée ; plafonds (paquet, dictée, trois dictées par artisan) ; deux artisans séparés ; purge après 24 h.
- Vérification : `vendor/bin/phpunit tests/Audio/TranchesEnCoursTest.php`.

### Lot 3 : route des tranches et `/import` par paquets

- Fichiers : `config/routes.php`, `src/Http/Controleur/ImportControleur.php`, `src/Audio/ValidateurAudio.php`, `src/Audio/AudioValide.php`, `src/Http/Conteneur.php`, `bin/traiter-file`.
- Tests : `tests/Http/ImportProgressifTest.php` : trois paquets puis `/import` : 303, fichier rangé identique à `visite.m4a`, dossier des tranches effacé, `debit_ko_s` gardé ; **des paquets sans « Terminer » : aucun enregistrement, aucune étape, rien dans la file (C7)** ; une tranche manquante : 409, aucun enregistrement (C7) ; la clé d'un autre artisan : 409 ; sans jeton : 403 ; démo finie : 410 comme aujourd'hui ; réponse perdue puis renvoi : un seul enregistrement.
- Vérification : la suite de l'import (`tests/Http/Import*`, `ChronoEnvoiTest`) et le nouveau test verts.

### Lot 4 : rapport

- `RapportDictees` : débit du téléphone quand le transfert ne mesure rien ; test dans `RapportDicteesTest`.

### Lot 5 : le téléphone

- Fichiers : `public/js/app.js`, `templates/_nouvelle_offre.html.twig`.
- Vérification : parcours Playwright sur le test : dictée de 60 s bridée à 10 Ko/s : des paquets partent pendant la dictée, l'attente après « Terminer » reste sous 5 s, l'offre arrive ; octets du fichier rangé égaux à ceux de l'abri ; route des tranches refusée (interceptée) : l'envoi entier prend le relais ; réseau coupé 15 s au milieu : l'offre arrive, une seule fois.

### Lot 6 : suite complète, revue lourde (surface sensible : import audio), déploiement, recette

- Revue : trois lentilles et `owasp-security` sur le diff (nouvelle route d'envoi de fichiers).
