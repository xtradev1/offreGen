# Parcours d'achat : corrections des trois relectures

Copie `~/offreGen-parcours-achat`, branche `parcours-achat`, base `offregen_parcoursachat_test`. Départ : `c574dd3`
(2183 tests verts). Rien n'est poussé ni déployé, aucun serveur lancé. Chaque correction a son test, vu rouge contre le
code d'avant puis vert.

## Point par point

| # | Fait | Fichiers | Test ajouté |
|---|---|---|---|
| 1 | oui | `src/Compte/Abonnement.php` (`etat`), `src/Donnees/DepotAbonnements.php` (`dicteeAvantPaiement`), `src/Donnees/DepotAbonnementsEquipe.php`, `src/Compte/CourrielsAbonnement.php` | `Http\AbonnementTest::testUnAbonnementRedemandeApresUneAnnulationNOuvreLaDicteeQuAuPaiement`, `Http\DroitDeDicterTest::testApresUnAbonnementTermineSansPaiement…`, `…PayePuisRembourse…` (garde), `Compte\AbonnementTest::testSansDicteeAvantPaiement…` |
| 2 | oui, autrement que demandé (voir plus bas) | `AbonnementControleur` (`DEMANDES_PAR_JOUR`, `PDF_PAR_HEURE`), `DepotAbonnements::demandesDepuis` | `Http\AbonnementTest::testLesDemandesDAbonnementSontLimiteesATroisParJour`, `…LesPdfDeLaFactureSontLimitesATrenteParHeure` |
| 3 | oui | `OffreControleur::afficher`, `rappelAchat` ; `tests/Outils/Navigateur.php` (en-têtes d'un GET) | `ParcoursAchatTest::testLePrechargementNeConsommeNiLaFenetreNiLaFinGratuite`, `…SeulementPourUneOffreDeMoinsDeVingtQuatreHeures` |
| 4 | oui | `RappelsGratuits` (paramètre `venteOuverte`), `Conteneur::rappelsGratuits` | `RappelsGratuitsTest::testVenteFermeeAucunRappelNeParNiNEstNote` |
| 5 | oui | `DepotDemosFinies::GRATUIT_SANS_MOT_DE_PASSE` | `SuppressionDemosTest::testUnCompteGratuitSansMotDePasseQuiAUnAbonnementReste` |
| 6 | oui | `DroitDeDicter` (mémoire par requête, `oublier()`), `Conteneur::droitDeDicter` ; `oublier()` après la demande, l'annulation, « Marquer payé », l'annulation de l'administration, une dictée reçue ou relancée | `DroitDeDicterTest::testLeDroitSeCalculeUneFoisParRequete` (8 lectures de l'abonnement par « Mes offres » avant, 1 après) ; `tests/Outils/RequetesComptees.php` |
| 7 | oui | `Abonnement::FORMULES` (Solo et Équipe, prix plein), `EN_LIGNE`, `parMois` ; `FormulesControleur::formules()` ; `OffreControleur::finGratuite` ; `abonnement_nouveau.html.twig`, `abonnement.html.twig` | `Http\AbonnementTest::testLesPrixEtLeQuotaNeSontEcritsQuDansAbonnement` |
| 8 | oui | `Abonnement::dateEnClair($jour, $maintenant)`, filtre `jour_en_clair` déplacé de `Formats` vers `Conteneur::twig`, `DroitDeDicter` (dernière fenêtre) | `Compte\AbonnementTest::testLesDatesEtLesPrixEnClair`, `Http\AbonnementTest::testUneDateDUneAutreAnneeDitSonAnnee`, `DroitDeDicterTest::testALAnneeLaDerniereFenetreDitLaFinDeLAbonnement` |
| 9 | oui | `config/textes-onboarding.json` (`ab.sans`, `ab.sans.un`), `abonnement.html.twig`, `reglages.html.twig` | `Http\AbonnementTest::testUneSeuleOffreGratuiteSeDitAuSingulier` |
| 10 | oui | `DepotAbonnements::aReessayer` (1062 et 1213) | `tests/Donnees/NumerotationAbonnementTest.php` |
| 11 | oui | `ImportControleur::avertirAuPlafond` devenue statique et publique, appelée par `RangementControleur::reessayer` | `AdminAbonnementsTest::testLaRelanceDUnEchecQuiAtteintLePlafondAvertitXavier` |
| 12 | oui | `AdminControleur::offresGratuitesFaites` : `BilanGratuit::calculer` | `AdminAbonnementsTest::testLeMontantChiffreDuFiltreExclutLesOffresArchivees` |
| 13 | oui | `outils/deployer-production.sh` en 100755 ; 18 fichiers neufs du chantier repassés en 100644 (maquette, `src`, gabarit du PDF), `bin/rappeler-gratuits` gardé en 100755 | contrôle : `git ls-files -s` |
| 14 | oui | `docs/DEPLOIEMENT.md` (section « Parcours d'achat »), `public/css/achat.css` | aucun (texte, style) |

## Ce qui mérite d'être lu

**1. La règle prise au mot.** « Abonnement antérieur resté sans paiement » = toute ligne plus ancienne du compte sans
`paye_le` (un seul abonnement court à la fois : une telle ligne est annulée ou arrivée à son terme). Conséquences :

- un artisan qui annule dans la minute pour changer de rythme (mois puis année) n'a plus la dictée avant paiement ;
- un compte qui a eu un jour un abonnement annulé sans paiement attend son paiement à chaque abonnement suivant, même
  après avoir payé entre-temps ;
- un abonnement payé puis annulé par l'administration (remboursement) garde `paye_le` : il ne compte pas (test de garde).

Le titre du courriel reste « Votre abonnement Dicta Solo est ouvert. » (consigne de la session : seul le texte change).
Il se lit mal au-dessus de « Vous pourrez dicter une fois votre paiement reçu. » : à trancher par Xavier. Le texte relu
est dans `CourrielsAbonnement::FACTURE_SANS_DICTEE`, une ligne. L'écran de la facture et le ruban disent ce qu'ils
disent d'un retard (« Le paiement de votre facture du … n'est pas encore arrivé. La dictée reprend dès sa réception. ») ;
« reprend » se lit mal pour une dictée qui n'a pas été ouverte, texte inchangé.

