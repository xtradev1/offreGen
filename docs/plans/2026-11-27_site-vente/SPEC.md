# SPEC : le site de vente branché sur l'application

Phase 1 du chantier `2026-11-27_site-vente`. Écrite le 2026-12-03, après la maquette (phase 3 jouée d'abord, à la
demande de Xavier). Elle rassemble ce que Xavier a tranché sur les planches (journal de `ETAT.md`) et ce que j'ai
décidé pour le brancher ; ces décisions-là sont marquées « Claude » et attendent sa relecture.

Le design n'est pas figé (Xavier, 03.12 : « il n'y aura probablement quelques petits changements encore dans le
design […] tu corrigeras après »). La SPEC porte donc sur ce qui doit fonctionner, pas sur l'aspect.

## Problème

Constaté dans le dépôt, branche `chantier-voix-offre`, commit `1fb372a` :

- `/` sert `templates/presentation.html.twig`, la page du 20.11. Sa section « essai » est un formulaire qui envoie le
  courriel du visiteur à l'exploitant (`DemandeEssaiControleur`, `DemandesEssai`) : personne ne dicte, personne ne
  reçoit d'offre.
- La page A que Xavier a retenue n'existe qu'en maquette générée (`MAQUETTE-site-vente-a.html`) : la dictée y est
  jouée, le PDF est une image d'exemple, le courriel ne part pas, le compte n'est pas créé.
- Un compte ne naît que par un membre de l'équipe (lien `/d/{jeton}`, `CompteGratuit`) ou par `bin/creer-compte` :
  `Comptes` écrit « Pas d'inscription en ligne ».
- La page n'a ni tarifs, ni questions, ni moyen d'écrire à Xavier.

## Utilisateurs

| Qui | Droits | Ce qu'il fait |
|---|---|---|
| Visiteur sans compte, sur téléphone le plus souvent | aucun ; un essai lié à son navigateur par un témoin | lit la page, dicte, choisit son métier, corrige son offre, la reçoit, crée son compte |
| Artisan connecté | les siens | voit la même page par `/decouvrir`, sans essai : ses boutons mènent à ses offres |
| Xavier | administrateur | reçoit les questions et les demandes de démonstration par courriel |

## Périmètre

Cinq lots, livrés dans cet ordre. Chaque phrase se vérifie.

### Lot 1 : la page A remplace l'accueil

1. `/` (visiteur sans session) et `/decouvrir` servent la page A : bandeau « dès 39 », bouton du métier, démonstration,
   vidéo, fil d'une offre, « Ce qu'attendent vos clients », calculette, logo et couleurs, données en Suisse, tarifs,
   questions, contact.
2. La page respecte la CSP du site (`default-src 'self'`) : aucun script ni style en ligne. Ses scripts et sa feuille
   sont des fichiers de `public/`.
3. Le bouton du métier règle la page sur l'un des 13 métiers ; `?metier=` l'ouvre réglée ; sans choix, le peintre.
4. La calculette, la bascule « au mois, à l'année », les questions dépliables et la vidéo fonctionnent comme dans la
   maquette.
5. Le témoignage inventé (« David R. ») et les notes « Maquette : » ne sont pas dans la page (Xavier, 03.12 : « Le
   retirer »). L'ancien formulaire « Bon pour essai » part avec sa route (`POST /essai`) et l'état `?etat=avant` :
   la page ne le montre plus, rien d'autre ne l'appelait.
6. La vidéo servie est la version A, muette, de 67 secondes (`dicta-video-a.mp4`, et sa version verticale) : la page
   dit « 70 secondes », et les versions à voix de synthèse ne partent pas (voix sans contrat). Claude.
7. La page se regénère depuis les sources de la maquette par un script (`_controle/integrer.py`), tant que le design
   bouge. Claude.

### Lot 2 : l'essai sans compte, de la dictée à l'offre

1. « Dicter ma première offre » ouvre la fenêtre et demande le micro. La dictée s'arrête d'elle-même à 60 secondes.
2. « J'ai fini » envoie l'audio. Le serveur prépare un compte de visiteur, rangé comme une démonstration préparée par
   le site, et y pose la dictée : elle suit la chaîne de l'application (`Traiteur` : transcription, extraction, offre).
