---
chantier: Second facteur des comptes d'équipe et chemins de réinitialisation
slug: 2026-12-02_second-facteur
phase: 8
statut: en_cours
gate_attendu: null
profil: .claude/atoz-profile.md
---

## Prochaine action

Attendre la recette de Xavier sur le test (`RECETTE.md`), appliquer ses retours. Puis clôture : supprimer les bases `offregen_2fa_test` et `offregen_2fa_vue`, `/roadmap-sync`.

## En attente de toi

- Recette sur le test : `RECETTE.md`, neuf gestes, au téléphone puis au PC.

## Suivi Origin

- Projet 44 (offreGen), tâche 651 « Second facteur des comptes d'équipe et chemins de réinitialisation », 12 h (estimation de Claude) ; à revoir avec l'interrupteur, les dispenses et la création d'un administrateur (réponses du 02.12).
- Sous-tâches : 652 SPEC (gate intention) ; 653 maquette (gate visuel) ; 654 plan ; 655 code TOTP, installation, code, appareil retenu ; 656 code des chemins de secours, courriels, journal ; 657 revue de sécurité, déploiement et recette.
- Conversation rattachée à 652 le 2026-12-02, puis à 653, puis à 654 (gate visuel franchi).

## Journal

Append-only. Une ligne datée par événement. On ajoute, on ne réécrit pas.

