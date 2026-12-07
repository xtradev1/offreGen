# Parcours d'achat : rapport des lots 0 à 4

Branche `parcours-achat`, copie `~/offreGen-parcours-achat`, base `offregen_parcoursachat_test`. Rien n'est poussé ni
déployé. Un commit local par lot.

## À lire d'abord : la base de test de cette copie est mal réglée

L'utilisateur d'application `offregen_app` a `ALL PRIVILEGES` sur `offregen_parcoursachat_test` (toutes les autres bases
de test : `SELECT, INSERT, UPDATE, DELETE`). Conséquence constatée : `SchemaTest::testLUtilisateurDApplicationNePeut…`
crée la table `intrus` et efface la table `ligne`, puis plus de 1 100 tests tombent. La base n'était pas non plus
migrée (61 migrations en retard) au départ.

Ce que j'ai fait : base reconstruite (tables effacées par l'utilisateur de structure, migrations rejouées), puis chaque
suite complète lancée avec `--exclude-filter 'testLUtilisateurDApplicationNePeut'` (ces deux tests seulement). Sans
`sudo`, je ne peux pas corriger les droits. Commande à passer en root dans MariaDB :

```sql
REVOKE ALL PRIVILEGES ON `offregen_parcoursachat_test`.* FROM 'offregen_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON `offregen_parcoursachat_test`.* TO 'offregen_app'@'localhost';
```

L'utilisateur de structure a aussi `ALL PRIVILEGES` sur cette base (ailleurs, la liste habituelle) : à aligner de même.

## Lot 0 : traceur (commit e357553)

- Routes `abonnement_nouveau` (GET `/abonnement/nouveau`), `abonnement_creer` (POST `/abonnement`), `abonnement`
  (GET `/abonnement`), droit `ARTISAN`, CSRF par le noyau.
- `src/Http/Controleur/AbonnementControleur.php`, `templates/abonnement_nouveau.html.twig`, `templates/abonnement.html.twig`.
- Test : `tests/Http/AbonnementTest.php` (rouge 404, puis 200, 303, 200).

## Lot 1 : migration (commit 58003a5)

- `migrations/Version20261206100001.php` : table `abonnement` (colonnes du plan, `numero` unique, clé étrangère vers le
  compte sans `ON DELETE CASCADE` : une facture retient son compte ; `marque_par` en `SET NULL`), et sur `artisan` :
  `rappel_gratuit_4_le`, `rappel_gratuit_5_le`, `rappel_gratuit_j2_le`, `rappel_gratuit_j7_le`, `avis_plafond_le`,
  `plafond_vu_le` (DATETIME NULL), `rappel_offre_vu` (TINYINT UNSIGNED NOT NULL DEFAULT 0).
- `down()` joué puis `up()` rejoué sur la base de test ; `migrations:up-to-date` : « Up-to-date ».
- `tests/Outils/BaseDeTest.php` : `abonnement` vidé avant `artisan`.
- Test : `tests/Donnees/ColonnesAbonnementTest.php` (colonnes, types, défauts, index unique, règles des clés).

## Lot 2 : règles et droit de dicter (commit 96cdc91)

- `src/Compte/Abonnement.php` : `FORMULES`, `JOURS_POUR_PAYER`, `MOIS`, `ATTENTE/PAYE/ANNULE`, `periode()`, `echeance()`,
  `etat()`, `fenetreDuMois()`, `montant()`, `offres()`, `dateEnClair()`, `prix()`, `jour()`. Jours du calendrier de
  Zurich ; fin de période incluse, même règle de fin de mois que `MoisGratuit::fin` (testé sur six dates).
- `src/Donnees/DepotAbonnements.php` (porté par compte) : `ouvrir()` sous verrou de la ligne du compte, numéro suivant de
  l'année (`DICTA-AAAA-NNNN`, suite globale, réessai sur doublon de l'index), référence `QrFacture::reference` figée ;
  `courant()`, `parId()`, `annuler()`, `premierPaiement()`.
- `src/Compte/DroitDeDicter.php`, `Conteneur::droitDeDicter()`, `Conteneur::abonnements()`.
- `DepotEnregistrements::recus(?depuis, ?avant)` : le même compte que le plafond, borné.
- Points d'entrée : `ImportControleur::refusDuCompte` (envoi et tranches) et `RangementControleur::reessayer`.
- `templates/_nouvelle_offre.html.twig` : le refus de la feuille vient de `droit_de_dicter()`.
- `Conteneur::etatCompteGratuit` rend `null` quand l'abonnement est actif : plus de ruban, le micro dicte.
- Trois textes dans `config/textes-onboarding.json` : `ab.refus.retard`, `ab.refus.quota.mois`, `ab.refus.quota.an`.
- Tests : `tests/Compte/AbonnementTest.php` (11), `tests/Http/DroitDeDicterTest.php` (11 : plafond, réouverture et micro,
  retard puis paiement, terme, annulation, quota au mois avec échec non compté, compteur à l'année, tranches, relance,
  compte sans plafond, isolation du droit).

