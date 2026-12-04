# Lancement de Dicta, soir du 4 décembre 2026

Source : message dicté de Xavier, 04.12 vers 18 h. Constats de Claude relevés le même jour sur `origin/chantier-voix-offre` et sur le site de test.
Suivi Origin : projet 44, tâche 458, sous-tâche 459 « Porte 1 : production ».

## But

Le site public en ligne ce soir sur le domaine de production, indexable, avec l'essai sans compte et les comptes gratuits. Payrexx refuse d'ouvrir un compte tant qu'aucun site officiel n'est en ligne : le site passe avant le paiement.

## Décisions de Xavier (04.12)

| # | Sujet | Décision | Constat ou suite |
|---|---|---|---|
| 1 | Site de production | Xavier le crée chez Infomaniak (« je crois qu'il est déjà créé ») | À confirmer, avec la liste de l'étape 1 |
| 2 | Sauvegarde | Reportée, même système qu'Addiction Jura | Entorse E1 |
| 3 | Pages juridiques | Xavier doit encore les regarder ; à défaut, une mention « elles arrivent » | Avis de Claude : mention seule refusée pour les mentions légales et la protection des données (lot D) |
| 4 | Acceptation des conditions | À ajouter | Lot D |
| 5 | Relecture de sécurité | Claude la fait | Lot F, passe réduite ce soir (E8) |
| 6 | Essai sans compte, Safari iPhone | Essayé par Xavier, marche ; le correcteur des localités écrit « Porrentruy » | Clos |
| 7 | Zoom de Safari | Aucun zoom quand on touche un champ, sur toutes les pages | Lot C |
| 8 | Page d'arrivée (connexion, création du compte gratuit) | Une version ordinateur en plus de la version téléphone | Lot E, page exacte à confirmer |
| 9 | Vidéo | Cachée tant que la définitive manque | Lot C |
| 10 | « hors TVA » | Voulu sur la page de vente | Déjà présent : `templates/presentation.html.twig:82`, 3 fois sur la page servie par le test. Rien à faire |
| 11 | Page `/relecture` | À retirer | Lot B. `public/relecture-textes` (143 fichiers) serait servi en production |
| 12 | Indexation | À corriger | Lot C. `noindex` écrit en dur dans 4 gabarits, ni `robots.txt` ni plan du site |
| 13 | Purge de l'audio | Reportée, « une autre plateforme » | À préciser ; les textes disent ce qui est vrai (E7) |
| 14 | Secours de la transcription | Lancement sans | Entorse E6 |

## Entorses au protocole, décidées le 04.12 (à reporter dans les décisions du roadmap)

- E1. Aucune sauvegarde à l'ouverture. Borne proposée par Claude, à confirmer : sauvegarde restaurée avant l'envoi du lien au premier artisan, le 11.12 au plus tard.
- E2. Le statut `controles-test-verts` n'existe pas. Ce soir, trois contrôles le remplacent : le commit est sur `main`, le workflow « Contrôles » est vert sur ce commit, `/sante` du test rend ce commit.
- E3. Ni maintenance ni retour arrière au premier déploiement : aucune version précédente, base vide. À écrire avant le deuxième.
- E4. Neuf essais « À prouver » : le premier déploiement prouve la racine web sur `current/public`, la connexion par clé, l'utilisateur de structure et la sonde verte. Les cinq autres suivent.
- E5. La recette regroupée n'est pas jouée. L'accord de Xavier pour fusionner la PR #3 vaut acceptation de ce que sert le test.
- E6. Aucun secours si la file Whisper d'Infomaniak se bouche (25.11 et 01.12).
- E7. Purge de l'audio éteinte : la page de protection des données et les textes d'accueil disent que l'audio est gardé.
- E8. Relecture de sécurité réduite ce soir : sonde d'exposition, secrets, pages publiques, essai sans compte. La relecture complète de `docs/SECURITE.md` (45 cases vides) suit.
- E9. Si Xavier le décide : accès SSH de Claude à la production pendant l'installation seulement, retiré avant l'ouverture au public (question 2).

## Étapes

1. **Xavier, Infomaniak.** Hébergement du domaine en PHP 8.5 avec bcmath ; certificat TLS actif (le `.htaccess` impose HTTPS dès le premier déploiement) ; base MariaDB dédiée avec deux utilisateurs (données ; structure) ; utilisateur SSH limité à cet hébergement ; boîte d'envoi et son mot de passe SMTP ; jeton IA distinct de celui du test ; adresse des alertes. Aucun secret dans un chat.
2. **Lots de code, en parallèle** (tableau ci-dessous), chacun dans sa copie, poussé sur `chantier-voix-offre`, déployé sur le test avec l'accord de Xavier.
3. **Gel du code** à l'heure que Xavier fixe : après elle, seuls les lots de ce document se poussent.
4. **Recette de Xavier sur le test**, téléphone et ordinateur : accueil sans vidéo, aucun zoom, essai sans compte, création du compte gratuit avec les conditions, trois pages juridiques.
5. **Fusion de la PR #3 dans `main`**, sur accord de Xavier ; le test est redéployé sur ce commit.
6. **Installation de la production** : même disposition que le test (`releases/<commit>`, `current`, `partage/.env`), cron, ffmpeg à jour, migrations, sonde d'exposition verte, `/sante` égal au commit.
7. **Ouverture** : `INDEXABLE=1` dans le `.env` de production, `robots.txt` et plan du site servis, domaine déclaré par Xavier dans la Search Console.
8. **Dans la semaine** : sauvegarde et restauration, workflow « Mettre en production » complet, cinq essais restants, relecture de sécurité complète, Payrexx, fiduciaire, vidéo définitive, juriste.

## Lots

| Lot | Contenu | Où | Dépend de |
|---|---|---|---|
| A | Installation de la production : script de déploiement paramétré d'après `outils/deployer-test.sh`, `.env`, cron, ffmpeg, sonde | Ce chat, copie `~/offreGen-lancement` | Étape 1, question 2 |
| B | Retrait de `/relecture` : route, contrôleur, `public/relecture-textes`, `relecture/`, tests | Ce chat | Rien |
| C | Page de vente : vidéo cachée, champs à 16 px au moins (zoom), indexation par réglage (`INDEXABLE`), `robots.txt`, plan du site | Chat du site de vente (`~/offreGen-vente-code`) : `presentation.html.twig` est écrit par `integrer.py` | Rien |
| D | Juridique : mentions légales et protection des données vraies et complètes, conditions de l'essai gratuit, acceptation enregistrée (date, migration additive), phrase « ni conservées » de `config/textes-onboarding.json` | Chat des pages juridiques (`~/offreGen-cgv`, 13 fichiers modifiés le 04.12, non commités) | Réponses de Xavier |
| E | Version ordinateur de la page d'arrivée, maquette d'abord | Nouveau chat | Question 5. Ne bloque pas l'ouverture |
| F | Relecture de sécurité réduite | Ce chat, après le gel | Lots B à D poussés |

Réglage commun aux lots A et C : `INDEXABLE=1` dans le `.env`. Absent ou autre valeur : `noindex` partout et `robots.txt` fermé (cas du test). Les pages de l'application restent en `noindex` dans tous les cas.

## Questions ouvertes pour Xavier

1. Le domaine : `dicta.ch` pour le site de vente et l'application ?
2. SSH de production : (A) la règle écrite, clé dans les secrets GitHub, workflow lancé par Xavier ; (B) accès de Claude le temps de l'installation, base vide, retiré avant l'ouverture.
3. Accord pour fusionner la PR #3 dans `main` après la recette de l'étape 4.
4. Heure du gel du code.
5. La « page d'arrivée » : `/connexion`, la page du lien reçu par courriel (`/d/<jeton>`), ou les deux ?
6. Audio : que dit la page de protection des données sur sa durée de garde, tant que la purge est éteinte ?
7. Borne de la sauvegarde (E1) : le 11.12 ?

## État des lots

- 04.12, lot B : retrait fait dans `~/offreGen-retrait-relecture` (sur `bf3b959`, rien de commité), relu par Claude : 147 fichiers supprimés, 3 modifiés, suite complète rejouée (2057 tests verts), analyse statique sans erreur. Attend l'accord de Xavier pour commiter, pousser et déployer sur le test. Le roadmap (ligne « Relecture des textes par un correcteur », Origin 622) reste à mettre à jour.
- 04.12, lot A : brouillon `outils/deployer-production.sh` dans `~/offreGen-lancement`, syntaxe vérifiée, jamais lancé. Attend les questions 1 et 2.

## Décisions de Xavier, 04.12, second message

- Outil de relecture : retiré partout, « le correcteur sera pas là ». Commit `d4e5a22`.
- Zones d'exclusion : « il faut pouvoir avoir des zones d'exclusion qui ne sont pas envoyées en prod ». Fait par `outils/exclus-production.txt`, lu dans le commit mis en production. Le refus d'un commit qui porte l'outil de relecture reste.
- Sauvegarde : « il ne faut pas mettre une pression comme ça ». Filet dit par Xavier, non vérifié par Claude : sauvegarde quotidienne de la base par Infomaniak, gardée 7 jours. La sauvegarde propre est prévue la semaine du 07.12 ou du 14.12. Le script rappelle E1 sans bloquer ; la borne du 11.12 proposée par Claude tombe.
- Domaine : `dicta.ch` pour le site de vente et l'application.
- Questions encore ouvertes : 2 (voie A ou B, expliquée à Xavier), 3 (accord de fusion de la PR #3), 4 (heure du gel).
- 04.12, lot B, suite : `d4e5a22` poussé sur `chantier-voix-offre` et déployé sur le test (accord lu dans « je veux que ça pousse »). Sonde verte, `/sante` rend `d4e5a22`, `/relecture` et `/relecture-textes/kit.js` répondent 404. Lot B clos. Reste à Xavier : fermer la tâche Origin 622 ; `RELECTURE_TEXTES=1` reste dans le `.env` du test, sans effet.

## Décisions de Xavier, 04.12, troisième et quatrième messages

- Constat de Claude : `sites/dicta.ch` est sur l'hébergement du test, même utilisateur ; la clé du test y lit et y écrit. La question 2 (voie A ou B) tombe.
- Règle d'accès acceptée (« je suis d'accord avec la règle numéro 1 ») : Claude installe ce soir avec la clé du test, base vide ; ensuite il ne touche `sites/dicta.ch` que par `outils/deployer-production.sh`, sur accord à chaque fois, sans lire les données ; « tu peux accéder à des données anonymisées, on va dire, si je te le demande ». Le déménagement du test rétablira la règle stricte.
- Entorse E10 : test et production sous le même utilisateur, acceptée « pour l'instant, histoire de pouvoir ouvrir le système » ; le test déménagera ensuite.
- Tâches planifiées communes : le filtre par nom de commande de `outils/deployer-test.sh` aurait effacé celles de la production. Corrigé dans les deux scripts (filtre par dossier de site), accord de Xavier pour pousser.
- IA et boîte d'envoi : celles du test (« tu peux tout reprendre »).
- Accès à la base : Xavier crée la base et ses deux utilisateurs, puis remplit `C:\Users\xavie\.offregen-production-secrets.txt` ; Claude copie sans afficher.
- Statistiques : Xavier veut savoir ce que le test consomme et ce que la production consomme. Constat (lu dans le code, écran non ouvert ce jour) : chaque site a sa base, donc son journal `dictee_etape` (durée, modèle, jetons envoyés et reçus par étape), montré par `/admin/dictees` et son export CSV. Les deux consommations sont séparées de fait. Manquent : une vue côte à côte et la conversion en centimes.

## Installation, état au 04.12 à 18 h 50

- Sur le serveur, `sites/dicta.ch` : `releases/`, `partage/` (700), `partage/.env` (600) bâti sur celui du test. Changés : `APP_ENV=prod`, `APP_URL=https://dicta.ch`, redirection des courriels vidée, `RELECTURE_TEXTES` retiré, `INDEXABLE=0`, `SECOND_FACTEUR_CLE` neuve, accès à la base vidés (ils attendent le fichier de Xavier). PHP 8.5.12 et bcmath présents.
- Version d'attente `releases/attente` (la page par défaut d'Infomaniak, recopiée), `current` et `public -> current/public` posés : Xavier peut régler la racine web sur `sites/dicta.ch/public`. Tant qu'elle reste sur `sites/dicta.ch`, `partage/` est sous la racine web, protégé par ses seuls droits.
- ffmpeg : celui du test, 7.0.2 d'août 2024, « à remplacer avant la production » (`docs/DEPLOIEMENT.md`). Non remplacé à cette heure.
- Reste : accès à la base et `partage/.env.structure`, racine web et certificat (Xavier), fusion dans `main`, premier `outils/deployer-production.sh`, compte administrateur, second facteur.

