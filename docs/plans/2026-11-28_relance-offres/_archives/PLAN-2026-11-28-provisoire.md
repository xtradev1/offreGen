# Plan : relance des offres, première version

Plan provisoire, écrit le 2026-11-28 avec la maquette (`MAQUETTE-relances.html`). Il suppose les choix recommandés (R2 = A, R3 = A, R4 = A, R6 = A, R7 = C, R8 = A, R9 = A) et se corrige d'après les réponses de Xavier. Aucune ligne de code avant.

## But

Qu'aucune offre ne dorme sans que l'artisan le sache : celle qui n'est pas partie, celle qui attend une réponse, celle qui arrive en fin de validité. Et qu'il lise en francs ce qui attend et ce qu'il a signé.

## Ce qui existe (lu sur `origin/chantier-voix-offre`, commit `72c58ca`)

- `offre.envoyee_le`, posée par `POST /offres/{id}/envoyee` quand le partage du téléphone a réussi (`DepotOffres`, ligne 298). Chaque renvoi écrase la date : la date du premier envoi se perd.
- Aucun état « acceptée » ou « refusée ». La liste (`templates/accueil.html.twig`) affiche « Prête » ou « N à relire » ; « Envoyée le » n'apparaît que dans l'offre (`templates/offre.html.twig`, ligne 33).
- Validité en jours dans les conditions de l'offre (`r.validiteJours`), date de visite (`offre.visite_le`).
- Client : `telephone` et `courriel` facultatifs (`DepotClients`).
- Courriels à l'artisan : `Systeme\Courriel`, réglages « offre prête » et « dictée en échec » (`templates/reglages_courriels.html.twig`), redirection du site de test (`MessagerieRedirigee`).
- Cron toutes les dix minutes : `bin/rappeler-demos` et `Compte\RappelsDemo` (un rappel envoyé une fois au plus) : le modèle à suivre.
- Aucun courriel de Dicta vers le client de l'artisan.

## Hors de cette version

