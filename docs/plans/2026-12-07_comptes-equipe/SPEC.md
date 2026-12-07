# Comptes Équipe à 3 utilisateurs : spécification

Origin : projet 44, tâche 677. Demande de Xavier du 2026-12-07 (« 3 utilisateurs d'abord »), après sa recette du
parcours d'achat : Équipe doit s'acheter dans l'application, et ce qu'elle vend doit exister.

## Problème

Constaté dans le dépôt (inventaire du 2026-12-07, vérifié aux lignes citées) :

- La table `artisan` est à la fois l'entreprise cliente et la personne qui se connecte. La session garde
  `artisan_id` (`src/Compte/Authentification.php:21`), chaque requête reçoit l'attribut `_artisan`, et toutes les données
  sont rangées par `Portee(artisanId)`. Une entreprise ne peut donc avoir qu'une personne.
- « Équipe » désigne aujourd'hui le personnel de Dicta (administrateur, modérateur, commercial : `src/Compte/Role.php`,
  `src/Compte/Equipe.php`). Aucune notion de plusieurs personnes chez un client.
- `Abonnement::FORMULES` a déjà les prix d'Équipe, sans quota d'offres ; `Abonnement::EN_LIGNE = ['solo']`.
- La carte Équipe annonce « 3 utilisateurs » et « Bientôt disponible. » (en production depuis `12cf9e4`).

## Utilisateurs

| Qui | Ce qu'il fait |
|---|---|
| Titulaire | La personne qui a ouvert le compte. Seul à inviter, retirer, payer (abonnement, factures, passage à Équipe) et régler l'entreprise (coordonnées, logo, couleurs, conditions, TVA, prix du catalogue). |
| Utilisateur invité | Dicte, corrige, envoie, suit et facture les offres ; voit et modifie toutes les offres, clients et factures de l'entreprise. N'a ni réglages de l'entreprise ni abonnement. |
| Xavier (administrateur) | Voit les utilisateurs d'une entreprise dans sa fiche. Change le titulaire à la main si besoin. |

## Périmètre

Décisions de Xavier du 2026-12-07 : chacun voit tout ; le titulaire seul gère ; un Solo passe à Équipe dès la demande.

1. **Entreprise et personne séparées.** Une table des personnes (courriel, mot de passe, second facteur, version de
   session, guides vus, préférences de courriel) rattachée à l'entreprise (`artisan`). Les données restent rangées
   par entreprise : `Portee`, `_artisan` et les 22 tables à `artisan_id` ne changent pas. La session garde en plus la
   personne. Chaque compte existant devient une entreprise avec une personne, son titulaire, sans rien perdre.
2. **Achat d'Équipe.** « Choisir Équipe » sur la page des formules ouvre la fenêtre d'abonnement à CHF 88 par mois ou
   CHF 948 par an, QR-facture à 5 jours, comme Solo. Quota : 100 offres par mois, partagées par l'entreprise.
3. **Passage de Solo à Équipe** dès la demande : une facture Équipe pour une période qui commence le jour même ; le reste
   de la période Solo payée est déduit, au jour près. La période Solo se termine ce jour-là.
4. **Inviter.** Le titulaire d'un compte Équipe (abonnement actif) invite jusqu'à 2 personnes par leur courriel.
   L'invité reçoit un lien à usage unique, 7 jours, et choisit son mot de passe (même mécanisme que `jeton_acces`).
5. **Retirer.** Le titulaire retire un utilisateur : sa session tombe à la requête suivante, ses offres restent à
   l'entreprise avec son nom.
6. **Qui a dicté.** Chaque offre garde la personne qui l'a dictée ; la liste et l'offre l'affichent quand l'entreprise
   a plus d'une personne.
7. **Écrans réservés.** Réglages de l'entreprise, abonnement, factures d'abonnement, utilisateurs : titulaire seul,
   404 pour un invité (règle d'isolation du dépôt).
8. **Fin d'Équipe.** Abonnement Équipe terminé ou en retard : les invités ne peuvent plus dicter, comme le titulaire ;
   ils gardent l'accès en lecture et l'envoi des offres déjà faites, comme un compte gratuit au bout de ses offres.

## Hors périmètre

- Plus de 3 personnes, ou plusieurs équipes : « Besoin de plus ? », sur appel.
- Des droits plus fins (un invité qui ne voit que ses offres, un second titulaire) : écartés le 07.12 par Xavier.
- Repasser d'Équipe à Solo : sur appel, à la main.
- Changer de titulaire depuis l'application : par Xavier, dans l'administration.
- Payrexx, renouvellement automatique : chantiers à part (Origin 469).
- L'équipe de Dicta (rôles, commerciaux) : inchangée.

## Critères de succès

- Un artisan gratuit achète Équipe depuis la page des formules et dicte tout de suite.
- Un abonné Solo passe à Équipe ; la facture déduit le reste de sa période ; le montant se vérifie à la main.
- Le titulaire invite une personne ; elle reçoit le courriel, choisit son mot de passe, se connecte, voit les offres
  de l'entreprise, en dicte une ; le titulaire la voit dans sa liste.
- La 101e offre du mois est refusée, quelle que soit la personne qui dicte.
- Un invité n'atteint ni les réglages de l'entreprise, ni l'abonnement, ni les utilisateurs (404), même par l'adresse.
- Le titulaire retire l'invité ; sa session suivante est refusée.
- Les comptes existants (Solo, gratuits, démos, équipe de Dicta) se connectent comme avant ; la suite complète reste
  verte ; `IsolationRoutesTest` couvre chaque nouvelle route.

## Contraintes

- `CODING_RULES.md` ; profil `.claude/atoz-profile.md` ; tailles de toucher ; textes dans `config/textes-onboarding.json`
  relus par `relecteur-xtradev` ; aucune promesse d'appel ; maquette cliquable avant le code (changement de parcours).
- Migration additive puis reprise des données, jouable en production sans arrêt, testée sur une copie anonymisée.
- Réutiliser : `jeton_acces` et `LiensAcces`, `Abonnement`, `DroitDeDicter`, `FactureAbonnement`, `QrFacture`.
- Sécurité : surface sensible (connexion, droits, isolation) : revue lourde en phase 7.

## Risques et points à trancher

1. **Courriels de l'application** : « offre prête » et « dictée échouée » à la personne qui a dicté ; facture, rappels
   de paiement, courriel des relances de la semaine au titulaire seul. Proposé, à confirmer.
2. **Un courriel déjà client** (Solo ou gratuit ailleurs) invité dans une autre entreprise : refusé avec un message ;
   une personne n'appartient qu'à une entreprise. Proposé, à confirmer.
3. **Invitations avant paiement** : possibles dès la demande d'abonnement Équipe (la dictée s'ouvre déjà dès la
   demande), ou seulement une fois payé. Proposé : dès la demande.
4. **Reprise des données** : la colonne `courriel` et le mot de passe quittent `artisan` ; toute requête qui les lit
   (connexion, oubli, second facteur, administration, une dizaine de classes de courriels) change. C'est la plus grosse
   part du travail et le premier risque de régression.
5. **Calcul du prorata** au jour près sur un abonnement à l'année : arrondi au franc, en faveur du client. Proposé.