## Lot 3 : QR-facture (commit ccf951e)

- `src/Compte/FactureAbonnement.php` (`Conteneur::factureAbonnement()`) : `venteOuverte()`, `sectionPaiement()`, `pdf()`,
  `iban()`. Créancier des réglages `VENTE_*`, débiteur l'entreprise du compte (omis si son adresse ne passe pas la norme).
- `templates/document/abonnement.html.twig` : A4, en-tête du créancier, ligne « Dicta Solo, du … au … », total,
  « TVA : non assujettie », section de paiement au bas de la page (`_paiement.html.twig`, styles de `document.css`).
- `src/Compte/CourrielsAbonnement.php` (`Conteneur::courrielsAbonnement()`) : facture à l'artisan (PDF joint), avis à
  l'adresse de contact, « Paiement reçu, merci ».
- `AbonnementControleur` complet ; routes `abonnement_facture` (GET `/abonnement/{id}/facture.pdf`) et
  `abonnement_annuler` (POST `/abonnement/{id}/annuler`), cas ajoutés à `IsolationRoutesTest` (et `abonnement` dans les
  données de B relues).
- `.env.example` : `VENTE_IBAN`, `VENTE_CREANCIER`, `VENTE_RUE`, `VENTE_NPA`, `VENTE_LOCALITE`, vides.
- Fonction Twig `vente_ouverte()`.
- Tests : `tests/Compte/FactureAbonnementTest.php` (7 ; la charge utile relue ligne à ligne et reconstruite par
  `sprain/swiss-qr-bill` : 0 violation, même texte rendu), `tests/Http/AbonnementTest.php` (11).

## Lot 4 : administration (commit : voir la fin)

- `DepotEquipe::offresGratuitesFaites()`, `marquerPlafondVu()`, `noterAvisPlafond()`.
- `src/Donnees/DepotAbonnementsEquipe.php` (`Conteneur::abonnementsEquipe()`), sous `PorteeEquipe` : `enAttente()`,
  `duCompte()`, `parId()`, `marquerPaye()`, `annuler()`.
- `AdminControleur` : filtres `?type=offres_faites` et `?type=paiements` (administrateur seul, sinon « Tous ») ;
  `artisanVu()`, `abonnementPaye()`, `abonnementAnnuler()`, `abonnementFacture()` ; bloc « Abonnement » de la fiche ;
  `metier()` devenue publique (réutilisée par l'avis). Gestes notés dans `journal_admin` (`plafond_vu`,
  `abonnement_paye`, `abonnement_annule`).
- Routes `Route::ADMIN` : `admin_artisan_vu`, `admin_abonnement_paye`, `admin_abonnement_annuler`,
  `admin_abonnement_facture`.
- `src/Compte/AvisPlafond.php` (`Conteneur::avisPlafond()`) : appelé par `ImportControleur` après chaque dictée rangée.
- Test : `tests/Http/AdminAbonnementsTest.php` (10 : filtres invisibles au modérateur et au commercial, offres faites puis
  « Vu », courriel sans téléphone, abonné hors du filtre, paiements puis « Marquer payé » et son courriel, 409 au second,
  annulation, PDF, bloc sans gestes pour le modérateur, 404 pour modérateur, commercial et artisan, 403 sans jeton, avis
  de la 5e offre une seule fois et sans téléphone, aucun avis avant le plafond).

## Décisions fragiles du plan, vérifiées dans le code

1. Vraie : `QrFacture::section` prend le créancier en paramètres, sans réglages de compte.
2. Vraie : `DocumentPdf::rendre` prend n'importe quel HTML ; le gabarit neuf est autonome (il n'étend pas
   `document/_base.html.twig`) et reprend `document.css` pour la section.
