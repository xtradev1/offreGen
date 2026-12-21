# Recette : code de parrainage

Tout ce qui suit se teste à la main, sur le site de test, de préférence sur iPhone. Coche au fur et à mesure. Réponse attendue : « P2-4 : pas OK, … ».

Le code est livré dans la copie `~/offreGen-parrainage` (WSL, branche `parrainage`). Rien n'est commité, rien n'est poussé, rien n'est déployé : « livré en code » ne veut pas dire « validé ».

## Préalables

Ce que je ne fais pas sans toi :

- [ ] **Commit et pull request.** Me dire « commite et pousse la branche parrainage » : un commit, une pull request vers `main`, tu fusionnes.
- [ ] **Déploiement sur le test.** Ton accord pour ce déploiement (`outils/deployer-test.sh`, après fusion de la branche que le test sert aujourd'hui).
- [ ] **Migrations**, jouées par le déploiement : `Version20261221100001` (colonnes du parrainage, table `parrainage`) et `Version20261221100002` (table `parrainage_essai`). Elles ajoutent, ne retirent rien, ne touchent aucune donnée.
- [ ] **Un réglage du test**, dans son `.env` : `PARRAINAGE_DELAI_JOURS=0`. Sans lui, le parcours 3 demande d'attendre 27 jours entre les deux paiements du filleul. La ligne est ignorée en production (elle ne vaut qu'avec `APP_ENV=dev` ou `test`).
- [ ] **Mode de paiement du test**, à lire au déploiement : avec `PAYREXX_MODE=simule`, l'écran Abonnement porte le lien « Site de test : simuler le prochain prélèvement », que les parcours 3 et 4 utilisent. Avec `PAYREXX_MODE=test`, ces deux parcours attendent les prélèvements raccourcis du test (`PAYREXX_INTERVALLE_TEST`) : je te donnerai les heures.
- [ ] **Comptes de recette**, que je crée sur le test après le déploiement, mots de passe dans un fichier hors dépôt : A « Rochat Peinture » (abonné Solo au mois), B « Menuiserie Cuenat » (compte gratuit), C « Carrelage Membrez » (compte gratuit), ton compte d'administrateur.

Réglages à ouvrir par Xavier pour la production : aucun (pas de variable nouvelle, pas de tâche planifiée nouvelle : `bin/prelever` tourne déjà chaque minute).

Hors code, avant la production : la clause du parrainage dans les conditions générales et la mention du témoin `parrain` dans la page de protection des données, par le circuit des pages juridiques.

## Parcours 1 : le parrain trouve son code (2 minutes)

Compte : A, sur iPhone.

1. Fais : Réglages, puis « Parrainage ».
   Tu dois voir : la phrase d'explication, un code de six caractères, le bouton « Partager », « Aucun filleul pour l'instant. ».
2. Fais : touche « Partager ».
   Tu dois voir : la feuille de partage de l'iPhone avec un lien qui finit par `/p/` suivi du code.
3. Fais : la même rubrique sur PC.
   Tu dois voir : le bouton s'appelle « Copier le lien » ; après le clic, « Lien copié. ».

À juger : la phrase d'explication (question Q9 de la maquette, toujours ouverte).
Si ça casse : `templates/reglages_parrainage.html.twig`, `public/js/parrainage.js`, console du navigateur.

## Parcours 2 : le filleul s'abonne avec le code (5 minutes)

Compte : B, sur iPhone. Note le code de A.

1. Fais : Réglages, « Abonnement », « S'abonner ».
   Tu dois voir : le champ « Code de parrainage ou de réduction », vide, toujours visible ; « S'abonner · CHF 39 / mois ».
2. Fais : tape le code de A en minuscules, « Appliquer ».
   Tu dois voir : « Rochat Peinture verra que vous avez utilisé son code. » ; carte « Au mois » : CHF 19.50, « le premier mois », « Puis CHF 39 » ; carte « À l'année » : CHF 385, « la première année », « Puis CHF 420 par an » ; bouton « S'abonner · CHF 19.50 ».
3. Fais : « S'abonner », puis paie (carte d'essai ou « Paiement accepté »).
   Tu dois voir : l'abonnement ouvert ; « Prochain paiement : …, CHF 39 ».
