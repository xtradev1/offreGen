# Revue du PLAN-C (envoi pendant la dictée), 2026-12-02

Revue indépendante du diff non commité de `~/offreGen-envoi` : sécurité, règle C7, justesse serveur et JS.

## Ce qui a été vérifié

- Diff lu en entier (`git diff`), fichiers non suivis lus : `TranchesEnCours.php`, `TrancheRefusee.php`, migration, `ImportProgressifTest.php`, noms des tests de `TranchesEnCoursTest.php`.
- Contexte lu : `Noyau.php` (CSRF, session, 303 vers `/connexion`), `StockageAudio.php`, `bin/purger-audio`, `public/sw.js` (le service worker ignore les POST), verrou `abri.tenir`, `calques`/`retenir`.
- `vendor/bin/phpunit tests/Http/ImportProgressifTest.php tests/Audio/TranchesEnCoursTest.php` : 39 tests, 91 assertions, verts.
- `vendor/bin/phpstan analyse` sur les quatre fichiers PHP touchés : aucune erreur.
- Course sur le plafond des dictées en cours : reproduite (script à part, voir I1).
- Non vérifié : le JS n'a pas été exécuté (aucun parcours Playwright, aucun Safari) ; la course de l'assemblage (I2) est déduite du code, pas reproduite.

## Règle C7

Tenue, d'après le code. `recevoirTranches` ne crée ni ligne, ni étape, ni traitement (aucun appel à `creer`, `noterReception` ou `programmerTraitement`). `/import` avec `progressif=1` exige `recues === total` et l'absence de la tranche `total` (`TranchesEnCours.php:130`) ; le client n'envoie `progressif` que si `envoyees === morceaux.length` (`app.js:654`), donc après la dernière tranche (le `dataavailable` final précède `stop`). Le repli envoie le fichier entier, complet par construction. Aucun chemin trouvé qui fasse naître une dictée avant « Terminer » ou avec un trou.

Isolation : le dossier se construit avec l'identifiant de la session (`_artisan`) et une clé filtrée par expression régulière ; `StockageAudio::chemin` n'accepte que `^\d+/<uuid>`, donc `en-cours` lui est inaccessible ; `bin/purger-audio` travaille sur la base, pas sur le disque. CSRF : contrôlé par le noyau pour tout POST (test `testUnPaquetSansJetonEstRefuse`). Session perdue : 303 vers `/connexion`, le client voit du HTML et retombe sur le fichier entier.

## Défauts

### I1. Plafond « 3 dictées en cours » contournable par des paquets simultanés (important)

- Preuve : `TranchesEnCours.php:62-69`, le compte (`dictees()`) puis le `mkdir` sans verrou. Script de preuve (20 processus, premier paquet de 20 clés différentes, même artisan, au même instant) : `acceptes: 15, dictees en cours: 15 (plafond 3)`, trois fois de suite (15, 16, 15). Même défaut pour le plafond de 60 Mo d'une dictée (`:66`) : deux paquets simultanés sur la même clé passent tous deux le contrôle.
- Conséquence : un compte connecté (ou une session volée) ouvre en une rafale autant de dossiers que de requêtes simultanées (40 processus FPM sur le serveur Cloud), puis remplit chacun jusqu'à 60 Mo : environ 2,4 Go de disque par compte, gardés 24 h, sans qu'aucune dictée ne naisse ni ne compte dans les plafonds d'essai ou de démo.
- Correction : `flock` exclusif sur `<racine>/<artisan>/.verrou` autour du compte, du contrôle des octets, du `mkdir` et de l'écriture ; ou un compteur en base sous transaction. Ajouter un test qui lance deux `recevoir` dans deux processus.

### I2. Assemblage dans un nom fixe : deux « Terminer » simultanés se marchent dessus (important)

- Preuve : `TranchesEnCours.php:136-137`, `fopen($dossier . '/partie-' . ($k + 1), 'wb')` ; pas de verrou entre `assembler`, la validation, `ranger` et `oublier` (`ImportControleur.php:72-148`). Scénario : réponse de `/import` perdue (événement `error` de XHR alors que PHP continue), l'artisan touche « Réessayer » ; le second `/import` ne trouve pas encore la clé (`uuidParCle` : la ligne n'existe pas) et tronque `partie-1` pendant que le premier la passe à `finfo`/`ffprobe` ou la déplace. Issues possibles : fichier rangé tronqué sous un enregistrement valide ; ou premier refusé en 422, qui appelle `oublier()` et efface les tranches que le second lit (`RuntimeException`, 500). L'index unique `(artisan_id, cle_client)` empêche le doublon en base, pas l'audio abîmé.
- Correction : assembler sous un nom unique (`tempnam` dans le dossier) et prendre un verrou exclusif par clé (`flock` sur `<dossier>/.verrou`) de l'assemblage jusqu'après `oublier()` ; le second attend puis trouve la clé et renvoie 303.

