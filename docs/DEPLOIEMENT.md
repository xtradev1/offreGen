# Protocole de déploiement

La même version passe par le test puis par la production. Un seul geste humain : après la recette,
lancer la mise en production du commit recetté.

## Environnements

| | Développement | Test | Production |
|---|---|---|---|
| Source | Branche `feature/*` | `main` | Commit recetté en test |
| Déclencheur | Poste de travail | Fusion dans `main` | Lancement manuel par Xavier |
| Données | Fictives | Fictives | Réelles |
| Base, compte SSH, secrets | Propres | Propres | Propres |
| Accès de Claude | Autorisé | Complet, déploiement compris, tant que les données sont inventées (Xavier, 2026-11-14) | Par `outils/deployer-production.sh` seulement, sur accord de Xavier ; aucune lecture des données (Xavier, 2026-12-04) |

## Parcours

1. **PR vers `main` :** tests, audit des dépendances, test d'isolation entre clients. Un rouge bloque la fusion.
2. **Fusion dans `main` :** déploiement en test, migrations, contrôle de compatibilité, sonde d'exposition, tests de bout en bout. Si tout est vert, le commit reçoit le statut `controles-test-verts`, et le résumé du workflow affiche le commit à mettre en production.
3. **Recette sur le test :** Xavier vérifie à l'écran. Le commit affiché sur le test est celui qu'il recette.
4. **Lancement du workflow « Mettre en production » :** Xavier donne le commit recetté. Ce lancement vaut validation. Le workflow refuse tout commit sans `controles-test-verts`.

## Déroulé automatique de la mise en production

| # | Étape | En cas d'échec |
|---|---|---|
| 1 | Vérifier que le commit porte `controles-test-verts` | Arrêt, production intacte |
| 2 | Construire la version et l'envoyer dans `releases/<commit>/` | Arrêt, production intacte |
| 3 | Passer en maintenance (`(à préciser)` : mécanisme de la pile) | Arrêt, ancienne version |
| 4 | Sauvegarder la base (chiffrée, hors hébergement) : plus aucune écriture ne peut lui échapper | Fin de maintenance, ancienne version, alerte |
| 5 | Jouer les migrations avec l'utilisateur de structure | Fin de maintenance, ancienne version, alerte. Une migration partielle reste une décision humaine |
| 6 | Basculer `current` vers la nouvelle version | Retour à l'ancienne version, fin de maintenance, alerte |
| 7 | Sortir de maintenance | Nouvelle tentative, puis alerte critique : site indisponible |
| 8 | Lancer la sonde d'exposition avec le commit attendu | Retour à l'ancienne version, nouvelle sonde sur celle-ci, alerte. Si elle est rouge : alerte critique |
| 9 | Marquer la production `prod-<date>` et notifier Xavier | Alerte |

Entre les étapes 7 et 8, de vrais utilisateurs reçoivent la nouvelle version pendant quelques secondes. C'est le prix de contrôles menés sur le site réel.

## Migrations

- **Additives dans une mise en production ordinaire :** nouvelle table, nouvelle colonne nullable ou avec valeur par défaut. L'ancienne version doit continuer à fonctionner sur la nouvelle structure : c'est ce qui rend le retour arrière automatique sûr.
- **Contrôle de compatibilité, en test :** après les migrations et avant la bascule, l'ancienne version doit encore passer sa sonde et ses tests de fumée. Un rouge bloque le commit. C'est ce contrôle qui attrape un `NOT NULL` sans valeur par défaut.
- **Suppression ou renommage :** en deux versions. La première cesse d'utiliser la colonne, la suivante la supprime après une sauvegarde vérifiée.
- **Retour arrière :** il concerne le code. La base n'est jamais restaurée automatiquement, car cela effacerait les données écrites depuis la sauvegarde. Une restauration est une décision humaine.

## Site de test (entorse du 2026-11-14)

En attendant le workflow GitHub (sous-chantier 02), le test se déploie depuis le poste : `outils/deployer-test.sh`.
Mêmes étapes que le workflow, sauf la maintenance et la sauvegarde : le test ne contient que des données inventées.
Jamais pour la production.

