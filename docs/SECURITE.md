# Socle de sécurité

Règles opposables dès le premier jour. Une règle sans objet s'écrit « sans objet » avec sa raison.
Toute entorse se justifie dans les décisions du `PROJECT_ROADMAP.md`. État à tenir à jour : `[ ]` à
faire, `[x]` fait et prouvé par une commande ou une capture citée sur la ligne.

## 1. Exposition
- [ ] La racine web pointe sur `public/`. Code, configuration, dépendances, journaux, sauvegardes et fichiers déposés vivent hors de cette racine.
- [ ] Tout est refusé par défaut. Seul le contrôleur frontal s'exécute. Fichiers cachés et listings refusés.
- [ ] HTTPS forcé, HSTS en production, en-têtes de sécurité et CSP fermée.
- [ ] `.htaccess` et configuration serveur versionnés, jamais modifiés à la main sur le serveur.
- [ ] Erreurs détaillées et mode debug coupés hors du poste de développement.
- [ ] Un environnement de test est protégé dès sa création : authentification en amont, indexation bloquée, courriels bloqués ou redirigés.

- **Webhook de Payrexx** (chantier `2026-11-23_paiement-payrexx`) : `/payrexx/webhook` est la seule route au droit
  `SERVICE` (sans session ni CSRF, test `PayrexxWebhookTest`) ; 404 sans clé ; corps signé (HMAC SHA-256) exigé, 64 Ko au
  plus ; une référence d'un autre site est ignorée ; un webhook rejoué ne compte qu'une fois. La CSP `form-action` ajoute
  `https://*.payrexx.com`, seul site vers lequel un formulaire peut mener. La page simulée (`/payrexx/simule/…`) répond 404
  en production.

## 2. Moindre privilège
- [ ] Base de données : un utilisateur par environnement. L'application n'a que les droits lecture et écriture. Les droits de structure sont réservés à un second utilisateur, utilisé uniquement pendant une migration.
- [ ] Le mot de passe de ce second utilisateur reste dans les secrets du déploiement, jamais sur le serveur.
- [ ] Un compte SSH par environnement, par clé `ed25519`, limité au dossier de cet environnement.
- [ ] Double authentification sur GitHub et sur le compte de l'hébergeur.
- [ ] Rôles applicatifs : refus par défaut, droit vérifié côté serveur à chaque requête.
- [ ] Second facteur des comptes d'équipe (TOTP, chantier du 2026-12-02) : clé du téléphone chiffrée en base par `SECOND_FACTEUR_CLE`, propre à chaque site, hors du dépôt. L'interrupteur général et les dispenses vivent dans la base : qui écrit dans la base peut couper le second facteur (risque accepté le 02.12, il lit déjà toutes les données). Le bandeau rouge de l'administration et la marque « Dispensé du code » les montrent.
- [ ] Claude suit la règle « Production » du projet (mémoire `feedback`).

## 3. Permissions du dépôt et de la CI
Sur un dépôt privé, GitHub Free n'offre ni branche protégée ni secret par environnement : il faut au moins Pro. Une exception s'écrit dans les décisions du roadmap.
- [ ] GitHub Free, sans branche protégée (décision de Xavier du 2026-11-06, entorse au roadmap) : la mise en production refuse tout commit sans `controles-test-verts`, et Claude ne pousse plus directement sur `main` après le premier commit.
- [ ] Chaque workflow déclare `permissions:` au minimum (par défaut `contents: read`).
- [ ] Actions tierces épinglées par SHA complet et vérifiées sur leur dépôt d'origine.
- [ ] Sans secret par environnement : seul le job de mise en production cite les secrets de production. Il reçoit une version construite par un job sans secret, n'installe aucune dépendance et n'exécute que le script de déploiement.
- [ ] La clé SSH de production est limitée par une commande forcée au seul script de déploiement (à prouver sur Infomaniak).
- [ ] Aucun secret dans le code, l'historique, une URL ou les journaux. `.env` et `*.local.*` ignorés par git.

## 4. Dépendances
- [ ] Fichier de verrouillage versionné. La CI et le déploiement installent strictement ce fichier (`composer install`, `npm ci`).
- [ ] Scripts d'installation et plugins bloqués, sauf liste blanche écrite (`allow-plugins`, `ignore-scripts`).
- [ ] Audit des dépendances en CI (`composer audit`, `npm audit`) : une faille haute ou critique bloque.
- [ ] Le même audit tourne chaque jour par une tâche planifiée, hors de toute PR, et alerte Xavier : un avis publié pendant une période sans activité sur le dépôt est vu le jour même.
- [ ] Chaque dépendance ajoutée se justifie en une ligne. Une mise à jour passe par une PR.

