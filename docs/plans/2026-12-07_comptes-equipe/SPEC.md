# Comptes Équipe à 3 utilisateurs : spécification

Origin : projet 44, tâche 677. Demande de Xavier du 2026-12-07 (« 3 utilisateurs d'abord »), après sa recette du
parcours d'achat : Équipe doit s'acheter dans l'application, et ce qu'elle vend doit exister.

## Mise à jour du 2026-12-14 (fait foi sur les points qu'elle cite)

Gate intention passé : Xavier, `docs/plans/2026-12-14_avant-lancement/PLAN-avant-lancement.html`, réponses Q1 à Q3
(registre D-0354, D-0355). Le reste de cette spécification tient.

- **Paiement par Payrexx** (en service sur le test depuis le 08.12) à la place de la QR-facture à 5 jours (point 2).
  Équipe entre dans `Abonnement::EN_LIGNE`.
- **Prix** (D-0295, D-0308), à la place de 88 et 948 : lancement 79 par mois ou 852 par an (71 x 12), plein tarif 99
  par mois ou 1 068 par an. Quota : 100 offres par mois, partagées (D-0311 laisse Équipe à 100).
- **Q1 A, quand l'invité dicte** (tranche D-0114 contre D-0045 et D-0049) : l'achat d'Équipe ou le passage depuis Solo
  ne prend effet qu'au paiement confirmé par Payrexx. Les invitations s'ouvrent à ce moment-là, pas à la demande.
  Remplace « dès la demande » des points 3 et 4 et le point 3 de « Tranché par Xavier ».
- **Q2, sans les formules réglables** (remplace D-0115 sur l'ordre des chantiers) : les places sont une constante,
  `'places' => 3` dans `Abonnement::FORMULES`. Le point 9 sort du lot, avec le critère « formule à 5 places » et les
  formules sur mesure. Ce chantier ne dépend plus de la tâche 685.
- **Délai de grâce retiré** (D-0269) : Équipe est bloquée tout de suite quand un prélèvement est refusé, comme Solo
  (`grace_jours` passe de 2 à 0).
- **Interface** : les écrans neufs suivent la refonte (règles `design-dicta`) ; la rubrique Équipe des réglages
  n'apparaît pas sur un compte seul (D-0127).
- **Base de code** : branche `comptes-equipe-2`, partie de `522c7fb` (version du test au 14.12, refonte et Payrexx
  compris). L'ancienne branche `comptes-equipe` (07.12) ne porte que des documents.
- **À vérifier au plan** : la déduction au jour près (D-0112) avec Payrexx. Le changement de montant d'un abonnement
  a été prouvé sur le test le 11.12 (journal du chantier Payrexx) ; aucune déduction n'est codée à ce jour.

## Mise à jour du 2026-12-14, après le prototype (fait foi sur les points qu'elle cite)

Gate visuel passé : réponses de Xavier au prototype `PROTOTYPE-comptes-equipe.html` (dossier Windows du dépôt),
registre D-0356 à D-0362, « tu peux déjà avancer ».

- **Adresse déjà utilisée (remplace la fin du point 4 et son critère)** : le refus tombe chez le titulaire, au moment
  d'inviter : « Cette adresse est déjà associée à un compte Dicta. Essayez-en une autre. » (D-0360). Plus de seconde
  adresse confirmée par lien côté invitée. Si l'adresse a été prise entre l'invitation et l'arrivée, la page du lien
  dit : « Cette adresse est déjà associée à un compte Dicta. Demandez à <titulaire> de vous inviter avec une autre
  adresse. » Nouveau critère : le titulaire qui invite l'adresse d'un autre compte reçoit ce refus, et rien ne part.
- **Invitations (D-0358)** : une invitation en attente prend une place ; « Annuler l'invitation » la libère et rend le
  lien inutilisable ; « Renvoyer » repart pour 7 jours.
- **Passage de Solo à Équipe (D-0357)** : le non utilisé de Solo est déduit du premier paiement, la fenêtre montre
  trois lignes (prix d'Équipe, Solo non utilisé, à payer aujourd'hui), la facture les reprend. Moyen retenu au plan :
  le mécanisme des codes de promotion (`abonnement.reduit_restant`, `prix_normal_centimes`, `PrixNormalPayrexx`,
  `PUT Subscription` essayé le 11.12) ; l'abonnement Solo est résilié chez Payrexx au paiement confirmé.
- **Liste des offres (D-0359)** : sélecteur « Mes offres » / « Toutes ». Départ : ses offres pour un membre, toutes
  pour le titulaire ; le choix est retenu pour chaque personne. C'est un filtre d'affichage : la règle « chacun voit
  tout » (D-0109) tient, et « un invité qui ne voit que ses offres » reste hors périmètre en tant que droit.
- **Retard de paiement, vu par un membre (D-0361)** : « Abonnement non payé, dictée fermée. Voir avec <titulaire>. »
  Message du micro : « Abonnement non payé, dictée fermée. »
- **Formules au téléphone (D-0356)** : cartes en carrousel à deux points ; sous le prix par mois, en petit, « 420
  francs facturés annuellement » ou « Facturé chaque mois ». Change aussi la page des formules de Solo.
- **Lien d'invitation expiré** : sans bouton (l'invitée n'a pas de mot de passe).
- **En attente de Xavier (non bloquant pour le plan)** : ordre des rubriques des réglages (I1) et ce qu'un invité a
  (I2), proposés dans le prototype, parcours 9.
- **Passage depuis Solo à l'année (D-0364)** : seulement vers Équipe à l'année (852 moins le non utilisé de Solo,
  toujours positif) ; Équipe au mois n'est pas proposé dans ce cas.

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

Décisions de Xavier du 2026-12-07 : chacun voit tout ; le titulaire seul gère ; un Solo passe à Équipe dès la demande ;
aucune limite de personnes dans le code, le nombre de places vient de la formule (3 par défaut pour Équipe), réglable
par Xavier en quelques clics, et Xavier crée des formules sur mesure après discussion avec le client.

1. **Entreprise et personne séparées.** Une table des personnes (courriel, mot de passe, second facteur, version de
   session, guides vus, préférences de courriel) rattachée à l'entreprise (`artisan`). Les données restent rangées
   par entreprise : `Portee`, `_artisan` et les 22 tables à `artisan_id` ne changent pas. La session garde en plus la
   personne. Chaque compte existant devient une entreprise avec une personne, son titulaire, sans rien perdre.
2. **Achat d'Équipe.** « Choisir Équipe » sur la page des formules ouvre la fenêtre d'abonnement à CHF 88 par mois ou
   CHF 948 par an, QR-facture à 5 jours, comme Solo. Quota : 100 offres par mois, partagées par l'entreprise ;
   places : 3, titulaire compris. Prix, quota et places viennent de la table des formules (chantier « Formules
   réglables », tâche 685, branche `formules-reglables`, qui passe avant celui-ci), jamais d'une constante.
3. **Passage de Solo à Équipe** dès la demande : une facture Équipe pour une période qui commence le jour même ; le reste
   de la période Solo payée est déduit, au jour près, arrondi aux 5 centimes en faveur du client. La période Solo se
   termine ce jour-là.
4. **Inviter.** Dès la demande d'abonnement Équipe (achat ou passage depuis Solo), le titulaire invite par courriel
   autant de personnes que sa formule a de places, lui compris. L'invité reçoit un lien à usage unique, 7 jours, et
   choisit son mot de passe (même mécanisme que `jeton_acces`). Un courriel n'appartient qu'à une entreprise. Si
   l'adresse invitée sert déjà ailleurs, la page du lien le dit et propose deux voies : entrer une autre adresse,
   confirmée par un lien envoyé à cette adresse, ou attendre que l'autre compte soit fermé (point 10).
5. **Retirer.** Le titulaire retire un utilisateur : sa session tombe à la requête suivante, ses offres restent à
   l'entreprise avec son nom.
6. **Qui a dicté.** Chaque offre garde la personne qui l'a dictée ; la liste et l'offre l'affichent quand l'entreprise
   a plus d'une personne.
7. **Écrans réservés.** Réglages de l'entreprise, abonnement, factures d'abonnement, utilisateurs : titulaire seul,
   404 pour un invité (règle d'isolation du dépôt).
8. **Fin d'Équipe.** Abonnement Équipe terminé ou en retard : les invités ne peuvent plus dicter, comme le titulaire ;
   ils gardent l'accès en lecture et l'envoi des offres déjà faites, comme un compte gratuit au bout de ses offres,
   le temps que ce soit réglé.
9. **Formules réglables.** Chantier à part (tâche 685, branche `formules-reglables`) : places sans plafond, 3 par
   défaut pour Équipe, changements programmés à une date, formules sur mesure. Celui-ci lit les places dans la table.
10. **Fermer un compte, par Xavier.** Depuis la fiche du client, Xavier ferme le compte à la demande de son titulaire :
   l'accès est coupé tout de suite, les données partent 30 jours après (sur le modèle de `SuppressionDemos`), et le
   courriel est libéré à ce moment-là.

## Hors périmètre

- Tout ce qui règle les formules (écran d'administration, changement programmé, sur mesure) : tâche 685.
- La fermeture de compte par le client lui-même : Xavier la fait depuis l'administration (07.12).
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
- Une formule à 5 places (réglée dans la tâche 685) laisse le titulaire inviter 4 personnes ; la 5e est refusée.
- Une invitée dont l'adresse sert déjà ailleurs entre une autre adresse, la confirme et se connecte.
- Xavier ferme un compte : la connexion est refusée aussitôt ; 30 jours après, le courriel peut être invité.
- Les comptes existants (Solo, gratuits, démos, équipe de Dicta) se connectent comme avant ; la suite complète reste
  verte ; `IsolationRoutesTest` couvre chaque nouvelle route.

## Contraintes

- `CODING_RULES.md` ; profil `.claude/atoz-profile.md` ; tailles de toucher ; textes dans `config/textes-onboarding.json`
  relus par `relecteur-xtradev` ; aucune promesse d'appel ; maquette cliquable avant le code (changement de parcours).
- Migration additive puis reprise des données, jouable en production sans arrêt, testée sur une copie anonymisée.
- Réutiliser : `jeton_acces` et `LiensAcces`, `Abonnement`, `DroitDeDicter`, `FactureAbonnement`, `QrFacture`.
- Sécurité : surface sensible (connexion, droits, isolation) : revue lourde en phase 7.

## Tranché par Xavier le 2026-12-07

1. Courriels : « offre prête » et « dictée échouée » à la personne qui a dicté ; facture, rappels de paiement, relances
   de la semaine au titulaire seul.
2. Un courriel, une entreprise. Un titulaire Solo invité ailleurs : fermer son compte (30 jours) ou utiliser une
   autre adresse par le lien d'invitation. La fermeture se fait par Xavier dans l'administration.
3. Invitations dès qu'il y a un abonnement Équipe, achat ou passage depuis Solo.
4. Prorata au jour près, arrondi aux 5 centimes en faveur du client.
6. Formules réglables : branche à part, changements « programmés » à une date (tâche 685).
5. Fin d'Équipe ou retard : les invités gardent la lecture et l'envoi le temps que ce soit réglé.

## Risques et points à trancher

1. **Reprise des données** : la colonne `courriel` et le mot de passe quittent `artisan` ; toute requête qui les lit
   (connexion, oubli, second facteur, administration, une dizaine de classes de courriels) change. C'est la plus grosse
   part du travail et le premier risque de régression.
2. **Ordre des chantiers** : les formules réglables (685) se fusionnent avant ; la branche `comptes-equipe`
   repart alors de `chantier-voix-offre`.