**2. Pas de `symfony/rate-limiter`.** La consigne citait `AdresseControleur` comme modèle « symfony/rate-limiter » : il
n'utilise pas ce paquet (compteur en session), et le paquet n'est pas installé (`vendor/symfony`, `composer.json`). Il
demanderait aussi un stockage partagé (`symfony/cache`) : deux dépendances pour deux compteurs, que les règles du projet
demandent de justifier. Choix fait :

- demandes d'abonnement : comptées dans la table `abonnement` (`demande_le` des 24 dernières heures, annulées
  comprises). Par compte : une nouvelle session n'y change rien (testé). Une demande qui ramène à un
  abonnement qui court ne compte pas (elle ne crée rien) ;
- PDF de la facture : comptés dans la session, comme `AdresseControleur`. **Par session, pas par compte** : une
  reconnexion remet le compteur à zéro. Le faire par compte demande une table ou un fichier partagé : à décider.

Phrases du 429, non relues : « Trois demandes d'abonnement en un jour : réessayez demain. », « Trop de téléchargements
de la facture : réessayez dans une heure. » (texte brut, sans page).

**3.** Le préchargement se reconnaît à l'en-tête `X-Version-Garde`, que seul `public/sw.js` pose (grep : aucun autre
envoi). La page préchargée est rendue sans fenêtre : si le téléphone la sert plus tard hors réseau, aucune fenêtre ne
paraît, et rien n'a été noté, la vraie ouverture la montrera. « Moins de 24 heures » se compte depuis `offre.cree_le`.
Les dictées de `ParcoursAchatTest` passent du 5 au 6 décembre au matin pour rester dans les 24 heures.

**6.** La mémoire est une `WeakMap` par objet `Request` (même procédé que les jetons de `Garde`) : elle vit le temps de
la requête, et rien n'est gardé hors requête (ligne de commande, appels directs des tests entre deux requêtes). La page
découpée après une redirection (`Noyau::decouper`) est une autre requête : recalcul. Toute écriture qui change le droit
dans une requête qui le relit ensuite appelle `oublier()` ; une écriture oubliée là donnerait un droit périmé jusqu'à la
fin de cette requête seulement.

**7.** Équipe entre dans `Abonnement::FORMULES` (CHF 88, 110, 948) : la page des formules les montre. `montant()` ne
facture que `EN_LIGNE` (Solo). Restent en dur, hors du périmètre nommé : les textes de `config/textes-onboarding.json`
(« dès CHF 39 par mois », « vos 20 offres de ce mois », pages de vente et aide à la vente) et `cg.d.solo.offres`.

**8.** L'année se dit quand la date tombe une autre année que la date du jour à Zurich : « Votre abonnement se termine
le 6 janvier 2027 » le 12 décembre 2026, « 6 janvier » le 7 janvier 2027. Vaut pour tous les appelants (écrans,
courriels, ruban, administration). Le texte `ab.refus.quota.mois` sert aussi à l'année dans la dernière fenêtre.

**9.** « Vous avez utilisé votre offre gratuite. » suit `cg.d.titre.fin.un` (relu), avec un point ; non passé par
`relecteur-xtradev` sous cette forme.

**12.** Avant, le montant comptait les offres archivées (`liste()` + `archives()`). Le test : l'offre du jeu fait
CHF 250.00 TTC ; archivée, l'ancien code montrait encore CHF 250.00, le nouveau CHF 0.00.

**13.** Trois fichiers (`Abonnement.php`, `DepotAbonnements.php`, `tests/Compte/AbonnementTest.php`) sont repassés en
100644 dès le premier commit (`abd8c6b`) : récrits depuis Windows, ils ont perdu le bit et `git add -u` l'a pris.

**14.** `.fin-gratuite .garantie` n'était pas un doublon inerte : `.fin-gratuite p` d'`app.css` l'emporte sur `.garantie`
seule. Les deux sélecteurs partagent maintenant une règle, rendu identique (non regardé au navigateur).

## Non vérifié

- Aucun écran regardé au navigateur ; aucune recette par l'interface.
- Interblocage 1213 : seul le prédicat de réessai est testé, pas deux transactions réelles qui se croisent.
- Le préchargement : vérifié par l'en-tête dans les tests, pas par le vrai service worker sur un téléphone.
- Les courriels : messagerie en fichiers des tests seulement.
- Migrations : aucune nouvelle ; rien joué ailleurs que sur la base de test.
- Textes neufs non relus : les deux phrases du 429, « Vous avez utilisé votre offre gratuite. ».

## Résultats

Après la dernière modification du code (seul un commentaire de gabarit a bougé ensuite, `AbonnementTest` rejoué),
sur la base de test de cette copie, aucun test exclu :

```
vendor/bin/phpstan analyse --no-progress
 [OK] No errors

APP_ENV=test vendor/bin/phpunit
OK (2202 tests, 19072 assertions)     Time: 05:21.266
```

Après les points 1 à 3 (commit `abd8c6b`) : `OK (2191 tests, 18991 assertions)`, phpstan vert après la correction d'un
tableau de test (`FactureAbonnementTest`).