## 5. Données multi-clients
Sans objet seulement pour une application à client unique, avec la raison écrite ici.
- [ ] Chaque ligne métier porte l'identifiant du client. Le filtre s'applique dans une couche unique, et un accès sans client refuse.
- [ ] Un test automatique prouve, route par route, que le client A n'atteint aucune donnée du client B, y compris les fichiers et les exports.
- [ ] Journal des connexions et journal des modifications, séparés et exportables.
- [ ] Données sensibles chiffrées au repos quand elles le justifient. Clés hors de la base.
- [ ] Sauvegardes chiffrées, sur un support hors de l'hébergement, restauration testée et chronométrée.
- [ ] Données réelles uniquement en production. Le développement et le test utilisent des données fictives. Exception : le banc de mesure du chantier « de la voix à l'offre » (entorse du 2026-11-07 au roadmap), aux conditions écrites dans `docs/plans/2026-11-07_voix-offre/SPEC.md`.
- [ ] Fichiers audio importés : type vérifié sur le contenu et non sur le nom, taille plafonnée, stockés hors de `public/`, supprimés selon une durée de conservation écrite.
- [x] PDF d'offre sortis de Dicta (chantier 2026-12-05_audit-ux) : chaque PDF partagé, téléchargé ou accepté est gardé en base (`offre_version`, `offre_version_pdf`), comme celui d'une facture émise. Lu seulement par son artisan (routes testées une à une), jamais réécrit, effacé avec l'offre et avec le compte (clés étrangères en cascade), couvert par la sauvegarde de la base. Gardé aussi longtemps que l'offre : durée à écrire dans la politique de confidentialité (Origin 463).
- [x] Dictée à l'abri dans le navigateur (sous-chantier 27, 2026-11-18) : l'audio d'une dictée est gardé en clair dans le stockage du navigateur (IndexedDB) du téléphone, jusqu'à ce que son offre soit prête, puis effacé. Rangé sous le compte qui l'a faite : un autre compte sur le même appareil ne le voit pas (test cliqué). Limites connues : quiconque tient le téléphone déverrouillé peut le lire avec les outils du navigateur ; la déconnexion ne l'efface pas (une dictée non envoyée serait perdue) ; Safari peut effacer ce stockage après 7 jours sans visite. À écrire dans la politique de confidentialité.
- [x] Liens d'accès par courriel : jeton de 256 bits, seule son empreinte SHA-256 est en base, une heure (oubli) ou 7 jours (accès), un seul usage, 3 demandes par heure et par compte, même réponse que le compte existe ou non, courriel parti après la réponse. Changer le mot de passe ferme les sessions des autres appareils et les liens encore ouverts (`tests/Compte/LiensAccesTest.php`). Le jeton est dans l'adresse de la page : il passe dans le journal d'accès du serveur web, d'où la durée courte et l'usage unique.

- [ ] Essai sans compte de la page de vente (chantier `2026-11-27_site-vente`, 2026-12-03 ; en test local, pas encore déployé) : un visiteur sans session dicte, reçoit une offre par courriel. Son compte gratuit ne se crée que par le lien de ce courriel (Xavier, 2026-12-03) : aucune route ne le crée depuis la fenêtre, l'adresse du compte est celle qui a reçu le lien (l'écran du lien ne la laisse pas changer, le serveur ne lit pas le champ), et un lien encore bon a toujours été envoyé à l'adresse notée (émission sous verrou de la ligne du compte, liens fermés dans la transaction qui change l'adresse ; `testUnLienNeVautQuePourLAdresseQuiLARecu`, `testUnEnvoiDepasseParUneAdresseCorrigeeNePartPas`). Les adresses jetables connues sont refusées (`AdressesJetables`, `config/courriels-jetables.txt`) : un filtre, pas une preuve ; les alias d'une même boîte passent. Son navigateur est désigné par un témoin tiré au sort (256 bits, `HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS), dont la base ne garde que l'empreinte SHA-256. Aucune route ne reçoit de numéro d'essai, de compte, d'offre ou d'enregistrement : chaque lecture et chaque écriture visent le dernier essai du témoin, sous la `Portee` de son compte de visiteur (`tests/Http/EssaiSiteTest.php` : deux navigateurs, lignes et PDF). Tout POST passe par le contrôle CSRF du noyau.
  - Limites, sur 24 heures : 2 offres d'essai par navigateur, 3 par adresse IP, 300 en tout (Xavier, 2026-11-28), comptées au choix du métier ; 6, 9 et 600 envois d'audio ; 2 Mo par envoi ; 3 offres par adresse de courriel ; 3 questions par adresse IP et par heure, 3 réservations par jour, 50 de chaque en tout.
  - L'adresse IP n'est gardée que sous une empreinte qui change chaque jour (`EssaisSite::empreinteIp`).
  - Un compte de visiteur est une démonstration sans créateur, que personne n'ouvre ; non réclamé, il part avec les démos finies, 30 jours après sa création (`SuppressionDemos`).
  - Limites connues : effacer le témoin rend les limites par navigateur (restent celles par adresse IP et par jour) ; le courriel n'est confirmé ni avant l'envoi du PDF, ni avant l'ouverture de la session du compte gratuit, comme pour le compte préparé par un commercial (risques 1 et 2 de la SPEC du chantier, à trancher par Xavier).
  - Avant la production : l'écrire dans la politique de confidentialité (témoin, empreinte de l'adresse IP, adresse de courriel donnée pour recevoir l'offre).