- 2026-12-02 : chantier ouvert sur la demande de Xavier (« oui lance le chantier et crée la tâche »), décisions du jour au roadmap (`03beee6`, `5e82fcf`). Tâche Origin 651 créée.
- 2026-12-02 : phase 0 sautée : `.claude/atoz-profile.md` et `CODING_RULES.md` présents. Le profil date du 07.11 (commandes « à créer », site de test « à créer ») : faits connus depuis, `vendor/bin/phpunit` et `vendor/bin/phpstan analyse` existent, le test est `easy-offres.xtradev.ch`, déploiement par `outils/deployer-test.sh`. Profil non réécrit dans ce chantier.
- 2026-12-02 : copie `~/offreGen-2fa`, détachée sur `5e82fcf`. Relevé du code fait à la main (pas d'agent) : `Authentification`, `ConnexionControleur`, `Garde`, `Noyau`, `Role`, `MotDePasseControleur`, `DemoControleur`, `JournalAdmin`, `bin/administrateur`, `composer.json`, `CODING_RULES.md`.
- 2026-12-02 : phase 1, `SPEC.md` écrit, gate intention ouvert. Phase 2 sautée : un seul chantier, deux lots de code prévus au plan.
- 2026-12-02 : gate intention franchi. Réponses de Xavier collées telles quelles en tête de `SPEC.md` : 1 oui, 2 oui, 3 dans ce chantier, interrupteur général dans la base sans interface, dispense des comptes de test, test et production identiques. Ajoutés au périmètre : points 12 à 15. Le point 2 (clés des comptes inventés gardées pour les scripts) devient en pratique la dispense des comptes de recette ; les comptes qui recettent le second facteur lui-même gardent leur clé à côté de leur mot de passe.
- 2026-12-02 : phase 3. Douze écrans statiques écrits sur les vraies feuilles de Dicta (`app.css`, `connexion.css`, `admin.css`, copiées de `public/`), photographiés au téléphone (390 px) et au PC (1280 px, réduits à 900), QR code produit par `endroid/qr-code` 6.2 déjà présent dans `vendor/` (dépendance de `sprain/swiss-qr-bill`) : aucune bibliothèque de plus pour le QR code. Sources dans `sources-maquette/`.
- 2026-12-02 : planche `MAQUETTE-second-facteur.html`, kit injecté, `check.js` vert, captures du contrôle relues (bureau, téléphone, zoom). Gate visuel ouvert.
- 2026-12-02 : gate visuel franchi. Réponses de Xavier, telles quelles :
  ```
  Maquette second facteur, réponses :
  I1 : Valider
  C1 : A
  C2 : Valider
  S1 : A
  S2 : Valider
  M1 : Valider
  M2 : A
  M3 : Valider
  K1 : Valider. seulement aux admin
  E1 : Valider
  ```
  Lecture : C1 A = un seul champ pour le code ; S1 A = « Sécurité » dans « Plus » de l'administration ; M2 A = remise à zéro par un simple bouton ; K1 = bandeau et badge montrés aux seuls administrateurs (ni modérateur, ni commercial). E1 validé sans numéro donné.
- 2026-12-02 : phase 4, `PLAN.md` écrit. Relevé du code à la main : `Noyau` (renvoi à `/connexion` sur les routes artisan, 404 sur les réservées), `Route` (droits `EQUIPE`, `MODERATION`, `ADMIN`), `AdminControleur` (`membreModifiable` refuse soi-même et tout autre administrateur), `DepotEquipe::MEMBRES`, `DepotArtisans::remplacerMotDePasse` (seul endroit qui fait avancer `version_session`), `Courriel::motDePasseChange`, `Conteneur` (fonctions Twig, `.env`), `tests/Outils` (`MockClock` fixe au 2026-11-07 10:00, `Jeu`, `Navigateur`). `vendor/` absent de la copie : `composer install` au lot 1. Sodium présent dans le PHP de WSL. Pas de lot traceur : une seule couche (pages rendues par le serveur).
- 2026-12-02 : phase 5, lot 1. `composer install` dans la copie ; base `offregen_2fa_test` créée en root, droits recopiés de `offregen_test` ; `.env` copié de `~/offreGen`, `.env.test.local` (`DB_NOM`). Suite de référence avant le lot : 1813 tests, 2 échecs, tous deux dans `SanteTest`, causés par le fichier de ma migration écrit pendant la passe (la santé compare les fichiers aux migrations jouées), pas par l'existant. `spomky-labs/otphp` 11.5.1 et `endroid/qr-code` 6.2 en dépendances directes. Migration `Version20261202120001` jouée, retirée (`--down`), rejouée.
- 2026-12-02 : écart au plan, décision fragile 2 caduque. `BaseDeTest::vider()` remet l'interrupteur coupé, comme la migration le pose : les tests existants ne rencontrent jamais le second facteur, la dispense par défaut des comptes de `Jeu` est inutile. `Jeu` reste inchangé ; les tests du chantier allument l'interrupteur eux-mêmes. `BaseDeTest::env()` fixe une `SECOND_FACTEUR_CLE` de test : les tests ne dépendent d'aucun `.env` local, `outils/deployer-test.sh` compris.
- 2026-12-02 : lot 2. `Coffre` (deux sous-clés tirées de la clé du `.env` : chiffrer, signer), `DepotSecondFacteur`, `SecondFacteur`, câblage dans `Conteneur` (clé lue au premier usage). Clé rangée en base64 du chiffré : la colonne binaire ne reçoit que des caractères sûrs. QR code par `SvgWriter` d'`endroid`. PHPStan : six erreurs de types d'`otphp` corrigées par des gardes.
- 2026-12-02 : piège rencontré : du Python passé à `bash -c "..."` avec des accents graves a fait exécuter les noms de fichiers par le shell et amputé une ligne du roadmap. Réécrite aussitôt par un script dans un fichier. Les scripts passent désormais par un fichier.
- 2026-12-02 : écarts au plan, maquette relue au moment du code : (1) la liste « Appareils retenus » de l'écran e5 (« iPhone, Safari, jusqu'au 31 janvier ») exige un libellé par appareil : colonne `appareil_retenu.appareil` ajoutée à la migration (jamais commitée ni déployée), rejouée `--down` puis `up` ; (2) le lien « Se déconnecter » de l'écran du code exige une route publique `/connexion/abandon` (`/deconnexion` est réservée aux sessions ouvertes) ; (3) l'écran e2 des codes de secours, « Copier » et « Imprimer », demande `public/js/second-facteur.js` ; (4) la fiche e6 affiche la dernière connexion avec code et le dernier code de secours : `SecondFacteur::resume()` les tire du dernier pas accepté et de `code_secours.utilise_le`, sans colonne de plus.
- 2026-12-02 : lots 3 et 4 faits ensemble (le test du retour de démo d'entraînement exige l'écran du code). `Authentification::ouvrirSession` rend `Ouverture` ; `attente()`, `poserCleNeuve()`, `confirmerAttente()`, `essayerCode()` (frein commun avec le mot de passe). `SecondFacteurControleur` (code, secours, installation, abandon), `SecuriteControleur::codes`, gabarits `connexion_code`, `connexion_secours`, `connexion_installer`, `securite_codes`, CSS de la maquette dans `connexion.css`. `Navigateur` des tests garde désormais les témoins (appareil retenu).
- 2026-12-02 : deux tests de ma main étaient faux, corrigés : `/offres` n'est pas une route (remplacé par `/reglages`) ; `/` montre la présentation à un visiteur sans session (route avec « visiteur »), donc 200 et pas de renvoi : le test vérifie l'absence de `<body data-compte=`, et un test inverse prouve que cette marque est là quand un compte est ouvert.
- 2026-12-02 : lot 5, rubrique « Sécurité » (`SecuriteControleur`, `admin/securite`, `admin/securite_telephone`), lien dans « Plus » pour toute l'équipe, filtre Twig `date_fr`. Changer de téléphone : étape 1 avec le code de l'application ou un code de secours, étape 2 avec la nouvelle clé gardée 10 minutes en session.
- 2026-12-02 : lot 7 avancé avant le lot 6 (la fiche écrit au journal) : `AlertesSecondFacteur` (journal tout de suite, courriel après la réponse), `Courriel::secondFacteur` (dix gestes), branché dans les écrans des lots 4 et 5.
- 2026-12-02 : lot 6, fiche du membre : `membreSecurite` ouvre la fiche d'un autre administrateur (sécurité seule), refuse la sienne ; remise à zéro, oubli des appareils, droit administrateur avec code retapé (pas de code si interrupteur coupé ou administrateur dispensé) ; bandeau rouge aux seuls administrateurs (K1) ; marque « Dispensé du code » dans la liste et sur la fiche. `EquipeTest::testNiSonPropreRoleNiCeluiDUnAdministrateurNeSeChangentIci` mis à jour : il affirmait le 404 de la fiche d'un autre administrateur, que la décision du plan ouvre exprès.
- 2026-12-02 : lot 8, `CommandeSecondFacteur` et `bin/second-facteur` (usage, `reinitialiser`, `dispenser`, `soumettre`, `etat`, `--tous couper|allumer|etat`), sections de `docs/DEPLOIEMENT.md` (clé par site, ordre au déploiement, requêtes phpMyAdmin, recette de production en quatre gestes) et de `docs/SECURITE.md`. Profil `.claude/atoz-profile.md` toujours pas réécrit.
- 2026-12-02 : contrôle visuel des lots 4 à 6 (skill `recette-visuelle`), base `offregen_2fa_vue`, comptes inventés (`controle/peupler.php`), serveur `php -S` local, parcours Playwright (`controle/parcours.js`) au téléphone (390 px) et au PC (1280 px) : 22 captures ouvertes et relues. Défauts trouvés et corrigés : style en ligne refusé par la CSP (rubrique Sécurité) ; clé coupée au milieu d'un groupe ; boutons repliables étroits au téléphone ; cartes de sécurité après « Retirer de l'équipe » ; libellé « Dernière connexion avec code » faux (il montrait l'installation), devenu « Dernier code tapé » ; boutons empilés sur PC. Le chevauchement de la barre du bas sur l'installation était un artefact de la capture pleine page (vue défilée nette). Rejeu du parcours : aucun débordement, aucune erreur de console.
- 2026-12-02 : le parcours a lui-même prouvé le refus du rejeu : le code de Lucie, tapé dans le pas de son installation, a été refusé.
- 2026-12-02 : Xavier : « oui lance la revue puis commit et déploie sur le test ». Phase 7, revue lourde (surface sensible : authentification), quatre relecteurs `route-heavy` en lecture seule, environ 14 $ estimés. 28 trouvailles triées dans `REVUE.md` : 16 retenues et corrigées avec leur test, les autres écartées ou hors périmètre avec leur raison. Deux points restent à trancher par Xavier (code pour remettre à zéro un administrateur, alerte après des codes faux).
- 2026-12-02 : phase 6 rejouée après les correctifs : 1936 tests verts, PHPStan propre, deux mutations attrapées. Serveur de test : sodium présent, horloge à l'heure (`date -u` identique à la seconde).
- 2026-12-02 : comptes d'équipe relevés sur le test (lecture seule) : 5 inventés à dispenser (`recette-e1`, `prospects-nina`, `prospects-leo`, `recette-video-admin`, `recette-video-commercial`) ; 3 réels qui installeront à leur prochaine connexion (Xavier, deux commerciales).
- 2026-12-02 : commit `348b2d4` poussé sur `chantier-voix-offre` (78 fichiers). Déployé sur le test par `outils/deployer-test.sh` : tests verts sur base neuve, migrations, sonde verte, `/sante` sur `348b2d4`. Puis, sur le test seulement : `SECOND_FACTEUR_CLE` générée sur le serveur et posée dans `partage/.env` (jamais affichée), `CONTACT_ALERTE_SECURITE=` vide, cinq comptes inventés dispensés par SQL (sans courriel), `bin/second-facteur --tous allumer`. Contrôle : `/connexion` 200, `/connexion/code` et `/connexion/installer` 303 vers `/connexion` sans session, `/admin/securite` 404.
- 2026-12-02 : demande de Xavier, telle quelle :
  ```
  Tu peux mettre mon nom, prévenez Xavier, et puis tu peux faire en sorte que les gens, quand ils répondent, bah, ça m'envoie à moi. Directement un mail. Ouais, il faudrait que s'il y a plus que 3 codes il y a un mail, et puis que ce soit, ça bloque pendant 5 minutes. 3 codes 5 minutes, « 5 codes faux », ça fait un quart d'heure. Puis après, ben, ça augmente.
  ```
  Lecture et réalisation : `CONTACT_ALERTE_SECURITE=Xavier` ; `CONTACT_ALERTE_COURRIEL` reçoit les réponses (Reply-To de tous les courriels du second facteur) et une copie de chaque blocage. Paliers par compte sur 24 heures : 3 codes faux 5 minutes, 5 codes 15 minutes, puis (choix de Claude, à corriger si besoin) 7 codes une heure, 9 quatre heures, 11 un jour. Le code faux qui atteint un palier répond tout de suite « Réessayez dans … » ; un courriel à la personne à chaque palier ; un code juste efface le compteur ; le frein commun (5 échecs en 15 minutes par courriel ou adresse IP) reste. Migration `Version20261202180001` (table `second_facteur_echec`).
- 2026-12-02 : défaut de ma première version, trouvé en écrivant le test : chaque code faux relançait le blocage du palier courant, le 4e rebloquait 5 minutes et le palier des 15 minutes ne s'atteignait jamais. Le blocage part désormais du code faux qui atteint le palier (`DepotSecondFacteur::echecNumero`). Mutation de contrôle : l'ancien calcul fait échouer `testLesPaliersMontent`. Deux scripts d'édition se sont arrêtés en route (recherche ratée, compte d'occurrences faux) : repris à l'endroit exact de l'arrêt, sans rejouer ce qui était passé.
- 2026-12-02 : `b1afbc2` déployé sur le test (sonde verte, `/sante` à jour, migration `Version20261202180001` jouée). `.env` du test : `CONTACT_ALERTE_SECURITE=Xavier`, `CONTACT_ALERTE_COURRIEL` = l'adresse de Xavier. Interrupteur toujours allumé, 5 comptes dispensés.
- 2026-12-02 : demande de Xavier, telle quelle :
  ```
  il faut le code de l'administrateur. Dans tous les cas. Enfin, de l'administrateur qui veut le reset. Mais selon moi, il ne faudrait pas Ça doit vraiment être limité, au sens s'il y a plusieurs administrateurs, il faudrait un code de validation. Par exemple, un administrateur, s'il veut reset un autre administrateur, il clique, ça envoie une demande de reset à l'adresse mail du gars. Et lui, il peut cliquer dessus. Ça me semble être une bonne alternative. Comme ça, vu que c'est quand même un administrateur, il y a un autre administrateur, donc quelqu'un de même niveau, qui envoie une requête, tu vois, par exemple, et ensuite l'autre, il valide cette requête. Comme ça, on ne peut jamais se faire piquer le mot de passe, si on veut.
  ```
  Contournement signalé avant de coder : limitée aux administrateurs, la confirmation tombait en retirant d'abord le droit administrateur de la cible (code de l'auteur), puis en la remettant à zéro comme simple membre, puis en lui rendant le droit. Question posée, réponse de Xavier : « Tout le monde (Recommandé) ». Réalisation : « Réinitialiser son second facteur » demande le code de l'auteur (même règle que le droit administrateur : pas de code si l'interrupteur est coupé ou l'auteur dispensé), puis envoie une demande par courriel à la personne ; elle confirme sur une page publique (`/second-facteur/remise/{jeton}`, bouton « Confirmer » : ouvrir le lien ne change rien, les antivirus de messagerie ouvrent les liens). Jeton de 256 bits gardé par son empreinte, une heure, un seul usage ; une demande nouvelle annule la précédente ; la demande tombe si l'auteur n'est plus administrateur ou la personne plus dans l'équipe. Table `second_facteur_remise` (migration additive `Version20261202200001`), service `Compte\RemiseSecondFacteur`. La commande `bin/second-facteur <courriel> reinitialiser` reste directe : c'est le recours de Xavier quand la personne n'a plus sa boîte. Table à part des liens de mot de passe : `LiensAcces::artisanDuLien` accepte tout motif hors démo, un lien de remise à zéro y serait devenu un lien pour choisir un mot de passe.