3. Pendant la transcription, le visiteur donne son entreprise (facultatif) et son métier. La transcription finie,
   l'écran montre ses premiers mots.
4. Au choix du métier, le compte reçoit le catalogue de départ de ce métier avec ses prix d'exemple, et l'offre est
   rédigée. Elle s'affiche dans la fenêtre : client, lieu, groupes, lignes, quantités, prix, total hors TVA, texte dicté.
5. Le visiteur change une quantité ou un prix, prend le prix dicté ou garde le prix d'exemple, retire une ligne et
   la remet. Le total suit.
6. Limites (Xavier, 28.11) : 2 offres d'essai par navigateur et par jour, 3 par adresse IP et par jour, 300 par jour
   en tout, comptées au choix du métier ; au-delà, l'écran « Vous avez dicté vos deux offres d'essai du jour ».
7. Garde contre le coût, invisible en usage normal : 6 envois d'audio par navigateur et par jour, 9 par adresse IP,
   600 en tout ; 2 Mo par envoi ; 40 aperçus du PDF par essai. Une dictée finie en échec ne compte pas. Claude.
8. Fenêtre fermée puis rouverte : le visiteur retrouve son offre (« Reprendre mon offre »), page rechargée comprise.
9. Micro refusé, audio illisible, transcription en échec, offre sans ligne : un message dit quoi faire, la dictée se
   refait sans compter un essai de plus.
10. Passé 30 secondes d'attente de l'offre, la fenêtre propose de la recevoir par courriel (Xavier, E5 A).

### Lot 3 : recevoir l'offre, créer le compte

1. L'étape « Recevoir » montre le haut de la première page du vrai PDF de l'offre du visiteur, avec son entreprise et
   ses changements, dessiné par le lecteur PDF de l'application.
2. « Recevoir mon offre » envoie à l'adresse donnée un courriel qui porte le PDF complet et le bouton « Créer mon
   compte gratuit ». L'adresse s'affiche et se corrige une fois : 2 envois par essai, 3 par adresse de courriel et 6
   par adresse IP en 24 heures (revue de sécurité du 03.12).
3. « Créer mon compte gratuit » est le bouton du courriel, et lui seul (Xavier, 03.12 : « si elle crée son compte, on
   est d'accord que c'est par le mail qu'elle entre »). La fenêtre dit d'ouvrir le courriel reçu ; elle ne crée plus de
   compte. Le lien ouvre l'écran du compte gratuit avec l'adresse qui l'a reçu, figée : le compte de visiteur devient
   un compte gratuit à cette adresse, avec l'offre dictée, les prix corrigés et 5 offres de plus. Le mot de passe se
   choisit sur ce même écran, avant d'entrer (Xavier, 03.12 au soir : « si déjà je clique sur le mail pour créer une
   session, […] il faut qu'à ce moment-là, j'entre le mot de passe », « on n'a pas 3 trucs à faire ») : un champ, la
   règle de l'application, puis la session s'ouvre. Aucun courriel « Créez votre mot de passe » pour ce parcours. Cela
   remplace, pour le lien de la page de vente seulement, sa décision C1 du 29.11 (compte sans champ, mot de passe par
   un second courriel) : les liens des commerciaux (code QR, message) la gardent, l'adresse y est tapée et ce second
   courriel la prouve. Une adresse corrigée ferme les liens partis vers l'ancienne.
4. Un prix tapé par le visiteur devient le prix de ce produit dans son catalogue (« le compte garde ces prix », C2 A).
5. Adresse déjà prise par un compte : l'offre part quand même et la fenêtre n'en dit rien. L'écran du lien le dit à
   qui tient la boîte de l'adresse, et propose de se connecter ; rien n'est créé.
6. Un compte de visiteur que personne ne réclame est supprimé 30 jours après sa création, avec son offre. Son audio
   est effacé dès que l'offre est prête. Le compte créé, le témoin du navigateur n'en lit plus rien. Claude.
   Ce navigateur n'a alors plus d'essai en cours : son micro ouvre une nouvelle dictée, dans les limites du jour, et
   seul « Se connecter » mène à la connexion (Xavier, 04.12 : « quand on clique sur le micro, […] parler, puis tester
   le produit directement », « Mais si on est déjà connecté, là pas »). Connecté, pas de fenêtre d'essai : le micro
   ouvre ses offres.
7. Le mot de passe passe à 8 caractères au moins pour tous les comptes (Xavier, J1 B, 28.11).
8. Une adresse jetable (Yopmail, Mailinator et semblables) est refusée là où un visiteur tape la sienne : l'essai, la
   question, l'écran du compte gratuit et le passage à l'essai (Xavier, 03.12 : « refusé par défaut »). Liste publique
   de 10 520 domaines, `config/courriels-jetables.txt`.

### Lot 4 : contact

1. « Poser une question » : un courriel et une question partent à Xavier ; le visiteur lit que la réponse arrive à son
   adresse. 3 par adresse IP et par heure, 50 par jour en tout.
2. « Réserver une démo » : cinq jours ouvrables, six heures par jour, nom et téléphone. Un créneau réservé n'est plus
   proposé. Xavier reçoit la demande par courriel. Claude pour les six heures, reprises de la maquette.

### Lot 5 : une adresse par métier

1. `/metiers/peintre`, `/metiers/jardinier`, `/metiers/consultant` et les dix autres rendent la page réglée sur le
   métier par le serveur : titre de l'onglet, description, titre principal et phrase d'introduction sont dans le HTML
   reçu (Xavier, E6 A). Forme de l'adresse : décision de Xavier du 3 décembre (plan de référencement,
   `docs/strategie/seo-geo-2026-12-03.md`, décision 2). Sous `/metiers/`, un nom de métier ne prend jamais la place
   d'une route de l'application. L'adresse courte (`/peintre`), codée par erreur le 3 décembre et servie une heure
   sur le test, ne répond plus.
