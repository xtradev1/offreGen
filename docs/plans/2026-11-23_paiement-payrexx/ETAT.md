---
chantier: Paiement de l'abonnement par Payrexx
slug: 2026-11-23_paiement-payrexx
phase: 8
statut: en_production
gate_attendu: prod
profil: .claude/atoz-profile.md
---

## Prochaine action

18.12 : le paiement est en production depuis le 16.12 au soir et les ventes sont ouvertes (D-0467). Rien à coder. Au premier prélèvement automatique en Live (mi-janvier 2027 au plus tôt), lire avec l'accord de Xavier la table `prelevement`, les webhooks et la facture. `non_verifie` en Live : ce prélèvement, un refus, un remboursement.

## En attente de toi

- Ajouter `VENTE_CREANCIER`, `VENTE_RUE`, `VENTE_NPA`, `VENTE_LOCALITE` au `.env` de production, puis ouvrir une facture d'abonnement pour voir l'adresse.
- Arrêter le renouvellement de ton compte de contrôle et arrêter le code de promotion du contrôle.
- Payrexx, « Einstellungen », « Benachrichtigungen » : décocher « Kunde ».
- Payrexx, instance `xtradev` : supprimer le webhook qui vise le site de test.
- Dire si la sonde de production doit échouer quand l'identité du vendeur manque (proposé le 16.12, sans réponse).

## Journal (format du chantier)

- 2026-12-16 et 17 : ouverture. Le test passe sur l'instance copiée `xtradev-test` (mode test, D-0451) ; sept anciens abonnements d'essai résiliés chez Payrexx (D-0450 ; leurs webhooks ont sans doute fait partir sept courriels « renouvellement arrêté », contrairement à ce que Claude avait annoncé). Vérifiés contre le vrai Payrexx : carte, TWINT, changement de moyen, deux renouvellements à 18 h 44 (D-0452 à D-0456). Conditions 7.8 et 9.4 simplifiées (D-0459). Production : `8e4493a` (PR n° 11 et 12), puis `d8421d0` (PR n° 13, facture « Lettre », ligne du code, migration `Version20261216210001`, IDE CHE-209.005.252, D-0470 à D-0475), puis `f3aa82f` (PR n° 14, hors paiement). Instance `xtradev` en Live, clés posées par Xavier ; webhook signé accepté à 20:37 (D-0468), page de paiement à CHF 39 (D-0469), paiement de contrôle et changement de moyen lus dans le journal d'accès (D-0473).

- 2026-12-15 (soir) : essais de Xavier en live « tout fonctionne » (D-0407). Remboursement : administrateur seul, réservé avant l'appel, un seul par paiement (`prelevements-dicta` 21341ee, D-0409). Nouveaux essais des prélèvements (D-0410) : 12 h puis toutes les 24 h, 8 essais par moyen, nouvelle série au changement de moyen, essai confirmé ou en cours bloquant ; pas de bouton de relance. Test à 2f4d189, 2637 tests, sonde verte (D-0411). Production non accordée.
- 2026-12-15 (nuit) : 8 essais acceptés, ligne « Essais » sur la fiche (D-0415). Double prélèvement fermé : un appel resté sans réponse bloque l'échéance ; Dicta cherche la transaction chez Payrexx (GET Transaction/, filterReference, une heure autour de l'essai) avant tout nouvel essai, et la traite comme un webhook si elle est retrouvée. Payrexx injoignable : aucun nouvel essai. Non vérifié en vrai : le filtre filterReference sur un prélèvement (lu dans la référence v1.19, jamais appelé). Test à de0f8c2, 2646 tests, sonde verte (D-0416).
- 2026-12-16 : prélèvement de la nuit lu (0026, 00:35, un essai confirmé, période avancée, facture -03) ; compte Payrexx en mode test (D-0425). Relecture à 1, 5, 15, 60 min puis chaque heure, tâche chaque minute (d59bb9e, D-0418). Réponse du support : réponse du prélèvement traitée tout de suite, tout sauf « confirmed » vaut refus, attente d'une heure = refus pour le client, alerte à 3 jours, ancien moyen supprimé (b000154, D-0426). Test à b000154, 2654 tests, sonde verte (D-0428). Compte de test copié par Payrexx : clés à poser par Xavier. Revue des réglages Payrexx avec Xavier (D-0427). Production non accordée.
- 2026-12-15 (après-midi) : prélèvements par Dicta codés et déployés sur le test (D-0399, D-0401 ; branche `prelevements-dicta` 4762cb6, fusionnée avec test-refonte : ab6a166, D-0403). Première page preAuthorization et chargeOnAuthorization ; webhook « authorized » = moyen enregistré (payrexx_jeton) ; `bin/prelever` au cron horaire (:35), table `prelevement` à clé unique (abonnement, échéance) réservée avant l'appel ; relecture GET Transaction après 30 min ; Changer de moyen de paiement (page à CHF 0) ; Rembourser et Prélever maintenant (test) dans la fiche du compte. 2631 tests, phpstan vert, sonde verte. Non vérifié : la forme réelle des webhooks avec chargeOnAuthorization (page d'essai 39929956 non payée), le remboursement réel, 3-D Secure au renouvellement. Second courriel au support : `COURRIEL-support-payrexx-2-en.txt` (ce87ae8).
- 2026-12-15 : réponse du support de Payrexx (collée par Xavier). (1) Recommandation : gérer l'abonnement dans Dicta et ne prendre chez Payrexx que l'enregistrement du moyen de paiement (Gateway preAuthorization=1, amount=0 possible, webhook « authorized ») et les prélèvements (« Charge a Pre-Authorized/Reserved Transaction ») ; leurs abonnements sont décrits comme « basic ». (2) Q5 confirmée : un enregistrement se prélève plusieurs fois. TWINT : le client peut supprimer le moyen enregistré dans son app, il doit alors en donner un nouveau. (3) Q7 : pour tester une fois en Live, un second compte, copie de l'actuel, période d'essai gratuite, versements bloqués. Sans réponse : Q1 (compte client, changement de carte), Q2 (remboursement, abonnement resté actif), Q3 (provoquer un refus au renouvellement), Q4 (PUT Subscription en production), Q6 (sinon par la recommandation), durée et prix du second compte après l'essai. Aucune décision de Xavier à ce stade.
- 2026-12-15 : prélèvements de la nuit lus (base du test et Payrexx, lecture seule) : compte 9 DICTA-2026-0021-02 à 3900, compte 11 DICTA-2026-0023-02 à 3900, compte 10 DICTA-2026-0022-02 à 3120 puis abonnement ramené à 3900 (Payrexx 70514 : 3900, `reduit_restant` 0) ; les trois `renouvele`, aucune alerte depuis 24 h. Les codes de promotion marchent de bout en bout contre le vrai Payrexx. Défaut trouvé par Xavier : le récapitulatif du matin (`RecapitulatifAdmin`, `DepotRecapitulatif::abonnementsPayes`) affiche `abonnement.montant_centimes`, le prix du moment, ramené à CHF 39 dès le premier paiement ; il devrait afficher le montant prélevé (`paiement_abonnement`) et le code. Le quatrième « nouvel abonné » du 14.12 est « Peinture Recette » (RECETTE-EQUIPE-127, QR-facture, Équipe), posé par un autre chat.
- 2026-12-15 : récapitulatif corrigé (D-0375, `codes-promo` d458b95) : `DepotRecapitulatif` lit le prélèvement noté (`paiement_abonnement`, le premier pour un nouvel abonné, celui de la transaction pour un renouvellement), sinon le prix de l'abonnement ; le code n'est donné que pour un prélèvement réduit ; ligne « CHF 31.20 avec ESSAI1 ». Test `testLeMontantPreleveEtLeCodePlutotQueLePrixDuJour` vu rouge (CHF 39) puis vert ; phpstan complet sans erreur. Fusion de `test-refonte` 4a7cc6f (D-0374), déployé : test 7813510, suite 2615 verts, sonde verte (D-0376). Lu sur le test avec le code déployé, sans envoi : 14.12 comptes 9, 10, 11 à 3120 avec leur code ; 15.12 renouvellements 9 et 11 à 3900 sans code, 10 à 3120 avec ESSAI2. Récapitulatif du 14.12 renvoyé à la demande de Xavier (`bin/recapituler` sur le test, redirection vers son adresse vérifiée) : reçu, « c'est juste ».

- 2026-12-14 (après-midi) : comptes 9 (ESSAI1), 10 (ESSAI2) et 11 (ESSAI1, après 522c7fb) payés par Xavier à CHF 31.20 ; lu en base et chez Payrexx : 9 et 11 ramenés à 3900 dès le premier paiement (70513, 70521 : `PUT Subscription` accepté, aucune alerte « api ») ; 10 reste à 3120, `reduit_restant` 1 (70514). Courriel du compte 11 reçu par Xavier : « CHF 31.20 le premier mois. Vous passerez au tarif normal de CHF 39 par mois le 15 décembre. » Prélèvements de la nuit du 15.12 à lire. `COURRIEL-support-payrexx.txt` : question 4 précisée (codes), question 7 remplacée par le site de test à garder en mode test quand l'instance passe en Live (demande de Xavier : deux environnements) ; l'ancienne question sur les codes de Payrexx est retirée, les codes vivent dans Dicta. Tarifs de Payrexx lus par un agent : une formule « Free » existe, montant non lu ; rien d'écrit sur plusieurs instances ni sur un mode test par instance. Version anglaise du courriel réécrite et relue « Prêt » (552e87e), à envoyer par le bouton « Support » de l'administration. Compte d'essai 12 créé sur le test (`essai-payrexx-12@exemple.ch`, « Essai Recette Douze », 5 offres).