### I3. Le repli sur le fichier entier ne joue que sur 409 (important)

- Preuve : `app.js` (fin de `expedier`), `if (paquets && xhr.status === 409)` ; tout autre refus de `/import` par paquets (500, 422 « L'envoi a été interrompu », 422 « Dictée mal décrite ») mène à `echec(...)`, et « Réessayer » rappelle `envoyer()` avec `parPaquets` inchangé, donc de nouveau par paquets. Une panne déterministe du chemin par paquets (assemblage, droits du dossier `en-cours`, I2) bloque l'artisan dans une boucle « Réessayer » alors que l'envoi entier passerait. Contraire au contrat du brief (« tout refus ou échec de l'envoi par paquets doit retomber sur l'envoi du fichier entier ») et au flux 4 du PLAN-C.
- Correction : sur toute réponse de `/import` par paquets autre que 200 sur `/enregistrements/`, et autre que 410 ou 429 (refus du compte, identiques pour le fichier entier) ou 422 de `AudioRefuse` (même verdict), mettre `parPaquets = null` puis renvoyer le fichier entier ; sur erreur réseau, garder les paquets pour « Réessayer ». Distinguer côté serveur les 422 d'entrée des 422 d'audio (code ou en-tête) pour que le client sache lequel.

### I4. Les tranches orphelines remplissent les 3 places et éteignent l'envoi par paquets pour 24 h (important)

- Preuve : `oublier()` n'est appelé que dans le chemin par paquets (`ImportControleur.php:118-148`) ; le chemin du fichier entier a `$oublier` vide. Côté client, « Abandonner » (`abandonnerCopie`), « trop court » (`finir`, `montrer('court')`) et « Recommencer » ne préviennent pas le serveur ; un repli réussi sur le fichier entier laisse aussi les tranches. Chaque cas garde un dossier 24 h. Après trois de ces cas dans la journée, le premier paquet de la dictée suivante reçoit 413 (`TranchesEnCours.php:63-64`), `p.actif = false`, et tout part en fichier entier, sans le dire, pour le reste de la journée : le chantier réseau faible s'éteint chez les artisans qui recommencent souvent.
- Correction : au lieu de refuser une quatrième dictée, effacer la plus ancienne de l'artisan restée sans paquet depuis plus de N minutes (sous le verrou de I1) ; et, dans le chemin du fichier entier, appeler `oublier()` sur la clé quand elle est valide et qu'elle désigne une dictée d'une seule partie. Un `POST /dictees/{cle}/abandon` au geste « Abandonner » s'ajoute à ces deux mesures sans les remplacer (le réseau peut manquer).

### I5. Le verrou de la dictée est lâché pendant la vidange des derniers paquets (important)

- Preuve : à `stop`, `lacher()` (`app.js`, écouteur `stop`) ; `envoyer()` appelle `pousser(rec, true)` et ne reprend le verrou (`tenir(cle)`) que dans `expedier`, une fois la vidange finie. L'ancien code le reprenait tout de suite dans `envoyer()`. Sur réseau faible, la vidange dure ce que dure le retard accumulé (jusqu'à 60 tranches par paquet, plusieurs paquets) ; aucun « signe de vie » (`abri.modifier(cle, { vu })`) n'est écrit pendant ce temps. Un second onglet ouvert à ce moment voit la dictée libre et la propose : l'envoyer entière ne fait pas de doublon (clé), mais la « continuer » crée une seconde dictée sous `cle + 'p2'`, donc deux offres.
- Correction : `tenir(cle)` au début de `envoyer()` (avant `pousser`), `lacher` à la fin de `expedier` ou en cas d'échec ; écrire `vu` à chaque paquet réussi de la vidange.

### I6. Aucun délai sur les `fetch` des paquets (important)

- Preuve : `app.js`, `fetch('/dictees/' + ...)` sans `AbortController`. Sur une connexion morte sans erreur TCP (passage Wi-Fi vers 4G, tunnel), la promesse reste en attente jusqu'au délai du navigateur (de l'ordre de la minute, plus sur certains). À « Terminer », `pousser(rec, true)` attend ce paquet (`p.enCours.then(...)`), puis en tente un second, qui peut pendre autant, avant de retomber sur l'envoi entier. Pendant la dictée, un paquet pendu bloque tous les suivants (un seul en vol). L'objectif du lot 5 (« attente après Terminer sous 5 s ») ne tient pas dans ce cas.
- Correction : `AbortController` avec un délai (par exemple 15 s pendant la dictée, 10 s pendant la vidange), traité comme une erreur réseau ; à la vidange, un seul échec suffit pour passer au fichier entier.

