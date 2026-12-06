# Recette : parcours d'achat

Site de test : `https://easy-offres.xtradev.ch`. Tout se joue au téléphone, sauf le scénario 5.
Les courriels du test arrivent tous dans la boîte de Xavier.

## Préalables

- [x] Migrations jouées sur le test : `Version20261206100001` (abonnements), `Version20261206170001` (interrupteur des rappels).
- [x] Branche déployée : `test-assemblage` (versions de l'offre et parcours d'achat réunis).
- [x] Réglages de vente posés dans le `.env` du test (`VENTE_*` : IBAN, créancier, adresse).
- [x] Trois comptes gratuits inventés, mots de passe dans `~/.offregen-test-achat-comptes` (WSL) :

| Compte | État | Sert au scénario |
|---|---|---|
| `achat-2@exemple.ch` | 2 offres faites, 3 restantes | 1 |
| `achat-4@exemple.ch` | 4 offres faites, 1 restante | 2 |
| `achat-5@exemple.ch` | 5 offres faites | 3 |

## Scénario 1 : du ruban à la facture

Compte `achat-2@exemple.ch`.

1. Ouvrir « Mes offres ».
2. Toucher « Continuer avec Solo · dès CHF 39 par mois » sur la carte.
3. Dans la fenêtre, laisser « Au mois », toucher « S'abonner · CHF 44 ».
4. Sur l'écran de la facture, toucher « Télécharger la facture (PDF) ».
5. Revenir à « Mes offres ».

Attendu : le ruban dit « Plus que 3 offres gratuites » avec sa jauge ; la carte dit « CHF 4’310 chiffrés en 2 offres » ;
la fenêtre s'ouvre sur le mois ; l'écran dit « Votre abonnement est ouvert » et montre la QR-facture de CHF 44.00 à
votre IBAN ; le PDF s'ouvre ; deux courriels arrivent (« Votre facture Dicta Solo », avec le PDF, et l'avis de la
demande) ; de retour sur la liste, plus de ruban ni de carte, et le micro dicte.

Si ça casse : `src/Http/Controleur/AbonnementControleur.php`, la table `abonnement`, la console du navigateur.

## Scénario 2 : la dernière offre gratuite

Compte `achat-4@exemple.ch`.

1. Ouvrir « Mes offres » : le ruban est en couleur d'alerte, « Dernière offre gratuite ».
2. Dicter une offre (une vraie dictée, courte).
3. Ouvrir l'offre quand elle est prête.

Attendu : la fenêtre « C'était votre dernière offre gratuite » s'ouvre par-dessus l'offre, avec « S'abonner à Solo »,
« 30 jours satisfait ou remboursé. », « Voir les formules » et « Plus tard ». « S'abonner à Solo » ouvre la fenêtre
d'abonnement. Dans les 10 minutes, deux courriels : le rappel « Vos 5 offres gratuites sont faites », et l'avis « … a
dicté sa 5e offre gratuite ».

Si ça casse : `src/Http/Controleur/OffreControleur.php` (`fin_gratuite`), `src/Compte/RappelsGratuits.php`.

## Scénario 3 : offres faites, micro au cadenas

Compte `achat-5@exemple.ch`.

1. Ouvrir « Mes offres ».
2. Toucher le micro.
3. Fermer la fenêtre, ouvrir « Plus », « Réglages », « Abonnement ».
4. Ouvrir « Les formules » depuis la fenêtre (« Équipe ou sur mesure »).

Attendu : le ruban dit « Vos 5 offres gratuites sont faites » ; le micro porte un cadenas et la bulle « S'abonner pour
dicter » ; il ouvre la fenêtre d'abonnement ; les réglages disent « Vous avez utilisé vos 5 offres gratuites. » ; la
page des formules a sa bascule « Au mois / À l'année », « Choisir Solo », la garantie, et Équipe sur « Réserver un appel ».
Depuis le 6 décembre au soir, la page suit l'image de Xavier (pastille « Prix de lancement », deux cartes, « Inclus
dans toutes les formules », « Besoin de plus ? ») et la fenêtre d'abonnement dit « à payer dans les 5 jours ».

## Scénario 4 : annuler, reprendre

Compte du scénario 1, une fois abonné.

1. « Plus », « Réglages », « Abonnement », « Annuler cet abonnement », confirmer.
2. Reprendre un abonnement, à l'année cette fois.

Attendu : sans dictée entre les deux, le second abonnement s'ouvre comme le premier (« Votre abonnement est ouvert »,
CHF 468.00). Après une dictée faite pendant le premier, le second attend le paiement : « Paiement en attente · dictée
fermée ».

## Scénario 5 : l'administration (à l'ordinateur)

Votre compte administrateur du test.

1. « Clients », filtre « Offres gratuites faites ».
2. Filtre « Paiements à vérifier », ouvrir la fiche du compte du scénario 1.
3. « Marquer payé ».

Attendu : `achat-5` paraît dans le premier filtre avec son métier, « 5 offres sur 5 », le total chiffré, et le courriel
à défaut de téléphone ; « Vu » le retire. Le second filtre montre la facture `DICTA-2026-…` en attente ; « Marquer
payé » la passe à payée et envoie « Paiement reçu, merci ».

Si ça casse : `src/Http/Controleur/AdminControleur.php`, `src/Donnees/DepotAbonnementsEquipe.php`.

## Scénario 6 : couper les rappels

Compte `achat-4@exemple.ch`, avant le scénario 2.

1. « Plus », « Réglages », « Courriels », décocher « Rappels de fin d'offres gratuites », enregistrer.

Attendu : après la dictée du scénario 2, le rappel « Vos 5 offres gratuites sont faites » ne part pas ; l'avis à Xavier, si.

## Ce qui n'est PAS couvert

- Les rappels de 2 et 7 jours : ils demandent d'attendre ; couverts par les tests seulement.
- Le quota de 20 offres par mois et la fin de la période : couverts par les tests seulement.
- Payrexx, la carte, TWINT, le renouvellement : hors chantier (Origin 469).
- La formule Équipe à plusieurs utilisateurs : hors chantier.
- La suppression à 6 mois : lot à part.
- Un vrai iPhone avec Safari : à faire par Xavier ; la recette automatique tourne sur Chromium.
- La production : rien n'y est déployé.

## État des vérifications automatiques

| Vérification | Résultat | Preuve |
|---|---|---|
| Analyse statique | sans erreur sur l'assemblage | `ETAT.md`, Preuves |
| Suite de tests | 2271 tests verts sur l'assemblage | `ETAT.md`, Preuves |
| Revue | trois lentilles, un bloquant corrigé | `REVUE.md` |
| Recette au navigateur sur le test | 15 constats verts, téléphone et ordinateur ; administration non jouée | `ETAT.md`, Preuves |