- 2026-12-02 : preuves. `RemiseSecondFacteurTest` (10 tests) ; deux mutations attrapées : sans l'annulation de la demande précédente (1 échec), avec une confirmation à l'ouverture du lien (4 échecs). Suite complète : 1954 tests verts ; PHPStan : une erreur de type dans mon test, corrigée, puis aucune. Contrôle visuel (`controle/parcours.js remise`, base `offregen_2fa_vue`) au téléphone et au PC : panneau avec le champ du code, ligne « en attente jusqu'à … », page de confirmation, page faite, page du lien servi (410) ; aucun débordement ; seule erreur de console, le 410 attendu. Trois tests de mon cru postaient après une page 410 sans jeton de formulaire : corrigés (jeton pris sur `/connexion`).

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-12-02 | Le second facteur se pose sur `ouvrirSession` (session « à confirmer »), pas sur la page de connexion | cinq chemins ouvrent une session ; seul ce point les couvre tous |
| 2026-12-02 | Clé TOTP chiffrée en base avec une clé du `.env` | une copie de la base seule ne doit pas donner les codes |
| 2026-12-02 | `spomky-labs/otphp` | déjà retenue dans `CODING_RULES.md` |
| 2026-12-02 | Remise à zéro par un autre administrateur ou par commande serveur, pas en libre-service | une récupération sans téléphone ni codes par simple courriel rendrait le second facteur inutile |
| 2026-12-02 | Interrupteur coupé : bandeau rouge dans l'administration, affichage seul | Xavier ne veut pas d'interface pour le basculer ; un interrupteur oublié coupé doit se voir |
| 2026-12-02 | Donner le droit administrateur exige un code retapé, même sur un appareil retenu | c'est le geste le plus puissant de l'application |
| 2026-12-02 | Un administrateur ne retire pas son propre droit depuis l'écran | éviter de rester sans administrateur ; `bin/administrateur` le peut |
| 2026-12-02 | Bandeau de l'interrupteur coupé et marque « dispensé » visibles des seuls administrateurs | réponse K1 de Xavier : « seulement aux admin » |
| 2026-12-02 | Le contact écrit dans les courriels d'alerte vient d'un réglage du `.env` (`CONTACT_ALERTE_SECURITE`), sans valeur dans le code ; vide, la phrase renvoie à « un administrateur de Dicta » | E1 validé sans numéro ; un numéro inventé dans un courriel de sécurité enverrait les gens nulle part |
| 2026-12-02 | La session « à confirmer » vit dans `second_facteur_attente` ; `artisan_id` n'est posé qu'après le code | `artisanConnecte()` et le noyau ferment alors toutes les pages sans rien changer d'autre |
| 2026-12-02 | L'appareil retenu porte la `version_session` du moment | un changement de mot de passe le rend caduc sans code de plus (réponse 1) |
| 2026-12-02 | Migration avec l'interrupteur coupé, allumé par commande après les dispenses (décision fragile 3 du plan) | déployé allumé, tous les comptes d'équipe tombent sur l'installation avant toute vérification |
| 2026-12-02 | Comptes de `tests/Outils/Jeu.php` dispensés par défaut (décision fragile 2 du plan) | 22 fichiers de tests connectent un compte d'équipe ; les tests du chantier lèvent la dispense |
| 2026-12-02 | La fiche d'un autre administrateur s'ouvre avec les seuls gestes de sécurité | sans elle, SPEC 8 et 14 ne s'appliquent pas à un administrateur |
| 2026-12-02 | Code de secours accepté pour entrer et changer de téléphone, refusé pour régénérer les codes et donner le droit administrateur | le code de secours sert au téléphone perdu ; les deux autres gestes exigent l'application |
| 2026-12-02 | QR code en SVG dans la page, sans route ni `data:` | la CSP (`default-src 'self'`) refuse les images `data:` |
| 2026-12-02 | Le journal s'écrit pendant le geste, le courriel part après la réponse | une messagerie en panne ne bloque ni la remise à zéro ni l'entrée (testé) |
| 2026-12-02 | « Dernier code tapé » sur la fiche, tiré du dernier pas accepté | aucune colonne de plus ; l'installation et le changement de téléphone comptent comme un code tapé |
| 2026-12-02 | Les comptes de `tests/Outils/Jeu.php` ne sont pas dispensés : l'interrupteur coupé par défaut des tests suffit (remplace la décision fragile 2 du plan) | `BaseDeTest::vider()` remet l'interrupteur coupé |
| 2026-12-02 | Allumer l'interrupteur par la commande ferme les sessions d'équipe non dispensées ; promouvoir un artisan ferme ses sessions | revue : aucune session ouverte au mot de passe seul ne survit au second facteur |
| 2026-12-02 | Paliers 7 codes une heure, 9 quatre heures, 11 un jour | Xavier : « après, ben, ça augmente », sans valeurs ; à corriger s'il en veut d'autres |
| 2026-12-02 | Remise à zéro du second facteur d'un autre compte : code de l'auteur, puis confirmation de la personne par courriel, pour tout compte de l'équipe (remplace M2 A) | Xavier : « Tout le monde », après le contournement par le retrait du droit administrateur |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `docs/plans/2026-12-02_second-facteur/SPEC.md` | 1 | validé (gate intention, 02.12), réponses de Xavier collées |
| `docs/plans/2026-12-02_second-facteur/MAQUETTE-second-facteur.html` et `-img/` | 3 | validé (gate visuel, 02.12) |
| `docs/plans/2026-12-02_second-facteur/sources-maquette/` | 3 | générateur des écrans, photographe, QR code |
| `docs/plans/2026-12-02_second-facteur/PLAN.md` | 4 | écrit, neuf lots ; lots 1 à 8 faits (écarts au journal) |
| `docs/plans/2026-12-02_second-facteur/RECETTE.md` | 8 | recette du test, en attente de Xavier |
| `docs/plans/2026-12-02_second-facteur/REVUE.md` | 7 | 28 trouvailles, 16 retenues et corrigées |
| `docs/plans/2026-12-02_second-facteur/controle/` | 6 | `peupler.php` (base `offregen_2fa_vue` seulement), `parcours.js` (Playwright, téléphone et PC) |

