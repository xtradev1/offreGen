---
chantier: Envoi des dictées sur un réseau faible
slug: 2026-12-01_envoi-reseau-faible
phase: 6
statut: en_cours
gate_attendu: null
profil: .claude/atoz-profile.md
---

## Prochaine action

Après le déploiement de A et B : recette Playwright sur le test (envoi bridé, compte `chrono-claude`), preuve de la décision fragile 1, captures ; puis plan de C.

## En attente de toi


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

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-12-01 | Chantier à part, pas un sous-chantier de voix-offre. | Il touche l'enregistreur, l'import et le chronomètre ; les derniers chantiers de la dictée sont à part (parcours-dictee). |
| 2026-12-01 | Seuil de « réseau lent » sur le temps écoulé, pas sur `navigator.connection` ni sur la progression de `xhr.upload`. | Safari ne fournit pas `navigator.connection` ; la progression de l'envoi ment sur iPhone (dictée 86 : 14 s annoncées, 30 s réelles). |
| 2026-12-01 | Pas de maquette (phase 3 sautée). | Deux lignes de texte et une colonne ; la recette en capture suffit. |
| 2026-12-01 | Ordre : A et B (chronomètre, réseau lent) livrés d'abord, puis C (envoi pendant la dictée), D en parallèle. | Xavier : « pour l'ordre, je suis d'accord, ça me va ». |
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