- Courriel envoyé par Dicta au client final, relance automatique, acceptation en ligne : étape 2 de `docs/strategie/apres-offre-2026-11-24.md`, dépend du lot juridique (Origin 463) et de l'envoi au nom de l'artisan.
- Notifications du téléphone (une application web ne les reçoit sur iPhone qu'une fois posée sur l'écran d'accueil).
- Suivi des factures impayées : même mécanique, chantier à part.
- Une visite notée sans dictée : Dicta ne connaît une visite que par sa dictée.

## Règle métier unique : `Offre\Suivi`

Une classe sans base de données, qui reçoit une offre, ses relances, les réglages de l'artisan et la date du jour (fuseau `Europe/Zurich`, le serveur de test est à Zurich et WSL en UTC), et rend un état. Tout l'affichage la lit : carte, bloc « À faire », écran de l'offre, courriel, « Mes chiffres ».

| État | Condition | Rappel |
|---|---|---|
| À relire | lignes à relire (règle existante, `Offre\Arrivee`) | inchangé |
| Prête | jamais envoyée, depuis moins de N0 jours | non |
| À envoyer | jamais envoyée, prête depuis N0 jours (défaut 2) | oui |
| En attente | envoyée, aucun délai échu, ou relance reportée | non |
| À relancer | envoyée, sans réponse, N1 jours après l'envoi (défaut 7), ou N2 jours après la première relance (défaut 7) | oui |
| Fin de validité | envoyée, sans réponse, validité échue dans N3 jours ou moins (défaut 5) | oui, passe devant « À relancer » |
| Échue | validité dépassée, sans réponse | une fois, puis silence |
| Acceptée, Refusée | marquée par l'artisan | non |

Après la deuxième relance, plus de rappel avant la fin de validité. Cas à trancher dans le code et à tester : offre modifiée après l'envoi (le bandeau « Modifiée depuis l'envoi » existe : le rappel propose « Renvoyer ») ; offre archivée ou supprimée (aucun rappel) ; offre sans client ; client sans téléphone (pas de bouton d'appel) ; deux relances faites (plus de rappel, sauf fin de validité) ; compte de démonstration d'un commercial (envoi bloqué : pas de relance) ; compte d'essai (comme un compte normal).

## Données (migration additive)

- `offre` : `acceptee_le`, `refusee_le`, `refus_motif` (liste fermée : `prix`, `autre_artisan`, `reporte`, `sans_nouvelles`, ou nul), `premier_envoi_le`, `rappel_reporte_au`.
- Table `offre_relance` : `id`, `artisan_id`, `offre_id`, `faite_le`, `canal` (`message`, `telephone`), index `(artisan_id, offre_id)`.
- Réglages de l'artisan : quatre délais, le message, la case du courriel, `courriel_suivi_envoye_le`.
- Tout passe par `src/Donnees/` avec l'identifiant de l'artisan (CODING_RULES). Reprise : `premier_envoi_le = envoyee_le` pour les offres déjà envoyées.

## Flux, de l'écran à la base

1. « Envoyer » (existant) : `POST /offres/{id}/envoyee` pose aussi `premier_envoi_le` s'il est vide.
2. « Relancer » : la feuille s'ouvre (morceau de page servi par le noyau, comme les autres feuilles de `fluide.js`). « Envoyer le message » appelle `navigator.share` avec le texte et le PDF ; au succès, `POST /offres/{id}/relances` (canal `message`). « Appeler » ouvre `tel:` puis demande « Appel fait ? » avant d'écrire (canal `telephone`). « Dans 3 jours » : `POST /offres/{id}/rappel-reporte`.
3. « Acceptée », « Refusée » : `POST /offres/{id}/reponse` ; « Remettre en attente » l'efface.
4. Chaque route : droit `Route::ARTISAN`, jeton CSRF, filtre par artisan, passage par la file d'envoi à clé unique (table `envoi`) pour un geste fait hors réseau.
5. Cron `bin/rappeler-offres` : le matin (heure à fixer, R7), pour chaque artisan dont la case est cochée et qui a au moins une offre à suivre, un courriel, au plus un par jour (`courriel_suivi_envoye_le`).

## Lots

| Lot | Contenu | Tests et preuve | Heures |
|---|---|---|---|
| 1 · États et dates | Migration, `Offre\Suivi`, dépôts | Tests de `Suivi` jour par jour autour de chaque seuil et autour de minuit à Zurich ; test de colonnes ; isolation : l'artisan A ne lit ni n'écrit les relances de B | 5 |
| 2 · « Mes offres » et l'offre | Bloc « À faire », état sur chaque carte, filtres, bloc « Suivi », « Acceptée », « Refusée » et motif | Tests d'écran (`EcransTest`), parcours des routes (403 par défaut), morceaux de page de `fluide.js` | 6 |
| 3 · La relance | Feuille, message prêt (trois textes : première, deuxième, fin de validité), partage, appel, report | Test du texte produit ; parcours Playwright avec `navigator.share` simulé (piège du 22.11 dans la mémoire Playwright) | 5 |
| 4 · Réglages et courriel du matin | Rubrique « Suivi des offres », case dans « Courriels », `bin/rappeler-offres`, gabarit du courriel dans le bandeau Dicta | Test « un seul courriel par jour », test « rien à suivre, rien n'est envoyé », redirection du test vérifiée avant tout envoi | 5 |
| 5 · « Mes chiffres » | Mois en cours : envoyé, signé, signé après relance, en attente, refusé, motifs | Tests sur un jeu d'offres connu ; chiffres relus à l'écran contre la base | 4 |
| 6 · Revue et recette | Revue lourde (surfaces sensibles : accès aux données, courriels), recette cliquée sur le test, guide de la démo rejoué, `RECETTE.md` | Suite complète, PHPStan, sonde d'exposition, captures | 5 |

Total : 30 heures, estimation de Claude sans mesure. La note du 24.11 comptait 6 à 10 heures pour l'étape 1 (états, compteur, proposition de relance) ; l'écart vient du journal des relances, des réglages, du courriel du matin et de « Mes chiffres ».

Ordre : 1, 2, 3, puis 4 et 5 dans l'ordre qu'on veut, 6 à la fin. Les lots 1 à 3 forment une version utilisable seule (16 heures, choix C de R11).

## Risques

- **L'envoi n'est pas prouvé.** `envoyee_le` dit que le partage du téléphone s'est fermé sur un succès, pas que le client a reçu l'offre. Une relance « je vous ai envoyé mon offre le 19 » peut tomber chez un client qui n'a rien reçu. Le message reste modifiable et l'offre peut être jointe de nouveau.
- **Faux rappels.** Un artisan qui ne marque jamais « Acceptée » verra tout « À relancer » et coupera le courriel. Parade : « Déjà une réponse ? » dans la feuille de relance, et silence après la deuxième relance.
- **Données.** Motif de refus et dates de relance sont des données d'affaires de l'artisan sur ses clients : à ajouter à la politique de confidentialité (Origin 463). La statistique d'ensemble (R9) demande une phrase de plus.
- **Courriel du matin.** Un envoi de masse quotidien : délivrabilité (SPF et DKIM, Origin 600), plafond de la messagerie d'Infomaniak à vérifier avant la production.
- **Guide de la démo et captures du site.** L'accueil change : guide à rejouer par Playwright, captures de la page d'accueil à refaire.
- **Calendrier.** La mise en production (13 points bloquants) n'est pas finie et rien n'est recetté par Xavier : ce chantier ajoute 30 heures et une recette de plus à la pile.

## Suite possible (non planifiée)

Courriel de relance envoyé par Dicta d'un toucher, puis automatique ; lien d'acceptation en ligne ; même suivi pour les factures impayées ; statistique d'ensemble des offres relancées.

## Corrections à porter après la maquette v2 (2026-11-29)

Le plan ci-dessus date de la v1. Les réponses R1 à R11 confirment ses choix. La v2 change l'interface et ajoute des règles ; elles entrent dans le plan dès que Xavier a répondu à V1 à V12.

- **Liste.** Une section « À faire aujourd'hui » en tête, sur le modèle de « En préparation » ; aucune action dans une carte ; ni bloc ni puces de filtre. La ligne du compteur (`.compteur`) porte le montant en attente et mène à « Mes chiffres ».
- **Offre.** Trois ajouts à `templates/offre.html.twig` : la carte « Le client a répondu ? » dans l'en-tête, un bandeau au-dessus de la barre (même emplacement que `bandeau-renvoi`, un seul à la fois, « Modifiée depuis l'envoi » en premier), l'historique replié. La barre du bas reste « Ligne » et « Facturer ».
- **Règle d'envoi.** Tout envoi (`POST /offres/{id}/envoyee`) remet l'offre en attente, efface un refus ou un classement, relance le délai. « Facturer » note l'offre acceptée (V3).
- **Relance.** « Appeler » ouvre `tel:` sans rien écrire ; au retour dans l'application (événement `visibilitychange`, à prouver sur iPhone), la fenêtre « Résultat de l'appel » ; « Pas eu au téléphone » n'écrit aucune relance et reporte d'un jour. Canal `message` écrit au succès du partage.
- **Fins.** Validité dépassée : état `classee`, posé par le cron du matin, rouvrable. Offre prête jamais envoyée : hors de « À faire » après 14 jours. Motifs de refus : trois (`prix`, `autre_artisan`, `reporte`).
- **Données en plus.** `offre.classee_le` ; table `offre_relance` : canal `appel_sans_reponse` à distinguer d'une relance.
- **Courriel du matin.** Jours d'envoi selon V9.
- **Estimation.** À refaire après les réponses ; la fenêtre de retour d'appel et le classement ajoutent environ 4 heures aux 30 (estimation de Claude, sans mesure).