## Preuves

Commande exécutée et sortie collée. Pas de résumé.

### Phase 1

```
$ grep -rn "ouvrirSession\|->connecter(" src
src/Http/Controleur/DemoControleur.php:95:        $this->c->authentification()->ouvrirSession($requete, $ouverte['artisan'], $ouverte['version']);
src/Http/Controleur/DemoControleur.php:147:        $this->c->authentification()->ouvrirSession($requete, $compte['id'], $compte['version']);
src/Http/Controleur/DemoControleur.php:169:        $this->c->authentification()->ouvrirSession($requete, $membre['id'], $membre['version']);
src/Http/Controleur/DemoControleur.php:212:        $this->c->authentification()->ouvrirSession($requete, $essai['id'], $essai['version_session']);
src/Http/Controleur/ConnexionControleur.php:36:        return match ($this->authentification->connecter($requete, $courriel, $motDePasse)) {
src/Http/Controleur/MotDePasseControleur.php:75:        $this->c->authentification()->ouvrirSession($requete, $resultat['artisan'], $resultat['version']);
src/Compte/Authentification.php:62:        $this->ouvrirSession($requete, $artisan['id'], $artisan['version_session']);
```

### Phase 3

```
$ node ~/.claude/skills/maquette/scripts/check.js MAQUETTE-second-facteur.html controle
bureau : largeur 1440/1440, images 15, cassées 0, kit oui
telephone : largeur 390/390, images 15, cassées 0, kit oui
OK.
$ node photographier.js (débordement horizontal de chaque écran)
tel : 12 écrans, débordement 0 ; pc : 4 écrans, débordement 0 ; seule erreur : favicon.ico 404 (sans effet)
```

