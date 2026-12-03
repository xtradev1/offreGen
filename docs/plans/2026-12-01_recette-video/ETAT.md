---
chantier: Recette de Dicta par vidéos
slug: 2026-12-01_recette-video
phase: 8
statut: gate_ouvert
gate_attendu: retours
profil: .claude/atoz-profile.md
---

## Prochaine action

Attendre les retours de Xavier (bouton « Copier mes retours » de la page), puis les écrire mot pour mot dans l'ETAT de chaque chantier (commit sur `chantier-voix-offre`, fichiers ETAT seulement, fetch et rebase juste avant le push), dresser les corrections par chantier et demander qui les fait.

## Suivi Origin

Projet 44 (offreGen). Tâche : à créer sur accord de Xavier (question 1).

## En attente de toi

- Faire les parcours de `C:\Users\xavie\recette-dicta\PARCOURS.md` sur l'iPhone et dire, étape par étape, ce qui ne va pas.
- Dire si l'idée de l'annuaire des localités devient un chantier, et qui le fait.
- Dire si la tâche Origin du chantier se crée dans le projet 44 (question posée le 01.12, sans réponse).

## Journal

- 2026-12-01 : chantier ouvert. Copie `~/offreGen-recette-video` (détachée sur `dea6f83`). Site de test sur `638f6f8` (`/sante` : base ok, migrations ok). Inventaire écrit (`INVENTAIRE.md`) : 95 fiches filmables en six paquets, 27 dictées, 5 fiches non filmées (3 iPhone, 2 pour Xavier). Phases 2 (décomposition), 3 (maquette), 4 à 7 (code) sans objet : aucun code de l'application ; la page de recette suit la skill `maquette`.
- 2026-12-01 : réponses de Xavier aux questions de cadre, mot pour mot : « Oui, tu crées des comptes. Pour toi-même en fonction des différents besoins. Tu peux te faire un administrateur si besoin. Oui, tu peux poser des états, mais l'idée, c'est d'arriver à l'état par l'app. En fait, je veux pas que tu utilises du SQL pour changer des éléments. Les seuls éléments que j'accepte que tu changes, c'est que tu changes des dates, par exemple. Tu mets une date de hier ou avant-hier pour voir, par exemple, le système de relance. Sinon, pas valable. Pour les dictées, ouais, tu peux avancer comme ça. Ouais, les navigateurs des dictées aussi. Attendu, ça va aussi. Ouais, le 8 c'est bon aussi pour moi. Les courriels c'est ok, il n'y a pas de souci. Pour le budget, c'est validé. » Question 1 (Origin) sans réponse.
- 2026-12-01, soir : harnais Playwright écrit (`C:\Users\xavie\recette-dicta\tournage\harnais.js` : un lancement par fiche, vidéo par `recordVideo`, ralenti 350 ms, pauses de 1,5 s, une connexion par compte, session gardée, partage simulé déclaré, refus CSP des captures WebKit comptés à part). Comptes créés par `bin/creer-compte` en SSH : `recette-video-coeur`, `-essai`, `-documents`, `-lignes`, `-platrier`, `-macon`, `-options`, `-admin` (administrateur par `bin/administrateur`), fichiers `~/.offregen-test-recette-video-*-compte`.
- 2026-12-01, soir : paquet 1 tourné par Claude : C-1, C-2 (A4 à A10), C-3 (A11 à A21). Dictées envoyées : 3 (A5, A6 deux fois). Constat de la limite des 5 s (422 et « Réessayer l'envoi »), attendus périmés (assistant en 5 étapes, « Offre prête », « Votre entreprise d'abord », « Mettre au catalogue »), défaut d'extraction (porte rangée sous « Général »), « Port-Entruy ».
- 2026-12-01, soir : **erreur de Claude**, audio des dictées abîmé : `voix.ps1` en UTF-8 sans BOM, lu en ANSI par Windows PowerShell 5.1 ; accents prononcés de travers (« matrées carat symboles copyright »). Constat faux sur Whisper retiré, fichiers refaits avec BOM, dictée A6 refaite (offre 169). C-3 reste filmé sur l'offre 168 (gestes valables, contenu non jugé, dit sur la fiche).
- 2026-12-01, soir : fausse alerte « dictée bloquée » de mon harnais (il attendait une adresse ; « Offre prête » ne la change pas) ; corrigée avant tout message à Xavier.
- 2026-12-01, soir : page `C:\Users\xavie\recette-dicta\index.html` (build `tournage/build.js`, kit `maquette` injecté, vidéos converties en mp4). Contrôles : `check.js` vert à 1440 et 390 px, 12 vidéos lues (durée finie), saut à la seconde (177,9 vers 178,9), retour gardé après rechargement, aucun débordement, aucune erreur JS, aucun tiret long.
- 2026-12-01, soir : redirection des courriels du test relue par SSH (`MESSAGERIE=smtp`, `COURRIELS_REDIRIGER_VERS` vers la boîte XtraDev de Xavier) avant les premiers envois.
- 2026-12-01, soir : trois agents Opus lancés (`route-heavy`) : reste du paquet 1 (C-4 à C-10, 4 dictées), paquet 3 sans dictée, paquet 6 sans dictée ; cadre commun `tournage/BRIEF-COMMUN.md`.
- 2026-12-01, nuit : agents rentrés. Paquet 1 complet (C-4 à C-10, 4 dictées), paquet 6 sans dictée (prospects, administration, accueil, pages juridiques, relecture), paquet 3 (documents, lignes, modèles, options sans OV-6), paquet 2 (parcours de la dictée, sans rechargement, fluidité, 5 dictées). Prises ratées et préparations écartées dans `C:\Users\xavie\recette-dicta\rejets\`. Constats lourds vérifiés sur capture par Claude (C-5 offre restaurée invisible, C-8c bulle sur la feuille, AD-2, PR-7, LC-7, OV-4a, FL-11). Fait nouveau : les deux correctifs « non commités » de `2026-11-21_lignes-conditions` sont en service sur le test (LC-7, LC-6r).
- 2026-12-02 : « continue » de Xavier, lu comme l'accord pour finir (budget estimé passé de 40 à environ 65 dollars, annoncé). Agents lancés : paquet 4 (import, activités, métiers, 8 dictées), relance des offres en deux phases sur le compte `dictee`.
- 2026-12-02 : dates reculées en base sur le test (seule écriture SQL permise par Xavier), compte `recette-video-dictee` seulement, lignes lues avant : offres 182 et 214, envoi au 24.11.2026 (création et modification reculées de 10 jours pour rester avant l'envoi) ; offre 181, créée le 04.10, envoyée le 13.10 (événements `envoi` reculés pareil). `bin/rappeler-offres` non lancé (il enverrait le courriel groupé de tous les comptes).
- 2026-12-02 : relance des offres filmée (RO-1 à RO-8, 16 vidéos) ; RO-7 refilmé après un second recul de dates (dernière relance de 182 et 214 au 24.11), l'ordre RO-3 avant RO-7 venait de ma consigne. Paquet 4 (IC-1, AC-1 à AC-7, ME-1, 8 dictées) et dernier agent (ON-1 à ON-8, OV-6, CH-1, AB-1, 7 dictées et 1 rejeu) rentrés, constats lourds vérifiés sur capture (AC-5 : 200 forfaits de tonte, 18'000.00, offre « Prête »).
- 2026-12-02 : bilan du tournage : 94 fiches, 155 vidéos (157 lecteurs, deux vidéos dans deux fiches), 31 gestes iPhone ; 28 appels à Whisper (27 dictées et 1 rejeu) sur 30 permis, aucune file bouchée ; 7 courriels vers la boîte de Xavier (lien d'accès AD-1, demande d'essai PA-1, trois bienvenues de comptes gratuits en AC, deux courriels du compte gratuit en ON). Écarts des agents : seconde connexion réussie du compte `commercial` (ON-1), cookie de session remis à la main pour AB-1b (dit sur la fiche, à prouver sur iPhone).
- 2026-12-02 : recette visuelle de la page (skill `recette-visuelle`). Avant : contraste 1438 défauts en clair, 1408 en sombre (gris secondaire 5,31:1, boutons de statut pressés 1,85 à 5,35:1, « Copier mes retours » 1,71:1 en sombre, textes indicatifs 3,9:1) ; au téléphone, une case orpheline dans l'avancement et les pastilles flottantes sur le champ de commentaire. Après correction des variables de couleur à la source (`tournage/build.js`) : 0 défaut de contraste et 0 de disposition aux deux largeurs et deux thèmes ; sondes prouvées rouges sur défaut injecté (188 et 282). `check.js` : 295 images, 0 cassée, kit présent ; 157 vidéos lues, durée finie ; saut 177,9 vers 178,9 ; retour gardé ; texte copié conforme ; 546 liens locaux, 0 mort ; 0 tiret long.
- 2026-12-02 : retour de Xavier sur la méthode, ses mots : « Les vidéos sont assez longues, je trouve, et en fait, il ne se passe pas grand-chose dans les vidéos. [...] je préfère regarder une vidéo de 10 minutes où on voit les actions qui se passent petit à petit, plutôt que de voir des trucs où il ne se passe rien. Sur la A23, c'est quelque peu perturbant. Parce que il manque des aspects. Quand on clique, on devrait voir quelque chose apparaître [...] Comme s'il manquait des pop-up ou des choses qui n'apparaissent pas. [...] Je trouve que c'est pas top comme c'est fait. Ce que je propose, tu vas me détailler les constats les plus lourds que tu as fait. Et ensuite, tu vas me faire un élément une liste pour un parcours utilisateur. Et je vais faire moi-même le parcours utilisateur [...] Quitte à me créer des comptes et tu m'affiches les mots de passe [...] Et ensuite, on valide ou on valide pas. » Sur A16 et A17 : « quand tu fais une recherche dans l'offre, je remarque que on ne voit pas ce qui est affiché. Et tout à coup, ça disparaît. »
- 2026-12-02 : A16 (vidéo C-3d) relue image par image : la frappe « pein » est filmée (secondes 6 à 8), mais la liste sous le champ ne montre que trois lignes (puces de pièce et « Elle va » au-dessus) ; Playwright touche « Peinture des murs » hors de la vue, puis la feuille revient vide (recherche effacée, liste défilée). Comportement de l'application, à juger par Xavier. A23 (C-4) : le sélecteur de fichier est une fenêtre du système, que Playwright ne filme pas ; la vidéo passe du menu « Plus » au refus. Limite du tournage.
- 2026-12-02 : méthode changée à la demande de Xavier : parcours à faire lui-même sur iPhone, `C:\Users\xavie\recette-dicta\PARCOURS.md` (4 parcours, mots de passe dedans, hors dépôt). Compte de secours créé : `recette-video-xavier-peintre@exemple.ch` (démo, Peintre). Essai jetable d'appariement phonétique des localités (clé française et distance, sans IA, contre `src/Adresse/localites.php`) : 7 noms abîmés sur 7 retrouvés en tête (Port-Entruy, for en trucs, courant blanc, Basse court, glove lié, saigne les giers, Dele mont) ; « le chêne » donne Léchelles, d'où une correction limitée au champ du lieu. Échantillon choisi par moi : ce n'est pas une mesure.
- 2026-12-02 : amélioration demandée par Xavier, à faire plus tard, ses mots : « Tu peux le noter comme une amélioration pour les chantiers. Et puis on fera ça un peu plus tard. [...] si c'est trop loin, bah, on change. Mais je préfère que ça donne une information qui est correcte au sens que ça me dise courant de l'un à la place de courant blin, par exemple, si on imaginait qu'il y avait une version avec un B. Parce que on se dit, ah, il a mal compris, mais il a écrit quelque chose de juste, plutôt que j'ai un truc vraiment bizarre qui soit écrit, quoi. » Détail dans « Améliorations à reporter au roadmap ».
- 2026-12-02 : Xavier : « Ok, alors vas-y, fonce. » (accord pour coder et déployer le correcteur des localités sur le test, levée de « tu ne codes rien, tu ne déploies rien » pour ce seul correcteur). Banc avant le code : sans limite de région, « Belfort » donnait Belfaux, « Lyon » Glion, « Paris » Caré, à des écarts plus faibles que « courant blanc » ; recherche limitée au premier chiffre du NPA de l'artisan : 22 noms abîmés sur 23 justes (« fonte nez » donne Fontaines NE au lieu de Fontenais), seuil 0,4. Restent corrigées à tort dans la région 2 : Paris (Péry), Héricourt, Audincourt, Colmar, Montbéliard ; un lieu qui nomme « France » ou porte un code postal à 5 chiffres n'est pas touché.
- 2026-12-02 : commit 09a3c11 sur `chantier-voix-offre` (`src/Adresse/CorrecteurLocalite.php`, branchement dans `Traiteur::creerOffre`, 23 tests unitaires et un test du traitement). Preuves : le test du traitement échoue sans le branchement (`Port-Entruy` gardé) ; trois mutations attrapées (seuil 0,2 : 3 échecs ; région ignorée : 3 ; e muet non protégé : 1) ; suite complète 2021 tests verte, phpstan sans erreur, sur la base `offregen_recette_video_test` (à supprimer à la clôture). Rebasé sur 543544b (autre session, consigne de l'extraction). Déployé sur le test : sonde verte, `/sante` rend 09a3c11.
- 2026-12-02 : dictée de contrôle (29e sur 30), A6 sur le compte `coeur` (NPA 2800), offre 254. Transcription de Whisper : « à Port-en-Truy » ; en base : `lieu_dicte` = Porrentruy, titre « Peinture des murs et du plafond, Porrentruy ». L'écran montre encore « Port-Entruy » : l'offre est rattachée à la fiche client 113 « Madame Test », créée au tournage du 01.12 avec l'ancien lieu abîmé (le rapprochement accepte une fiche sans NPA). Constat de Claude : une fiche déjà abîmée n'est pas corrigée par le correcteur, qui ne lit que le lieu dicté.

## Améliorations à reporter au roadmap

Ce chantier ne commite que des ETAT : ces lignes passent dans `PROJECT_ROADMAP.md` au `/roadmap-sync` de clôture.

- **Correcteur des localités dictées** (sans IA, demandé le 2026-12-02, fait le même jour : 09a3c11, déployé sur le test). Le champ `lieu` que l'extraction remplit déjà (`src/Offre/ExtracteurApi.php`, schéma « Adresse ou localité dictée ») : son dernier morceau (après la dernière virgule) passe par une clé phonétique française et une distance contre le répertoire de swisstopo (`src/Adresse/localites.php`) ; la première localité de la liste remplace le mot dans le lieu du client et dans le titre de l'offre. Règle de Xavier : toujours un vrai nom de localité plutôt qu'un mot bizarre, même si ce n'est pas le bon (« Courrendlin » plutôt que « courant blanc »). Garde-fou proposé par Claude, à trancher par Xavier : rien n'est remplacé quand le lieu n'est pas un nom de lieu (« chez lui », une ville étrangère) ; un remplacement à faible écart porte l'étiquette « à vérifier ». Base de départ : l'essai jetable du 2026-12-02 (7 noms abîmés sur 7 retrouvés en tête, échantillon choisi, pas une mesure) ; un banc sur des dictées réelles fixe le seuil.

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-12-01 | Une dictée filmée une seule fois, le format PC montre l'offre qui en sort | plafond de 30 dictées, file Whisper bouchée le 01.12 |
| 2026-12-01 | Les attendus restent mot pour mot ceux de la RECETTE, même périmés ; l'écart est noté « attendu périmé » | consigne de Xavier : attendu mot pour mot ; un attendu corrigé en douce masquerait l'écart |
| 2026-12-01 | Aucun compte d'une autre session ni gardé pour la recette de Xavier (`fluidite-test`, `documents-recette`, `demo-*`, `essai-*`) ne sert au tournage | taper dans un champ de l'offre l'enregistre ; ces comptes doivent rester tels que Xavier les attend |
| 2026-12-01 | SQL limité aux dates (envoi, fin de démo) ; tout autre état s'obtient par l'application. Plafond du compte gratuit : compte ouvert à une offre par l'écran d'administration, puis une dictée | règle de Xavier du 01.12 |
| 2026-12-01 | Métiers : trois dictées sur six (choix A) ; tablette filmée en profil iPad de WebKit ; budget des sous-agents d'environ 40 $ accordé | réponses de Xavier du 01.12 |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `INVENTAIRE.md` | 1 | écrit, à valider |
| `C:\Users\xavie\recette-dicta\index.html` | 8 | livrée le 2026-12-02, 94 fiches |

## Preuves

### Phase 1

```
$ curl -s https://easy-offres.xtradev.ch/sante
{"commit":"638f6f89067787d1959d50415dfa82f0f83d697a","base":"ok","migrations":"ok"}
```
