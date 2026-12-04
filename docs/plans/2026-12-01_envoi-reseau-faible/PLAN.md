# Plan, première partie : chronomètre juste et « réseau lent » (A et B)

La partie C (envoi pendant la dictée) et D (fichier plus léger) auront leur propre plan, après le déploiement de celle-ci.

## Contrat technique

### Endpoints

| Route | Verbe | Droit | Entrée | Sortie | Changement |
|---|---|---|---|---|---|
| `/import` | POST | artisan | inchangée | 303 vers `/enregistrements/{uuid}` | écrit deux étapes au lieu d'une : `transfert` et `reception` |
| `/enregistrements/{uuid}/envoi` | POST | artisan, CSRF | `envoi_ms` (entier, 1 à 3 600 000) | 204, 422 | `envoi_ms` devient l'attente vue par le téléphone, du début de l'envoi à la réponse ; l'étape se place pour finir avec la réception |
| `/admin/dictees`, `.csv`, `/admin/dictees/{id}` | GET | administrateur | inchangée | page, CSV | colonne « Envoi » sans double compte, colonne « Débit », statistiques du débit, `transfert_ms` et `debit_ko_s` au CSV |

### Structures

- `$_SERVER['OFFREGEN_DEBUT_SCRIPT']` : `float`, `microtime(true)` à la première ligne de `public/index.php`. PHP lit le corps de la requête avant d'exécuter le script ; `REQUEST_TIME_FLOAT` est pris à l'arrivée de la requête (constaté sur le test : `reception` = écart de l'access.log).
- Étape `transfert` (`dictee_etape.etape`, `processus = web`) : de `REQUEST_TIME_FLOAT` à `OFFREGEN_DEBUT_SCRIPT`. Absente si l'une des deux manque.
- Étape `reception` (`web`) : de `OFFREGEN_DEBUT_SCRIPT` (ou `REQUEST_TIME_FLOAT` à défaut, comme avant) à la réponse.
- Étape `envoi` (`telephone`) : `envoi_ms` du téléphone, finit à la fin de la réception (`DepotEtapes::finReception`).
- Ligne du rapport, en plus : `debit` (`int|null`, Ko/s = taille / transfert), `reseau_lent` (`bool`, colonne « Envoi » au-delà de 3 000 ms).
- Colonne « Envoi » = max(`envoi`, `transfert` + `reception`). Pour une dictée d'avant : max(`envoi`, `reception`), puisque les deux se chevauchaient.

### Flux

1. `public/index.php` pose `OFFREGEN_DEBUT_SCRIPT` (à créer) ; `Request::createFromGlobals` le copie dans `$requete->server`.
2. `ImportControleur::noterReception` (`src/Http/Controleur/ImportControleur.php:134`) écrit `transfert` puis `reception` par `DepotEtapes::ajouter` (existant).
3. `public/js/app.js` `envoyer()` : `debutEnvoi` à `xhr.upload` `loadstart` (existant), fin à `xhr` `load` (à changer, aujourd'hui `xhr.upload` `load`), puis `signalerEnvoi` (existant) vers `/enregistrements/{uuid}/envoi`.
4. `EnregistrementControleur::envoi` (`src/Http/Controleur/EnregistrementControleur.php:120`) place l'étape avec `finReception` (existant, `DepotEtapes.php:133`).
5. `DepotDictees` lit les étapes (existant) ; `RapportDictees::lignes` calcule colonnes, débit et réseau lent ; `DicteesControleur` les passe à `admin/dictees.html.twig`, `admin/dictee.html.twig` et au CSV.
6. « Réseau lent » : `envoyer()` arme une minuterie de 3 s au départ de l'envoi ; elle montre `[data-reseau-lent]` (à créer dans `_nouvelle_offre.html.twig`, écran `data-etat="envoi"`) ; `loadend` la défait et cache le message.

### Existant réutilisé

`DepotEtapes::ajouter`, `DepotEtapes::finReception`, `RapportDictees::stat`, `.attente .alerte` (CSS), `tests/Outils/Navigateur::post`, `tests/Http/ChronoEnvoiTest.php`, `tests/Audio/RapportDicteesTest.php`, `tests/Http/DicteesPageTest.php`.

## Signatures

```php
// src/Http/Controleur/ImportControleur.php
private function noterReception(Request $requete, int $enregistrementId): void; // contrat élargi : deux étapes

// src/Audio/RapportDictees.php
public const SEUIL_RESEAU_LENT_MS = 3000;
/** @param array<int, int> $valeurs débit par dictée, Ko/s @return array{n: int, mediane: float|null, centile10: int|null, min: int|null, min_id: int|null} */
public static function statDebit(array $valeurs): array;
// Ligne : + debit: int|null, reseau_lent: bool ; statistiques() : + 'debit' => statDebit(...)

// tests/Outils/Navigateur.php
public function post(string $chemin, array $champs, array $fichiers = [], bool $avecJeton = true, bool $json = false, array $entetes = [], array $serveur = []): Response;
```

Aucune colonne, aucune migration : `dictee_etape.etape` est un `VARCHAR(24)`.

## Décisions fragiles

1. J'ai supposé que, sur le test, `REQUEST_TIME_FLOAT` précède l'arrivée du corps et que le script démarre après. Si PHP ne reçoit la requête qu'une fois le corps arrivé, `transfert` vaut presque 0, le débit est absurde, et le lot 2 doit calculer le débit sur l'attente du téléphone. Preuve au lot 4, sur le test, envoi bridé.
2. J'ai supposé que mesurer jusqu'à `xhr` `load` est juste : XHR suit la redirection 303, `load` arrive après la page `/enregistrements/{uuid}`, soit un aller-retour de plus. C'est l'attente réelle de l'artisan (l'écran ne change qu'à ce moment), mais un peu plus que l'envoi seul.
3. J'ai supposé qu'un téléphone qui garde l'ancien `app.js` en cache quelques jours envoie encore la mesure courte ; le max de la colonne « Envoi » le rattrape. Si le service worker garde l'ancien script plus longtemps, les débits restent justes (ils viennent du serveur), seule la colonne du téléphone est trop courte.

## Lots

Pas de lot 0 traceur : le chemin téléphone, serveur, rapport existe déjà (sous-chantier 31) et garde sa forme ; seuls les nombres changent.

### Lot 1 : le serveur sépare transfert et réception

- Objectif : un `/import` écrit `transfert` (arrivée de la requête au début du script) et `reception` (début du script à la réponse) ; l'envoi du téléphone finit avec la réception.
- Fichiers : `public/index.php`, `src/Http/Controleur/ImportControleur.php`, `src/Http/Controleur/EnregistrementControleur.php`, `tests/Outils/Navigateur.php`, `tests/Http/ChronoEnvoiTest.php`.
- Tests : `testLeTransfertEtLaReceptionSontSepares` (REQUEST_TIME_FLOAT 5 s avant, début du script 0,2 s avant : transfert ≈ 4 800 ms, reception < 1 000 ms) ; `testSansHeureDeDebutDuScriptUneSeuleReception` ; `testLEnvoiDuTelephoneSePlaceJusteAvantLaReceptionUneSeuleFois` réécrit en « finit avec la réception ».
- Vérification : `vendor/bin/phpunit tests/Http/ChronoEnvoiTest.php` vert, vu rouge avant le code.

### Lot 2 : le rapport

- Objectif : colonne « Envoi » sans double compte, débit, réseau lent, statistiques du débit, CSV.
- Fichiers : `src/Audio/RapportDictees.php`, `src/Http/Controleur/DicteesControleur.php`, `templates/admin/dictees.html.twig`, `templates/admin/dictee.html.twig`, `tests/Audio/RapportDicteesTest.php`, `tests/Http/DicteesPageTest.php`.
- Tests : la dictée 86 rejouée (envoi 14 408, reception 30 203, sans transfert : colonne 30 203, pas 44 611) ; une dictée nouvelle (envoi 31 000, transfert 30 000, reception 100 : colonne 31 000, débit 13 Ko/s pour 401 Ko, réseau lent) ; `statDebit` (médiane, 10e centile, minimum) ; la page montre « Débit » et le CSV `transfert_ms` et `debit_ko_s`.
- Vérification : `vendor/bin/phpunit tests/Audio/RapportDicteesTest.php tests/Http/DicteesPageTest.php` vert ; capture de la page des dictées regardée.
- Dépend de : 1.

### Lot 3 : le téléphone

- Objectif : l'attente mesurée jusqu'à la réponse ; « Réseau lent » au bout de 3 s d'envoi, caché à la fin.
- Fichiers : `public/js/app.js`, `templates/_nouvelle_offre.html.twig`, `public/css/app.css` si besoin.
- Test : parcours Playwright sur le serveur local, envoi bridé par le protocole de Chrome (`Network.emulateNetworkConditions`, 10 Ko/s en montée) : le message apparaît entre 3 et 4 s, disparaît à l'offre en préparation ; sans bridage, il n'apparaît jamais. Captures au téléphone (390 px), en clair et en sombre.
- Vérification : sortie du parcours et captures ouvertes.
- Dépend de : 1.

### Lot 4 : suite complète, déploiement, preuve sur le test

- Objectif : suite complète verte, déployé sur le test, décision fragile 1 prouvée.
- Vérification : `vendor/bin/phpunit` (base de test du chantier) et `vendor/bin/phpstan analyse` verts ; `bash outils/deployer-test.sh` ; `/sante` ; une dictée envoyée au test par Playwright, bridée à 10 Ko/s, avec un compte de démo à moi : `transfert` proche de taille / 10 Ko/s, débit affiché à 10 % près, message vu.
- Dépend de : 1, 2, 3.