### Phase 5, lot 1

```
$ APP_ENV=test vendor/bin/doctrine-migrations migrations:migrate (puis execute --down, puis migrate)
[notice] Migrating up to OffreGen\Migrations\Version20261202120001
[notice] finished in 81.2ms, used 8M memory, 1 migrations executed, 5 sql queries
[notice] finished in 65.2ms, used 8M memory, 1 migrations executed, 4 sql queries
[notice] Migrating up to OffreGen\Migrations\Version20261202120001
[notice] finished in 92.5ms, used 8M memory, 1 migrations executed, 5 sql queries
$ php vendor/bin/phpunit tests/Donnees/ColonnesSecondFacteurTest.php tests/Http/SanteTest.php tests/Donnees/SchemaTest.php
OK (18 tests, 58 assertions)
```

### Phase 5, lot 2

```
$ php vendor/bin/phpunit --colors=never tests/Compte/CoffreTest.php tests/Compte/SecondFacteurTest.php
OK (39 tests, 111 assertions)
$ vendor/bin/phpstan analyse --memory-limit=512M --no-progress
 [OK] No errors
```

### Phase 5, lots 3 et 4

```
$ php vendor/bin/phpunit --colors=never tests/Http/SecondFacteurEcransTest.php tests/Http/SecondFacteurCheminsTest.php
OK (22 tests, 119 assertions)
$ vendor/bin/phpstan analyse --memory-limit=512M --no-progress
 [OK] No errors
$ php vendor/bin/phpunit --colors=never   (suite complète, avant les corrections PHPStan des seuls tests)
OK (1878 tests, 15973 assertions)
```