- [ ] Parrainage (chantier `2026-12-19_parrainage`, 2026-12-21 ; en local, pas encore déployé) : un code de six caractères par compte, un lien public `/p/CODE`, un champ de code dans la fenêtre d'abonnement.
  - Ce qu'un compte lit d'un autre : celui qui tape un code valable lit le nom de l'entreprise du parrain, rien d'autre ; le parrain lit le nom de l'entreprise de ses filleuls et un état (en attente, acquis, sans suite), rien d'autre ; un filleul effacé devient « Compte supprimé ». Rubrique réservée au titulaire, liste « Parrains » à l'administrateur (`tests/Http/IsolationParrainageTest.php`).
  - Frein : 10 codes refusés par compte ou 30 par adresse en une heure ferment la saisie (GET et POST), témoin du lien compris. Table `parrainage_essai` : numéro du compte, empreinte de l'adresse IP qui change chaque jour (`EssaisSite::empreinteIp`), date ; lignes effacées après deux jours par `bin/prelever`.
  - Témoin `parrain` : le code du lien, 90 jours, HttpOnly, SameSite Lax, effacé dès qu'un compte connecté l'a lu. Le lien répond de la même façon que le code existe ou non.
  - Le code d'un compte fermé ne vaut plus ; l'effacement d'un compte vide son code et le code reçu.
  - Limites connues : le frein par adresse repart à zéro à minuit et vaut pour une adresse partagée ; l'adresse du client derrière le mandataire de l'hébergeur n'a pas été vérifiée (revue du 21.12, `docs/plans/2026-12-19_parrainage/REVUE.md`).
  - Avant la production : l'écrire dans la page de protection des données (témoin, empreinte de l'adresse IP, nom et état du filleul lus par le parrain).

## 6. Modèles de langue
Sans objet si l'application n'appelle aucun modèle.
- [ ] La sortie d'un modèle est une donnée non fiable. Elle est validée comme une saisie utilisateur.
- [ ] Appel de fonctions : liste blanche, paramètres validés côté serveur, exécution avec les droits de l'utilisateur connecté.
- [ ] Une action irréversible ou sortante demande une confirmation humaine. Supprimer une ligne d'offre se rattrape : une annulation peut remplacer la confirmation, selon les tests d'utilisation. Envoyer une offre au client est sortant : confirmation.
- [ ] Le texte libre (voix, documents, courriels) peut contenir des instructions : il ne donne jamais de droit.
- [ ] Fournisseur, lieu de traitement, conservation et entraînement vérifiés dans ses conditions, puis écrits ici.

## 6 bis. Registre des adresses (swisstopo)
- [x] Choix de Xavier du 2026-11-13 (variante B) : les adresses tapées partent vers le service de recherche de geo.admin.ch (swisstopo, Confédération), pour proposer et vérifier une adresse.
- [x] Notre serveur fait l'appel, jamais le navigateur : swisstopo reçoit le texte de l'adresse, sans le nom du client ni l'adresse IP de l'artisan. Rien n'est gardé ni journalisé chez nous (`RegistreSwisstopo`).
- [x] Au plus 20 appels par session et par minute (`AdresseControleur::APPELS_PAR_MINUTE`), testé.
- [x] Les tests n'appellent jamais swisstopo, même si le `.env` le demande (`BaseDeTest::env`, testé).
- [ ] Le mentionner dans la politique de confidentialité, avant la mise en production (décision et texte de Xavier).

## 7. Preuve automatique
- [ ] `scripts/securite/sonde-exposition.sh` tourne à chaque déploiement avec ses fichiers témoins. Une sonde rouge bloque la suite.
- [ ] `SONDE_TEMOINS=aucun` n'est utilisé qu'avec sa raison écrite ici (pile sans `.htaccess`, par exemple).
- [ ] Le test d'isolation entre clients, l'audit et les tests tournent en CI à chaque PR.
- [ ] Avant la première mise en production, cette liste est relue ligne à ligne, avec `owasp-security` et `conformite-mandats-clients`.
- [ ] Quand l'application tourne chez 4 à 5 artisans, un prestataire indépendant réalise un test d'intrusion avec comptes de deux clients et relit le code de connexion, de droits et d'isolation. Les failles critiques et hautes sont corrigées, puis contrôlées à nouveau. Report décidé par Xavier le 2026-11-06 (entorse inscrite au roadmap).
- [ ] D'ici là, Fable relit à part la connexion, les droits, le filtre par client et les appels de fonctions, et prouve chaque faille par un test qui échoue.