4. Fais : ouvre la facture du paiement (liste « Factures » de l'écran Abonnement).
   Tu dois voir : « Dicta Solo 39.00 », la ligne « Parrainage, code …, premier mois à moitié prix − 19.50 », total CHF 19.50.
5. Fais : reviens au compte A, rubrique « Parrainage ».
   Tu dois voir : « Menuiserie Cuenat », état « En attente ». Rien d'autre sur ce filleul.

Si ça casse : `src/Http/Controleur/AbonnementControleur.php` (`fenetre`, `codePour`), table `parrainage`, `var/log`.

## Parcours 3 : le deuxième mois du filleul donne son mois au parrain (5 minutes)

Comptes : B puis A.

1. Fais : compte B, écran Abonnement, « Site de test : simuler le prochain prélèvement », « Prochain prélèvement réussi ».
   Tu dois voir : un deuxième paiement de CHF 39 dans les factures de B.
2. Fais : ouvre ta messagerie (les courriels du test te sont redirigés).
   Tu dois voir : un courriel pour A, « Votre prochain mois est à moitié prix », qui nomme Menuiserie Cuenat.
3. Fais : compte A, rubrique « Parrainage ».
   Tu dois voir : « 1 mois à moitié prix à venir. » ; Menuiserie Cuenat, état « Acquis ».
4. Fais : compte A, écran Abonnement.
   Tu dois voir : « Prochain paiement : …, CHF 19.50 », puis « Ensuite : CHF 39 ».

À juger : le texte du courriel (question Q6, toujours ouverte).
Si ça casse : `src/Compte/Parrainages.php`, `src/Donnees/DepotParrainages.php` (`confirmerApresPaiement`, `poser`), la ligne `PARRAINAGE_DELAI_JOURS=0` du `.env` du test, `var/courriels`.
Attention : si l'échéance de A tombe dans les trois jours, le mois se pose sur le prélèvement d'après ; l'étape 4 montre alors encore CHF 39.

## Parcours 4 : le parrain paie son mois à moitié prix (3 minutes)

Compte : A.

1. Fais : écran Abonnement, « Site de test : simuler le prochain prélèvement », « Prochain prélèvement réussi ».
   Tu dois voir : un paiement de CHF 19.50 ; « Prochain paiement : …, CHF 39 », sans ligne « Ensuite ».
2. Fais : ouvre la facture de ce paiement.
   Tu dois voir : « Dicta Solo 39.00 », « Parrainage, un mois à moitié prix − 19.50 », total CHF 19.50.
3. Fais : simule encore un prélèvement.
   Tu dois voir : CHF 39. Le mois n'est pris qu'une fois.

À juger : la ligne de facture du parrain, jamais validée.
Si ça casse : `src/Donnees/DepotPayrexx.php` (`noterPaiement`, `prendreLesMoisDuParrain`), table `paiement_abonnement`.

## Parcours 5 : à l'année, un mois offert (3 minutes)

Compte : C.

1. Fais : « S'abonner », tape le code de A, « Appliquer », choisis « À l'année ».
   Tu dois voir : « S'abonner · CHF 385 » ; sous le bouton, « Carte ou TWINT · CHF 385 facturés aujourd'hui ».
2. Fais : paie, puis ouvre la facture.
   Tu dois voir : « Parrainage, code …, un mois offert − 35.00 », total CHF 385.00.
3. Rien à faire : le mois de A pour ce filleul arrive 30 jours après ce paiement, par la tâche de chaque minute. Je te donne la date et la requête qui le montre.

Si ça casse : `Parrainage::avantage`, `DepotParrainages::confirmerAnnuels`, `bin/prelever`.

## Parcours 6 : codes faux et frein (4 minutes)

Compte : un compte gratuit qui n'a pas encore payé (j'en crée un quatrième, D).

1. Fais : « S'abonner », tape `ZZZZZZ`, « Appliquer ».
   Tu dois voir : « Code non valable. » en rouge sous le champ ; le prix ne change pas.
2. Fais : ouvre la rubrique « Parrainage » de D, note son code, reviens et tape-le.
   Tu dois voir : « Code non valable. » (son propre code).
3. Fais : tape encore neuf codes faux.
   Tu dois voir : au onzième essai, « Trop d'essais. Réessayez dans une heure. », même avec le vrai code de A.
4. Fais : avec le compte B (déjà abonné), écran Abonnement, « J'ai un code », tape le code de A.
   Tu dois voir : « Code non valable. » : un abonné n'est pas un filleul.

À juger : le message « Trop d'essais. Réessayez dans une heure. », jamais validé.
Si ça casse : `AbonnementControleur::tropDEssais`, table `parrainage_essai`.

## Parcours 7 : le lien d'un parrain (3 minutes)

Sans session, en navigation privée, sur iPhone.

1. Fais : ouvre `https://easy-offres.xtradev.ch/p/` suivi du code de A.
   Tu dois voir : la page d'accueil, rien de plus.
2. Fais : crée un compte gratuit depuis cette page, puis « S'abonner ».
   Tu dois voir : le champ déjà rempli avec le code de A, « Rochat Peinture verra que vous avez utilisé son code. », CHF 19.50.
3. Fais : « Retirer ».
   Tu dois voir : le champ vide, CHF 39.

Si ça casse : `ParrainageControleur::lien`, `AbonnementControleur::codeParDefaut`, colonne `artisan.code_recu`.

## Parcours 8 : l'administration (4 minutes)