Contrôle visuel des écrans e1 à e4 : fait avec les lots 5 et 6 (voir Phase 6).

### Phase 5, lots 5 à 8, et phase 6

```
$ php vendor/bin/phpunit --colors=never tests/Http/SecuriteEcranTest.php
OK (12 tests, 66 assertions)
$ php vendor/bin/phpunit --colors=never tests/Http/SecondFacteurAdminTest.php
OK (14 tests, 75 assertions)
$ php vendor/bin/phpunit --colors=never tests/Compte/AlertesSecondFacteurTest.php
OK (5 tests, 65 assertions)
$ php vendor/bin/phpunit --colors=never tests/Compte/EquipeTest.php tests/Compte/CommandeSecondFacteurTest.php
OK (22 tests, 149 assertions)
$ php vendor/bin/phpunit --colors=never   (suite complète, après le lot 8)
OK (1920 tests, 16235 assertions)
$ php vendor/bin/phpunit --colors=never tests/Http/SecondFacteurAdminTest.php tests/Http/SecuriteEcranTest.php tests/Compte/EquipeTest.php tests/Http/SecondFacteurEcransTest.php tests/Http/SecondFacteurCheminsTest.php   (après les retouches visuelles)
OK (59 tests, 376 assertions)
$ vendor/bin/phpstan analyse --memory-limit=512M --no-progress
 [OK] No errors
$ bin/second-facteur ; echo $?
Usage : bin/second-facteur <courriel> reinitialiser|dispenser|soumettre|etat
        bin/second-facteur --tous couper|allumer|etat
2
$ DB_NOM=offregen_2fa_vue bin/second-facteur --tous couper
Second facteur coupé pour tous les comptes : le mot de passe seul suffit. Le bandeau rouge le rappelle aux administrateurs.
$ node controle/parcours.js ecrans ; node controle/parcours.js bandeau   (rejeu final)
tel e1-installer : /connexion/installer, débordement 0
tel e2-codes : /admin/securite/codes, débordement 0
tel e3-code : /connexion/code, débordement 0
tel e3-erreur : /connexion/code, débordement 0
tel e4-secours : /connexion/secours, débordement 0
tel e5-securite : /admin/securite, débordement 0
tel e6-fiche : /admin/equipe/20, débordement 0
tel e7-reinitialiser : /admin/equipe/20, débordement 0
tel e8-droit : /admin/equipe/20, débordement 0
tel plus : /admin/plus, débordement 0
pc (mêmes dix écrans) : débordement 0
tel e9-bandeau : /admin/equipe, débordement 0
pc e9-bandeau : /admin/equipe, débordement 0
(aucune ligne ERREURS de console)
tirets longs et BOM sur tous les fichiers touchés : aucun
```

### Phase 8, déploiement sur le test

```
$ bash outils/deployer-test.sh
LU     /sante : {"commit":"348b2d451851c0d23adeedd2c8147ff475c42724","base":"ok","migrations":"ok"}
SONDE VERTE
DÉPLOYÉ : 348b2d451851c0d23adeedd2c8147ff475c42724 sur https://easy-offres.xtradev.ch
$ apres_deploiement_test.sh (clé, dispenses, allumage)
clé : posée
dispense recette-e1@exemple.ch : 1   (et les quatre autres : 1)
Interrupteur : allumé ; comptes dispensés : 5.
```