2. Le bouton du métier change l'adresse sans recharger.
3. Un plan du site liste ces adresses. `noindex` reste posé tant que la page tourne sur le site de test.
4. Restent au plan de référencement, hors de ce lot : la page `/metiers` qui liste les métiers (404 aujourd'hui), les
   liens `<a href>` vers chaque page, la redirection de `?metier=`, les titres et descriptions validés le 3 décembre.

## Hors périmètre

| Quoi | Pourquoi |
|---|---|
| Paiement, abonnement, changement de formule, garantie et prix de lancement dans le code | chantier `2026-11-23_paiement-payrexx` ; la page n'en porte que les textes |
| Relance des visiteurs par courriel | avis juridique attendu (Origin 463) ; l'adresse sert à envoyer l'offre, rien d'autre |
| Voix de Xavier sur la vidéo, vidéo par métier | il l'enregistre ; le montage suit |
| Tous les textes par métier rendus par le serveur | le lot 5 rend les quatre qui comptent pour un moteur de recherche ; le reste suit le script, comme dans la maquette |
| Synchronisation de l'agenda avec un calendrier | A2 A demande un agenda dans Dicta, sans service tiers ; la première version réserve des créneaux fixes |
| Suivi des essais dans l'administration (liste, taux de conversion) | tâche Origin 464 ; les comptes de visiteur sont comptables en base dès ce chantier |
| Mise en production | gate prod, après la recette sur le test |

## Critères de succès

1. Sur le site de test, depuis un iPhone : dicter 20 secondes, choisir « Peintre », voir son offre en moins d'une
   minute, corriger un prix, recevoir le PDF par courriel avec ce prix, créer le compte, ouvrir l'offre dans Dicta.
2. Le PDF reçu porte le nom d'entreprise tapé et les lignes corrigées ; son total égale celui de la fenêtre.
3. Une troisième dictée le même jour s'arrête sur l'écran de limite ; l'offre en cours reste là.
4. Aucune requête de la fenêtre n'atteint l'essai d'un autre navigateur (test automatique).
5. La console du navigateur ne montre ni erreur ni refus de CSP sur la page, à 1360 et à 390 px.
6. La suite de tests et l'analyse statique restent vertes (référence : 2026 tests, 16633 assertions, `1fb372a`).
7. La sonde d'exposition est verte après le déploiement sur le test.

## Contraintes

- `CODING_RULES.md`, `docs/SECURITE.md`, `docs/DEPLOIEMENT.md` : droits déclarés par route, CSRF sur tout POST,
  SQL dans `src/Donnees/` seulement, migrations additives, un test qui échoue avant.
- Réutiliser, pas refaire : `Traiteur`, `FileTraitement`, `ValidateurAudio`, `StockageAudio`, `ExtracteurApi`,
  `CatalogueFictif`, `DepotOffres`, `DocumentPdf`, `PdfGarde`, `CompteGratuit`, `LiensAcces`, `BienvenueGratuite`,
  `ApresReponse`, lecteur `pdfjs` de `public/js/vendor`.
- Un compte de visiteur est un compte comme un autre pour la couche d'accès aux données : sa `Portee` isole son
  offre. Aucune requête sans portée n'est ajoutée pour lui.
- La chaîne de la dictée des artisans ne change pas de comportement : le seul ajout dans `Traiteur` est l'attente
  du métier pour un compte de visiteur.
- Les courriels du test restent redirigés vers Xavier (`MessagerieRedirigee`).
- Pas de service tiers : ni captcha, ni agenda, ni suivi de visite.
- Les textes de la page restent ceux de la maquette ; tout texte neuf (messages d'erreur de l'essai, courriel de
  l'offre) passe par `relecteur-xtradev` avant d'être montré à Xavier.

## Risques

À trancher ou à surveiller. Le premier est tranché ; les risques 2 à 4 attendent un mot de Xavier.

1. **Session ouverte sans courriel confirmé : tranché le 03.12.** Xavier : le compte ne se crée que par le bouton du
   courriel. La route `/essai/compte` est retirée ; l'adresse du compte est celle qui a reçu le lien, et un lien encore
   bon a toujours été envoyé à l'adresse notée (`EssaisSite::lienDuCompte`, `noterCourriel`). Le compte gratuit
   préparé par un commercial garde son parcours (adresse tapée devant lui). Reste ouvert : une même boîte donne
   plusieurs comptes par les alias (`nom+1@…`), et une liste d'adresses jetables ne connaît pas les services nés hier.
2. **Courriel avec PDF vers une adresse non confirmée.** La page devient un moyen d'envoyer, depuis l'adresse de
   Dicta, un PDF au contenu dicté par un inconnu. Bornes : 3 envois par adresse de destination et par jour, limites
   du lot 2, texte du courriel fixe. Variante : un lien vers le PDF à la place de la pièce jointe.
3. **« 3 par adresse »** est lu comme « par adresse IP » : au choix du métier, le courriel n'est pas encore connu.
   Derrière un même accès (salon, atelier partagé), trois essais par jour pour tous.
4. **Mot de passe à 8 caractères pour tous** : décision du 28.11, antérieure au second facteur du 02.12. Je
   l'applique en dernier, avec son test ; un mot suffit pour la laisser de côté.
5. Coût : un essai coûte une transcription et une extraction. 300 par jour bornent la dépense ; le coût par essai
   n'est pas mesuré.
6. Délai : la transcription d'Infomaniak a été bouchée le 25.11 et le 01.12 sans erreur. L'essai du site attendrait
   comme l'application ; le point 10 du lot 2 est la parade.
7. Justesse hors bâtiment non mesurée (chantier des activités) : un prestataire peut recevoir une offre médiocre
   comme première impression.
8. Safari : enregistrement en `audio/mp4`, micro soumis à un geste. À recetter sur un vrai iPhone (Xavier).
9. Les comptes de visiteur gonflent la table `artisan` (300 par jour au plus, purgés à 30 jours) : les écrans de
   l'administration ne doivent pas les compter parmi les démos des commerciaux.
10. Deux sessions écrivent dans ce dossier (relecture des textes) : `integrer.py` relit les sources à chaque
    passage, mais une greffe déplacée l'arrête. Le dossier n'est toujours pas commité.
11. Avant toute mise en ligne publique, restent : « Vos dictées ne sont ni conservées… », la voix de la vidéo, un
    vrai témoignage, `noindex`, les pages légales (confidentialité : adresse IP gardée 24 heures pour les limites).