## Premier déploiement de production, 04.12 à 19 h 30

Accords de Xavier : « tu peux verser dans main », « tu peux faire ces éléments comme tu as dit » (fusion de la PR #3, redéploiement du test, premier déploiement de production).

- Vidéo cachée (`131d4dd`) : commentaire Twig posé par le générateur (`integrer.py`, `cacher_video`), `public/video` exclu de la production. Suite complète : 2057 tests verts.
- Test redéployé sur `131d4dd`, sonde verte ; ses 5 tâches planifiées sont restées (correctif du filtre prouvé sur la vraie table).
- PR #3 fusionnée dans `main` par un commit de fusion (`0e90fb1`). Les prochains commits de `chantier-voix-offre` demandent une nouvelle PR.
- Production : `outils/deployer-production.sh 131d4dd` vert au premier passage. 59 migrations jouées sur la base vide, IA joignable, sonde d'exposition verte sur `https://dicta.ch`, `/sante` rend `131d4dd`, 5 tâches planifiées par site. Mots de passe de la base changés par Xavier dans les deux `.env` du serveur, connexions essayées.
- Prouvés par ce passage (essais « À prouver ») : la racine web suit `current/public`, l'utilisateur de structure joue les migrations, la sonde est verte avec ses témoins.
- À partir de ce passage, Claude ne touche `sites/dicta.ch` que par le script, sur accord de Xavier.

Reste avant d'ouvrir l'indexation : compte administrateur de Xavier et second facteur ; `INDEXABLE` n'est lu par aucun code (`noindex` en dur, ni `robots.txt` ni plan du site) ; zoom de Safari ; pages juridiques (lot D, autre chat) ; relecture de sécurité réduite ; ffmpeg 7.0.2 à remplacer ; recette de Xavier sur `dicta.ch`, téléphone et ordinateur.

## État au 04.12 à 22 h 30, note de reprise

**Production** (`dicta.ch`) : sert `29b6aa9` depuis 21 h 25, sonde verte (PR #4 fusionnée, `f79518e`). Depuis le premier passage : « Créer et ranger » corrige la ligne et la valide ; un produit créé depuis l'offre se propose à l'ajout sans rechargement ; « Mettre aussi ce nom au catalogue ? » (migration `Version20261204200001`) ; pages juridiques « En cours de rédaction. » ; indexation par réglage, fermée (`INDEXABLE=0`), `robots.txt` écrit par le déploiement.

**Test** : sert `714e6c1`, suite complète verte (2080 tests avant le dernier commit), sonde verte. En avance sur la production, en attente de l'essai et de l'accord de Xavier :

- essai sans compte : micro muet annoncé après 5 secondes, rien ne part sans voix ; offre sans ligne non comptée ; écran de la limite à deux boutons (variante A) ; consigne du compte en carte anthracite à la place du titre « Gardez vos prix. », « Rien reçu ? » dessous ;
- mise en route : « Passer » ne saute que l'étape en cours ; réglages : « Modification sauvegardée » ;
- offre : « Changer de produit » dans la fiche d'une ligne rangée ; adresse dictée avec la localité en premier rangée dans la fiche du client (cas de l'offre 10 de production) ;
- `310be33`, commit d'un autre chat (contact du site), non relu ici.

Recettes par l'interface jouées par Claude sur le test (Chromium, compte `lancement-claude@exemple.ch`) : catalogue (12 constats), question du nom (9), micro muet, « Passer », « Modification sauvegardée » (12), « Changer de produit » (8), consigne du compte avec les routes de l'essai simulées (12). Non rejoué par l'interface : une vraie dictée jusqu'au courriel, l'adresse dictée dans la fiche du client, l'offre vide et la limite sur le vrai serveur. Rien n'a été vu sur un vrai iPhone.

**Prochain pas** : accord de Xavier, puis nouvelle PR vers `main`, contrôles verts, fusion, `outils/deployer-production.sh` sur le commit que sert le test.

**Décisions en attente de Xavier** : « Passer » depuis une offre ; « Votre compte est prêt » après avoir tout passé ; message de sauvegarde sur la fiche client ; phrase des conditions de l'écran du compte gratuit, fausse tant que les pages juridiques sont en attente ; maquette `MAQUETTE-compte-entreprise.html` (D1 à D11, dans la copie `~/offreGen-maquette-compte` et dans la copie SynologyDrive, non commitée) ; ouverture de l'indexation ; lecture de `dicta.ch/robots.txt` et `/sitemap.xml`.

**Erreurs de Claude ce soir** : mots de passe de la base vus par le chat (fichier créé par Claude, retransmis à l'enregistrement ; changés ensuite par Xavier) ; un commit poussé avec un test d'isolation rouge (`c6428c9`), refusé par le déploiement, corrigé par `29b6aa9`. Depuis : suite complète avant chaque push.

**Tâches Origin créées** : 668 sauvegarde (18.12), 669 déménager le test, 670 statistiques test et production, 671 et 672 (faits sur le test), 673 parcours d'achat au moins de clics. Mesure du tunnel (464, autre chat) : y porter les tentatives muettes, des totaux qui survivent à l'effacement des essais après 30 jours, les envois de courriel et les comptes créés.