3. Fausse en partie : la dictée entre aussi par `POST /dictees/{cle}/tranches` (déjà couvert, même `refusDuCompte`) et
   par la relance d'un échec (`RangementControleur::reessayer`), qui redonne une dictée qui compte : le droit y est
   ajouté. L'essai de la page de vente (`EssaiControleur`) vise des comptes de visiteur (démos) et `DicteesControleur::
   rejouer` l'administration : non concernés.

## Écarts avec le plan, et pourquoi

- `DepotAbonnements::ouvrir(formule, rythme, maintenant, iban)` : un quatrième paramètre. La référence QR dépend de l'IBAN
  (QR-IBAN ou non) ; le dépôt ne lit pas le `.env`.
- `FactureAbonnement::sectionPaiement(array, Reglages)` et `pdf(array, Reglages)` au lieu de `array $compte` : le débiteur
  est l'entreprise et l'adresse des réglages du compte, déjà portées par `Reglages`.
- « Variante équipe » : une classe à part, `DepotAbonnementsEquipe`, sur le modèle de `DepotEquipe`.
- Deux classes en plus : `CourrielsAbonnement` (les courriels du parcours) et `AvisPlafond` (SPEC E2).
- `DroitDeDicter::pour()['abonnement']` porte aussi `etat`.

## Choix faits sur des cas que la SPEC ne tranche pas (à confirmer par Xavier)

- Facture en retard ou annulée alors qu'il reste des offres gratuites (abonné avant le plafond, rien dicté) : le compte
  dicte ses offres gratuites restantes. La SPEC dit « la dictée se referme » en pensant au plafond atteint.
- Quota : compté depuis le début de la fenêtre du mois, mais jamais avant la demande (une dictée gratuite du matin ne
  mange pas le premier mois).
- « Au premier abonnement du compte seulement » (garantie dans le courriel) : tant que le compte n'a jamais payé
  (`premierPaiement() === null`). Un abonnement annulé sans paiement ne la consomme pas.
- Seul un compte gratuit (`CompteGratuit::est`) s'abonne ; tout autre compte est renvoyé à `/formules` (GET et POST).
- Une demande pendant qu'un abonnement est actif ou en retard ramène à `/abonnement` ; terminé ou annulé, une nouvelle
  demande est permise (« Reprendre un abonnement »).
- L'administrateur peut annuler un abonnement payé (remboursement réglé à la main) ; l'artisan, seulement en attente.
- L'avis de la 5e offre part à la réception de la dictée qui atteint le plafond, avant que l'offre soit prête.
- Écran de la facture en retard : le titre « Votre abonnement est ouvert » et « Dicter une offre » disparaissent, la
  phrase du refus de dicter les remplace. Payé : « Vous êtes abonné à Dicta Solo. 20 offres par mois. » et le PDF.
- Le PDF se rend à chaque demande avec les réglages du moment : la référence est figée, l'IBAN ne l'est pas.

## Textes non relus (hors SPEC)

- PDF : « Facture », « N° », « Date », « Échéance », « Désignation », « Montant CHF », « Total », « Facture annulée le … ».
- Écran : « Choisissez au mois ou à l'année. » (rythme inconnu), « Abonnement annulé » (message), le titre « Abonnement ».
- Administration et avis à Xavier (internes, libres selon la SPEC) : « Abonnement demandé : … », « Offres gratuites
  faites : … », « … a dicté sa 5e offre gratuite, la dernière. », libellés du bloc et des filtres.
- La phrase de la vente fermée était déjà marquée « non relu » dans la SPEC.

## Non vérifié

- Aucune recette au navigateur ; aucun écran regardé. Les deux écrans de l'artisan et les blocs de l'administration
  sont fonctionnels, sans l'habillage de la maquette (lot 5).
- Mise en page du PDF : vérifiée par le texte extrait (une page, mentions présentes, section dans les flux), pas à l'œil.
- Envoi réel des courriels (SMTP) : seulement la messagerie en fichiers des tests.
- Numérotation sous vraie concurrence : verrou et réessai écrits, pas éprouvés par deux processus.
- Migration sur la base de développement et sur le site de test : non jouée.
- Coût : `compte_gratuit()`, `droit_de_dicter()` et `abonnement()` relisent chacun le droit à chaque page (quelques
  requêtes de plus par écran), non mesuré.

## Pour les lots 5 et 6

Fonctions Twig :
- `abonnement()` : l'abonnement non annulé le plus récent du compte connecté, colonnes de la table plus `etat`
  (`actif`, `retard`, `termine`) ; `null` sans abonnement ou pour un compte qui n'est pas gratuit.
- `droit_de_dicter()` : `{ouvert, motif (null|gratuit|retard|termine|quota), refus, abonnement, restantes}`.
- `vente_ouverte()` : booléen.
- `compte_gratuit()` : inchangée, mais `null` quand l'abonnement est actif (ruban et carte s'effacent d'eux-mêmes). En
  retard ou terminé, elle redit « épuisé » : le micro mène encore à `/formules` ; le cadenas du lot 5 doit lire
  `droit_de_dicter().motif` pour ouvrir la fenêtre ou la facture.

Routes : `GET /abonnement/nouveau?rythme=mois|an` (à ouvrir avec `data-en-feuille`), `POST /abonnement` (champ
`rythme`), `GET /abonnement`, `GET /abonnement/{id}/facture.pdf`, `POST /abonnement/{id}/annuler`.

Méthodes : `Conteneur::droitDeDicter()->pour(int)`, `Conteneur::abonnements(Portee)` (`courant()`, `parId()`,
`premierPaiement()`), `Abonnement::etat()`, `fenetreDuMois()` (`debut`, `suivante` : la date du compteur « jusqu'au »
est la veille de `suivante`), `dateEnClair()`, `prix()`, `offres()`, `DepotEnregistrements::recus(depuis, avant)`,
`Conteneur::courrielsAbonnement()`, `Conteneur::factureAbonnement()`.

Lot 6 : les rappels s'arrêtent dès qu'un abonnement existe en `attente` ou `paye` (`DepotAbonnements::courant()`) ; les
colonnes `rappel_gratuit_4_le`, `rappel_gratuit_5_le`, `rappel_gratuit_j2_le`, `rappel_gratuit_j7_le` existent, à noter
avant l'envoi par un `UPDATE … WHERE … IS NULL`, comme `DepotEquipe::noterAvisPlafond()`.