## Corrections à porter après la maquette v3 (2026-11-30)

Retour dicté de Xavier le 30.11 (journal de l'`ETAT.md`). Pour la liste et l'offre, ces points remplacent ceux de la section du 29.11 ; le reste de cette section tient. Ils entrent dans le plan quand Xavier a répondu à W1 à W9.

- **Liste (`templates/accueil.html.twig`).** Les cartes gardent leur forme. La pastille (`.status`) porte un état court : Prête, À envoyer, Envoyée, Relancée, À relancer, À renvoyer, Acceptée, Refusée, Classée. Une offre à faire a une bordure rouge entière et passe en tête (W2). La rangée `fchips tri` devient un filtre à quatre cases (Toutes, À faire, Envoyées, Acceptées) ; les tris de `AccueilControleur::TRIS` passent derrière « Trier ». La ligne `.compteur` devient l'aperçu des chiffres (acceptées, en attente, acceptées après une relance) et mène à « Mes chiffres ».
- **Offre (`templates/offre.html.twig`), selon W1.** Approche A : la pastille `#etat-offre` devient l'entrée du suivi (une fenêtre `_feuille`), et le bandeau du bas, à l'emplacement de `bandeau-renvoi`, pose « Où en est cette offre ? » quand une relance est due. Aucune carte ajoutée dans `.ohead`. Mesure de la maquette : la première ligne descend de 20 pixels.
- **Retirer un envoi.** `envoyee_le` est écrasé à chaque renvoi : « Pas envoyée » demande un journal des envois (table `offre_envoi` : offre, date, état remplacé) pour rendre l'état d'avant. Permis tant qu'aucune relance ni réponse n'est notée depuis cet envoi.
- **Renvoyer.** Un bouton dans le suivi de toute offre envoyée ; chemin par l'aperçu PDF ou partage direct selon W9. Une offre acceptée renvoyée reste acceptée.
- **Verrou (W5).** Offre acceptée : les routes d'écriture des lignes, des rabais et des textes refusent côté serveur, l'écran ne fait que le montrer. « Remettre en attente » déverrouille.
- **Accueil de la fonction et publicité (W7).** Un écran montré une fois, textes par la fonction `texte()`. Chiffres : 41 % et + 10 %, chacun avec sa source, son pays et son année.
- **Estimation.** Le journal des envois, le verrou côté serveur et le filtre ajoutent environ 6 heures aux 34 de la v2 : 40 heures, estimation de Claude sans mesure.
