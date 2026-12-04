---
chantier: Envoi des dictées sur un réseau faible
slug: 2026-12-01_envoi-reseau-faible
phase: 6
statut: en_cours
gate_attendu: null
profil: .claude/atoz-profile.md
---

## Prochaine action

C déployé sur le test et recetté par Claude (Chromium). Reste : la recette de Xavier sur iPhone (Safari : MediaRecorder en MP4, décision fragile 1 du PLAN-C non prouvée sur Safari), puis D (fichier plus léger : à 2 Ko/s, le réseau est plus lent que le son lui-même, l'envoi pendant la dictée ne rattrape rien). Recette de A et B (`recette.js`) toujours pas jouée seule ; la recette de C couvre le message « réseau lent » de l'écran d'envoi.

## En attente de toi

- Recette de C sur iPhone (Safari, données mobiles) : une dictée d'une minute, l'offre arrive, l'attente après « Terminer ».
- Prochaine règle au banc (proposée) : ce qui est dicté l'emporte sur le catalogue (« en bloc 200 » contre 160, « deux heures de formation » contre « demi-journée »).
- Indicateur de l'offre : « Prête » seulement si aucune erreur, sinon « À relire » ; « bon » n'est pas retenu. Lecture à faire confirmer : deux niveaux, pas trois. À placer avec le verdict du sous-chantier 30.


## Journal

- 2026-12-01 : chantier ouvert à la demande de Xavier, après le diagnostic des envois lents (base et journaux du test, lecture seule). Copie `~/offreGen-envoi` sur `a30ea86`.
- 2026-12-01 : phase 0 sautée, profil et `CODING_RULES.md` présents et lus. Le profil date du 07.11 (commandes « à créer », site de test « à créer ») : périmé sur ces points, sans effet sur ce chantier.
- 2026-12-01 : phase 2 sautée : un seul plan en lots suffit (A, B, C, D sont des lots d'un même parcours).
- 2026-12-01 : phase 3 sautée : l'interface se limite à deux lignes de texte sur l'écran d'envoi existant et à une colonne de la page des dictées ; la recette les montre en capture.
- 2026-12-01 : SPEC écrite, gate intention ouvert.
- 2026-12-01 : Xavier ajoute l'objectif des 30 minutes (une à deux minutes d'envoi au plus, même sur réseau faible). SPEC section D élargie (encodeur Opus maison si Safari ignore le débit demandé), critère des 30 minutes ajouté.

- 2026-12-01 : gate intention franchi. Xavier : « Ok, go pour le test et tu peux, puis pour les 3 secondes, le texte et tout ça. Fonce. » Lu comme : seuil, texte et ordre validés, commit, push et déploiement sur le test autorisés pour cette partie. Tâche Origin 647 créée (sous-tâches 648 A et B, 649 C, 650 D), conversation rattachée à 648.
- 2026-12-01 : phase 4, PLAN.md (A et B). Base de test du chantier `offregen_envoi_test` (droits copiés de `offregen_test`), migrée.
- 2026-12-01 : lots 1 et 2 codés, tests vus rouges puis verts. Lot 3 codé ; sa recette à l'écran se fait sur le test (lot 4), comme celle du chronomètre. Revue légère (REVUE.md, deux défauts corrigés).
- 2026-12-02 : A et B déployés sur le test (`33d8135`, sonde verte). Xavier : « ok, et enchaîne sur l'envoi pendant la dictée », puis, après l'analyse de l'offre 221, « tu peux enchaîner sur la suite avec l'envoi durant la dictée ». PLAN-C.md écrit. Conversation rattachée à la sous-tâche Origin 649.
- 2026-12-02 : C, lot 1 : migration `Version20261202210001` (`enregistrement.debit_ko_s`), test de schéma rouge puis vert, retour arrière joué. Écrite d'abord sous `Version20261202200001`, numéro pris le même jour par le second facteur : renommée au rebase.
- 2026-12-02 : C, lot 2 : `TranchesEnCours` et `TrancheRefusee`, 28 tests rouges puis verts.
- 2026-12-02 : C, lot 3 : route `dictee_tranches`, `/import` avec `progressif=1`, `ValidateurAudio::validerFichier`, purge dans `bin/traiter-file`. `ImportProgressifTest` (11 tests, dont C7 : des paquets sans « Terminer » ne créent ni dictée ni étape). Suite complète : un seul rouge, `IsolationRoutesTest` (route à paramètre sans cas), réglé par une exception nommée.
- 2026-12-02 : C, lot 4 : le rapport prend `debit_ko_s` d'abord. Test rouge avant (200 500 Ko/s affichés pour une dictée envoyée par paquets), vert après.
- 2026-12-02 : Xavier : « Tu peux enchaîner sur le lot 5. Et puis le lot 6 ensuite. » Lu comme : commit, push et déploiement de C sur le test autorisés (le lot 6 du PLAN-C les contient). Pas les trois lignes de consigne, que Xavier n'a pas validées.
- 2026-12-02 : C, lot 5 : `pousser` (paquets de 5 à 60 tranches, nouvel essai à 5, 10 puis 30 s, délai maximal de 60 s), `expedier` (vidange après « Terminer », puis `/import` progressif, repli sur l'envoi entier), message « Réseau lent » pendant la dictée (`data-reseau-lent-dictee`). Une dictée continuée (suite) ou relue à l'abri part entière. Vérifié : `node --check` ; non vérifié avant la recette : le parcours dans un navigateur.
- 2026-12-02 : C, lot 6, revue lourde indépendante (Opus, REVUE-C.md) : aucun bloquant, C7 confirmée ; 7 importants, tous corrigés. I1 (plafond contourné par des paquets simultanés : 15 dictées au lieu de 3, reproduit) : verrou par artisan, preuve rejouée 3 fois (3 sur 20 acceptées). I2 : assemblage sous verrou et sous un nom unique. I3 : tout refus du `/import` progressif coupe l'envoi par paquets ; 409 et 5xx repartent aussitôt en fichier entier. I4 : éviction des dictées sans nouvelle depuis 5 min, tranches effacées après un repli réussi (test rouge sans, vert avec). I5 : verrou de l'abri dès « Terminer ». I6 : délai de 60 s par paquet. I7 : droit d'exécution de `bin/traiter-file` rétabli. Mineurs corrigés : `$` de `FORMAT_CLE` (modificateur D, test), arrêt si `recues` n'avance pas.
- 2026-12-02 : suite complète verte (1987 tests), phpstan propre. Rebase sur `a08779f` : collision de numéro de migration avec le second facteur, la mienne renommée `Version20261202210001`, base du chantier remise d'aplomb. `dd9e3cd` poussé et déployé, sonde verte.
- 2026-12-02 : recette de C sur le test (`recette-c.js`, compte `chrono-claude`, Chromium) : 60 s bridées à 10 Ko/s : 11 paquets pendant la dictée, `/import` sans fichier, 2,6 s d'attente après « Terminer » (dictée 111, 224 Ko, transcrite, débit gardé 9 Ko/s) ; route des tranches refusée (500) : le fichier entier part (dictée 112) ; réseau coupé 15 s : deux paquets en échec, reprise, une seule dictée (113). Aucune tranche restée sur le serveur. Deux « ÉCHEC » du premier passage venaient du script (303 attendu en 200), verdicts recalculés sur les données : verts. Variante à 2 Ko/s : « Réseau lent » affiché à 10 s de dictée ; capture : collé à la carte du conseil, espacé (`1051112`).
- 2026-12-02 : Xavier : « oui active les trois lignes sur le test ». Ajoutées à la fin de `ExtracteurApi::CONSIGNE`, texte du banc au caractère près (empreinte sha256 `fad4a49a…` égale à celle de la consigne du banc, `var/empreinte-consigne.php`). Test de garde vu rouge, empreinte mise à jour avec sa raison. Banc (16 dictées, 5 passes, Infomaniak) jugé avec les critères de Xavier : dictées claires, lignes justes 93 % puis 95 %, offres justes 80 % puis 85 % ; dictées difficiles, offres justes 10 puis 15 sur 20.
- 2026-12-02 : Xavier, sur l'indicateur : « je sais pas si je veux vraiment écrire bon ou pas, juste à relire. Ou prête. Si vraiment il n'y a aucune erreur. Dans tous les cas, je pense qu'à relire, ça vaut la peine. »

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-12-01 | Chantier à part, pas un sous-chantier de voix-offre. | Il touche l'enregistreur, l'import et le chronomètre ; les derniers chantiers de la dictée sont à part (parcours-dictee). |
| 2026-12-01 | Seuil de « réseau lent » sur le temps écoulé, pas sur `navigator.connection` ni sur la progression de `xhr.upload`. | Safari ne fournit pas `navigator.connection` ; la progression de l'envoi ment sur iPhone (dictée 86 : 14 s annoncées, 30 s réelles). |
| 2026-12-01 | Pas de maquette (phase 3 sautée). | Deux lignes de texte et une colonne ; la recette en capture suffit. |
| 2026-12-01 | Ordre : A et B (chronomètre, réseau lent) livrés d'abord, puis C (envoi pendant la dictée), D en parallèle. | Xavier : « pour l'ordre, je suis d'accord, ça me va ». |
| 2026-12-02 | Débit d'une dictée par paquets : celui du téléphone (`debit_ko_s`) d'abord, au lieu de « transfert si mesurable » (PLAN-C). | À « Terminer », le dernier transfert ne contient pas de fichier : la taille sur ce temps donnait 200 500 Ko/s. |
| 2026-12-02 | `IsolationRoutesTest` : `dictee_tranches` exemptée du cas « 404 chez B », avec le test qui prouve son isolation. | `{cle}` est choisie par le téléphone et ne désigne aucune donnée ; les tranches se rangent sous l'artisan connecté. |
| 2026-12-02 | Une dictée par paquets compte 5 parties au plus (`SUITES_MAX` + 1), comme l'envoi entier. | `TranchesEnCours` en accepte 9 (limite de `StockageAudio`) ; le contrôleur garde la règle existante. |
| 2026-12-01 | Recette du lot 3 sur le test, pas en local. | La même dictée bridée prouve le message, la mesure du téléphone et la décision fragile 1 (comportement d'Apache et de PHP-FPM chez Infomaniak, que le serveur local ne reproduit pas). |
| 2026-12-01 | C7 : Whisper ne part qu'après « Terminer » et la réception de tous les paquets. | Xavier : « le lancement sur Whisper, il soit envoyé que quand la personne a validé et que tout a été reçu. C'est important. » |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `docs/plans/2026-12-01_envoi-reseau-faible/SPEC.md` | 1 | validé |
| `docs/plans/2026-12-01_envoi-reseau-faible/PLAN.md` | 4 | A et B |
| `docs/plans/2026-12-01_envoi-reseau-faible/REVUE.md` | 7 | légère, A et B |

## Preuves

### Phase 1 (constat)

Base du test, dictées lentes (`recu_le` en UTC) :

```
| 53 | 27.11 11:00 | micro | 476 | 76 |  7150 | 12739 |  67 | iPhone OS 18_7
| 86 | 01.12 18:10 | micro | 401 | 63 | 14408 | 30203 |  28 | iPhone OS 18_7
| 94 | 01.12 19:10 | micro | 404 | 64 |  8385 | 14485 |  48 | iPhone OS 18_7
```

Access.log du test, dictée 86 (heure locale) :

```
[01/Dec/2026:19:10:14 "POST /import 303 222
[01/Dec/2026:19:10:44 "GET /enregistrements/f9537925-... 200 3976
[01/Dec/2026:19:10:44 "POST /enregistrements/f9537925-.../envoi 204 -
[01/Dec/2026:19:10:51 "GET /enregistrements/f9537925-.../etat 200 198
```

`php-fpm.log` (toutes rotations) filtré sur `max_children|slow|WARNING|ERROR` : aucune ligne.

### Phase 5 et 6 (A et B)

```
$ vendor/bin/phpunit tests/Http/ChronoEnvoiTest.php          # avant le code
Tests: 6, Assertions: 26, Failures: 2.
$ vendor/bin/phpunit tests/Http/ChronoEnvoiTest.php          # DepotEtapes sans le correctif R1
1) ChronoEnvoiTest::testLeTransfertEtLaReceptionSontSepares  Failed asserting that false is true.
$ vendor/bin/phpunit tests/Audio/RapportDicteesTest.php tests/Http/DicteesPageTest.php   # avant le code
Tests: 19, Assertions: 60, Errors: 1, Failures: 3.
$ vendor/bin/phpunit tests/Audio/RapportDicteesTest.php tests/Http/DicteesPageTest.php tests/Http/ChronoEnvoiTest.php
OK (25 tests, 110 assertions)
$ vendor/bin/phpunit
OK (1813 tests, 15707 assertions)
$ vendor/bin/phpstan analyse --no-progress --memory-limit=1G
 [OK] No errors
$ node --check public/js/app.js
syntaxe JS ok
```