### I7. `bin/traiter-file` perd son bit d'exécution (important, correction d'une ligne)

- Preuve : `git diff` affiche `old mode 100755` puis `new mode 100644`. Le cron du serveur appelle `$php bin/traiter-file` (`outils/deployer-test.sh:160`), donc sans effet là ; mais `outils/ia-locale/demarrer.sh:25` lance `bin/traiter-file` directement dans une boucle : « Permission denied » toutes les 30 s, et plus aucune dictée traitée en local. Probablement l'écriture par le chemin `\\wsl.localhost`.
- Correction : `chmod 755 bin/traiter-file` avant le commit ; vérifier `git diff --summary` (aucune ligne `mode change`).

### M1. La clé accepte un saut de ligne final (mineur)

- Preuve : `FORMAT_CLE = '/^\d{10,16}-[a-z0-9]{1,12}$/'` ; `$` accepte un `\n` final. Constaté : `preg_match` rend 1 pour `"1234567890-abc\n"`, et le routeur Symfony décode `/dictees/1234567890-abc%0A/tranches` en `cle = "1234567890-abc\n"`. Aucune traversée (le `/` reste refusé), mais un dossier au nom contenant un saut de ligne et une `cle_client` en base qui en contient un. Même motif hérité dans `/import`.
- Correction : `'/^\d{10,16}-[a-z0-9]{1,12}\z/'` (ou le modificateur `D`), et un cas de test.

### M2. Les fichiers `partie-N` et les provisoires ne comptent pas dans les 60 Mo (mineur)

- Preuve : `octets()` ne lit que les noms à cinq chiffres (`TranchesEnCours.php:197`). Pendant l'assemblage, une dictée occupe deux fois sa taille ; un assemblage interrompu (exception entre `fopen` et `ranger`) laisse `partie-N` jusqu'à la purge.
- Correction : en tenir compte dans le dimensionnement du disque, ou assembler hors du dossier dans un fichier temporaire effacé en `finally` quand il n'a pas été rangé.

### M3. Aucune garde contre un compte `recues` qui n'avance pas (mineur)

- Preuve : `app.js`, après un 200, `p.envoyees = Math.min(Number(reponse.recues) || 0, morceaux.length)` puis `pousser(rec, tout)` aussitôt, sans délai. Si le serveur rend un `recues` qui n'avance pas (dossier purgé au milieu, réponse sans `recues`, régression future), le client renvoie le même paquet en boucle serrée. Aucun cas actuel trouvé qui le déclenche ; c'est l'absence de filet qui est signalée.
- Correction : si `recues <= debutPaquet`, compter un essai et, au deuxième, `p.actif = false`.

### M4. `pousser` lit `morceaux` global, et « trop court » laisse les paquets actifs (mineur)

- Preuve : `pousser` découpe `morceaux` (variable du module, remplacée par `morceaux = []` dans `demarrer`) au lieu des tranches propres à `rec`. `finir` sur une dictée trop courte laisse `rec.paquets.actif` à vrai (seul `abandonnerCopie` le coupe). Si un nouvel essai était prévu (`p.reprise`) ou un paquet en vol, puis « Recommencer », l'ancien enregistreur envoie les tranches de la nouvelle dictée sous l'ancienne clé, en parallèle des paquets de la nouvelle : double trafic sur un réseau déjà faible. Il faut au moins cinq tranches en moins de 5 s de dictée (pauses, qui ajoutent chacune une tranche par `requestData`) : rare.
- Correction : `rec.morceaux` propre à l'enregistreur ; couper les paquets (`actif = false`, `clearTimeout`) dans la branche « trop court » de `finir`.

### M5. Le PLAN et le code disent l'inverse sur le débit du rapport (mineur)

- Preuve : PLAN-C, Structures : « `debit` = transfert au serveur si mesurable, sinon `enregistrement.debit_ko_s` » ; `RapportDictees.php` fait l'inverse (`$d['debit_ko_s'] ?? ...`). Le code a raison : pour une dictée par paquets, `/import` transporte très peu, et la taille entière divisée par ce transfert donnerait un débit absurde. Le PLAN est faux.
- Correction : corriger la ligne du PLAN-C ; ajouter au test du rapport le cas « transfert mesuré et `debit_ko_s` rempli » pour figer la priorité.

## Trous des tests

- Aucune course testée (I1, I2).
- Aucun test du repli côté client (409, 500, session perdue, délai) : le lot 5 (Playwright) n'est pas fait d'après le diff.
- Aucun test que le chemin du fichier entier efface les tranches de la même clé (I4), puisqu'il ne le fait pas.
- Aucun test de la clé avec saut de ligne (M1).