- Hébergement du serveur Cloud d'Infomaniak, utilisateur SSH `3p81e5_easytest` (hôte `3p81e5.ftp.infomaniak.com`, port 22), limité à cet hébergement. Clé de Claude : `~/.ssh/offregen_test` dans WSL.
- Disposition, dans le dossier du site comme Infomaniak le prévoit (Xavier, 2026-11-15 : « on utilise leur système de manière propre ») : `sites/easy-offres.xtradev.ch/releases/<commit>/` ; `current` pointe sur la version en service ; `partage/` garde le `.env` (droits 600) et les données (`var/audio`, `logos`, `log`, `sessions`, `courriels`), reliés dans chaque version. Le cache (`var/cache`) reste propre à chaque version : partagé, il servirait des gabarits périmés.
- Dossier racine du site, dans le Manager : `sites/easy-offres.xtradev.ch/public`, lien vers `current/public`. Seul ce dossier est servi : `.env`, `partage/` et le code restent hors de la racine web. Piège relevé le 2026-11-15 : le Manager enregistre la racine en suivant un lien absolu ; après un déplacement, enregistrer de nouveau la racine dans le Manager.
- Droits : `releases` en 711, chaque version en 755, `partage` en 700 et le `.env` en 600. Apache tourne sous un autre utilisateur et doit traverser ces dossiers (403 du 2026-11-15 avec un dossier en 700) ; les autres hébergements du serveur sont arrêtés au dossier de l'hébergement (`group:ldapusers:---`). PHP tourne sous l'utilisateur de l'hébergement et lit `partage`.
- PHP 8.5 (`php-8.5` en ligne de commande, la commande `php` est en 8.4). Base MariaDB 10.11 `3p81e5_easy_offre_test`, utilisateurs `3p81e5_app` (données) et `3p81e5_struct` (structure).
- Cron : `bin/traiter-file` chaque minute, `bin/purger-audio` chaque nuit, `bin/rappeler-demos` toutes les dix minutes (rappels de fin de démo, 2 jours puis 12 heures avant), posés par le script. La purge ne supprime rien tant que `PURGE_AUDIO=1` n'est pas dans le `.env` : décision Q1 de Xavier (2026-11-18), « audio effacé 30 jours après l'offre, texte gardé », ramené à 14 jours le 2026-12-07 (`Traiteur::CONSERVATION_AUDIO_JOURS`), allumée en production quand il le décidera.
- Cron : `bin/supprimer-demos` chaque nuit à 3 h 27, posé par le script : supprime les démos finies depuis 30 jours (écran de fin K1, chantier onboarding, E1 du 2026-11-23), offres, clients, audio et logo compris. Sans interrupteur : l'écran de fin promet cette date.
- Cron : `bin/rappeler-gratuits` toutes les dix minutes, posé par les deux scripts avec la garde `test -f` : rappels de fin d'offres gratuites (chantier `2026-12-06_parcours-achat`, SPEC D), chacun une fois par compte. Un rappel dû depuis plus de 3 jours est noté sans envoi : au premier passage, un compte au plafond depuis longtemps ne reçoit rien, ou seulement son dernier rappel s'il tombe dans ces 3 jours. Il demande la migration `Version20261206170001` (additive : la case des réglages, cochée par défaut).
- ffmpeg statique 7.0.2 (johnvansickle.com), dans `~/outils/ffmpeg`, sha256 de l'archive `abda8d77ce8309141f83ab8edf0596834087c52467f6badf376a6a2a4c87cf67`. Version d'août 2024, sans les correctifs parus depuis : acceptable sur le test, à remplacer avant la production.
- `GET /sante` rend le commit (fichier `REVISION` posé à la construction), l'état de la base et des migrations ; la sonde le lit avec le commit attendu.
- Tests du déploiement : sur le poste, base `offregen_deploiement_test`, réservée au script et reconstruite de zéro à chaque passage (2,5 secondes pour 42 migrations, mesuré le 2026-11-23). Jusque-là le script lançait ses tests sur la base de `.env.test.local`, que les suites des sessions voisines vidaient pendant la sienne : trois refus « tests rouges » de suite le 2026-11-23, sans défaut dans le code. À créer une fois, en root (`wsl -d Ubuntu -u root -e mariadb`), avec les droits de `offregen_test` : `CREATE DATABASE offregen_deploiement_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`, `GRANT SELECT, INSERT, UPDATE, DELETE ON offregen_deploiement_test.* TO 'offregen_app'@'localhost';`, `GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, REFERENCES, INDEX, ALTER ON offregen_deploiement_test.* TO 'offregen_structure'@'localhost';`. Autre base : `DEPLOIEMENT_BASE_TESTS=<base>_test` devant la commande ; elle est vidée, tables comprises.
- Un déploiement à la fois sur le poste : verrou `/tmp/offregen-deployer-test.verrou`, le suivant attend son tour, 30 minutes au plus. Si la version en service contient déjà le commit (une autre session a déployé plus loin pendant l'attente), le script s'arrête sans rien changer et l'annonce (« DÉJÀ EN SERVICE »). `RETOUR_ARRIERE=1` devant la commande pour revenir exprès à un commit plus ancien.
- Courriels du test : `MESSAGERIE=smtp` et `COURRIELS_REDIRIGER_VERS` dans `partage/.env` : tout part vers l'adresse de Xavier, le vrai destinataire dans l'objet. Le script de déploiement refuse l'envoi réel sans cette redirection. Pour une recette des envois réels (Xavier, 2026-11-24 : « une période de 1 ou 2 heures »), `outils/courriels-reels-test.sh <minutes>` ouvre une fenêtre de 120 minutes au plus : chaque courriel part chez son destinataire et laisse une ligne au journal du site. À l'heure dite, tout repart seul vers la redirection ; une fin à plus de 2 heures, même écrite à la main, n'ouvre rien (`MessagerieRedirigee`). `… fermer` ferme tout de suite, `… etat` dit si elle est ouverte. Seulement à la demande de Xavier.
- Alertes : `ALERTES_A` dans `partage/.env`, rempli sur le test le 2026-11-25 avec l'adresse XtraDev de Xavier (son choix, « pour l'instant ça partira sur XtraDev »). Chaque erreur du journal part à cette adresse, la même une fois par heure, 30 courriels par jour au plus. Deux de ces erreurs surveillent la charge : « Infomaniak refuse des appels » (HTTP 429 ou 503, sur n'importe quel appel) et « dictées bloquées » (offre attendue depuis plus de 5 minutes, vu par `bin/traiter-file` chaque minute). Vide : rien ne part, aucune panne ne prévient personne. Preuve qu'il marche : une erreur écrite au journal laisse un fichier `derniere-<empreinte>` et un compteur `jour-<date>` dans `partage/var/alertes`.

## Production (lancement du 2026-12-04)

Entorses décidées par Xavier le 2026-12-04, détail dans `docs/plans/2026-11-17_mise-en-production/LANCEMENT-2026-12-04.md`. Le workflow « Mettre en production » n'existe pas encore : la production se déploie par `outils/deployer-production.sh <commit>`, sur l'accord de Xavier à chaque fois.

- **Même hébergement que le test.** `sites/dicta.ch` à côté de `sites/easy-offres.xtradev.ch`, même utilisateur, même table de tâches planifiées. Le code du test peut lire le `.env`, les audios et la base de la production : accepté « pour l'instant », jusqu'au déménagement du test. Chaque script de déploiement ne retire de la table que les lignes de son propre site.
- **Preuves du commit**, à la place du statut `controles-test-verts` : le commit est dans `main`, le workflow « Contrôles » est vert sur ce commit, `/sante` du test rend ce commit.
- **Réglages refusés.** Avant tout envoi, le script lit `partage/.env` sur le serveur et refuse : redirection des courriels remplie, `ALERTES_A` vide, IA factice, `SECOND_FACTEUR_CLE` vide, base au nom de test, bcmath ou ffmpeg absents. Seuls les noms des réglages sortent.
- **Réglages du site, à ouvrir par Xavier dans le Manager** (Xavier, 2026-12-05 : chaque mise en production les liste). Le site de production doit avoir ceux du site de test : PHP 8.5 pour le site web ; `proc_open` permise au site web (ffmpeg : logos, conversions ; sans elle, « Le logo ne peut pas être traité sur ce serveur pour l'instant. », et une erreur au journal) ; `upload_max_filesize` et `post_max_size` au-dessus de 5 Mo (logos) ; extension bcmath ; racine web sur `public` ; certificat actif. La ligne de commande ne prouve rien pour le site web : un réglage n'est tenu pour bon qu'après un envoi de logo réussi par le navigateur. Constaté le 2026-12-05 : logos refusés sur `dicta.ch`, acceptés sur le test, même code.
- **Référencement.** `INDEXABLE=1` dans le `.env` de la production seule : l'accueil et onze pages par métier perdent leur `noindex`, `/sitemap.xml` répond, et le déploiement écrit `public/robots.txt` par `bin/robots`. Sans ce fichier, Infomaniak sert son propre `robots.txt` (« Crawl-delay: 10 ») à la place de l'application. Changer `INDEXABLE` demande un nouveau déploiement, ou `php-8.5 bin/robots > public/robots.txt` dans la version en service.
- **Zones exclues.** `outils/exclus-production.txt`, lu dans le commit mis en production, liste les fichiers et dossiers qui ne partent jamais sur le serveur. Un outil réservé au test se range dans un dossier de cette liste, et sa route ne s'ouvre que par un réglage que la production ne porte pas.
- **Une branche par travail (Xavier, 2026-12-05).** Constat : un correctif accordé « test seulement » (`310be33`, 04.12) est parti en production le 05.12 dans `77fef9a`, parce que toutes les sessions poussaient sur `chantier-voix-offre` et qu'une mise en production emporte la branche jusqu'au commit choisi. Règle : chaque travail vit sur sa propre branche, créée depuis la tête de `chantier-voix-offre`. Il rejoint `chantier-voix-offre` quand Xavier a rendu sa recette, puis `main` par une pull request que Xavier fusionne. La recette se joue sur le test : `outils/deployer-test.sh` déploie le commit poussé de la branche du travail ; le test perd alors le travail des autres branches jusqu'au déploiement suivant de la branche commune.
- **Recettes attendues.** `outils/attente-recette.txt`, lu dans le commit mis en production : tant qu'il porte une ligne, `outils/deployer-production.sh` refuse. Il reste vide quand la règle des branches est suivie ; une ligne s'y pose dans le commit même qui amène sur la branche commune un travail non recetté, et se retire dans un commit qui cite les mots de Xavier.
- **Liste de ce qui part.** Avant le verrou, le script lit la version en service, affiche chaque commit qui part (ou annonce un retour arrière) et attend « oui » au clavier. Lancé sans clavier, il refuse et donne le nombre à attester : montrer la liste à Xavier, puis relancer avec `COMMITS_VUS=<nombre>`.
- **Sonde rouge.** Retour au code précédent ; au premier déploiement, le lien `current` est retiré et le site ne sert plus rien.
- **Sauvegarde.** Filet : la sauvegarde quotidienne de la base par Infomaniak, gardée 7 jours (dit par Xavier). La sauvegarde chiffrée hors hébergement est prévue la semaine du 07.12 ou du 14.12 (Origin 668). Ni maintenance ni retour arrière de la base d'ici là.
- **IA et boîte d'envoi.** Celles du test, reprises telles quelles (Xavier, 04.12). Le plafond de requêtes de l'IA est partagé entre les deux sites.

## PDF.js (sous-chantier 24, lot 5)

- PDF.js 6.5.438 (pdfjs-dist, licence Apache 2.0), publiée le 2026-11-01, dans `public/js/vendor/pdfjs-6.5.438/` : `pdf.min.js` et `pdf.worker.min.js` (copies de `build/pdf.min.mjs` et `build/pdf.worker.min.mjs`, renommées en `.js` pour le type MIME d'Apache).
- Intégrité de l'archive npm vérifiée le 2026-11-15 : `sha512-vg8Pw1x+AFKy4AMDvhuWl5cOYV8d698UoEANoFFhc79hqXDnZQqnOXoxw3HG907WHOg1JYOvLhP756boddFxpA==`. sha256 des fichiers livrés : `pdf.min.js` 3a88402882cfa3e7e72c2c9b5149f52f0f88baf1c5b62aa11a41abdbc2072440, `pdf.worker.min.js` 1e64c8240e54735ec5913b37acd5134747799cb8c6bb3777c70adbc01232d2aa.
- Servi par le site lui-même : la CSP (`default-src 'self'`) ne change pas ; `isEvalSupported` est coupé, la CSP interdit eval. Polices standard de PDF.js non livrées : la section de paiement (Helvetica) s'affiche dans la police sans empattement de l'appareil, à l'écran seulement.
- Mise à jour : nouvelle version dans un nouveau dossier, constante `OffreControleur::PDFJS` et import de `public/js/apercu-pdf.js`, empreintes notées ici.

## Adresses (sous-chantier 18)

- `.env` de production : `ADRESSES=swisstopo`. Sans cette ligne, le registre factice répond : aucune suggestion, aucune vérification, la saisie marche quand même.
- Le serveur doit pouvoir joindre `https://api3.geo.admin.ch` en HTTPS sortant (délai de 3 secondes ; au-delà, l'écran continue sans suggestions).
- Le répertoire des NPA (`src/Adresse/localites.php`) est copié de swisstopo. Le refaire avant une mise en production, il change quelques fois par an : la marche à suivre est en tête de `outils/localites.php`.

## Registre du commerce (onboarding, lot 15)

- `.env` du test et de la production : `REGISTRE_COMMERCE=lindas`. Sans cette ligne, le registre factice répond (quatre entreprises d'exemple) : la saisie à la main reste possible.
- Le serveur doit pouvoir joindre `https://lindas.admin.ch/query` en HTTPS sortant (délai de 3 secondes ; au-delà, l'écran ouvre la saisie à la main).
- Règles d'usage de LINDAS : un User-Agent qui nomme l'application (`Entreprise\RegistreCommerce::USER_AGENT`), 20 recherches par minute et par session au plus. Ne jamais copier le registre en série.
- Migration `Version20261201120001` : `registre_le`, et `tva_pour_dix_mille` NULL. Retour arrière : `down()` remet les taux NULL à 810 avant que l'ancienne version ne les lise.
- La migration 10 (`Version20261113000002`) est additive. Contrôle de compatibilité fait en local le 2026-11-13 : la version 5de18b4 passe ses 345 tests sur la base migrée.

## QR-facture (sous-chantier 18, lot 6b)

- Extension PHP **bcmath** exigée par sprain/swiss-qr-bill (références RF et QR). En local : `apt install php8.5-bcmath`. Sur le serveur Cloud d'Infomaniak : à activer et à prouver (`php -m | grep bcmath`) avant la première mise en production. Sans elle, `composer install` refuse de s'installer.
- GD n'est pas exigée : le code est dessiné en SVG par bacon/bacon-qr-code.
- Dépendances ajoutées : sprain/swiss-qr-bill 5.3.1, qui tire symfony/validator et symfony/intl, retenus en 7.4 comme le reste de Symfony (composer prenait la 8.1).
- La section de paiement du PDF est en Helvetica, police de base du PDF, sans fichier à installer. Elle ne connaît que les caractères d'Europe de l'Ouest (Windows-1252) : un nom avec un caractère hors de cette table s'y affiche mal, le code QR reste juste.

## Second facteur des comptes d'équipe (chantier du 2026-12-02)

Le même code et les mêmes réglages sur le test et en production (Xavier, 02.12). Une seule différence : la clé de chaque site.

- **Clé du site, une fois par site.** Sur le serveur, dans le dossier du site : `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`, puis la ligne `SECOND_FACTEUR_CLE=<le résultat>` dans le `.env`. Elle chiffre la clé du téléphone de chaque compte et signe les codes de secours. **Ne jamais la changer** : changée, plus aucune clé ne se lit et chaque compte d'équipe doit être remis à zéro (`bin/second-facteur <courriel> reinitialiser`). La garder aussi dans le gestionnaire de mots de passe.
- **Contact des courriels du second facteur.** `CONTACT_ALERTE_SECURITE=Xavier` (le texte « prévenez Xavier ») et `CONTACT_ALERTE_COURRIEL=<ton adresse>` : les réponses à ces courriels t'arrivent directement (Reply-To), et tu reçois une copie de chaque blocage après des codes faux. Vide : « un administrateur de Dicta », ni Reply-To ni copie.
- **Codes faux (Xavier, 02.12).** Compte par compte, sur 24 heures : 3 codes faux bloquent 5 minutes, 5 bloquent 15 minutes, 7 une heure, 9 quatre heures, 11 un jour. Un courriel à la personne à chaque palier, copie au contact. Un code juste remet le compte à zéro. Migration `Version20261202180001` (table `second_facteur_echec`, additive).
- **Remise à zéro confirmée (Xavier, 02.12).** Depuis la fiche d'un membre, la remise à zéro part en demande par courriel ; la personne confirme dans l'heure. Migration `Version20261202200001` (table `second_facteur_remise`, additive). Sans courriel joignable : `bin/second-facteur <courriel> reinitialiser`, directe.
- **Migration `Version20261202120001`** : additive. Elle pose l'interrupteur **coupé** : après le déploiement, tout marche comme avant, le bandeau rouge de l'administration le rappelle.
- **Ordre au déploiement** : (1) migration ; (2) `bin/second-facteur --tous etat` ; (3) dispenser les comptes de recette inventés, un par un (`bin/second-facteur <courriel> dispenser`) ; (4) `bin/second-facteur --tous allumer` (il ferme les sessions d'équipe non dispensées ouvertes pendant la coupure) ; (5) se connecter avec son propre compte d'équipe : l'installation s'ouvre. Garder les 10 codes de secours hors du téléphone.
- **Recette de production, quatre gestes** : installer sur son compte ; se reconnecter avec un code ; entrer une fois avec un code de secours ; couper puis rallumer l'interrupteur. Contrôler aussi l'heure du serveur (`date -u`) : à plus de 30 secondes d'écart, les codes sont refusés.

Requêtes pour phpMyAdmin, si la commande n'est pas joignable :

```sql
UPDATE interrupteur SET allume = 0, change_le = UTC_TIMESTAMP() WHERE nom = 'second_facteur'; -- couper pour tous
UPDATE interrupteur SET allume = 1, change_le = UTC_TIMESTAMP() WHERE nom = 'second_facteur'; -- rallumer
UPDATE artisan SET second_facteur_dispense = 1 WHERE courriel = 'compte@exemple.ch';      -- dispenser un compte
SELECT courriel FROM artisan WHERE second_facteur_dispense = 1;                           -- relire les dispenses
```

Coupé ou rallumé par SQL, l'effet vaut à la connexion suivante, sans déploiement. Rallumé par SQL, les sessions ouvertes pendant la coupure restent ouvertes : préférer la commande, qui les ferme.

## Site de vente et essai sans compte (chantier du 2026-11-27)

- Migrations `Version20261203120001` (tables `essai_site` et `essai_site_courriel`) et `Version20261203120002` (table `contact_site`) : additives, trois tables neuves que l'ancienne version ignore. `down()` les retire.
- **Ordre** : migrations, puis bascule, comme `outils/deployer-test.sh` le fait. Le code neuf sans ses tables échoue à chaque dictée (`FileTraitement` lit `essai_site`).
- **Retour arrière** (ancien code sur la base migrée) : l'ancien cron rédigerait les dictées de visiteur qui attendent leur métier (appels payés pour rien), et l'ancien `LiensAcces` prendrait un lien `demo_site` pour un lien de mot de passe. Avant de revenir en arrière : `DELETE FROM jeton_acces WHERE motif = 'demo_site'`, et `UPDATE enregistrement SET statut = 'echec' WHERE statut = 'transcrit' AND uuid IN (SELECT uuid FROM essai_site WHERE metier_le IS NULL)`.
- `config/metiers-site.json` et `templates/presentation.html.twig` sont écrits par `docs/plans/2026-11-27_site-vente/_controle/integrer.py` : les commiter avec le code. Sans le fichier des métiers, la page de vente reste servie, sans ses adresses par métier.
- `public/.htaccess` : `mp4` ajouté aux extensions servies (la vidéo de la page, `public/video`). `public/index.php` porte la même liste pour le serveur local.
- Réglage facultatif : `EMPREINTES_CLE` (clé des empreintes d'adresse IP de l'essai). Sans lui : la clé du second facteur, sinon le mot de passe de la base.
- `bin/supprimer-demos` (cron de nuit, inchangé au crontab) efface aussi les essais du site dont le compte de visiteur est parti.
- Les courriels de l'essai (offre en PDF, question, démonstration réservée) passent par la messagerie du site : redirigés sur le test. L'offre part avec une pièce jointe (`MessageriePieces`).
- `config/courriels-jetables.txt` : la liste des domaines d'adresses jetables refusées (projet public `disposable-email-domains`, domaine public CC0, 10 520 domaines relevés le 2026-12-03). À commiter avec le code. Mise à jour : remplacer le fichier par `disposable_email_blocklist.conf` du dépôt GitHub du même nom, vérifier qu'il ne porte que des domaines (`grep -cvE '^[a-z0-9.-]+$'` rend 0), rejouer `EssaiSiteTest`. Fichier absent : aucune adresse n'est refusée, le site sert.
- Le compte gratuit d'un visiteur ne se crée que par le lien du courriel de son offre (`/d/{jeton}`, motif `demo_site`) : sur le test, ce courriel est redirigé vers Xavier, c'est donc lui qui tient le lien de tout essai.
- À prouver sur le test : la dictée depuis Safari sur iPhone (`audio/mp4`), l'aperçu du PDF (`pdfjs`) dans la fenêtre, le délai d'une vraie transcription.

## Acceptation des conditions générales (chantier du 2026-11-20)

- Migration `Version20261206120001` : additive, deux colonnes de `artisan` (`conditions_version`, `conditions_acceptees_le`), NULL par défaut, que l'ancienne version ignore. Retour arrière : `down()` les retire (joué puis rejoué en local le 2026-12-04).
- Un compte créé avant cette migration garde les deux colonnes vides.
- **Réglage à ouvrir par Xavier** : `PAGES_JURIDIQUES=publiees` dans le `.env` du site. Sans lui, les trois adresses ne montrent que leur titre et « En cours de rédaction. », et la phrase de l'écran de création du compte renvoie à des pages vides.
- Tout changement de `templates/juridique/conditions.html.twig` demande une nouvelle `ConditionsGenerales::VERSION`, la même date dans le bloc `version` du gabarit, et son empreinte dans `ConditionsGeneralesTest` : le test est rouge sinon.

## Parcours d'achat (chantier du 2026-12-06)

- Migrations `Version20261206100001` (table `abonnement` ; sur `artisan`, les dates des rappels, de l'avis et de la fenêtre après l'offre) et `Version20261206170001` (case « Rappels de fin d'offres gratuites », cochée par défaut) : additives, l'ancienne version les ignore. **Retour arrière** : l'ancien code ne lit pas la table `abonnement` ; un abonné au plafond de ses offres gratuites voit sa dictée refusée, ses offres restent corrigeables et envoyables.
- Réglage `VENTE_IDE` dans `partage/.env` : le numéro IDE du créancier, au pied de la facture d'un prélèvement (registre D-0240). Vide : la facture s'en passe.
- Réglages `VENTE_IBAN`, `VENTE_CREANCIER`, `VENTE_RUE`, `VENTE_NPA`, `VENTE_LOCALITE` dans `partage/.env` : sans eux, la vente reste fermée, la fenêtre d'abonnement propose un appel et aucun rappel de fin d'offres gratuites ne part ni n'est noté. Les remplir ouvre la vente : seulement sur l'accord de Xavier.
- Sixième ligne de cron : `bin/rappeler-gratuits` toutes les dix minutes, posée par `outils/deployer-test.sh` et `outils/deployer-production.sh` (garde `test -f`) ; détail dans la section du site de test.

## Paiement par Payrexx (chantier du 2026-11-23)

Le chantier : `docs/plans/2026-11-23_paiement-payrexx/` (SPEC, PLAN, ESSAI). Fermé tant que `PAYREXX_MODE` est vide : la
vente reste à la QR-facture (`VENTE_*`) ou à l'appel.

- Migration `Version20261208090001` : colonnes de l'abonnement et du compte, tables `payrexx_evenement` et
  `alerte_payrexx`, interrupteur `payrexx_panne` (éteint).
- Route `/payrexx/webhook` (droit SERVICE, voir `docs/SECURITE.md`) : 404 sans `PAYREXX_CLE`.
- La règle CSP `form-action` laisse aller vers `https://*.payrexx.com` (`src/Http/Noyau.php`, `public/.htaccess`).
- Alertes à l'adresse de contact (`COURRIELS_REPONSE_A`), une par sorte et par heure.

### Site de test

`PAYREXX_MODE=test` (compte Payrexx en mode test) ou `simule` (sans Payrexx), `PAYREXX_PREFIXE=test`, et pour l'essai C3
`PAYREXX_INTERVALLE_TEST=P1D`. Les lignes viennent de `~/.offregen-test-payrexx`, écrit par Xavier.

### Ouvrir Payrexx en production (2 heures au plus)

1. Essai A1 à C10 d'`ESSAI.md` passé sur le test ; écarts corrigés.
2. Sur le serveur de test : `php-8.5 bin/payrexx resilier-essais`, puis `--oui` (le compte est encore en mode test).
3. Chez Payrexx : passer le compte en Live ; webhook vers `https://dicta.ch/payrexx/webhook`, format JSON (le format « Normal » envoie un formulaire),
   limité à la clé d'API de production ; noter sa clé de signature.
4. `.env` de production : `PAYREXX_INSTANCE`, `PAYREXX_CLE`, `PAYREXX_WEBHOOK_CLE` (clé de signature du
   webhook, 64 caractères : Payrexx ne signe pas avec la clé d'API, essai du 8 décembre),
   `PAYREXX_MODE=live`, `PAYREXX_PREFIXE=dicta`, `PAYREXX_RETOUR_URL=https://dicta.ch/`. Jamais `PAYREXX_INTERVALLE_TEST`.
   Pour la facture jointe aux courriels de l'abonnement (registre D-0268) : `VENTE_CREANCIER`, `VENTE_RUE`, `VENTE_NPA`,
   `VENTE_LOCALITE` et `VENTE_IDE`. Contrôle : une facture téléchargée dans « Réglages, Abonnement » porte le créancier
   et son adresse.
   Chez Payrexx, « Einstellungen, Benachrichtigungen » : la confirmation de paiement au client se décoche (case « Kunde »)
   si le courriel de Dicta suffit ; « Belastung fehlgeschlagen » aussi, Dicta envoie « Paiement refusé ». Choix de Xavier.
5. Déploiement par `outils/deployer-production.sh` (migration jouée), sur accord de Xavier.
6. Contrôle : `php-8.5 bin/payrexx verifier` ; un abonnement réel de Xavier à CHF 39, puis « Rembourser » depuis la
   fiche du compte dans l'administration ; `php-8.5 bin/payrexx webhooks 5` montre les webhooks (« authorized » puis
   « confirmed »), la fiche le paiement et le remboursement, l'écran Abonnement le moyen enregistré.
7. Prélèvements par Dicta (registre D-0399) : `crontab -l` montre la ligne `bin/prelever` de la production (posée par le
   script de déploiement, chaque minute, registre D-0418). Une échéance ne se prélève qu'une fois (table `prelevement`).
8. Avant le passage en Live, le site de test sort du compte de production : second compte de test chez Payrexx (clés
   dans le `.env` du test), sinon `PAYREXX_*` retiré du `.env` du test (paiement fermé), au choix de Xavier.

## IA d'Infomaniak (relevé du 2026-11-14)

- Le numéro de produit des deux réglages (`TRANSCRIPTION_PRODUIT` et le milieu de `EXTRACTION_URL`) est le `product_id` rendu par `GET https://api.infomaniak.com/1/ai` avec le jeton. Le numéro à six chiffres affiché dans le Manager est un autre identifiant : l'API le refuse (403).
- Un seul jeton sert aux deux réglages (`TRANSCRIPTION_CLE`, `EXTRACTION_CLE`).
- `Qwen/Qwen3.8-27B-FP8` est marqué `coming_soon` et bêta dans `GET /1/ai/models`, mais il répond. Seul modèle de langage `ready` le 2026-11-14 : `mistralai/Ministral-3-14B-Instruct-2512`. À relire avant la mise en production.
- `reasoning_effort: none` est respecté par Qwen chez Infomaniak (0 jeton de raisonnement). Sans lui, le modèle raisonne avant de répondre.
- Un lot de transcription inconnu rend 403 `access_result_forbidden`, et non 404 comme le serveur local : le code traite les deux comme un lot perdu (audio renvoyé).
- Contrôle après chaque changement du `.env` : `php bin/verifier-ia` (n'envoie ni audio ni texte), puis un import réel d'une dictée fictive.

## Contrôles en production

Aucun envoi de courriel, aucune écriture de données métier, aucun script à effet de bord.

- **`GET /sante`** rend `{"commit":"<sha>","base":"ok","migrations":"ok"}`, sans autre information. Il prouve la bonne version, la base joignable et les migrations connues de cette version jouées. Une base plus récente que le code reste `ok`, sinon le retour arrière serait toujours rouge.
- **Sonde d'exposition avec ses témoins :** chemins interdits, règles de refus actives, HTTPS, en-têtes.
- **Page témoin propre au projet :** `(à préciser)`.
- **`ALERTES_A` rempli** dans le `.env` de production, avant le premier artisan : sans lui, la veille des dictées et les refus d'Infomaniak ne préviennent personne.

## À prouver sur le vrai hébergement

Ce protocole n'est réputé en place qu'après ces essais sur l'environnement de test :

- [ ] Le journal du job de test montre qu'aucun secret de production ne lui est fourni.
- [ ] La commande forcée de la clé SSH de production refuse toute autre commande.
- [ ] La racine web suit le lien `current/public`. Sinon, adapter l'étape 6.
- [ ] GitHub Actions joint le serveur en SSH par clé.
- [ ] L'utilisateur de structure se connecte depuis le serveur pendant le déploiement.
- [ ] La sonde est verte avec ses témoins, puis rouge après retrait volontaire du `.htaccess`.
- [ ] Une mise en production volontairement cassée déclenche bien le retour arrière.
- [ ] Une migration volontairement incompatible est bloquée par le contrôle de compatibilité.
- [ ] Une sauvegarde est restaurée et chronométrée sur un environnement temporaire.