- 2026-12-14 : le test passe au rythme d'un jour (D-0350) : `PAYREXX_INTERVALLE_TEST=P1D` posé dans `partage/.env` du test (copie avant : `partage/.env.avant-p1d-20261214`) et dans `~/.offregen-test-payrexx` ; la version servie (`codes-promo` b1a3508) lit ce `.env` par `current/.env`, sonde `/sante` verte. Vaut pour les abonnements créés à partir de maintenant ; les anciens gardent leur rythme chez Payrexx. Codes d'essai : durée 1 au mois, le prélèvement du lendemain doit repartir au prix normal (`PUT Subscription`). Avec une durée de 2 mois ou plus, la date du prix normal écrite dans le courriel compte en mois et ne colle pas au rythme d'un jour : écart du seul site de test.
- 2026-12-12 (codes, code) : cartes resserrées retenues (D-0341). Codes de promotion codés sur la branche `codes-promo` (copie `~/offreGen-codes-promo`, partie de `refonte-pc` cb6b299, qui contient `test-payrexx` c63c25c ; base de test `offregen_payrexx_test`), commits 48fd95e, e71ba31, b1a3508 : migration `Version20261212100001` (`code_promo`, `code_promo_utilisation`, `abonnement.code_promo_id`, `prix_normal_centimes`, `reduit_restant`) ; `Compte\CodePromo` (arrondi à 5 centimes, cible, refus en mots) ; fenêtre d'abonnement (le code voyage par `?code=`, sans JavaScript) ; abonné en cours (`POST /abonnement/code`, `PUT Subscription` au prix réduit) ; webhook : `compterPeriodeReduite` dans la transaction, puis `Paiement\PrixNormalPayrexx` remet le prix normal chez Payrexx au dernier prélèvement réduit (refus : alerte « api », nouvel essai au prélèvement suivant) ; courriel du premier paiement avec le tarif préférentiel ; administration `/admin/codes` (liste, nouveau, modifier sauf le nom, arrêter et annuler), écrans refaits par `ecran_refait` et `echelle-admin.css`. Défaut trouvé à la recette au navigateur et corrigé : un second code effaçait la trace du premier (table d'utilisation). Preuves : suite 2547 verts, phpstan sans erreur ; recette locale par Playwright en mode simulé, 26 étapes (client au téléphone : champ, erreurs, code accepté, paiement à CHF 31.20, trois prélèvements, retour à CHF 39, code d'abonné ; administrateur sur PC : créer, modifier, arrêter, annuler) ; `controler.js --repris` sur `/admin/codes` et `/admin/codes/nouveau` réels aux trois largeurs : aucun défaut ; fenêtre réelle à 390 px : une ligne de gauche, aucun espacement hors échelle. Test : `codes-promo` b1a3508 déployé, sonde verte (D-0344) ; vu sur le test avec le compte 9 : cartes resserrées, « J'ai un code », « Ce code n'existe pas. ». Non vérifié : `PUT Subscription` contre le vrai Payrexx depuis ce code (seulement par faux client HTTP), le courriel avec tarif dans une vraie messagerie, la facture PDF d'un montant à centimes, le thème sombre. `PAYREXX_INTERVALLE_TEST` est absent du `.env` du test : un abonnement d'essai y est mensuel, le retour au prix normal ne s'y voit pas avant un mois. Textes d'interface nouveaux non relus : « Vous avez déjà utilisé ce code. », « Ce code vaut pour un nouvel abonnement. », « Ce code vaut pour les abonnés. », « Ce code vaut pour le paiement au mois. », « Prix réduit encore N fois, puis CHF 39 ».
- 2026-12-12 : réponses de Xavier à `MAQUETTE-codes.html` (D-0337 à D-0340) : version A, textes courts, arrondi à 5 centimes en faveur du client, un code vise les nouveaux abonnés, les abonnés en cours ou les deux, une seule utilisation par compte, courriel d'arrêt sans « je » (codé, 261ab13, 390 tests des dossiers Compte et Paiement verts). Règles proposées par Claude et non contredites : un code se modifie après coup sauf son nom, les abonnements en cours gardent leurs conditions ; après un refus, le prix réduit est gardé 30 jours comme le prix de l'abonné. Gate visuel ouvert : `MAQUETTE-cartes-prix.html`, deux propositions pour des cartes de prix moins hautes (A, cartes resserrées : 160 px au téléphone contre 224 ; B, deux rangées), prototype `client.html#a/<état>/<compact|lignes>`, sonde sans défaut sur 7 états, `check.js` vert. Reste dû à la recette : l'écran où un abonné en cours tape son code (« Réglages, Abonnement »), jamais maquetté.
- 2026-12-11 (nuit, dessin) : Xavier fait refaire la maquette des codes et les courriels avec la skill `design-dicta` (D-0329). `MAQUETTE-codes.html` réécrite, prototype dans `MAQUETTE-codes-app/` (remplace `MAQUETTE-app/codes.*`, supprimés) : feuilles de style de `origin/refonte-pc` 9246297 (la révision que sert le test), `achat.css` passée par `outils/echelle.py` (27 valeurs), miroir d'échelle d'`admin.css` (`css/echelle-admin.css`, 60 valeurs), balisage de la fenêtre d'abonnement lu sur le test (compte d'essai 9, lecture seule ; liste des offres : compte 7). Nouveau : `codes.css` (`.code-promo`, `.champ-etat`, `.codes-*`), à reprendre au code. Client : un champ, son bouton, un message dessous (vide, erreur, attente, accepté) ; version A, lien « J'ai un code » dans la ligne « Prix hors TVA. ». Administration : `body.admin.rf`, liste (tableau dès 1280 px, liste en dessous), page « Nouveau code » à champs libres avec le prix calculé sous les champs, « Arrêter » avec « Annuler ». Contrôle `controler.js --repris` : 21 mesures de l'administration (7 états à 390, 1024 et 1440 px) et 24 de la fenêtre (8 états, racine `.achat`, par une variante du contrôle gardée dans le scratchpad) sans défaut ; le cadre commun des fenêtres reste hors périmètre (croix : 1, 6 et -12 px ; poignée centrée). Maquette : `check.js` vert, 31 étapes jouées par Playwright sans erreur, captures regardées. Courriels : `MAQUETTE-courriels-design-app/generer.php` rend les quatre courriels par `CourrielsAbonnement`, avant (src de `payrexx-essai`) et après (src de `origin/refonte-pc`, gabarit A) ; mesuré à 375 et 600 px : ligne de gauche à 24 px, un bouton à sa largeur, aucun espacement hors échelle. Rien à coder pour le gabarit : il arrive avec `refonte-pc`. Relecteur (un tour, « À corriger », appliqué) : la carte dit « Puis CHF 39 par mois », sans la date validée le 10.12 (D-0220), question C2 ; version sans « je » du courriel d'arrêt, question M7 ; laissé à Xavier : « Tapez votre code. ». Constats hors périmètre, lus dans les feuilles de style et non vérifiés sur le vrai écran : rôle en blanc sur l'en-tête clair de l'administration au PC, logo clair sur le menu anthracite, 34 px vides sous le bouton du bas au téléphone. À décider au code : la branche de départ (les règles de dessin vivent dans `refonte-pc`, qui contient `test-payrexx` c63c25c) ; `admin/base.html.twig` doit accepter une classe de corps et charger les miroirs ; le schéma des écrans à tenir à jour (D-0331).
- 2026-12-11 (nuit, promotions) : Xavier fait coder les promotions et les codes maintenant, fonction « expérimentale » de Payrexx acceptée si testée (D-0318, remplace D-0227) ; mécanique : montant réduit à la création, puis `PUT Subscription` au prix normal, sans annuler l'abonnement. `COURRIEL-support-payrexx.txt` : question 1 réécrite (page de changement de moyen de paiement trouvée, connexion exigée), « Prêt » ; Xavier l'envoie. Gate visuel ouvert : `MAQUETTE-codes.html` et `MAQUETTE-app/codes.*` (champ du code en deux versions, textes avec un code appliqué, écran « Codes de promotion » de l'administration, trois règles : arrondi, qui peut utiliser un code, réutilisation) ; 15 étapes jouées par Playwright sans erreur, `check.js` vert, captures regardées. Textes du prototype pas encore relus. Reste dans la partie « Remboursement » : bouton proposé à Xavier (deux gestes sur la fiche), sans réponse.
- 2026-12-11 (nuit) : Xavier a reçu les deux courriels de l'essai (D-0313) : la recette des courriels « paiement refusé » et « abonnement ouvert » est faite. Solo à 25 offres par mois (D-0311, 64d7940) : `Abonnement::FORMULES`, seuil du simulateur (`vente.js`, `blocs.js`, note de la page), carte Solo de `presentation.html.twig`, huit textes de `config/textes-onboarding.json` ; huit fichiers de tests mis au quota ; suite 2442 verts et phpstan propre sur `payrexx-essai`, 2518 verts sur l'assemblage (base reconstruite) ; test : `test-payrexx` c63c25c, sonde verte. Écrans non regardés après ce changement de nombre. Les fiches du commercial restent à l'autre chat.
- 2026-12-11 (soir, essai) : essai de « Payer » fait par Xavier sur le compte 7, avec le vrai Payrexx en mode test. Lu dans la base du test et chez Payrexx : DICTA-2026-0020 payé par TWINT, 3900, abonnement Payrexx 70371 `active`, résultat `ouvert` (transaction 44951446) ; DICTA-2026-0019 noté remplacé (`cancelled`, `refuse_le` vide) ; chez Payrexx, 70296 `cancelled`, `end` 2026-12-11 (identifiant affiché dans leur administration : uuid `9857eecc`) ; le webhook de cette résiliation classé `statut`, sans effet ; facture notée, dictée ouverte, aucune alerte « api », aucune erreur de courriel au journal. Réception des courriels : à confirmer par Xavier.
- 2026-12-11 (soir) : essai du refus préparé sur le test (D-0296) : `DepotPayrexx::refuser` puis `AvisAbonnement::envoyer('refuse')` pour DICTA-2026-0019 (compte 7), aucune erreur au journal. Constat : un abonné refusé gardait ses offres gratuites non utilisées (micro ouvert, bandeau du compte gratuit) ; corrigé, le refus ferme la dictée tout de suite, y compris pendant une tentative de paiement posée dessus (D-0307, `DroitDeDicter`). Phrase « Reçus par courriel, envoyés par Payrexx. » retirée (D-0297, 9130090). Remboursement : rien à coder, Xavier rembourse depuis Payrexx (D-0298) ; l'appel `POST Transaction/{id}/refund` (montant en centimes, facultatif) existe, bouton proposé pour après l'ouverture. Bouton « Changer de carte » d'un abonné en règle, sa route et sa méthode retirés (D-0307). Prix (D-0295, D-0306, D-0308) : Solo 3900 et 42000, plein 4900 ; Équipe 7900 et 85200, plein 9900 ; `vente.js`, `blocs.js`, `presentation.html.twig`, boutons « dès CHF 35 par mois » ; `main` fusionnée dans `payrexx-essai` au préalable (3ccb0ce) ; 17 fichiers de tests mis aux nouveaux prix (b9244f4). Prix gardé : `Abonnement::montantDeReprise`, 30 jours après le refus, le plus bas du prix de l'abonné et du prix du jour (D-0270 L1, 18c1dce sur l'assemblage). Preuves : suite 2442 verts et phpstan propre sur `payrexx-essai` ; suite de l'assemblage 2517 verts sur une base reconstruite de zéro ; trois déploiements, sonde verte ; écran du compte 7 vu sur le test par Playwright (ruban « Paiement refusé », fenêtre de refus ouverte seule, « Payer · CHF 39 »). Piège : dans la copie d'assemblage, `vendor/bin/phpunit` lancé à la main lit une base sans les migrations des autres branches ; rejouer la suite comme `outils/deployer-test.sh` (base `offregen_deploiement_test` reconstruite, `composer install` d'abord). Un déploiement refusé (bibliothèque FPDI absente de ma copie), sans effet sur le test. Non vérifié : les pages de prix à l'écran, le parcours « Payer » avec le vrai Payrexx (essai de Xavier).
- 2026-12-11 (après-midi) : « Payer » après un refus codé (5dca24f, R1 de D-0270) : `AbonnementControleur::payer` (POST `/abonnement/payer`), tentative posée par-dessus l'abonnement refusé (`DepotAbonnements::ouvrirPayrexx` avec `reprise`, `dernierPaye`, `enVigueur` lu par `DroitDeDicter` et le contrôleur), `Paiement\ReprisePayrexx` appelé par `TraitementPayrexx` au résultat `ouvert` : les autres abonnements Payrexx payés du compte sont résiliés chez Payrexx puis notés remplacés (`DepotPayrexx::aRemplacer`, `remplacer`) ; résiliation refusée : alerte « api », le client dicte. Écrans : formulaire « Payer · CHF 44 » et « Carte ou TWINT, celui de votre choix. » sur l'écran Abonnement et dans la fenêtre de refus, micro au cadenas vers la fenêtre de refus, `/abonnement/carte` d'un abonnement refusé renvoyé à l'écran. Cinq tests ajoutés, écran du refus mis à jour, suite 2434 verts, phpstan propre ; écrans rendus par l'application (mode simulé) et regardés à 390 et 1440 px, sur `payrexx-essai` donc sans la refonte. Test : `test-payrexx` 4fc5fc8 (9d0a53d servi par `test-refonte`, plus 5dca24f, sans conflit), suite rejouée, sonde verte. Non vérifié : le parcours avec le vrai Payrexx (refus impossible à provoquer en mode test) et l'écran avec la refonte. Compte client de Payrexx : Xavier donne le lien `https://xtradev.payrexx.com/fr/Zahlungsmittel-aendern?subscription_id=<uuid>` ; le `uuid` vient de l'API (`GET Subscription`, vérifié : 70274 = 0289b224) et des webhooks ; ouvert sans connexion par Playwright, le lien renvoie à `/fr/Login?redirect=…` (adresse, mot de passe, « Mot de passe oublié ? ») ; aucun courriel de Payrexx n'annonce ce compte, la doc ne dit pas comment le client y entre : rien n'est branché dessus. Codes de rabais, page de la doc marchand relue : « Pages » et « Terminal » seulement, montant fixe ou pourcentage, 100 % interdit, code tapé par le client, rien sur les abonnements ni sur l'API, aucun paramètre de rabais dans la création d'un Gateway (dernier tiers de la référence lu en résumé). Dit à Xavier : un prix réduit pour toute la durée se tient dans Dicta sans rien demander à Payrexx ; un rabais pour un temps dépend de `PUT Subscription`. `COURRIEL-support-payrexx.txt` : question 7 sur les codes ajoutée, « Prêt » au troisième tour.
- 2026-12-11 (midi) : réponses de Xavier aux deux maquettes (D-0268 à D-0270) : quatre courriels validés, tous signés « Dicta » ; Équipe bloquée dès le refus (remplace D-0045 et D-0066, à retirer du code avec les comptes Équipe) ; R1 validé ; V1 : A cochée avec « c'est une solution de merde », à confirmer ; L1 : 30 jours. Remboursements d'essai de Xavier lus dans le journal des webhooks : une transaction neuve à montant négatif, `refunded` (44936275, DICTA-2026-0012, 4400) ou `partially-refunded` (44936280, DICTA-2026-0014, 40000 sur 46800), avec `originalTransactionId` et `invoice.refundedAmount` ; abonnement resté `active` chez Payrexx ; Dicta : résultat `note`, rien ne change. Correction de C5 : le prélèvement de 2200 a été classé `montant_faux` par Dicta (contrôle du montant), aucun renouvellement noté ; le changement de montant tient chez Payrexx, pas dans Dicta. Courriels codés (97551b9) : `Compte\AvisAbonnement`, quatre méthodes de `CourrielsAbonnement`, avis après la transaction dans `TraitementPayrexx` et `VerificationPayrexx`, `DepotPayrexx::refuser` et `noterStatut` rendent un booléen (un seul courriel par refus et par arrêt). Neuf tests vus rouges puis verts, suite 2429 verts, phpstan propre. Écarts avec la maquette, dits à Xavier : bouton « Payer » dans le courriel de refus (D-0270), « Ouvrir Dicta » dans celui de l'arrêt (aucune reprise à l'écran), première personne gardée sous la signature « Dicta ». Test : `test-payrexx` 0773513 (f781e23 servi par `test-refonte`, plus 97551b9 ; seul conflit, ce fichier `COURRIEL-support-payrexx.txt`), suite rejouée par le déploiement, sonde verte ; `COURRIELS_REDIRIGER_VERS` est posé sur le test. Non vérifié : la réception réelle d'un courriel (recette de Xavier). Doc marchand de Payrexx (docs.payrexx.com/merchant, en allemand) lue par un agent, passages relus par citation : compte client créé à l'abonnement, lien « Zahlungsmittel » pour changer le moyen de paiement (adresse de connexion absente de la doc) ; refus : `overdue` 7 jours, une tentative par nuit, puis `failed`, courriel « Belastung fehlgeschlagen » au client ; courriels au client décochables (« Einstellungen, Benachrichtigungen », case « Kunde ») ; tokenisation : jeton sans expiration, prélèvements répétés ; pré-autorisation : un seul prélèvement ; rien sur l'effet d'un remboursement, le refus simulé au renouvellement, la période gratuite. `COURRIEL-support-payrexx.txt` réécrit (six questions), relu « Prêt » au second tour ; version anglaise périmée. `docs/DEPLOIEMENT.md` : réglages `VENTE_*` de la facture et notifications de Payrexx à l'ouverture.
- 2026-12-11 (suite) : réponses de Xavier : prototype du changement de moyen de paiement accordé (D-0266), ouverture sans l'essai réel du refus au renouvellement (D-0267), webhook « Normal » : il le supprime. Comptes d'essai 8 et 9 créés sur le test (`outils/compte-essai-test.sh`, mots de passe donnés à Xavier dans la conversation). Constat : aucun traitement d'un remboursement dans `src` (grep « refund » vide) ; essai demandé à Xavier sur `test-DICTA-2026-0019`. `MAQUETTE-courriels.html` reprise : les quatre courriels du lancement, la facture montrée comme réglée (D-0240), courriels des promotions retirés de la page (fichiers gardés). `MAQUETTE-moyen-paiement.html` et `MAQUETTE-app/moyen.*` : refus (un bouton « Payer », ancien abonnement résilié au paiement confirmé), abonnement en cours en deux versions (A : tout de suite, jours payés déduits, `PUT Subscription` ; B : résilié tout de suite, réabonnement à l'échéance), question du prix de lancement après une coupure (art. 7.3). 22 étapes jouées par Playwright sans erreur, `check.js` vert, captures regardées. Textes du prototype pas encore relus par `relecteur-xtradev` : après le choix de Xavier. Dit à Xavier : la publicité peut précéder l'ouverture du paiement (en production, « Le paiement en ligne arrive très prochainement », appel proposé) ; changement de moyen de paiement et courriels peuvent suivre l'ouverture, un refus au renouvellement ne pouvant survenir qu'un mois après la première vente.
- 2026-12-11 : C5 prouvé : 2200 prélevés sur l'abonnement 70239 à 01:44:36 (transaction 44923932, `confirmed`, DICTA-2026-0010), après `bin/payrexx montant 70239 2200` du 10.12 ; le changement de montant d'un abonnement en cours tient. Les deux autres abonnements au jour renouvelés la même nuit (70241 : 4400 ; 70243 : 46800). Six webhooks refusés depuis le 10.12 à 19 h 15 (signature non reconnue, `formes` vide, renvois d'événements des 08 et 09.12 ; hypothèse : le format « Normal »). 70239 résilié sur ordre de Xavier (D-0260) : `bin/payrexx resilier 70239`, statut `cancelled`, `end` 2026-12-11. Le test sert `7ef0c1b` (`test-refonte` : la refonte posée par un autre chat sur `test-payrexx` 182b60b). Fusion : PR 10 fusionnée par Xavier le 10.12, `main` b19f1c7 (D-0244), recettes dues dans `outils/attente-recette.txt`. Pages juridiques relues sur `main` : 3.3 (confirmation de la souscription par courriel), 7.6 (XtraDev informe du paiement échoué, le client peut changer de moyen de paiement) et 8 (remboursement) engagent le produit ; Payrexx n'y est pas nommé (« prestataire de paiement »). Priorités de Xavier (D-0261) : comptes Équipe importants, formules réglables sans priorité.
- 2026-12-10 (nuit) : facture d'un prélèvement refaite, proposition C de MAQUETTE-facture.html (D-0235, D-0240) : fond crème, carte blanche, logo, numéro IDE par `VENTE_IDE` (posé dans le `.env` du test). Commit 4952d4a, test 182b60b, sonde verte. Preuve : 13 tests ciblés verts, phpstan propre, trois PDF rendus par `MAQUETTE-facture-app/reel.php` et regardés. PDF non regardé sur le site de test lui-même. « Fusionner les branches » : question posée à Xavier, rien fusionné.
- 2026-12-10 (nuit) : factures des prélèvements (D-0228). Table `paiement_abonnement` (migration `Version20261210200001`, reprise des événements déjà notés), `WebhookPayrexx::moyen`, `DepotPayrexx::noterPaiement` dans la transaction du webhook, `DepotAbonnements::paiements` et `paiement` (portés par compte), `FactureAbonnement::pdfPayee`, route `abonnement_paiement_facture`, bloc « Factures » de l'écran Abonnement. Tests : traitement, schéma, écran et PDF, isolation (404 pour un autre compte) ; suite 2418 verts, phpstan propre ; écran regardé à 390 et 1440 px, PDF lu. Défaut trouvé après le premier déploiement : liste triée par ordre d'écriture, fausse pour les paiements repris ; triée par jour de paiement (`74755e2`). `payrexx-essai` 2e5c46e puis 74755e2, test `fd0335c`, sonde verte ; 14 factures reprises sur le test. Limite : période des factures reprises comptée depuis le jour du paiement (fausse pour les abonnements d'essai au jour).
- 2026-12-10 (soir) : réponses de Xavier à `MAQUETTE-avantages.html` (D-0220 à D-0223), puis recul : D-0227, prix par défaut seul au lancement, questions au support de Payrexx (`COURRIEL-support-payrexx.txt`). Courriels refaits plus courts sur ses consignes (D-0225), relus « Prêt » au troisième tour ; trois factures rendues par `DocumentPdf` depuis `MAQUETTE-courriels-app/facture-payee.html.twig` (normale, réduite, offerte à CHF 0). Équipe bloquée dès le refus : dit par Xavier, contredit D-0045 et D-0066, question E1 posée dans la maquette, rien de changé dans le code.
- 2026-12-10 : journée d'essais avec Xavier, tout en mode test. Reçu en vrai : alerte « date » (DICTA-2026-0010, P1D au lieu de P1M) et récapitulatif du matin ; TWINT au premier paiement (DICTA-2026-0019). Libellé « Abonnement Dicta Solo, mensuel » ou « annuel » (D-0192, `576dedd`), adresse du compte transmise à la page (`fields[email]`, `4f5814f`) ; test `6639269`, sonde verte. Français activé par Xavier chez Payrexx : courriel de confirmation en français, envoyé à l'adresse transmise. Webhooks relus (29) : `invoice.discount` (code, amount, percentage) et `originalAmount` existent, toujours vides ; rien ne les remplit depuis Gateway. Essais d'API : abonnement à 0 refusé (« Creation of Gateway requires amount ») ; page `preAuthorization=1` à 0 acceptée ; carte Visa d'essai enregistrée par Xavier (transaction 44908498, `authorized`), puis deux `POST Transaction/44908498` de 4400 confirmés (44908517, 44908523), webhooks reçus avec `preAuthorizationId` ; même essai en TWINT (44914396, puis 44914524 et 44914527 confirmés ; en mode test TWINT ne demande rien, l'accord dans l'application TWINT reste à voir en réel). Payrexx n'envoie aucun courriel au client pour ces prélèvements, et affiche 30 ct de frais sur l'enregistrement à 0. C5 lancé : `bin/payrexx montant 70239 2200` accepté, preuve au prélèvement de la nuit. Doc de Payrexx : pages « tokenization » et « charge » introuvables (404), `PUT Subscription` (amount, purpose, vatRate) marqué expérimental. Décisions D-0219 à D-0223 : courriels envoyés par Dicta ; avantages posés sur la fiche ou par un lien, délai choisi à chaque fois, réduction valable aussi sur la première année, aucun rappel avant le premier prélèvement mais un remerciement après, avantage perdu si le client arrête ; codes de promotion à saisir (foire). Maquettes : `MAQUETTE-avantages.html` (cliquable, jouée par Playwright, validée A1 et A2), `MAQUETTE-courriels.html` (rendus par `Systeme\Courriel`, `MAQUETTE-courriels-app/generer.php`). Rien de codé pour les avantages ni les courriels.
- 2026-12-09 (soir, suite) : premiers courriels de Payrexx vus (compte 120, DICTA-2026-0018, captures de Xavier). Constats : confirmation de paiement en anglais (transaction `lang: en`) ; libellé « Dicta+Solo,+au+mois » ; le pied personnalisé paraît sur la confirmation, pas sur « Subscription cancelled » ; aucun lien de gestion dans la confirmation ; le courriel de résiliation renvoie au compte client `https://xtradev.payrexx.com` (piste pour changer de carte, non ouverte) ; résiliation depuis l'administration : expiration le jour même chez Payrexx, Dicta garde la fin payée (2027-01-09, D-0044). Corrigé et déployé (payrexx-essai 844e811, test 67cce07, sonde verte) : corps des appels en RFC 3986 (espaces en %20), page créée avec `language=fr`. Vérifié par deux pages d'essai créées puis supprimées (39766255, 39766274) : Payrexx enregistre `language: fr` et rend un lien `/fr/`, mais sert `/en/` même à un navigateur français : le français n'est sans doute pas activé sur l'instance. Libellé : non vérifié chez Payrexx, à lire au prochain paiement. Pied en HTML : `PIED-COURRIELS-a.html` (tableau, styles en ligne), `PIED-COURRIELS-b.html` (balises de l'éditeur), rendu contrôlé à 524 et 390 px. Compte n° 7 créé pour le paiement suivant.
- 2026-12-09 (soir) : compte d'essai n° 6 créé sur le test (`essai-payrexx-6@exemple.ch`, sans courriel d'accès) pour voir les courriels de Payrexx. Constat dans `Payrexx::creerPage` : Dicta n'envoie pas l'adresse du compte à Payrexx, le client la retape sur la page de paiement (à préremplir, champ `fields` de la doc, non vérifié). Pied de page des courriels écrit et relu (`PIED-COURRIELS.txt`, verdict « Prêt »). Codes de réduction, doc relue : chez Payrexx, Pages et Terminal seulement, aucun paramètre dans Gateway ni Subscription ; ils se tiennent donc dans Dicta (montant fixé à la création de la page ; « réduit puis plein » par `modifierMontant` après le premier paiement, essai C5 jamais fait).
- 2026-12-09 : fins de mois (D-0177). Constat dans les webhooks du test : au premier paiement, `valid_until` est le jour du prélèvement suivant (compte 92 : 2027-01-09) ; au renouvellement, il porte encore le jour du prélèvement en cours (renouvelés le 09.12 à 01 h 45 : 2026-12-09). Donc : premier paiement, fin = date de Payrexx ; renouvellement, la période repart de la date de Payrexx et finit au prochain anniversaire du premier paiement (`Abonnement::periodeAncree`, dernier jour des mois courts). Contrôle sans blocage : plus de 3 jours d'écart, autre rythme ou date absente d'un webhook : alerte « date » (`TraitementPayrexx::ecartDeCalendrier`) ; rien pendant un essai au jour ni pour une transaction relue par l'API. `DroitDeDicter` : « +1 month » remplacé. Suite 2409 verts, phpstan propre. `2a6c168` sur `payrexx-essai`, `2a65614` sur `test-payrexx` (avec `accueil-blocs` 324062d, que l'autre chat avait déployé seul), test déployé, sonde verte. `PAYREXX_INTERVALLE_TEST` commenté dans le `.env` du test (copie `.env.avant-mois-reel-*`) : les trois abonnements au jour restants feront partir l'alerte « date » à leur prochain prélèvement. Webhook « Normal » : 6 refus le 09.12, signature fausse avec les deux clés et six formes du corps ; doc muette, exemple PHP de Payrexx sans contrôle de signature : à supprimer chez Payrexx. Courriels de Payrexx non reçus par Xavier : voir ESSAI.md, étape 5 (adresse à ajouter aux « Test Transactions »). Compte 92 (adresse de Xavier) abonné au vrai mois. `INVENTAIRE.md` écrit à sa demande.

- 2026-12-08 : jamais deux paiements (demande de Xavier). `RattrapagePayrexx` : lit chez Payrexx la page d'une tentative restée en attente et passe chaque transaction confirmée au traitement des webhooks (mêmes contrôles, même empreinte : le vrai webhook arrivé après est « rejoue ») ; issues ouvert, non_paye, en_cours (waiting, authorized…), paye_sans_ouvrir (alerte), injoignable (alerte). Branché avant toute nouvelle page de paiement (aucune seconde page sauf « non payée », l'ancienne page est alors retirée par DELETE Gateway, appel documenté non encore vu à l'essai) et à l'ouverture de « Mes offres » (2 minutes après la demande, une question par 10 minutes, 3 jours au plus). Forme de la page imitée d'après le relevé réel (Gateway 39715069). 10 tests ajoutés, vus rouges par mutation (8 échecs), suite 2390 verts, phpstan propre. Journal des webhooks dans `partage/var/payrexx` (deux scripts de déploiement). `DEPLOIEMENT.md` et `.env.example` : la clé de signature du webhook est obligatoire. Écart connu : un paiement rattrapé fait partir la période du moment du rattrapage, pas du paiement (quelques minutes à heures de plus pour le client).

- 2026-12-08 : B1 vert de bout en bout. Payrexx signe avec la clé du webhook (64 caractères, distincte de la clé d'API) : posée par Xavier, recopiée dans le `.env` du test (copie `.env.avant-webhook-cle-*`). Webhook renvoyé à 12:22:16 : signature « cle webhook », objet transaction 44808043 confirmed, résultat `ouvert` (montant 4400 contrôlé), DICTA-2026-0009 payé, `payrexx_abonnement_id` 70225. Xavier résilie chez Payrexx : webhook subscription cancelled à 12:22:58, résultat `statut`, `payrexx_statut` cancelled, fin locale 2027-01-08 gardée (D-0044) ; chez Payrexx `end` 2026-12-08, `valid_until` null. Aucune alerte. Reste à corriger : double paiement après webhook perdu (lire la tentative en attente chez Payrexx avant d'en ouvrir une autre et à l'ouverture de « Mes offres ») ; journal des webhooks à mettre dans `partage`.

- 2026-12-08 : premier vrai paiement (B1, Xavier, carte 4242) : confirmé chez Payrexx (transaction 44808043, 4400, abonnement Payrexx 70225, référence `test-DICTA-2026-0009`), DICTA-2026-0009 resté en attente : webhook pas encore réglé. Trois trouvailles. (1) Un premier paiement dont le webhook se perd n'est jamais rattrapé : le filet B4 ne vise que le renouvellement ; à corriger (lire la page de paiement d'une tentative en attente). (2) Webhooks renvoyés en formulaire : signature refusée avec la clé d'API (`PAYREXX_WEBHOOK_CLE` vide) ; cause non prouvée, à relire en JSON. (3) En JSON, 413 : `Noyau::corpsPerdu` prenait tout POST sans champ de formulaire pour un corps jeté par PHP ; les tests n'envoyaient pas `CONTENT_LENGTH`. Corrigé (`e9ad524`, contrôle réservé aux formulaires, tests vus rouges puis verts, 2380 verts, phpstan propre), reporté sur `test-payrexx` (`3047fb6`), déployé sur le test avec l'accord de Xavier, sonde verte. Piège : le journal des webhooks vit dans `releases/<commit>/var/payrexx`, il repart vide à chaque déploiement (à mettre dans `partage`).

- 2026-12-08 : règles de Xavier (D-0065 à D-0068) : quota mensuel toujours compté ; délai de grâce à 10 % des offres du mois ; renouvellement à la date d'échéance ; suivi des paiements sur la fiche. Tests ajoutés, 2380 verts. Essai A1 vert (instance « xtradev »). Commits `344fb70` et `df71c62` (migration renommée `Version20261208090001` : le lot 14 a déjà une `Version20261207100001`). Assemblage `test-payrexx` (`397c437`) = lot 14 (`31674c8`) + `payrexx-essai`, deux conflits d'ajouts résolus, 2387 verts ; branches poussées (accord de Xavier : « on peut mettre la branche payrex »). Test déployé : `397c437`, migration jouée, sonde verte ; `PAYREXX_*` ajoutées au `.env` du test depuis `~/.offregen-test-payrexx` (copie `.env.avant-payrexx-*` sur le serveur) ; A1 vert depuis le serveur ; webhook 401 sans signature.
- 2026-12-08 : phase 7, revue par deux agents Opus (justesse, sécurité), constats relus dans le code : 4 bloquants et 5 importants corrigés, 3 mineurs corrigés, 3 laissés avec leur raison (`REVUE.md`). Suite 2379 verts, phpstan propre. Fichier `~/.offregen-test-payrexx` créé vide (droits 600) et ouvert dans VS Code pour Xavier.
- 2026-12-07 : lot 10 fait. `EssaisPayrexx::aResilier` (références test- et essai-, jamais dicta-) et `bin/payrexx resilier-essais [--oui]` (mode test exigé) ; `.env.example` (PAYREXX_MODE test, live, simule ; PAYREXX_PREFIXE ; PAYREXX_INTERVALLE_TEST) ; `docs/DEPLOIEMENT.md`, section « Paiement par Payrexx » et liste « Ouvrir Payrexx en production » ; `docs/SECURITE.md`, webhook et CSP. Mon script de typographie avait touché 34 lignes d'autres chantiers dans ces deux docs : restaurées, seuls mes ajouts restent. Phase 5 finie : les 10 lots, suite 2375 verts, phpstan propre, aucun tiret long ni BOM dans les 71 fichiers touchés. Rien de commité, rien de déployé.
- 2026-12-07 : lot 9 fait. Fiche d'un compte : ce que dit Payrexx (statut, refus, dernier signe), « Ouvrir la dictée jusqu'au » (90 jours au plus, retirable), « Fermer la dictée » / « Rouvrir » ; « Payrexx en panne » sur « Paiements à vérifier » ; gestes `dictee_ouverte`, `dictee_fermee`, `payrexx_panne` au journal ; routes ADMIN avec CSRF (404 pour un commercial) ; « Marquer payé » et « Paiements à vérifier » réservés à la QR-facture (`moyen = 'qr'`) ; `DepotAbonnementsEquipe` lit les colonnes Payrexx (l'état d'un abonnement Payrexx était calculé en QR-facture dans l'administration). Défaut trouvé : la chaîne SQL coupée par mon ajout (erreur 500, vue par le test). Recette au navigateur : fiche et interrupteur à 1440 et 390 px, champ de date restylé après capture. Suite 2374 verts, phpstan propre.
- 2026-12-07 : lot 8 fait. `AlertesPayrexx` (sortes silence, failed, api, webhook, inconnu, abandon ; un courriel par sorte et par heure, qui compte les cas ; journal), `DepotPayrexx::compterAlerte` (le SQL reste dans la couche données, règle `SqlHorsDonneesTest`), `CourrielsAbonnement::alerterPaiement`, `VerificationPayrexx` (filet B4 : overdue ou failed chez Payrexx applique le refus ; une date payée plus loin rouvre la période, champ non documenté ; sinon alerte « silence », personne n'est bloqué), appelée à l'ouverture de « Mes offres » sur l'abonnement déjà lu par le droit de dicter (règle « une fois par requête », `DroitDeDicterTest`, rouge à mon premier essai). Alertes branchées : webhook refusé, journal non écrit, traitement en échec, API en erreur (page, résiliation, lecture), `failed`, référence inconnue, paiement après abandon. Suite 2368 verts, phpstan propre.
- 2026-12-07 : lot 7 fait. Fenêtre d'abonnement de la maquette en régime Payrexx ou simulé (`abo-*` dans achat.css ; formulaire `data-natif`, nouveau dans app.js : le navigateur envoie lui-même et suit la redirection vers Payrexx). **CSP : `form-action 'self' https://*.payrexx.com`** (Noyau.php et public/.htaccess) : sans lui, le navigateur bloquait la redirection, invisible aux tests PHP. Ruban et micro pour attente, refuse, ferme ; fenêtre de refus `/abonnement/refus` ouverte d'elle-même une fois par onglet (`data-ouvrir-seul`, app.js) ; écran Abonnement Payrexx (« repart le », prochain paiement, Changer de carte, Arrêter le renouvellement) ; routes `abonnement_arreter`, `abonnement_carte`, `abonnement_refus`, `sur_mesure` ; courriel `avertirSurMesure` ; bandeau « Abonnement ouvert » au retour (drapeau de session lu par l'accueil) ; page simulée : prélèvement suivant réussi ou refusé. Relecture : À retoucher puis prête (3 corrections) ; « Prix hors TVA » gardé (D-0057, le relecteur proposait « Pas de TVA ») ; le libellé du lien de Payrexx est à relever à l'essai C6. Recette au navigateur (serveur local, APP_ENV=dev sur la base de test, mode simulé) : 12 captures regardées, 3 défauts trouvés et corrigés (titre doublé dans la fenêtre de refus, carte de vente montrée à un abonné refusé, ligne « Besoin de plus » mal alignée). Suite 2363 verts, phpstan propre.
- 2026-12-07 : lot 7, choix avant le code. (1) Fenêtre d'abonnement : la nouvelle mise en page (deux cartes, D-0042) seulement en régime Payrexx ou simulé ; la fenêtre de la QR-facture reste telle quelle (son « au lieu de » contredit D-0052, à régler par le chantier du lot 14 qui a pris D-0052). (2) « Mes offres » en attente : ruban « Paiement en cours de confirmation. » et rechargement toutes les 5 s, seulement quand la dictée est fermée (motif attente), pour ne jamais couper une dictée en cours. (3) Bandeau « Abonnement ouvert » : un drapeau de session posé au retour `paye`, levé par l'accueil quand l'abonnement est actif. (4) Refus : ruban « Paiement refusé » [Payer] vers `/abonnement/carte` ; feuille ouverte d'elle-même une fois par session. (5) « Changer de carte » : lien de l'espace client Payrexx, forme du lien non vérifiée (PLAN décision fragile 3, essai C7). (6) « Prix hors TVA » (D-0057) : une ligne sous les cartes, à faire relire.
- 2026-12-07 : lot 6 fait. `Conteneur::payrexxSimule` (PAYREXX_MODE=simule, jamais en production), `AbonnementControleur::creerSimule` et `simule` (page imitée `/payrexx/simule/{numero}`, GET et POST, droit ARTISAN, CSRF ; « Paiement accepté » passe un webhook fabriqué à `TraitementPayrexx` ; « Carte refusée » reste sur la page, 402), gabarit `payrexx_simule.html.twig`, la fenêtre propose « S'abonner » dès que Payrexx ou le mode simulé est ouvert. Écart au PLAN : la page vit dans `AbonnementControleur`, pas dans `PayrexxControleur` (elle sert le compte connecté). `IsolationRoutesTest` : la route renvoie au test qui prouve son isolation. Suite 2356 verts, phpstan propre.
- 2026-12-07 : lot 5 fait. `Conteneur::payrexx()` (null sans PAYREXX_INSTANCE, PAYREXX_CLE et PAYREXX_MODE à test ou live), `AbonnementControleur::creerPayrexx` (tentative en attente, page Gateway à la référence préfixée, intervalle P1M ou P1Y, PAYREXX_INTERVALLE_TEST seulement en mode test ; Payrexx injoignable : tentative annulée, 503 et message ; 10 tentatives par jour), `retour` et la route `abonnement_retour` (abandon ou échec : tentative annulée, « Paiement non abouti. Rien n'a été prélevé. », retour sur « Mes offres »). Traitement : un paiement confirmé sur une tentative annulée rend `paye_apres_abandon` (alerte au lot 8). Le test injecte un MockHttpClient par réflexion, sans changer le conteneur. Suite 2351 verts, phpstan propre.
- 2026-12-07 : lot 4 fait. `TraitementPayrexx::traiter(array $donnees, \DateTimeImmutable)` (écart au PLAN : il reçoit le corps lu, pour en tirer aussi l'identifiant d'abonnement Payrexx), `WebhookPayrexx::abonnementPayrexx` et `entier`, `Conteneur::prefixePayrexx` (PAYREXX_PREFIXE, sinon dicta en production, test ailleurs) et `traitementPayrexx`, branchement dans `PayrexxControleur::webhook` (exception : 503, Payrexx renvoie). Les références de l'essai `bin/payrexx` (« essai-… ») sont notées et ignorées. Mutation (contrôle du préfixe retiré) attrapée. Suite 2345 verts, phpstan propre. Alertes (`failed`, `inconnu`) : lot 8.
- 2026-12-07 : lot 3 fait. `DepotPayrexx` (hors portée ; `parNumero`, `parAbonnementPayrexx`, `enregistrerEvenement` par `INSERT IGNORE`, `noterResultat`, `confirmerPremier`, `renouveler`, `refuser` qui garde le premier refus, `noterStatut`, `noterPage`, `noterVerification` ; n'écrit jamais une QR-facture), `DepotAbonnements::ouvrirPayrexx` (corps partagé avec `ouvrir` ; une tentative Payrexx jamais payée est annulée avant la suivante), `Conteneur::depotPayrexx`. Écart au PLAN : `parNumero` au lieu de `parReference` (le préfixe du site s'enlève au lot 4) ; `noterPage` dans `DepotPayrexx`. Défaut trouvé par le test : un paramètre nommé deux fois (HY093), corrigé. Suite 2336 verts, phpstan propre.
- 2026-12-07 : lot 2 fait. `AccesPayrexx` (états attente, actif, sursis, refuse, ferme, termine, annule ; `aVerifier`, `finDuSursis`), `Abonnement::etat` lui délègue pour `moyen = payrexx`, `Abonnement::court` remplace les listes `['actif', 'retard']` (même résultat pour la QR-facture), `FORMULES` (Équipe 100 offres, `grace_jours`), `DepotAbonnements` lit les nouvelles colonnes, les dérogations du compte et l'interrupteur de panne, `DroitDeDicter` (sursis ouvert, motifs attente, refuse, ferme ; au quota, « Le compteur repart le » pour un abonnement que Payrexx renouvelle), trois textes `ab.refus.*` à relire au lot 7. Signature réelle : `AccesPayrexx::etat(array, \DateTimeImmutable)`, les dérogations et la panne viennent de la ligne (écart au PLAN, plus simple). Deux mutations attrapées. Suite 2330 verts, phpstan propre.
- 2026-12-07 : lot 1 fait (migration `Version20261208090001`, `ColonnesPayrexxTest`, `BaseDeTest::vider`, `ColonnesAbonnementTest` restreint à ses colonnes). Test vu rouge avant la migration, vert après ; `migrate prev` puis `migrate` sans erreur ; suite 2302 verts, phpstan propre. Rien de commité. Xavier : compte Payrexx validé.
- 2026-12-07 : phase 4, `PLAN.md` écrit (contrat technique, signatures, trois décisions fragiles, 10 lots). Inventaire délégué à un agent de lecture, vérifié à la source (`etat`, `DroitDeDicter`, table `abonnement`, routes, `venteOuverte`, `creer`) : juste. Code de ce chantier : Solo ; Équipe, membre et changement de formule suivent les comptes Équipe.
- 2026-12-07 : gate visuel franchi : P7, P8, P9 validés par Xavier (sur mesure, changement de formule, vue du membre). Passage en phase 4.
- 2026-12-07 : changement de formule tranché (D-0049) : effectif au paiement, premier paiement réduit des jours restants, puis plein tarif ; D-0016 vaut pour les prix que Xavier change. SPEC A6, ESSAI C5, maquette (bouton à CHF 66, CHF 22 déduits) ; défaut corrigé : l'écran du fond montrait la nouvelle formule avant paiement. 14 parcours sans erreur.
- 2026-12-07 : P4 et P6 validés ; Équipe 100 offres par mois. Ajouts de Xavier : sur mesure (SPEC A7), changement de formule appliqué au seul paiement confirmé et délai de 2 jours au seul renouvellement (A6, B3), membre d'équipe sans offres gratuites ni accès à l'abonnement (C4, à reporter au chantier `comptes-equipe`). Questions 35 à 37 ajoutées pour l'appel Payrexx. Maquette, quatrième passage : 14 parcours cliqués ; deux défauts trouvés et corrigés (fenêtre du titulaire ouverte chez un membre, bulle « Payer pour dicter » chez un membre) ; `check.js` vert.
- 2026-12-07 : Xavier : Solo bloqué direct (sa phrase contraire était une erreur) ; sans réponse de Payrexx personne n'est bloqué, alerte à Xavier et moyen de reprendre la main ; P3 validé ; fenêtre d'abonnement d'après son image, sans « au lieu de » ; maquettes Équipe demandées. SPEC B1 à B5, D2, F (alertes), hors périmètre Équipe réécrits. Maquette, troisième passage : Solo et Équipe côte à côte, titulaire ou membre ; 10 parcours cliqués sans erreur, `check.js` vert, captures regardées.
- 2026-12-07 : réponses de maquette. P1 B, P2 B, P3 à revoir (« plus simple, uniquement le minimum »). Xavier précise : 24 heures de tolérance à l'échéance au plus, abonnement arrêté coupé à sa date. SPEC B1 à B5, R2, P1 à P3 réécrits. Maquette, second passage : version B seule, textes raccourcis, bouton « simuler le refus » (Xavier n'arrivait pas à provoquer le refus). `relecteur-xtradev` : « À retoucher » puis « Prêt » au second tour (5 corrections appliquées) ; reste la TVA sur CHF 44, à Xavier. Parcours cliqués : aucune erreur ; `check.js` vert.
- 2026-12-07 : Xavier précise le renouvellement : accès réglé par les webhooks de Payrexx, aucun blocage à la date d'échéance seule, offres rendues au prélèvement confirmé, Solo bloqué au refus, Équipe 2 jours après. SPEC B1 à B5 et R2 réécrits ; filet B4 (état demandé à Payrexx 24 heures après une échéance sans nouvelle).
- 2026-12-07 : gate intention franchi. Xavier : dictée au paiement confirmé, Solo 0 jour de grâce et Équipe 2, tester puis passer en Live, hors périmètre accepté. Ajouté : mode simulé (SPEC E4), à son idée.
- 2026-12-07 : phase 3, `MAQUETTE.html` et `MAQUETTE-app/` (versions A et B, trois moments). `check.js` vert (1440 et 390 px) ; huit parcours cliqués par Playwright, aucun geste mort, aucune erreur, captures regardées. Textes pas encore relus par `relecteur-xtradev` : après le choix de Xavier.

- 2026-12-07 : essai préparé (`079bcd1`, voir plus bas).
- 2026-12-07 : demande de Xavier : système prêt, 1 à 2 h de mise en service après la clé, testable par 2 ou 3 personnes. Phase 1, `SPEC.md` écrite, gate intention ouvert.
- 2026-12-07 : phase 2 (décomposition) sautée : un seul domaine, un seul flux, tient en un plan.

# Paiement de l'abonnement par Payrexx : état

Ouvert le 2026-11-23. Recherche et cadrage seulement : aucun code, aucun test, aucun déploiement.
Arrêté le 2026-11-24 à la demande de Xavier.

## Suivi Origin

- Projet 44 (offreGen). Conversation rattachée à la tâche 469 (paiement par carte et TWINT, prestataire à choisir).
- Tâche 568 : appeler le commercial de Payrexx, échéance 2026-11-24.
- Tâche 569 : rendez-vous avec une fiduciaire (Sàrl, TVA), échéance 2026-11-30. Sa description porte « intention du 2026-11-24 » au lieu du 23.
- Tâche 462 (abonnement par QR-facture) : sans objet si le choix de Payrexx est confirmé. Xavier la ferme lui-même.

## Décisions de Xavier (2026-11-23)

- Payrexx plutôt que Stripe, dès le lancement, sans QR-facture pour l'abonnement (« je pense partir avec eux », à confirmer après l'appel). Cela remplace deux points de `docs/plans/2026-11-19_admin-comptes/DECOUPAGE-lot-B.md` : la QR-facture au lancement (B3, 14 h) et la carte par Stripe livrée éteinte (B5, 10 h). Ni le découpage ni le roadmap ne sont modifiés.
- Abonnements gérés par Payrexx (voie A). Le prélèvement par jeton piloté par l'application (voie B) est écarté.
- Plus d'offre supplémentaire à l'unité : 50 offres par mois, au-delà la formule supérieure.
- Prix : CHF 45 ou 44.90 hors TVA, sans importance pour lui.
- XtraDev est une raison individuelle non assujettie à la TVA (moins de CHF 100 000 de chiffre d'affaires).
- Objectif : CHF 2 000 à 3 000 par mois fin 2027, soit 50 à 100 abonnés.
- Sàrl : motif de protection et de structure propre, sans lien avec la TVA. Xavier consulte une fiduciaire qu'il connaît.

## Décision de Xavier (2026-12-02) : la garantie « satisfait ou remboursé »

- Page de vente : « Satisfait ou remboursé pendant 30 jours après la souscription, au mois comme à l'année. »
- Xavier : « j'aimerais être sûr que c'est les 30 premiers jours de tout abonnement confondu, par exemple quelqu'un qui passe d'un mensuel à un annuel n'a pas de nouveau la garantie ».
- Règle pour le code : une seule garantie par compte d'entreprise. Le délai court 30 jours à partir du premier paiement d'abonnement du compte, quelle que soit la formule. Il est enregistré une fois et jamais remis à zéro : ni par un changement de rythme (mois vers année), ni par un changement de formule (Solo vers Équipe), ni par un réabonnement après résiliation (ce dernier cas est l'interprétation de Claude, à confirmer par Xavier).
- Remboursement : le montant payé ; les frais de Payrexx ne sont pas rendus (environ 7.90 sur 468 et 15.82 sur 948 par carte). Les cinq offres gratuites ne sont pas un abonnement et ne lancent pas le délai.
- À écrire aussi dans les conditions générales, qui n'existent pas encore.
- Prix de lancement (même jour) : « Prix de lancement garanti tant que vous restez abonné, pour les 50 premiers clients. » Règle pour le code : les 50 premiers comptes qui paient un abonnement gardent leur prix tant que l'abonnement court ; il faut donc compter les abonnés et dater le premier paiement de chaque compte. Une résiliation fait-elle perdre le prix au retour ? Pas tranché, à demander à Xavier.

## Constats (lus à travers le moteur de recherche, grilles officielles non ouvertes)

- Payrexx : la formule Free n'a pas d'API. Standard CHF 19 par mois, réservée pour 1, 2 ou 3 ans, carte 1,65 % + 0.18, TWINT 1,25 % + 0.18. Premium CHF 49, carte 1,35 % + 0.18. Essai de 30 jours avec toutes les fonctions.
- Stripe : carte suisse 2,9 % + 0.30, TWINT 1,9 % + 0.30, Billing environ 0,7 % en plus. TWINT récurrent depuis le 2026-05-27.
- Sur CHF 45 sans TVA : Payrexx Standard 0.92 par carte et 0.74 par TWINT ; Stripe 1.92 et 1.47. Payrexx coûte moins dès 22 abonnés. À 100 abonnés : CHF 102.25 contre 169.50 par mois.
- API : en-tête `X-API-KEY`, instance en paramètre, version 1.16, paquet `payrexx/payrexx` (PHP 8.0 au minimum, PHP 8.5 non vérifié). Abonnement par `subscriptionState=1` et intervalle `P1M`. Webhook signé par `X-Webhook-Signature` (HMAC SHA-256 en hexadécimal du corps brut), renvoyé jusqu'à 10 fois, réponse attendue en 20 secondes.
- Relances : statut « overdue », une tentative par nuit pendant 7 jours, puis « failed » définitif. Courriel « Failed Charge » au client. Espace client par `AuthToken` (changer de moyen de paiement, résilier). Changement de montant par l'API au prochain intervalle.
- Litiges : CHF 35 prélevés à l'ouverture et rendus si le marchand gagne, montant retiré, versements suspendus, preuves déposées une seule fois, décision de la banque en 60 à 75 jours.
- Versements : hebdomadaires par défaut, CHF 0.30 par versement, délai de 4 à 8 jours.
- Mode test : un interrupteur « Live / Test » sur le prestataire du compte. Test et production en parallèle demandent probablement deux instances.
- Changement de forme juridique : annonce écrite sous 3 jours, nouvelle vérification, compte bancaire au nom de la société. La reprise des abonnements actifs n'est pas documentée.
- TVA : la libération prend fin à la clôture de l'exercice du dépassement. Décompte annuel possible sur demande depuis 2025.

## Précautions de conception proposées par Claude

1. L'application décide de l'accès, Payrexx encaisse : date de fin de période payée sur le compte, délai de grâce de 30 jours.
2. Chaque abonnement enregistre l'instance Payrexx dont il dépend, pour que deux comptes coexistent pendant un passage en Sàrl.
3. Clause de cession du contrat à une société reprenant Dicta, dans les conditions générales (tâche 463).
4. Taux de TVA de l'abonnement réglable, à 0 aujourd'hui, et clause « prix hors TVA ».

## Non vérifié

- Webhook au passage en « overdue », échec d'un prélèvement TWINT, TWINT par jeton.
- Reçu ou facture envoyé au client, alerte de carte bientôt expirée, mois offert, remise durable.
- Délai de vérification du compte, TVA sur les frais de Payrexx, taux de la dette fiscale nette pour un logiciel.
- Canton de Xavier (Jura supposé), chiffre d'affaires des mandats XtraDev.

## Reste à faire

- Appel à Payrexx avec `QUESTIONS-payrexx.md` (34 questions), puis rendez-vous avec `QUESTIONS-fiduciaire.md` (21 questions). Noter les réponses dans ces fichiers.
- Reporter le choix du prestataire dans le roadmap et dans le découpage du lot B, une fois confirmé.
- Essai en mode test, 2 à 3 h : un abonnement payé par carte et par TWINT de test, chaque webhook imprimé.
- Développement de la voie A : 10 à 14 h, estimation de Claude sans compte de test.

## Lecture de la doc de Payrexx (2026-11-25)

Réponses de la doc notées sous chaque question de `QUESTIONS-payrexx.md` ([doc], [partiel], [appel]), plus quatre questions nouvelles (31 à 34). Ce qui complète ou corrige les constats ci-dessus :

- API en version 1.19 ; bibliothèque `payrexx/payrexx-php` v2.0.18 (2026-11-16), PHP 8.0 au minimum. Pages d'abonnement marquées « documentation expérimentale ».
- Formules payées à l'année seulement. Remise de 30 % pour les entreprises de moins de 5 ans.
- Compte de versement professionnel obligatoire ; titulaire inscrit comme propriétaire du domaine.
- Résiliation par l'API présente dans la bibliothèque, absente de la référence ; ni pause, ni date de début, ni remise par l'API.
- Relances : 7 tentatives selon la doc marchand, 2 selon la doc des webhooks. Versements : hebdomadaires ou quotidiens par défaut selon la page. Contradictions à lever pendant l'appel.
- Un litige suspend tous les versements jusqu'à la décision de la banque (60 à 75 jours après les preuves).

## Erreur de la session

Jusqu'au dernier échange, Claude a lu la copie SynologyDrive du dépôt, périmée selon la mémoire du projet. Le cadrage à 49 CHF et l'hypothèse de 3 % de frais qu'il a critiqués étaient dépassés : le lot B portait déjà CHF 44.90 et 3,6 % + 0.30.

## Essai préparé (2026-12-07)

Demande de Xavier : « tout préparer pour que je puisse tester Payrexx dès que j'ai la clé API ».

- Branche `payrexx-essai` (copie `~/offreGen-payrexx-essai`, base `offregen_payrexx_test`), sur `chantier-voix-offre` `560e97e`. Non poussée, pas sur le test.
- Code : `bin/payrexx`, `src/Paiement/Payrexx.php`, `src/Paiement/WebhookPayrexx.php`, route `/payrexx/webhook` (droit `Route::SERVICE`, sans CSRF, signature exigée, 404 sans clé). La vente reste la QR-facture.
- Guide et liste des tests : `ESSAI.md` (A1 à C10).
- Doc relue le 2026-12-07 (developers.payrexx.com, docs.payrexx.com) : version 1.19 de l'API ; webhook signé par HMAC SHA-256 hexadécimal du corps, clé non précisée par la doc ; compte vérifié exigé pour le mode test ; cartes d'essai listées dans `ESSAI.md`.
- Non vérifié : l'appel `SignatureCheck` en 1.19, l'intervalle `P1D`, le préavis `P0D`, la présence de `link` dans la réponse du Gateway. Le test A1 et le premier `page` le diront.
- Suivant : Xavier obtient la clé (après la vérification du compte), crée `~/.offregen-test-payrexx`, donne son accord pour déployer `payrexx-essai` sur le test.

## Preuves

### Lot 1 (2026-12-07)

```
$ vendor/bin/phpunit tests/Donnees/ColonnesPayrexxTest.php   # avant la migration
ERRORS! Tests: 7, Assertions: 9, Errors: 2, Failures: 5.
$ APP_ENV=test vendor/bin/doctrine-migrations migrate --no-interaction
 [OK] Successfully migrated to version: OffreGen\Migrations\Version20261208090001
$ vendor/bin/phpunit tests/Donnees/ColonnesPayrexxTest.php
OK (7 tests, 12 assertions)
$ APP_ENV=test vendor/bin/doctrine-migrations migrate prev --no-interaction ; ... migrate --no-interaction
 [OK] Successfully migrated to version:   (deux fois)
$ vendor/bin/phpunit
OK (2302 tests, 19877 assertions)
$ composer analyse
 [OK] No errors
```

### Lot 2 (2026-12-07)

```
$ vendor/bin/phpunit tests/Paiement/AccesPayrexxTest.php tests/Http/DroitDeDicterPayrexxTest.php
OK (28 tests, 42 assertions)
# mutation : l'échéance passée bloque
Tests: 28, Assertions: 42, Failures: 3.   (B1/D-0043, QR, DroitDeDicterPayrexx)
# mutation : la panne n'efface plus le refus
Tests: 28, Assertions: 42, Failures: 2.
$ vendor/bin/phpunit
OK (2330 tests, 19928 assertions)
$ composer analyse
 [OK] No errors
```

### Lot 3 (2026-12-07)

```
$ vendor/bin/phpunit tests/Donnees/DepotPayrexxTest.php      # premier passage
Tests: 6, Assertions: 10, Errors: 4.   (SQLSTATE[HY093] : :q deux fois)
$ vendor/bin/phpunit tests/Donnees/DepotPayrexxTest.php
OK (6 tests, 19 assertions)
$ vendor/bin/phpunit
OK (2336 tests, 19947 assertions)
$ composer analyse
 [OK] No errors
```

### Lot 4 (2026-12-07)

```
$ vendor/bin/phpunit tests/Paiement/TraitementPayrexxTest.php tests/Http/PayrexxWebhookTest.php tests/Paiement/WebhookPayrexxTest.php
OK (21 tests, 62 assertions)
# mutation : contrôle du préfixe retiré
1) TraitementPayrexxTest::testUnAutrePrefixeEstIgnore   Tests: 17, Failures: 1.
$ vendor/bin/phpunit
OK (2345 tests, 19979 assertions)
$ composer analyse
 [OK] No errors
```

### Lot 5 (2026-12-07)

```
$ vendor/bin/phpunit tests/Http/AbonnementPayrexxTest.php   # premier passage
Tests: 6, Assertions: 26, Failures: 1.   (le test oubliait les 4 offres gratuites restantes : test corrigé)
$ vendor/bin/phpunit tests/Http/AbonnementPayrexxTest.php
OK (6 tests, 26 assertions)
$ vendor/bin/phpunit
OK (2351 tests, 20013 assertions)
$ composer analyse
 [OK] No errors
```

### Lot 6 (2026-12-07)

```
$ vendor/bin/phpunit tests/Http/PayrexxSimuleTest.php
OK (5 tests, 30 assertions)
$ vendor/bin/phpunit      # premier passage
1) IsolationRoutesTest::testChaqueRouteAParametreAUnCas   (payrexx_simule sans cas : ajouté)
$ vendor/bin/phpunit
OK (2356 tests, 20044 assertions)
$ composer analyse
 [OK] No errors
```

### Lot 7 (2026-12-07)

```
$ vendor/bin/phpunit tests/Http/AbonnementPayrexxEcransTest.php
OK (7 tests, 48 assertions)
$ node recette/parcours.js     # vraie application, 390 et 1440 px, mode simulé
aucune erreur                  # ni erreur JavaScript, ni largeur > 390
$ vendor/bin/phpunit
OK (2363 tests, 20154 assertions)
$ composer analyse
 [OK] No errors
```

### Lot 8 (2026-12-07)

```
$ vendor/bin/phpunit tests/Paiement/AlertesEtFiletPayrexxTest.php
OK (5 tests, 9 assertions)
$ vendor/bin/phpunit      # premier passage
1) DroitDeDicterTest::testLeDroitSeCalculeUneFoisParRequete
2) SqlHorsDonneesTest::testAucuneRequeteHorsDeLaCoucheDonnees      (corrigés)
$ vendor/bin/phpunit
OK (2368 tests, 20163 assertions)
$ composer analyse
 [OK] No errors
```

### Lot 9 (2026-12-07)

```
$ vendor/bin/phpunit tests/Http/AdminPayrexxTest.php
OK (6 tests, 31 assertions)
$ vendor/bin/phpunit
OK (2374 tests, 20200 assertions)
$ composer analyse
 [OK] No errors
$ node recette/admin.js
aucune erreur
```

### Lot 10 (2026-12-07)

```
$ vendor/bin/phpunit
OK (2375 tests, 20201 assertions)
$ composer analyse
 [OK] No errors
$ git diff --stat -- docs/DEPLOIEMENT.md docs/SECURITE.md
 docs/DEPLOIEMENT.md | 28 ++++++++++++++++++++++++++++
 docs/SECURITE.md    |  6 ++++++
```

### Phase 7 (2026-12-08)

```
$ vendor/bin/phpunit      # après les corrections de revue
OK (2379 tests, 20214 assertions)
$ composer analyse
 [OK] No errors
```

### Déploiement du test (2026-12-08)

```
$ bash outils/deployer-test.sh        # depuis ~/offreGen-test-payrexx, commit 397c437
OK (2387 tests, 20521 assertions)
analyse statique : sans erreur
1 migrations executed
LU     /sante : {"commit":"397c437d0ad564caa1a435d3a6cca6e5002dcc46","base":"ok","migrations":"ok"}
$ php-8.5 bin/payrexx verifier        # sur le serveur
Clé acceptée par l'instance « xtradev ».
$ curl -X POST https://easy-offres.xtradev.ch/payrexx/webhook
401
```

## Historique : « Prochaine action » et « En attente de toi » au 11.12 (remplacées le 18.12)

11.12 (soir) : le test sert `test-payrexx` c63c25c = assemblage servi (refonte, affiches, onboarding) plus tout le travail du jour : courriels, « Payer » après un refus, nouveaux prix, refus bloquant, prix gardé 30 jours. Compte `essai-payrexx-7` marqué refusé sur le test (D-0296) : Xavier fait le parcours, puis lire `webhooks.jsonl` et vérifier la résiliation de l'abonnement 70296 chez Payrexx. Attendu de Xavier : cet essai, l'iPhone avec le compte 8, son « c'est bon » sur l'accueil en blocs, l'essai de « Mot de passe oublié ? » chez Payrexx. À faire ensuite : le plein tarif à l'année dans `Abonnement::FORMULES` (D-0308), le remboursement depuis la fiche (proposé après l'ouverture), le retrait du délai d'Équipe (D-0269), puis l'ouverture en production par la liste de `docs/DEPLOIEMENT.md`. Les commits du jour sont sur `payrexx-essai` (qui contient `main`), pas encore dans la branche commune. Contexte plus ancien :

D-0227 (10.12 soir) : lancement avec le prix par défaut seul, par l'abonnement Payrexx actuel ; avantages, codes et parrainage après la réponse du support de Payrexx (`COURRIEL-support-payrexx.txt`, à envoyer par Xavier). Suite : réponses de Xavier à `MAQUETTE-courriels.html` (second passage, facture jointe, questions E1 et E2), puis coder les courriels 1, 4, 6, 7 et la facture payée ; C5 lu le 11.12 (2200 confirmés, abonnement 70239 résilié ensuite) ; changer de moyen de paiement à trancher puis à coder ; reste de `INVENTAIRE.md`, `RECETTE.md`, gate prod.

- Recette des codes de promotion sur le test (`codes-promo` b1a3508) : créer un code dans « Plus, Codes de promotion », s'abonner avec ce code (compte d'essai 9), lire l'écran Abonnement et le courriel ; dire si le test passe au rythme d'un jour (`PAYREXX_INTERVALLE_TEST=P1D`) pour voir le retour au prix normal.
- Envoyer `COURRIEL-support-payrexx.txt` (sept questions, « Prêt » le 11.12).
- Essayer les courriels sur le test : abonnement avec le compte 8 (courriel 1 et facture), « Arrêter le renouvellement » (courriel 4) ; les deux abonnements au jour envoient le courriel 2 chaque nuit vers 01 h 45.
- Essayer le compte client de Payrexx (`https://xtradev.payrexx.com`) avec le compte du test à adresse réelle : « Abonnemente », puis « Zahlungsmittel ».
- Envoyer `COURRIEL-support-payrexx.txt` (relu « Prêt » le 11.12) par le bouton « Support » de l'administration Payrexx.
- Dire ce qu'un remboursement complet doit faire dans Dicta (aujourd'hui : rien).
- Profil d'apparence de Payrexx : le nom « Payrexx » paraît dans le courriel de confirmation (« la commande suivante de Payrexx ») ; logo et couleurs de Dicta à poser, profil à mettre par défaut.
- Recoller `PIED-COURRIELS-a.html` par le bouton « source » de l'éditeur de Payrexx.
- Supprimer le webhook « Normal » chez Payrexx (garder le JSON).
- Refus au renouvellement : ouverture acceptée sans essai réel (D-0267). Restent le remboursement, l'iPhone et la facture PDF.
- Abonné en règle qui veut changer de moyen de paiement : essayer « Mot de passe oublié ? » sur `https://xtradev.payrexx.com/fr/Login` ; d'ici là, dire si le bouton « Changer de carte » (impasse) est retiré. V1 de `MAQUETTE-moyen-paiement.html` reste sans réponse claire.
- Recette sur iPhone avec le compte d'essai 8 ou 9 (créés le 11.12) : abonnement, puis facture PDF dans « Réglages, Abonnement ».