Compte : administrateur, sur PC.

1. Fais : Plus, « Parrains ».
   Tu dois voir : Rochat Peinture, son code, ses filleuls inscrits et payants, ses mois à venir et pris, ses rabais en francs ; les puces « Tous », « 5 et plus », « 10 et plus ».
2. Fais : « Arrêter » sur la ligne de Rochat Peinture.
   Tu dois voir : « Code … arrêté. » avec « Annuler » ; la ligne dit « Code arrêté ».
3. Fais : avec un compte gratuit, tape le code de A dans la fenêtre d'abonnement.
   Tu dois voir : « Code non valable. ».
4. Fais : « Annuler » dans le message de l'administration.
   Tu dois voir : le bouton « Arrêter » revient sur la ligne.

À juger : une fois le message parti, un code arrêté n'a plus de bouton pour le rouvrir (conforme à la maquette). Veux-tu « Rouvrir » sur la ligne ?
Si ça casse : `ParrainsControleur`, `templates/admin/parrains.html.twig`, table `journal_admin`.

## Parcours 9 : le code d'un commercial (3 minutes)

Comptes : `recette-commercial@exemple.ch` (déjà sur le test), puis un compte gratuit.

1. Fais : compte du commercial, Réglages, « Parrainage ».
   Tu dois voir : son code, et la phrase « Celui qui s'abonne avec votre code paie son premier mois à moitié prix. », sans promesse de mois pour lui.
2. Fais : compte gratuit, « S'abonner », tape ce code.
   Tu dois voir : « Code de Xavier Recette appliqué. », CHF 19.50.

À juger : la phrase du commercial, jamais validée, et inexacte pour un abonnement à l'année.

## Ce qui n'est PAS couvert

- **Le commercial ne voit pas le client venu par son code.** Le code s'écrit dans `parrainage`, pas dans `artisan.apporte_par` que sa commission lit. À coder dans le chat « feuille-commercial » (D-0539).
- **Le moteur de prélèvement réel.** Tout l'argent a été joué avec le paiement simulé et l'horloge des tests. Aucun prélèvement réduit n'a traversé Payrexx, ni sur l'instance de test, ni en production. Ma recommandation tient : production après le premier renouvellement réel observé, mi-janvier.
- **Les cas 4, 5 et 9 du tableau chiffré** n'ont pas de test qui les joue tels quels (ils sont couverts par les tests voisins : à l'année des deux côtés, plusieurs filleuls).
- **Le clic « Passer à Solo » avec un mois posé** : la règle est testée, le clic ne l'est pas.
- **La phrase « Votre mois à moitié prix, grâce à … »** : vue à l'écran en local, sans test automatique ; à l'année, aucune phrase (aucun texte validé).
- **L'adresse du client derrière le mandataire de l'hébergeur** : si PHP reçoit celle du mandataire, trente codes faux ferment la saisie pour tout le monde pendant une heure. À lire sur le test (`REMOTE_ADDR`).
- **Le partage sur un vrai iPhone** : la feuille de partage n'existe pas dans un navigateur piloté. Écrans vus sous Chromium et sous WebKit au format iPhone 13, pas sur un appareil.
- **Le courriel du mois acquis dans une vraie messagerie** : lu en fichier seulement.
- **Les textes sans validation** : « Trop d'essais. Réessayez dans une heure. », « Compte supprimé », les pluriels de la rubrique (« 2 mois à moitié prix à venir. », « … vous attendent. », « 2 mois offerts sur votre prochaine année. »), la ligne de facture du parrain, la phrase du commercial, le courriel (Q6), la phrase d'explication (Q9), « Qui recommande Dicta » dans l'administration.
- **Le statut de commercial** (règles C1 à C7) : hors de ce chantier (D-0539).
- **Clause des conditions générales et page de protection des données** : pas écrites.

## État des vérifications automatiques

| Vérification | Résultat | Preuve |
|---|---|---|
| PHPStan | sans erreur | `ETAT.md`, preuves de la phase 7 |
| Suite de tests | 2787 tests, 25812 assertions, 0 échec, 2 ignorés (ceux du départ) | `ETAT.md`, preuves de la phase 7 |
| Sonde de dessin (`design-dicta`), trois largeurs | 0 défaut sur la rubrique, l'écran Abonnement, la liste « Parrains » ; sur la fenêtre, 4 px entre le titre et le contenu, dessin d'avant ce chantier | `ETAT.md`, preuves de la phase 6 ; `captures-reelles/` |
| Parcours d'argent en local, par l'interface, paiement simulé | filleul 19.50 puis 39.00 ; parrain 19.50, 19.50, 39.00 ; factures lues | `ETAT.md`, preuves de la phase 7 |
| Revue | 3 relecteurs, 14 trouvailles corrigées, 5 à trancher | `REVUE.md` |
