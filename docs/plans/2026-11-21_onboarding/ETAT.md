---
chantier: Onboarding du commercial et de l'artisan
slug: 2026-11-21_onboarding
phase: 6
statut: gate_ouvert
gate_attendu: visuel
profil: .claude/atoz-profile.md
---

## Suivi Origin

- Projet 44 (offreGen), tâche 530 « Onboarding du commercial et de l'artisan » : 531 SPEC et maquette, 532 aide à la vente et page Aide, 533 suivi (lots 6 et 7 repris), 534 démo côté prospect, 535 passage à l'essai, 536 arrivée du commercial, 537 revue et recette. Reprend la sous-tâche 468 de la tâche 458. Conversation rattachée à 531 le 2026-11-21.

## Prochaine action

2026-12-07 : branche `onboarding-lot14` prête pour le test, pas déployée (Xavier : « préparer dans une branche pour pouvoir le mettre ensuite sur le test, mais sans le mettre sur le test tout de suite »). Commit du lot 14, puis fusion de `origin/chantier-voix-offre` (parcours d'achat et audit UX, validés). Prochain pas : déployer sur le test quand Xavier le dit ; le test ne perd rien (la branche commune contient tout ce que sert `test-assemblage` 00a9972). Ouverts : D-1 à D-6 (textes du compte gratuit dans le parcours du commercial, non codés), phrase des formules (voir le journal du 07.12).

2026-12-06 : reprise sur demande de Xavier (« corrige alors et fais une maquette qui me fais tester le tout de bout en bout »). Branche `onboarding-lot14` (copie `~/offreGen-lot14`, depuis `9b75b2c`, règle « une branche par travail » du 05.12). Lot 14 écrit en textes (`TEXTES-lot14.md`, relu par `relecteur-xtradev` : « À retoucher », corrections appliquées) et prototype de bout en bout `MAQUETTE-parcours-commercial.html` (six actes, 43 écrans, bascule des textes, six choix D-1 à D-6 ; sources dans `_controle/commercial-*`). Gate visuel ouvert. Après ses réponses : coder le lot 14 (textes JSON et gabarits, chiffre du suivi, courriel des 12 mois, code mort), tests d'abord, sur la branche ; rien de poussé sans son accord.

2026-11-30, soir : lots 13 et 13 b (R11 à R18, PLAN.md) commités et poussés sur `chantier-voix-offre` (`05582f8`), sur accord de Xavier. Déployés sur le test le même soir (`eb7373d`, sonde verte, migrations à jour), Xavier : « Vas-y, déploie sur le test, que des données inventées ». Prochain pas : recette de Xavier sur le test ; puis le lot de la mise en route par le registre. Historique : retouche du lot 13 (offres d'exemple retirées à la création si Q-2 A ; courriel R5 en deux versions ; formules R7 avec les cartes et la fenêtre de la dernière offre), puis le lot de la mise en route par le registre (sans la voix).

2026-11-30, nuit : ecafa6d (lots 13, 13 b, relance des offres, correctifs Symfony) en service sur le test, sonde verte. Maquette de la mise en route par le registre écrite, sur demande de Xavier (« vas-y, fais la maquette de l'écran ») : `MAQUETTE-mise-en-route-registre.html`, gate visuel ouvert sur M-1 à M-4. Réponses reçues (M-1 A, M-2 A, M-3 A, M-4 C), puis ses remarques du 01.12 écran par écran. Troisième tour de la maquette après ses réponses du 01.12 (M-5 B, V-1 A, envoi bloqué pour tous les comptes, logo et modèle séparés, étape 5 « importer ou terminer ») : puis F-1 Valider, O-2 Valider, Z-1 A : gate visuel fermé. Lot 15 écrit dans PLAN.md (R19 à R26). Prochain pas : coder le lot 15, tests d'abord, sur accord de Xavier ; avant, sa recette du compte gratuit sur le test reste attendue.

2026-12-01, nuit : lot 15 codé sur demande de Xavier (« vas-y, code le lot 15 »), tests d'abord, suite complète verte, phpstan vert, parcours au navigateur sur le serveur local avec le vrai registre (14 constats sur 14, 0 erreur). Prochain pas : commit et push sur accord de Xavier ; puis déploiement sur le test (avec `REGISTRE_COMMERCE=lindas` dans son `.env`) et sa recette.

2026-11-29, après-midi : le lot 13 est codé (agent Opus) et contrôlé par Claude, sur les textes du 28.11. Gate visuel toujours ouvert sur `MAQUETTE-parcours-compte-gratuit.html` (P-1 à P-6). Après les réponses de Xavier : reprendre le courriel (R5) et la page des formules (R7) d'après P-1 et P-2 ; écrire le lot de la mise en route par le registre (P-3 à P-5) ; lot 14 (textes du commercial, garde de 12 mois, code mort, conditions). Toujours sans commit (84 lignes à `git status`), rien sur le test.

2026-11-29 : Xavier a refusé le courriel et l'écran de fin, tranché les codes de réduction (H-2 A, H-3 A, H-4 A) et demandé une maquette à tester de bout en bout, avec la mise en route de l'entreprise à un autre moment que le rendez-vous. Gate visuel ouvert sur `MAQUETTE-parcours-compte-gratuit.html` : six choix, P-1 à P-6, et ses chronos. L'agent du lot 13, coupé par la fermeture de la session du 28.11, a été relancé le 29.11 pour finir R1 à R10 sur les textes d'hier : à son retour, relire le diff, rejouer la suite et phpstan, puis reprendre le courriel (R5) et la page des formules (R7) d'après les réponses à P-1 et P-2. La mise en route par le registre (P-3 à P-5) sera un lot à part. Toujours sans commit, rien sur le test.

Nuit du 2026-11-28, réponses G-1 à G-8 de Xavier reçues. Lot 13 écrit dans `PLAN.md`, textes arrêtés dans `TEXTES-compte-gratuit.md`, code du lot 13 confié à un agent Opus dans `~/offreGen-onboarding` (rapport attendu : `_controle/lot13-rapport.md`). À faire au retour de l'agent : relire le diff, relancer la suite et phpstan, mutation sur le plafond et sur la conversion, parcours au navigateur. Sauvegarde d'avant le lot : `~/offreGen-onboarding-avant-lot13.patch` et `~/offreGen-onboarding-avant-lot13-neufs.tgz`. Gate visuel ouvert sur quatre choix de `MAQUETTE-compte-gratuit.html` : H-1 (écran de fin refait), H-2 à H-4 (codes de réduction). Toujours sans commit, rien sur le test.

Nuit du 2026-11-28, troisième message de Xavier : la démo du commercial devient le compte gratuit du site (W-2 = A). **Rien de ce changement n'est codé.** Gate visuel ouvert sur `MAQUETTE-compte-gratuit.html` : huit choix, G-1 à G-8. Après ses réponses : écrire le lot (PLAN.md), puis coder dans l'ordre proposé au bas de la maquette. Bloquant avant un vrai client : les conditions d'utilisation, encore à l'état de projet (chantier `2026-11-20_pages-juridiques`, en attente de ses réponses). Le code des deux premiers messages reste dans `~/offreGen-onboarding` sur `72c58ca`, sans commit, rien sur le test.

Nuit du 2026-11-28 : second message de Xavier appliqué (50 abonnés, première dictée d'une démo offerte). Code toujours dans `~/offreGen-onboarding` sur `72c58ca`, **sans commit, rien sur le test**. Reste ouvert : W-2 (la démo devient-elle le compte gratuit du site), puis l'accord pour commiter, pousser et déployer.

Soir du 2026-11-28 : Xavier a répondu à la maquette version 2 (V-1 à V-13, voir le journal). Ses réponses sont codées dans `~/offreGen-onboarding`, sur `72c58ca`, **toujours sans commit, rien sur le test**. Gate visuel ouvert sur deux choix restants de `MAQUETTE-arrivee-commercial-v2.html` : W-1 (les « 50 premiers abonnés », nombre dit « peut-être ») et W-2 (la démo du commercial devient-elle le compte gratuit). Puis : son accord pour commiter, pousser et déployer ; recette sur le test avec un iPhone et un vrai courriel d'accès. V-1 (espace de démonstration, onglet « Ma démo ») se code avec le chantier des commerciaux (sous-tâche 557), pas ici.

Depuis le 2026-11-28 : `MAQUETTE-arrivee-commercial-v2.html` remplace la page du 27.11. Gate visuel ouvert sur ses treize choix (V-1 à V-13). Les écrans 3 et 4 de la bienvenue codés le 27.11 (« Ce que le client reçoit », « Ce qui fait la différence ») sont à remplacer après les réponses : « Ce que votre client y gagne », « Le prix à annoncer », rubriques « Ce que le client y gagne » (calculette) et « Conclure » dans l'aide à la vente, trois objections, deux questions. Pas de code avant ses réponses, pas de commit sans son accord.

Lot 12 (arrivée du commercial, version 2 ; demande de Xavier du 2026-11-27) codé dans `~/offreGen-onboarding`, sur `72c58ca`, **sans commit, rien sur le test**. Gate ouvert : Xavier répond à `MAQUETTE-arrivee-commercial.html` (AR-1 à AR-9) et dit s'il faut commiter, pousser et déployer. Ensuite : appliquer ses réponses dans `config/textes-onboarding.json` (les textes neufs sont tous là), rejouer `_controle/arrivee-parcours.js`, puis la recette sur le test avec un vrai courriel d'accès et un iPhone. L'état d'avant le lot 12 suit.

E1 poussé et déployé sur le test le 2026-11-24 (commit 4530be6, sonde verte). Recette sur le test arrêtée avant l'étape 6 sur demande de Xavier, à reprendre : le passage au mois gratuit depuis l'écran de fin (`scratchpad/app/e1-test.js`, étape 6, sélecteur `a.btn.primary`), compte `recette-e1@exemple.ch` (administrateur, id 27, fichier `~/.offregen-test-recette-e1-compte` dans WSL) ; la démo 28 « Peinture Morand » est finie (fin reculée en SQL), sa demande d'appel marquée faite. Plus de déploiement sur le test sans nouvel accord de Xavier. Avant cela, E1 codé en local, d'abord ni commité ni déployé (voir « En attente de toi ») : écran de fin K1 tel que validé, « Demander un appel » (formulaire, confirmation, « À rappeler » et « C'est fait » dans le suivi du commercial et sur le tableau de l'administrateur, nombre en attente sur l'onglet, courriel au commercial), suppression des démos 30 jours après leur fin (`bin/supprimer-demos`, cron de nuit), mois gratuit au passage (50 offres, un mois de calendrier, ruban « Mois gratuit »). Reste : la fin du mois gratuit selon M1 ; les essais déjà ouverts selon M2 ; E6 selon la réponse ; le point 8 (ce que compte le chiffre d'offres) ; rien ne se ferme à la fin du mois gratuit tant que M1 n'est pas codé (premier mois gratuit du test fini le 24.12). Ensuite : ligne de reprise dans l'`ETAT.md` de l'administration et exigence sur B3. Lots 9 et 10 : à reprendre quand B3 et la route « Aide et questions » du chantier support existeront.

## En attente de toi

- 06.12 : jouer `MAQUETTE-parcours-commercial.html` de bout en bout et répondre à D-1 à D-6 (« Copier le texte »).
- 06.12, au choix (relecteur) : k.o7.r garde ou retire « Le prix de lancement est réservé aux 50 premiers abonnés », qui presse un client qui ne peut pas encore s'abonner.
- 06.12, au choix (relecteur) : k.o7.r « Créez votre mot de passe et dictez votre prochaine visite » plutôt que « Gardez votre compte » (sans mot de passe, le compte est supprimé à 30 jours).
- 06.12 : le paiement (appel Payrexx, Origin 568, en retard depuis le 24.11) : sans lui, aucun commercial ne peut conclure (D-3).
- 29.11 : quatre écarts de l'agent au plan, à confirmer (`_controle/lot13-rapport.md`, décisions 1 à 4) : une démo de client déjà ouverte garde l'ancien parcours ; aucun rappel vers un compte préparé jamais ouvert ; 5 offres plus celles déjà offertes par l'équipe ; « vos 1 offres gratuites » pour un compte ouvert à 1 offre par l'administration.
- 29.11 : P-1 à P-6 dans `MAQUETTE-parcours-compte-gratuit.html`, avec les chronos de ton test.
- 29.11 : deux règles de l'abonnement à l'année : peut-on l'arrêter avant la fin de l'année payée ; un code de réduction y vaut-il (hypothèses du prototype : il court jusqu'au bout ; le code vaut au mois).
- 29.11, au choix (relecteur) : ton numéro de portable dans la signature du courriel.
- Nuit du 28.11 : H-1 à H-4 dans `MAQUETTE-compte-gratuit.html`.
- Nuit du 28.11 : l'accord pour commiter, pousser et déployer sur le test (demandé trois fois, sans réponse ; 45 fichiers non commités avant le lot 13).
- Nuit du 28.11 : le paiement (« il y aura le paiement, au pire ce sera un QR code ») : aucune route n'existe, l'appel à Payrexx (Origin 568) est en retard depuis le 24.11. Les boutons « Choisir Solo » et « Choisir Équipe » l'attendent.
- Nuit du 28.11, au choix (relecteur) : « pour 3 personnes » ou « 3 comptes », à aligner avec le site ; « Être rappelé par … » ; « 5 offres gratuites à dicter » dans le courriel ; « Prix final, sans TVA. »
- Nuit du 28.11 : G-1 à G-8 dans `MAQUETTE-compte-gratuit.html` (écran de création, « préparer le compte », courriel de confirmation, ruban, fin des 5 offres, durée de garde, relances, données d'exemple).
- Nuit du 28.11 : finir les conditions d'utilisation (chiffres 4, 5 et 6 « À décider ») et faire confirmer la lecture légale par un juriste (Origin 463).
- Nuit du 28.11 : CHF 55 hors taxe ou taxe comprise (statut TVA de XtraDev) ; la réponse V-4 couvre-t-elle l'écran de fin lu par l'artisan.
- Nuit du 28.11, au choix (relecteur) : « 6 offres gratuites, dont celle d'aujourd'hui » ; « Envoyer le lien par message » ; « une heure » ; « Pour dicter d'autres offres, choisissez une formule. » ; « CHF 44 par mois au lieu de CHF 55, pour 20 offres. » ; « Informaticien indépendant » dans la signature.
- Nuit du 28.11 : W-2, A ou B. « En démo la première ne coûte rien » est codé et vaut dans les deux cas ; Xavier n'a pas dit s'il garde la démo de 7 jours et 10 offres ou s'il passe au compte gratuit du site.
- Nuit du 28.11 : les 50 abonnés comptent-ils Solo et Équipe ensemble (hypothèse de Claude) ?
- Nuit du 28.11, au choix (relecteur) : « première dictée, offerte, le … » au lieu de « première offre faite le … » dans le suivi.
- Soir du 28.11 : W-1 et W-2 dans `MAQUETTE-arrivee-commercial-v2.html`. W-1 décide du nombre écrit dans cinq textes (`c.p.lancement.x`, `k.z3`, `k.o7.r`, `q.9.r`, et la maquette).
- Soir du 28.11 : dire si je commite, pousse sur `chantier-voix-offre` et déploie sur le test (pas de vraies données sur le test ?).
- Soir du 28.11 : « il garde ce prix tant qu'il reste abonné » (V-6) est à écrire dans les conditions d'abonnement ; la page publique `templates/presentation.html.twig` annonce encore 44.90 et un premier mois gratuit (chantier du site de vente).
- Soir du 28.11, au choix (relecteur) : « L'offre de sa dictée » au lieu de « Son offre du jour » ; « vérifiés » ou « contrôlés » ; « tout de suite » dans le geste 4 de « Conclure » ; les deux phrases sur l'heure de régie ne valent que pour Solo.
- Version 2 (28.11) : répondre à `MAQUETTE-arrivee-commercial-v2.html`, V-1 à V-13. Bloquent les textes du prix : V-4 (prix plein), V-5 (échéance du lancement), V-6 (prix gardé), V-7 (5 offres gratuites ou mois gratuit pour un client amené par un commercial). Les lignes AR-1 à AR-9 du 27.11 sont remplacées par cette page.
- Version 2 : V-1, l'espace du commercial. Décision du 23.11 (espace de démonstration marqué, sans envoi, activité propre sur un compte séparé) non codée ; le code donne un espace d'artisan de 10 offres (`Equipe::OFFRES_PAR_DEFAUT`).
- Lot 12 : répondre à `MAQUETTE-arrivee-commercial.html`, AR-1 à AR-9 (arrivée après le mot de passe, cinq écrans, menu retiré sur l'écran de l'animation, fin sans carte, les quatre arguments, « premium », les neuf questions, « Comment suis-je payé ? », « Ce que je ne dois pas dire »).
- Lot 12 : dire si je commite, pousse sur `chantier-voix-offre` et déploie sur le test (pas de vraies données sur le test ?).
- Lot 12 : le prix de `k.o1.r` (CHF 44.90, 50 offres, premier mois gratuit) contredit la demande du 27.11 pour le site de vente (T5 de `2026-11-27_site-vente`) : à mettre à jour quand le prix est arrêté.
- Lot 12 : `docs/SECURITE.md` porte 6 lignes cochées sur 48 ; à relire ligne à ligne avant de laisser un commercial vendre la sécurité.
- Répondre à `MAQUETTE-e1-e6.html` : M1 (fin du mois gratuit tant que la facture d'abonnement n'existe pas), M2 (essais déjà ouverts, dont Luigi), M3 (demande sans commercial : aux administrateurs, « Dicta vous rappelle. »), E6 et E6b (« Les questions à poser »).
- Point 8 : le chiffre d'offres compte aujourd'hui chaque dictée reçue, échouée ou importée comprise. Compter les offres réellement produites, ou garder ce compte et écrire « dictées » ?
- Au choix (relecteur) : le ruban « Mois gratuit · terminé » ne dit pas quoi faire ensuite ; la ligne provisoire « Le reste du tableau de bord arrive avec la suite du chantier » est à retirer quand le tableau sera fini.
- Écart antérieur signalé, non corrigé : `essai_passer.html.twig` dit que les prix d'exemple « repartent à zéro », contraire à P2 = B.
- (Réglé le 24.11 : « oui déploie, pas de vraies données ».) Dire si je déploie E1 sur le test (pas de vraies données sur le site ?).
- Dérouler `RECETTE.md` sur le test, au téléphone puis sur PC, et dire ce qui casse (le guide du commercial a maintenant onze gestes, par l'onglet « Clients »).
- Dire à la conversation du support que la commission est de 10 %.

## Journal

- 2026-11-21 : chantier ouvert. Cadre de Xavier : onboarding commercial = arrivée du commercial et parcours de vente ; artisan = démo lancée par un commercial et passage à l'essai ; maquette puis code ; le chantier reprend le reste des lots 6 et 7 de `2026-11-19_admin-comptes` et la tâche 468.
- 2026-11-21 : phase 0 sautée, le profil `.claude/atoz-profile.md` existe (daté du 2026-11-07 : ses commandes « à créer » existent depuis, `vendor/bin/phpunit` et `vendor/bin/phpstan analyse`).
- 2026-11-21 : copie de travail `~/offreGen-onboarding` (`git worktree add --detach`, tête `77954ce` de `origin/chantier-voix-offre`). `~/offreGen` porte une trentaine de fichiers non commités d'autres sessions.
- 2026-11-21 : constats dans le code, avant la SPEC : `Comptes::passerEnEssai` ne relance pas l'assistant ; `ImportControleur` ne lit pas `demo_fin` ; aucun gabarit d'aide. Lots 5 et 6 (en partie) de l'administration déjà livrés : démo, QR, message, `/d/{jeton}`, ruban, passage à l'essai, courriel de retour.
- 2026-11-21 : `SPEC.md` écrite, gate intention ouvert.

- 2026-11-21 : gate intention franchi. Xavier : « ok pour tes recommandations, fais la maquette je valide que sur maquettes ». Points 1 à 6 de la section 7 de `SPEC.md` réglés selon les recommandations ; point 7 sans réponse.
- 2026-11-21 : phase 2 sautée comme découpage en sous-chantiers : un seul chantier, découpé en lots au plan (phase 4). Ordre retenu (point 1) : kit et suivi, démo, passage à l'essai, arrivée du commercial en dernier.

- 2026-11-21 : phase 3, `MAQUETTE-onboarding.html` : CSS de la maquette v4 de l'administration (charte Dicta) repris par script, douze décisions O1 à O12, variantes A et B pour O1, O3, O11 et O12. N1, K1 et S1 (maquette v4 du 19.11) affichés comme réglés, sans boutons.
- 2026-11-21 : défaut trouvé en préparant la maquette : `templates/enregistrement.html.twig` promet un courriel « offre prête » à une démo, que `Traiteur::prevenir` n'envoie jamais (`demo = 1`). Corrigé dans l'écran d'attente de la maquette (O2).
- 2026-11-21 : textes d'écran relus par `relecteur-xtradev`, « À corriger » aux tours 1 et 2, « Prêt » au tour 3. Écartés avec raison : « 50 offres ce mois-ci » (l'essai du code donne 10 offres, `OFFRES_ESSAI`), l'import de liste (existe, `import_catalogue.html.twig`). Prix de CHF 44.90 retiré de la réponse du commercial tant que Xavier ne l'a pas confirmé. Au choix de Xavier : « enregistrez, enregistreur, enregistrement » dans la page Aide.
- 2026-11-21 : gate visuel ouvert.

- 2026-11-21 : réponse de Xavier à la v1, collée telle quelle : « Okay, l'idée est pas trop mal dans les grandes lignes. En revanche, ça correspond pas à ce que je pensais. Moi, ce que j'aimerais, que tu aies 2 ou 3 petites bienvenue dans l'équipe, qui présentent un petit peu le truc, et après, quand on dit faire ma démo de démonstration, tu cliques, et là, je veux qu'il y ait un suivi, au sens, cliquer sur le truc rond, boum, puis ça entoure d'une couleur, tu vois, genre, boum, boum, que ça indique, cliquez ici, comme ça, elle clique, et on apprend à cliquer aux gens. »
- 2026-11-21 : maquette v2 : section de l'arrivée refaite en prototype jouable (trois écrans de bienvenue, puis guide de dix gestes : anneau terracotta qui pulse sur la cible, bulle, un pas par toucher, de « Faire ma démo d'entraînement » à « Revenir à mon espace »). O11 devient la validation du guide ; O12 porte sur la sortie de l'entraînement (reconnexion ou retour direct) ; O13 neuf : le même anneau pour l'artisan, qui ferait tomber O1 et O3. Autres sections inchangées.
- 2026-11-21 : textes neufs du guide relus par `relecteur-xtradev` : « À corriger » (phrase sur l'accord du client perdue dans l'écran des conseils, compteur des bulles faux, « garde son catalogue et ses réglages » non établi), « Prêt » au tour 2. Au choix de Xavier : « Faites-la d'abord vous-même ».

- 2026-11-22 : réponses de Xavier à la v2, collées telles quelles :

  > Réponses, maquette de l'onboarding (21.11) :
  > - O11 : Valider · oui bien a tester dans des condtions réel et les textes sont pas top. il faut juste voir que ça s'intègre vraiment bien la vue que c'est une maquette reste à valider les éléments par exemple y'a pas la partie qr code ou on a la possiblité de scanner donc faut l'expliquer dans le text.
  > - O12 : B : retour direct, sans mot de passe · ça doit etre le plus fluide et la demo artisan peut etre une fake qui est pas une vraie demo au sens elle simule comme ça on reste dans la meme app et compte si tu penses que c'est bien.
  > - O13 : Oui, le même anneau pour l'artisan
  > - O9 :  · le prix de l'abonnement est annoncé directement en expliquanrt que le premier mois est gratuit...
  > pour si elle se trompe, dans tous les tests effectué, 99% des lignes redigés sont corrects, par rapport a ce qui aété dit une information absente vous est transmise
  > vous pouvez facilement importer depuis vos dernières facture le cataloge de vos produits usuels.
  > il faudra valider les text... tu devraus me faire un endroit pour les valider et ecrire
  > - O10 : Valider · et aussi passés payants avec l'abonnement et une ligne revenu estimés pourle mois .... si annuel alors c'est en une fois...
  > - O1 :  · plutot B mais c'est moche, je veux un guide simple et efficace et aussi une démo qui passe essai ne refait pas le guide alors qu'un essai sans demo si.
  > - O4 :  · je pense que je vais enlever les métiers et mettre soit des catégories soit pas de métier pour ouvrir l'application a plus de monde car capable de faire plein de chose
  > - O2 : Valider · text a revoir
  > - O3 : A : pastilles et légende · juste il faut vérifier que les point 1,2,3 soit bien a l'écran sinon pas bon pour l'experience utilisateur
  > - O5 : Valider · ensuite configurer la marque jolie, tva mets des bouton pour les taux existants..
  > - O6 : Valider · plutot un guide simple qu'on peut passer
  > - O7 : Pas valider · c'est l'utilisateur qui gpre ces envoie. mais un warning est le bienvenue
  > - O8 : Pas valider · demander un support

- 2026-11-22 : lecture de Claude, pour la v3 : un seul mécanisme de guide (anneau, bulle, « Passer ») pour le commercial, la démo de l'artisan (O13, O1 et O3 s'y fondent : liste des offres dessous, pastilles 1, 2, 3 toutes visibles) et la mise en route de l'essai (O5, O6 : entreprise, TVA avec boutons de taux, marque, prix ; passable). Le guide de découverte s'ouvre sur une démo et sur un essai sans démo, jamais au passage d'une démo à l'essai. O7 : avertissement, l'envoi reste possible. O8 : « Demander de l'aide » (message ou rappel) remplace la page de questions. O10 : payants et revenu estimé du mois, l'annuel compté une fois, le mois du paiement (dépend du lot B). O4 : hors de ce chantier, tâche Origin 538 ; le guide garde l'étape du métier tant que Xavier n'a pas décidé. Textes : une page de validation où Xavier lit, réécrit et valide chaque texte.
- 2026-11-22 : deux chiffres de O9 vérifiés dans le dépôt avant usage. « 99 % des lignes » : aucune mesure ne le donne (94 à 98 % au banc inventé, `29-qualite-extraction/ETAT.md` ; 96 % au roadmap ; la seule vraie dictée, Luigi : 5 à 7 lignes justes sur 7). « Importer depuis vos dernières factures » : l'import existe pour d'anciennes offres en PDF créées par ordinateur (`import_catalogue.html.twig`) ; des factures n'y ont pas été essayées. Signalés à Xavier, ses mots gardés dans la page des textes avec la mesure à côté.

- 2026-11-22 : maquette v3. Textes dans une seule source (`textes.json` du scratchpad, 102 textes, à verser au dépôt avec le plan) qui produit la maquette et `TEXTES-onboarding.html`, la page où Xavier valide ou réécrit chaque texte. Trois guides jouables (commercial, découverte de l'artisan, mise en route de l'essai), moteur commun. Questions O14 à O20, et le point 7 reposé. La v2 est gardée dans `MAQUETTE-onboarding-v2.html`.
- 2026-11-22 : textes de la v3 relus par `relecteur-xtradev`, « À corriger » puis « Prêt ». Écartés avec raison : blocage de l'envoi (remplacé par O7 du 22.11), « sans montant » (remplacé par O10 du 22.11), formule annuelle (décidée au lot B). « 10 offres » non ajouté au mois gratuit (P4 du 19.11 : plafond de la formule). Restent bloquants selon le relecteur, à trancher par Xavier : k.o3.r (99 % sans source) et k.o4.r (factures jamais essayées) ; ses mots gardés, propositions dans les notes.
- 2026-11-22 : gate visuel rouvert sur la v3.

- 2026-11-22 : réponses de Xavier à la v3, collées telles quelles :

  > Réponses, maquette de l'onboarding v3 (22.11) :
  > - O14 : Valider · les conseils sont pas très bien visible en grisé et cachl derrière le bouton
  > - O15 :  · je veux que tu me fasse une version ou ont peux par exemple swipe les type de modèle et une ou on peut zoomer ça doit aller vite.
  > pareil pour la couleur. et le rendre sympa
  > - O16 : Valider
  > - O17 : Valider · ont peut intégrer le commercial si y'a pour que ce soit plus simple ?
  > - O18 : Valider · le ce qu'on dit pas je sais pas si c'est utile
  > - O19 : Valider · ceux ou un abonnement est en cours ont pourrais imaginer avoir revenu reccurent estimé, revenu du mois
  > - O20 : A : page des textes, puis le code
  > - P7 :  · je sais pas regarde

- 2026-11-22 : point 7 vérifié par Claude : aucun commit sur les fichiers de la démo et de l'administration depuis le 2026-11-20 à 16:15 (`79abbd6`), `~/offreGen-admin` propre, aucun processus PHP, quatre sessions offreGen au repos (sujet non visible). Ce chantier reprend les lots 6 et 7 ; une ligne sera écrite dans l'`ETAT.md` de l'administration au premier commit de code.
- 2026-11-22 : « Ma marque » existe (logo, pastilles de couleur et avis de contraste, douze modèles en vignettes, page « Voir en grand » à onglets). O15 la refait en carrousel : balayer les modèles, zoomer, balayer les couleurs, aperçu aussitôt.

- 2026-11-22 : maquette v4, réduite à ce qui reste ouvert (O21 à O26) ; v3 gardée dans `MAQUETTE-onboarding-v3.html`. Conseils sans voile (O14), « Votre marque » en carrousel avec agrandissement et couleur d'un toucher (O15, couleur approchée par teinte de l'image dans la maquette), carte du commercial dans « Demander de l'aide » (O17), « Ce qu'on ne dit pas » en trois lignes avec l'avis de Claude (O18), revenu récurrent estimé et revenu du mois (O19). 113 textes dans `textes.json`.
- 2026-11-22 : textes neufs relus par `relecteur-xtradev` : « À corriger » aux tours 1 et 2 (« sécurisé » perdu de la liste, boutons à l'infinitif, accords), « Prêt » au tour 3. Restent à trancher par Xavier : k.o3.r et k.o4.r.
- 2026-11-22 : gate visuel rouvert sur la v4.

- 2026-11-22 : réponses de Xavier à la v4, collées telles quelles :

  > Réponses, maquette de l'onboarding v4 (22.11) :
  > - O21 : Valider
  > - O22 : Valider · il manque le fait que l'on doit pouvoir mettre la couleur de notre choix
  > - O23 : Oui, le même écran dans les réglages · verifie qu'il est agréable a utiliser ui/ux ...
  > - O24 : Pas valider · juste écrire un message et etre rappelé
  > - O25 : Garder, en court et en dernier · text a verifier
  > - O26 : Valider · fais une petite analyse de si cela te semble assez simple car ça doit etre clair pour éviter problème et litige avec les commerciaux

- 2026-11-22 : O22 : l'application a déjà « Autre » (sélecteur de couleur) et l'avis de contraste avec deux versions plus foncées (`_reglages_marque.html.twig`, `avisCouleur` de `app.js`) ; la v4 les avait perdus. Autres écarts de la v4 trouvés à la revue O23 : six modèles sur douze, sans familles ; couleurs qui n'étaient pas les six teintes de `Marque::TEINTES` ; « Celle du logo » avant tout logo ; flèches de 40 px et pastilles de 44 px ; balayer aurait changé le modèle dans des réglages enregistrés seuls ; phrases du modèle Lettre perdues.
- 2026-11-22 : O26 analysé : la v4 ouvrait cinq litiges (« revenu » lu comme gain ; facturé compté comme payé ; mois tenu par une date tapée à la main au lot B3 ; total sans détail ; récurrent présenté comme un fait). Aucun état « payé » ni montant d'abonnement n'existe dans le code : les montants dépendent du lot B3. Aucune règle de commission n'est écrite dans le dépôt.
- 2026-11-22 : O25 vérifié contre le dépôt : k.n1 juste (Whisper et Qwen chez Infomaniak, `.env.example`) ; fin de k.n2 fausse (« quelques minutes », jamais mesuré de bout en bout), réécrite ; k.n4 juste ; contradiction relevée entre la rubrique et k.o3.r (99 %).
- 2026-11-22 : maquette v5, réduite à O27 à O33 ; v4 gardée dans `MAQUETTE-onboarding-v4.html`. « Votre marque » à douze modèles en quatre familles, modèle du métier proposé d'abord, couleur libre avec l'avis de contraste de l'application (même calcul) ; « Ma marque » des réglages (balayer compare, « Prendre ce modèle », couleur enregistrée au toucher, « Votre modèle ») ; « Demander de l'aide » en un écran (question, numéro prérempli, rappel) ; suivi « Payé par vos artisans » avec détail par paiement et estimation en second. 124 textes dans `textes.json`.
- 2026-11-22 : défauts trouvés en jouant la v5 et corrigés : un redimensionnement de la fenêtre (barre d'adresse d'un téléphone) relançait l'étape du guide et effaçait le choix (`guide3.js` relance seulement si la largeur change) ; pastille « Autre » et famille « Simples » hors de l'écran à droite ; `[hidden]` sans effet sous `display:grid` ; image du zoom vide comptée cassée ; numéro de téléphone coupé en fin de ligne.

- 2026-11-22 : textes v5 relus par `relecteur-xtradev` : « À corriger » au tour 1 (« L'équipe Dicta » alors que Xavier est seul, remplacée par son nom, qui viendra du compte de l'administrateur ; « l'administrateur » de k.n4 nommé ; suivi : factures d'abonnement seulement, une seule date, celle où le paiement arrive ; « Abonnement mensuel », « Abonnement annuel » ; estimation « payants », « hors TVA » ; doublon « Modèle de vos documents » retiré), « À corriger » au tour 2 (« réglée » contre « paiement arrivé »), « Prêt » au tour 3. Écartés avec raison : un seul nom pour le groupe d'artisans (la case « Amenés par vous » et la note le définissent), « lettre d'accompagnement » (Lettre est le nom du modèle).
- 2026-11-22 : gate visuel rouvert sur la v5.

- 2026-11-22 : décision T11 du chantier support, transmise par Xavier : le chantier support construit « Aide et questions » dans « Plus » et le circuit des questions ; « Demander de l'aide » (O8) y mène, sans mécanisme propre ; les questions fréquentes de la fiche d'essai deviennent les premières entrées publiées de la base d'aide ; le rôle de modérateur disparaît, il devient membre de l'équipe Support (T5). Détail : `docs/plans/2026-11-21_support/ETAT.md` (copie `~/offreGen`). Vérifié dans ce fichier : sa règle de destination (le commercial qui suit l'artisan, `cree_par`, d'abord ; sans commercial, le support) est déjà la réponse O30.
- 2026-11-22 : réponses de Xavier à la v5, collées telles quelles :

  > Réponses, maquette de l'onboarding v5 (22.11) :
  > - O27 : Valider
  > - O28 : Valider · remet les modèle en bloc quitte a mettre une etape en plus, ajouter logo puis choisir mquette et couleur  comme dans l'ancien format
  > - O29 : Valider
  > - O30 : Le commercial qui suit l'artisan, visible dans /admin
  > - O31 : Pas valider · je gere pas cela maintenant
  > - O32 :  · non il faut seulement qu'il voit leur par car sinon c'est pas clair et ça confond, je voulais juste que ce soit clair pour eux que le tarif par exemple annuel soit pas ajoutés au mensuel mais un appoint par exemple ecrire 50chf de plus abo annuel en janvier..
  > - O33 :  · je l'écris autre par, mais c'est 10% et avec la pssiblité de changer pour certains vraiment bon

- 2026-11-22 : O28 ambigu (O27 venait de valider le carrousel) : question posée, réponse « Réglages seuls en blocs », corrigée aussitôt par Xavier : « non partout oops ». Lecture retenue : blocs partout, la mise en route gagne une étape.
- 2026-11-22 : maquette v6, réduite à O34 à O36 ; v5 gardée dans `MAQUETTE-onboarding-v5.html`. Mise en route en cinq étapes (« Votre logo », puis « Modèle et couleur » : couleur en haut avec « Autre » et l'avis de contraste, douze modèles en blocs par famille, Marge proposé et coché, « Voir en grand ») ; suivi réduit à la part du commercial (mensuel en tête, annuel sur une ligne « En plus », détail par paiement) ; taux par commercial dans `/admin`. Textes h.*, r.* et e.marque.* retirés ; 112 textes.

- 2026-11-22 : textes v6 relus par `relecteur-xtradev` : « À corriger » au tour 1 (« ont payé » au lieu de « paiements arrivés », note d'administration contradictoire, mois d'un changement de taux : texte s.part.taux2 et taux sur chaque ligne du détail), « Prêt » au tour 2. Écartés avec raison : « Sa couleur devient celle de vos documents » (l'envoi du logo pose la couleur, `DepotReglages`), « vos offres et vos factures » (Dicta fait des factures). 112 textes.
- 2026-11-22 : gate visuel rouvert sur la v6.

- 2026-11-22 : réponses de Xavier à la v6 : « O34 : Valider, O35 : Valider, O36 : Valider ». Gate visuel franchi.
- 2026-11-22 : copie de travail avancée de `77954ce` à `aa5ea49` (`origin/chantier-voix-offre`, cinq commits d'autres sessions ; seul le dossier du chantier était hors suivi, rien d'écrasé).
- 2026-11-22 : phase 4 : `PLAN.md` écrit (contrat technique vérifié dans le code à `aa5ea49`, signatures, trois décisions fragiles, lots 0 à 11, 53 heures pour les lots 0 à 8 et 11, estimation de Claude). Le format est celui de la phase 4 du skill `chantier` ; le skill `writing-plans` n'a pas été chargé. `SPEC.md` mise à jour : section 3 réécrite, modérateur remplacé par l'équipe Support, exclusions T11, O31 et B3 ; l'ancien périmètre est gardé en annexe.

- 2026-11-22 : phase 5 ouverte. Branche `chantier-onboarding` (depuis `aa5ea49`), `.env` recopié de `~/offreGen`, `.env.test.local` sur `offregen_onboarding_test` (créée, droits recopiés de `offregen_test`, migrations jouées), `composer install`. Base de recette locale `offregen_onboarding_vue` (sans suffixe `_test`), serveur `php -S` sur 8077, comptes xavier@vue.test (administrateur) et nina@vue.test (commercial) ; mots de passe hors dépôt. Suite complète avant tout code : 1075 tests verts. Conversation Origin rattachée à la sous-tâche 534.
- 2026-11-22 : lot 0 (traceur) : `public/js/guide.js`, `public/css/guide.css`, `GuideControleur`, route `POST /guide/fini`. Défauts vus sur les captures et corrigés : anneau en ellipse blanche autour de la case du micro (cible : le rond lui-même), bulle centrée loin de sa cible sur PC, cible PC propre (`data-cible-pc`), anneau rond seulement autour d'une cible carrée.
- 2026-11-22 : lot 1 : migration `Version20261122300001` (`guide_artisan_le`, `guide_equipe_le`, `entrainement` ; comptes existants marqués « guide vu »), jouée sur les deux bases. Méthodes de `DepotReglages` : `guideAMontrer`, `guideFini`, `revoirGuide`, `rouvrirAssistant`. Défaut à moi trouvé par le test : `Base::valeur` rend `false` sans ligne, pas `null` ; le guide se montrait à tous.
- 2026-11-22 : lot 1bis : 93 textes versés dans `config/textes-onboarding.json` (insécables posées dans le fichier), fonction Twig `texte()`. Variables à la place des exemples : `{prenom}`, `{jours}`, `{offres}`, `{entreprise}`. Restent hors du code : « Ce qu'on ne dit pas » (O31) et les textes de la part (lot 9). Texte changé sans passer par Xavier, à lui signaler : c.b1.p2 (« les demandes d'appel » n'existent plus avec T11) devient « Vous suivez les démos et les essais de vos artisans. »
- 2026-11-22 : lot 2 : fin de démo (`Demos::terminee`, `Demos::joursAvantLaFin` au calendrier de Zurich), import refusé (410), feuille de dictée refusée d'avance (`data-epuise`, mécanisme existant), écran de fin à la première ouverture de la session, ruban « terminée », fenêtre des deux derniers jours (`_fenetre_demo.html.twig`, `demo-fin.js`, une fois par jour), attente d'une démo sans promesse de courriel (même règle que `Traiteur::prevenir`). Écarts au texte K1 validé, à signaler à Xavier : « un mois gratuit » retiré (lot B non livré, l'essai compte des offres) et la date de suppression des offres retirée (lot 8 de l'administration non livré).
- 2026-11-22 : lot 3 : guide de l'artisan en cinq étapes. `app.js` n'est pas touché : le guide intercepte le premier toucher du micro pour montrer les conseils, puis rejoue le micro. Le passage à l'essai marque le guide vu (O1) et rouvre la mise en route (lot 4, IBAN gardé). Défaut vu sur la capture et corrigé : repères affichés un mot par ligne (grille CSS sur un texte en gras).

- 2026-11-22 : lot 4 : mise en route. `ReglagesControleur::ETAPES` devient entreprise, TVA, logo, modèle et couleur ; la dernière mène à « Vos prix » s'il reste des produits sans prix, compté comme cinquième étape. Étape « Votre logo » (`_reglages_logo.html.twig`), logo retiré de l'étape modèle et couleur (les réglages gardent « Ma marque » telle quelle, O28), TVA en quatre boutons (`mise-en-route.css`), « Passer le guide » en haut, un seul bouton en bas. `ReglagesRangesTest` mis au nouvel ordre (décision 2 du plan). Défauts vus sur les captures et corrigés : deux boutons principaux à l'étape du logo ; compteur « sur 4 » contre « sur 5 » à la maquette.
- 2026-11-22 : lot 5 : avertissement avant l'envoi d'une offre au nom provisoire (`Demos::estNomProvisoire`, `avertissement-envoi.js` devant `apercu-pdf.js`, qui n'est pas touché). « Envoyer quand même » partage et note l'envoi.
- 2026-11-22 : lot 6 : aide à la vente, `/admin/aide-vente`, depuis « Plus » de l'administration. Écart au plan, à signaler à Xavier : « Les questions à poser » reste hors de la page. Son contenu n'a jamais été montré dans une maquette, et la seule source (`acquisition.md`, section 12) est une note interne qui annonce 49 francs. k.o3.r et k.o4.r sont dans la page avec les mots de Xavier, non vérifiés (99 %, import depuis des factures) : signalés une fois, pas corrigés.
- 2026-11-22 : lot 7 : suivi, `/admin/suivi` (démos ouvertes et leur activité, « Pas encore dicté » 48 heures après l'ouverture, amenés, à l'essai, abonnés). Défaut vu sur la capture et corrigé : démos sans nom d'entreprise indiscernables (« Démo Peintre ») ; le courriel tapé par le prospect s'affiche sur la ligne.

- 2026-11-22 : lot 8 : arrivée du commercial. Bienvenue en trois écrans au premier passage d'un commercial dans `/admin` (pas pour l'administrateur ni le modérateur) ; « Faire ma démo d'entraînement » lance le guide de l'équipe, dix gestes : créer la démo, le métier, « Créer la démo », l'ouvrir sur cet appareil, puis les six gestes de l'artisan avec les bulles du commercial, jusqu'à « Revenir à mon espace » ; carte « Le guide est terminé » au retour. Démo d'entraînement : `entrainement = 1`, sans `apporte_par`, hors limite de dix, trois en 24 heures au plus (décision prise par Claude, à signaler), courriel du membre déjà posé. Retour direct : `RetourEquipe` (marque en session posée après `ouvrirSession`, contrôlée au retour : même démo, entraînement créé par lui, toujours membre, numéro de session inchangé). Écart au plan : le lien de la démo d'entraînement s'ouvre en GET pour son créateur connecté, sans la page d'entrée (un geste de moins ; le jeton reste à usage unique).
- 2026-11-22 : lot 8, textes validés changés pour coller à l'écran, à signaler à Xavier : g.rond et g.fin.texte parlaient du « rond + », qui n'existe pas dans l'administration (« Créer une démo »).
- 2026-11-22 : lot 8, défauts vus en jouant le parcours et corrigés : carte de fin absente (la session neuve du retour perdait la marque du guide) ; à l'étape 4, la cible cachée sous la barre du bas, l'anneau semblait entourer « Terminé » (le guide fait défiler la cible au-dessus des barres fixes) ; « Suivant » à l'étape 8 sautait la ligne à vérifier (étape 10 marquée `data-exacte`). Test d'accueil par rôle mis à jour : la première arrivée d'un commercial passe par la bienvenue.
- 2026-11-22 : lots 9 et 10 non commencés, bloqués : aucun paiement (lot B3 de l'administration) ni route « Aide et questions » (le chantier support est en maquette) sur `origin/chantier-voix-offre` (vérifié par `git grep`). La branche distante a avancé de deux commits d'autres chantiers depuis `aa5ea49` : à intégrer au commit.
- 2026-11-22 : lot 11 : revue lourde (le diff touche droits, session, SQL et routes d'administration, surfaces sensibles du profil) : trois lentilles `route-heavy` (correction, sécurité, régression) et une revue OWASP, sans phpunit ; Fable écarté (le CLAUDE.md global le réserve à une demande de Xavier, il l'emporte sur le profil). Relecture XtraDev des textes écrits pendant le code.

- 2026-11-22 : lot 11 : revue lourde rendue (`REVUE.md`). Trouvaille haute, vérifiée et corrigée : la marque « guide en cours » restait en session, et la démo suivante d'un vrai prospect devenait une démo d'entraînement. Autres corrections retenues : retour direct limité à deux heures ; ouverture de la démo d'entraînement par un POST (plus de GET qui écrit) ; import du catalogue et relance d'une dictée fermés après la fin d'une démo ; ruban et suivi au calendrier de Zurich ; « Revoir le guide » dans « Plus » ; impression de l'aide à la vente ; touche D pendant les conseils ; libellés et trace des gestes d'entraînement ; test des textes élargi au PHP et aux ternaires. Relecture XtraDev des textes écrits au code : « À corriger » au tour 1, corrections appliquées.
- 2026-11-22 : après corrections : phpstan vert, suite complète verte (1114 tests), parcours 2, 3, 4 et 8 rejoués au navigateur sans erreur. `RECETTE.md` écrite ; gate prod ouvert. Rien n'est commité : Xavier n'a pas donné d'accord de commit pour ce chantier.

- 2026-11-22 : relecture XtraDev des textes écrits au code : « À corriger » aux tours 1, 2 et 3 (limite des trois tours atteinte). Tour 2 : le fichier relu n'était pas à jour, Claude l'avait affirmé à tort ; corrigé, et le suivi compte maintenant « 2 offres sur 10 », même unité que les dix offres annoncées. Tour 3 : seul point obligatoire, le texte de la page du code d'une démo d'entraînement, collé avec la demi-phrase « ensuite, reconnectez-vous » vérifiée dans le code. Au choix de Xavier : « Suivant », « Plus tard » ; le ruban à 10 offres sur 10 ; une phrase sur ce que l'essai engage.

- 2026-11-23 : `ECARTS-code.html` (images dans `ECARTS-code-img/`) : le code des lots 0 à 8 face aux maquettes validées, neuf écarts E1 à E9 à trancher par Xavier, lots 9 et 10 montrés comme bloqués. Captures refaites sur la base locale (parcours du lot 8 rejoué : dix gestes, erreurs [], démo entrainement=1 apporte_par=NULL). Correction d'une affirmation du 22.11 (lot 6) : « Les questions à poser » a une source, les six questions de `docs/terrain/2026-11-18_questions-adequation.md` (entretiens de découverte de Xavier), en plus de la note interne à 49 francs.

- 2026-11-23 : lots 0 à 8 commités, intégrés sur 15 commits arrivés sur `origin/chantier-voix-offre` (conflits résolus avec le chantier des activités : message de démo dans le mot de l'activité, groupes de métiers sous la démo d'entraînement), poussés (`c8afd28`) et déployés sur le test, sonde verte, migrations à jour. Accord de Xavier : « tu peux commit sur le test » ; pas de vrais clients sur le test (réponse du jour).
- 2026-11-23 : réponses de Xavier aux écarts E1 à E9 (`ECARTS-code.html`). Codé : E2 (« client » à la place d'« artisan » dans l'administration et les textes du commercial ; onglet « Clients », « Mes clients »), E3 (guide en onze gestes : onglet « Clients », puis « Créer une démo »), E5 (trois démos d'entraînement, puis une par mois civil, message avec la date de la suivante), E7a (95 %), E8 (« Vos prix » en « Étape 5 sur 5 » avec « Passer le guide » depuis la mise en route). Défaut vu sur capture et corrigé : la liste des clients montrait les démos d'entraînement du membre (test rouge sans la correction, vert avec). Suite complète verte (1300 tests), phpstan vert, parcours 4 et 8 rejoués sans erreur. Restent : E1 (texte K1 remis et ses trois fonctions construites ici : suppression des démos finies depuis 30 jours, mois gratuit à la place des 10 offres de l'essai, « Demander un appel ») et E6 (« Les questions à poser » tirées des six questions, en maquette, en parlant de « client »).

- 2026-11-23 : relecture XtraDev des textes neufs : « À corriger » au tour 1 (le refus d'entraînement disait une fausse raison après la démo du mois : deux variantes, date « 1er décembre 2026 »), « Prêt » au tour 2. Écarté : réécrire c.b1.texte (« Dicta rédige l'offre chiffrée » laisserait croire à une offre sans relecture), texte validé par Xavier ; posé à Xavier, avec « vos clients artisans ». Commit `d4db270` poussé sur `chantier-voix-offre` après trois rebases (commits d'autres sessions), suite complète verte (1334 tests), déployé sur le test, sonde verte. Premier essai refusé par le script : la base `offregen_onboarding_test` n'avait pas la migration `Version20261123210001` d'un autre chantier.

- 2026-11-23 : c.b1.texte réécrit sur la réponse de Xavier (« Dictez, vérifiez, envoyez », sans parler de chantier ; « vos clients », sans « artisans ») : « Vous présentez Dicta à vos clients. Ils dictent leur offre, la vérifient et l'envoient. » Mise à la troisième personne par Claude, le texte s'adresse au commercial.
- 2026-11-24 : E1, relecture des maquettes de l'administration : K1 (écran de fin, formulaire, confirmation) et S1 (« À rappeler », courriel au commercial) validés le 19.11 dans `MAQUETTE-parcours-v4.html` ; mois gratuit, ruban, jauge « 12 offres ce mois sur 50 » et « Commencer mon mois gratuit » dans `MAQUETTE-mois-gratuit-v5.html` ; P4 = plafond de la formule. Le lot B de l'administration n'a pas commencé (aucun commit depuis le 19.11) ; le chantier support n'a ni code ni plan pour `demande_appel`. Jamais tranché : la fin du mois gratuit sans facture d'abonnement (B3 attend créancier, TVA, conditions générales).
- 2026-11-24 : `MAQUETTE-e1-e6.html` (M1, M2, M3, E6, E6b), relue par `relecteur-xtradev` : « À corriger » au tour 1 (consigne ambiguë « dans l'ordre qui vient », « la montrer » sans antécédent, « L'équipe Dicta » pour un seul administrateur), « Prêt » au tour 2. Au choix de Xavier : « abonnement » répété dans la variante B de M1.
- 2026-11-24 : E1 codé (non commité) : `DepotAppels`, `DemandesAppel` (trois demandes par 24 heures, une demande en attente par compte, courriel au membre qui suit le compte, aux administrateurs sinon), `AppelControleur`, « À rappeler » dans le suivi et sur `/admin/tableau`, nombre en attente sur l'onglet ; `SuppressionDemos` et `DepotDemosFinies` (journal de l'équipe gardé), `bin/supprimer-demos`, ligne cron dans `outils/deployer-test.sh` ; migration `Version20261124140001` (`essai_fin`), `MoisGratuit`, 50 offres au passage, ruban. Écart au texte validé : « Elle vous appellera » devient « {nom} a reçu votre demande et vous appellera » (genre du commercial inconnu).
- 2026-11-24 : preuves : suite complète 1420 sur 1422 au premier passage (SQL hors de `src/Donnees`, corrigé par `DepotDemosFinies` ; un écran mal visé dans `PassageDemoTest`), puis tests concernés et phpstan verts. Mutations : 29 jours au lieu de 30 et portée ouverte à tous les commerciaux font chacune échouer un test. Parcours au navigateur en local (`e1.js`) : fin de démo, refus du numéro incomplet, confirmation, compteur 1 puis 0, tableau sur PC, passage au mois gratuit (`offres_max` 50, `essai_fin` un mois plus tard), ruban ; seule erreur relevée, le 422 provoqué exprès.
- 2026-11-24 : Xavier, « oui déploie, pas de vraies données ». Rebase sur `origin/chantier-voix-offre` en conflit avec le chantier des courriels (d1bcc6e : rappels de fin de démo, courriel au commercial au passage) dans `DEPLOIEMENT.md`, `deployer-test.sh`, `DepotArtisans`, `DepotEquipe` : les deux côtés gardés (crontab à quatre tâches, vérifié par SSH). Deux contradictions corrigées : le courriel au commercial annonçait 10 offres (`Demos::OFFRES_ESSAI`), il dit 50 (`MoisGratuit::OFFRES`, assertion ajoutée, échoue avec 10) ; le formulaire d'appel nomme le commercial par son prénom (`PRESENTE_PAR`, V3 du 24.11 : « écrit juste le prénom »).
- 2026-11-24 : recette sur le test (Playwright, `e1-test.js`) : « Plus » propose l'appel pendant la démo ; écran de fin K1 avec la date du 24.12.2026 ; formulaire « Nina, de Dicta, vous rappelle. » ; refus « Vérifiez ce numéro. » ; confirmation ; tableau de l'administrateur, compteur 1 puis 0 après « C'est fait ». Constat : l'écran de fin montrait deux « Passer à l'essai » (ruban et bouton) ; ruban retiré pour le prospect, gardé pour le membre dans sa démo d'entraînement (« Revenir à mon espace »), tests ajoutés dans `FinDeDemoTest` et `ArriveeCommercialTest`. Suite complète 1471 tests verts, phpstan propre, déployé (4530be6). Courriels de la recette, redirigés vers Xavier : entrée dans la démo, demande d'appel.

- 2026-11-27 : lot 12, arrivée du commercial, version 2. Demande de Xavier : « qu'il y ait déjà une base pour que les commerciaux aient l'onboarding quand je rajoute un commercial », « répondre aux questions du commercial », mettre en avant « app premium axée sur la fiabilité », « données hébergées uniquement en Suisse », « côté sécuritaire », « qualité ». Constat : la base existait (lot 8). Codé sans maquette préalable, sur sa demande d'implémenter ; la validation se fait sur captures du code (`MAQUETTE-arrivee-commercial.html`), rien n'est commité.
- 2026-11-27 : lot 12, codé : la bienvenue passe à cinq écrans (animation en 2, arguments en 4) ; l'animation du 26.11 est portée dans l'application (`public/css/animation-demo.css`, `public/js/animation-demo.js`, `templates/admin/_animation_demo.html.twig`), 44 secondes, sans la carte de fin, avec le nom du membre, le mois et le jour de Zurich, les légendes lues dans le fichier des textes, les étapes de l'attente lues dans `EnregistrementControleur::ETAPES` ; page « Vos questions » (`/admin/questions`, route d'équipe, neuf questions, chiffres lus dans `Demos`) ; rubrique « Ce qui fait la différence » dans l'aide à la vente, avec « À montrer » ; 46 textes neufs dans `config/textes-onboarding.json`.
- 2026-11-27 : lot 12, défaut de l'existant trouvé en jouant le parcours : après le choix de son mot de passe (et à chaque connexion), le commercial arrivait dans l'assistant de son propre espace (`/` puis `/bienvenue/entreprise`), la bienvenue de l'équipe restait derrière « Plus ». Corrigé : `Http\Arrivee::page` envoie sur `/admin/bienvenue` un commercial qui ne l'a pas vue, après la connexion et après le mot de passe.
- 2026-11-27 : lot 12, défauts vus sur les captures et corrigés : au téléphone, la barre du bas recouvrait la légende de l'animation (la scène prend maintenant la hauteur qui reste ; sous 700 px, l'en-tête, le titre et le menu du bas se retirent sur cet écran) ; sur PC, l'animation restait en mode étroit, un seul téléphone (largeur forcée à 100 %) ; un défilement résiduel de quelques pixels à 390 x 664 (réserve portée à 32 px).
- 2026-11-27 : lot 12, relecture XtraDev des textes neufs : « À corriger » au tour 1 (deux titres qui déformaient les faits, « restent en Suisse » et « restent chez lui » ; pronoms rattachés au mauvais mot dans trois réponses), « Prêt » au tour 2. Huit points laissés au choix de Xavier, repris dans AR-5, AR-7 et AR-9.
- 2026-11-27 : lot 12, limites connues : vu dans Chromium seulement ; à 375 x 553 (iPhone à écran de 4,7 pouces dans Safari), la légende passe sous « Suivant » ; aucun courriel d'accès réel (le serveur local affiche le lien) ; rien sur le test.

- 2026-11-28 : demande de Xavier : refaire la maquette avec le nouveau prix, le prix promotionnel à saisir aujourd'hui, le gain financier et de temps, ce que l'application apporte au client ; question sur le compte du commercial. `MAQUETTE-arrivee-commercial-v2.html` : maquette cliquable (bienvenue en cinq écrans avec l'animation de l'application rendue à plat, aide à la vente avec calculette), treize choix. Sources dans `_controle/` (`arrivee-v2-gabarit.html`, `arrivee-v2-assembler.py`, `arrivee-v2-parcours.js`) : la page se régénère par `python3 _controle/arrivee-v2-assembler.py`, puis l'injecteur du kit ; ne pas l'éditer à la main.
- 2026-11-28 : constats portés en tête de la page : « une affaire aujourd'hui » n'a ni prix plein ni date de fin (T2 et T6 du site de vente ouverts) ; aucun paiement n'existe, « prendre » veut dire passer à l'essai ; le code promet « un mois gratuit, 50 offres » quand le site dira « 5 offres gratuites » ; aucun gain de temps mesuré (calculette aux chiffres du client, mêmes chiffres de départ que le site) ; l'espace de démonstration du commercial (décision du 23.11) n'est pas codé.
- 2026-11-28 : relecture XtraDev des textes de la version 2 : « À corriger » au tour 1 (« ce temps » comptait toute la rédaction au lieu du temps gagné ; « Une heure de régie regagnée paie le mois » promettait une heure ; titre « La confiance de ses clients » d'une autre forme ; montants sans unité), « Prêt » au tour 2. Au choix de Xavier : la date de fin en réponse à « Je vais réfléchir », honnête seulement si elle est tenue ; « une heure de régie » vaut pour Solo, pas pour Équipe ; « vérifiés » ou « contrôlés ».
- 2026-11-28 : contrôles de la maquette : `check.js` vert à 1440 et 390 px, 0 tiret long ; parcours cliqué (`_controle/arrivee-v2-parcours.js`) sans erreur JavaScript aux deux largeurs : cinq écrans, animation qui démarre dans le cadre et légende au-dessus de « Suivant », calculette (20, 30, 90 : 10 heures, CHF 900, Solo ; 25, 35, 90 : 14 heures 35 minutes, CHF 1’313, Équipe ; 1, 5 : 5 minutes, CHF 8), réponse V-5 gardée après rechargement, 13 décisions.

- 2026-11-28, réponses de Xavier à la maquette version 2 (collées dans la conversation) : V-1 A ; V-2 validé (« il faudra juste corriger les éléments par rapport à la version une fois terminé s'il y a des changements ») ; V-3 validé ; V-4 A ; V-5 B (« 3-6 mois à voir ou un nombre d'abonnés, peut-être les 50 premiers ») ; V-6 A ; V-7 A (« est-ce que ça peut être bien que la démo soit le free mais accessible via le commercial, ou qu'est-ce qui est mieux ») ; V-8 validé (« ajoute aussi l'argument que faire une offre permet de vendre ; si l'offre devient plus facile et rapide on peut en faire plus et donc vendre plus ») ; V-9 validé ; V-10 A ; V-11 B ; V-12 validé ; V-13 validé.
- 2026-11-28 : codé d'après ces réponses : écran 3 « Ce que votre client y gagne » (cinq gains, `c.g*`), écran 4 « Le prix à annoncer » (`c.p*`), aide à la vente refaite (rubrique « Ce que le client y gagne » avec la calculette `public/js/calculette-gain.js`, chiffres de départ dans `AdminControleur::CALCULETTE` ; rubrique « Conclure », `k.z1` à `k.z5` ; objections dans l'ordre combien, cher, réfléchir, puis les quatre autres ; `k.o1.r` au nouveau prix), « Vos questions » à onze (prix, « Que reçoit le client ? », « Comment sait-on que le client vient de moi ? »). Retirés : les textes `c.b2.*` (repris dans `q.10` et `q.11`) et `c.v*` (fondus dans les gains). 178 textes au total.
- 2026-11-28 : écarts assumés face à la maquette validée, signalés à Xavier : « Les 5 premières offres sont gratuites » n'est écrit nulle part dans l'espace du commercial (sa démo donne 10 offres en 7 jours, le code ne connaît ni la formule à 20 offres ni les 5 offres gratuites) ; l'onglet « Mon espace » et la question « Est-ce que j'ai un compte à moi ? » attendent le code de l'espace de démonstration ; le nombre 50 de V-5, dit « peut-être », est écrit dans les textes et reposé en W-1.
- 2026-11-28 : relecture XtraDev des phrases neuves : « À corriger » (le gain dicté par Xavier, « Plus d'offres envoyées », promettait un résultat que rien ne mesure : titre « Des offres en plus », deux phrases mises au possible), puis « Prêt ». Au choix de Xavier, voir « En attente de toi ».
- 2026-11-28 : `MAQUETTE-arrivee-commercial-v2.html` régénérée : textes arrêtés, cinquième gain, treize décisions affichées « Réglé le 28.11 », deux choix neufs W-1 et W-2 (recommandation de Claude sur la question de V-7 : un seul compte gratuit, ouvert par le site ou par le code QR du commercial).

- 2026-11-28, second message de Xavier : « fais qu'en démo la première ne coûte rien, celle qui apprend à utiliser » ; « est-ce qu'offrir plus d'offres avec le commercial serait une plus-value ou cela complexifie sans amélioration » ; « 50 abonnés, ça peut encore changer, mais allons là-dessus ».
- 2026-11-28 : codé : `Demos::OFFERTES = 1` et `Demos::comptees()` ; `Conteneur::plafondEssai` ne compte pas la première dictée d'une démo (seul point de calcul du plafond) ; le suivi écrit « première offre faite le … » puis « n offres sur 10 » ; la fiche d'un client en démo compte « Offres comptées n / 10 » avec la phrase « La première dictée d'une démo est offerte : elle ne compte pas dans les 10. » ; la liste des clients compte de même ; l'animation dessine « première offre faite » ; question 12 de « Vos questions ». Un essai ordinaire et l'espace d'un membre comptent comme avant.
- 2026-11-28 : réponse de Claude à la question de Xavier : « Offrir des offres » existe depuis le 19.11 (`ArtisansEquipe::offrir`, limite par compte) ; un quota plus gros d'office pour les clients des commerciaux ajouterait une seconde règle et un second discours ; recommandation : en rester au geste à la main et à la première dictée offerte.
- 2026-11-28 : relecture XtraDev des quatre phrases de la première dictée : « À corriger » (la jauge « Dictées reçues 1 / 11 » obligeait le commercial à refaire le calcul : « Offres comptées 0 / 10 » et la phrase complétée), appliqué. Au choix de Xavier : « première dictée, offerte, le … ».
- 2026-11-28 : maquette régénérée : W-1 réglé (50), W-2 seul choix ouvert, douze questions.

- 2026-11-28, troisième message de Xavier : « la démo devient créer un compte free, juste il faut faire bien la manière dont c'est présenté pour que le compte reste simple à créer et voir à quel point c'est propre d'un point de vue légal. Oui 50 abonnés tout compris. Il faut juste que la dictée d'essai qui suit la présentation ne soit pas comprise dans les 5 gratuites comme dans l'autre format. »
- 2026-11-28 : constats dans le code avant de dessiner : l'écran d'entrée du client (`templates/demo_entrer.html.twig`) ne lie ni les conditions ni la protection des données ; les conditions (`templates/juridique/conditions.html.twig`) sont un « Projet du 20 novembre 2026 », chiffres 4, 5 et 6 « À décider », le chiffre 4 parle d'un premier mois limité à 20 offres ; l'annexe écrit « Seul Xavier Freléchoz accède aux données de vos clients » alors que le commercial voit le courriel et le nombre de dictées (jamais le contenu d'une offre, R2). Ampleur du changement : 28 fichiers de code, 14 fichiers de tests, 33 textes du commercial (grep sur `Demos::JOURS`, `MoisGratuit`, `SuppressionDemos`, `RappelsDemo`, `demo_fin`, `passer-a-l-essai`, `essai_fin`).
- 2026-11-28 : droit lu sur Fedlex (un agent `web-fetch` n'a rien pu lire, pages en JavaScript ; lu par `_controle/fedlex.py`, qui demande au point SPARQL de Fedlex le fichier HTML de la version en vigueur) : CO art. 1 et 40a (état du 1.10.2026), LCD art. 3 al. 1 let. b, h, o, s et al. 2 (1.1.2025), LPD art. 6, 9, 19 (7.7.2025), OIP art. 2 et 16 (1.1.2025). Lecture de Claude, à faire confirmer par un juriste.
- 2026-11-28 : `MAQUETTE-compte-gratuit.html` : cinq paires avant / après (vrais écrans capturés sur le serveur local, textes proposés posés dans la page par `_controle/compte-gratuit-captures.js`), un courriel dessiné, un tableau légal de neuf lignes avec les citations, huit choix G-1 à G-8. Relecture XtraDev des textes : « À retoucher », « À retoucher », puis « Prêt » au troisième tour.

- 2026-11-28, réponses de Xavier à `MAQUETTE-compte-gratuit.html` (collées dans la conversation) : G-1 A ; G-2 Valider ; G-3 Valider ; G-4 Valider (« est-ce que c'est vraiment bien d'offrir le premier ? est-ce que c'est pas un peu pas clair d'avoir 1 pas compté puis 5 gratuit ? on peut faire plutôt 5 gratuit et c'est tout ») ; G-5 sans réponse (« non il y aura le paiement, au pire ce sera un QR code, il faut améliorer les textes ») ; G-6 A ; G-7 A ; G-8 A. Dans le même message : « il faut pouvoir faire des codes de réductions si je veux faire des rabais spéciaux ».
- 2026-11-28 : lecture de Claude de la remarque de G-4 : 5 offres en tout, la dictée du rendez-vous comprise ; la règle « première dictée offerte », codée le soir même, est retirée au lot 13. Le site garde « 5 de plus » : sa dictée d'essai précède le compte.
- 2026-11-28 : écran de fin refait pour un client qui peut payer : titre « Vous avez utilisé vos 5 offres gratuites », les deux formules chacune avec son bouton, la phrase du prix de lancement. Relecture XtraDev : « À retoucher » (un bouton par formule, « pour 3 personnes », « comme jusqu'ici »), puis « Prêt ».
- 2026-11-28 : codes de réduction : tâche Origin 641 créée (10 h, dépend du paiement, tâche 469) ; proposition et trois choix (H-2 à H-4) dans la maquette. Rien de codé.
- 2026-11-28 : contradiction relevée entre deux journaux : le chantier du paiement note « XtraDev est une raison individuelle non assujettie à la TVA » (Xavier, 23.11) ; le chantier du site de vente gardait le statut TVA ouvert (N6). Claude retire sa question « hors taxe ou taxe comprise ».
- 2026-11-28 : `PLAN.md`, lot 13 (règles R1 à R10) et lot 14 (textes du commercial, garde de 12 mois, code mort, conditions). Agent `route-heavy` lancé sur le lot 13, estimation 11 $.

- 2026-11-29, message de Xavier : « le courriel est vraiment pas ouf G-3. Nina Rey vous a présenté Dicta. Une question ? Répondez à ce courriel, je vous réponds moi-même. G-5 est pas assez vendeur il faut faire mieux là j'ai l'impression d'avoir un truc nul donc, il faut du call to action et aussi reprendre les cartes comme sur le site. » Réponses collées : H-1 Pas valider (« il faut vendre mieux plus de CTA ») ; H-2 A ; H-3 A ; H-4 A. Puis : « globalement refais-moi une maquette que je peux tester de bout en bout et réfléchis jusqu'à quel point c'est simple de créer un compte et à quel point on peut le personnaliser, par exemple, le client souhaite mettre ses données d'entreprise, c'est compliqué durant la vente avec un commercial, le parcours doit donc être fait à un autre moment et comment rendre simple de mettre ces infos, par la voix ? ou écrire pour la fiabilité ? et quel parcours pour que ce soit simple que le client ait un produit fonctionnel et en peu de temps, 2 min max 5 sauf si tu trouves que c'est déjà trop long ».
- 2026-11-29 : `MAQUETTE-parcours-compte-gratuit.html`, prototype cliquable en trois actes (le rendez-vous ; le soir, seul ; les 5 offres utilisées), 19 écrans, un chrono par acte que le test de Xavier remplit, six choix P-1 à P-6. Propositions de Claude : le courriel part quand la première offre est prête et s'ouvre sur elle (idée du relecteur) ; les coordonnées se mettent après le rendez-vous, par le registre du commerce d'abord (LINDAS, public, sans clé), la voix ou le clavier ensuite ; trois étapes au lieu de cinq, IBAN à la première facture ; écran des formules avec le total des offres du client en titre, les trois cartes du site, un bouton par carte et un bouton collé en bas ; code de réduction saisi sur cet écran.
- 2026-11-29 : relecture XtraDev des textes du prototype, trois tours : « À retoucher » (courriel plat : l'ouvrir sur l'offre), « À retoucher » (l'abonnement à l'année engage ; le registre ne connaît pas tous les artisans), puis « Prêt ».
- 2026-11-29 : non vérifié, dit dans la page : aucune durée mesurée ; le registre livre-t-il le numéro de TVA ; ce que vaut la dictée sur un nom propre.
- 2026-11-29 : mémoire `projet_site_vente.md` corrigée : elle donnait encore le prix plein de 55 pour ouvert, ce qui a fait signaler deux fois un faux bloquant au relecteur.

- 2026-11-29 : retour de l'agent du lot 13 (`_controle/lot13-rapport.md`) : R1 à R10 faits, 29 tests écrits avant le code, 45 fichiers, une migration additive (`compte_gratuit_le`), sans parcours au navigateur. Contrôle de Claude : suite et phpstan rejoués avant toute retouche ; conversion relue (`CompteGratuit::creer`, `DepotEquipe::devenirCompteGratuit`, `DemoControleur`) ; deux mutations attrapées (`OFFRES = 6` : 3 échecs ; courriel déjà pris non contrôlé : 2 échecs) ; parcours par l'interface sur le serveur local (`_controle/lot13-parcours.js`, dictées posées dans la base locale par `_controle/lot13-dictees.php`, sans IA).
- 2026-11-29 : défaut trouvé par ce parcours, invisible aux tests de l'agent : au plafond, le guide « touchez le micro » restait affiché et couvrait le micro devenu lien vers `/formules` ; le toucher ne menait nulle part. Corrigé dans `templates/accueil.html.twig` (le guide ne se montre plus à un compte gratuit au bout de ses offres), test `CompteGratuitTest::testAuPlafondLeGuideDuMicroNeCouvrePasLeLienDesFormules` vu rouge avant.
- 2026-11-29 : deux retouches de Claude : les liens de `cg.a.conditions` sans la classe `lien` (ils s'affichaient en blocs sur trois lignes) ; le sous-titre de `templates/admin/demo_message.html.twig` dit « Compte gratuit · métier » pour un compte préparé.
- 2026-11-29 : point de sécurité relevé, non corrigé : le compte gratuit ouvre une session sans que le courriel soit confirmé (G-1 A, voulu) ; rien n'empêche d'envoyer une offre avant d'avoir choisi son mot de passe. Posé à Xavier.

- 2026-11-30, Xavier, de vive voix (dictée) : « Il y a effectivement le problème avec l'offre, c'est que on peut l'envoyer par mail théoriquement n'importe qui. [...] il faut partir du principe que les gens vont plutôt être honnêtes. [...] ça, c'est pas trop grave. » Puis : enlever l'inutile, « quelle est la plus-value encore d'avoir des offres de démo? Quelle est la plus-value d'avoir un catalogue de démos? [...] Quitte à rajouter une fonction pour mettre le catalogue à la voix. » ; « au début, il faut vraiment, ok, le petit votre nom sur vos offres, ajouter mon entreprise » ; « dicter les coordonnées, est-ce que vraiment c'est un truc qui vaut la peine? Est-ce que c'est pas un gros risque d'erreur? » ; TVA : « il le mettra plus tard » ; à la fin des offres, « un pop-up du style « Vous avez été votre dernière offre » » ; cartes : « Vos données en Suisse, dicter jusqu'à 30 minutes, facture avec QR facture, catalogue de départ de votre métier. [...] on peut les mettre dans tous les abonnements. Comme ça, ça fait ils ont l'impression d'acheter quelque chose » ; code : « je peux définir un code qui vaut aussi pour les abonnements par an ou pas ».
- 2026-11-30, Xavier, planche du prototype : « P-1 : sans réponse (qu'est-ce qui par quand v'est vide je veux voir tous les écran, le courriel doit etre plus explicit dans le fais qu'ôn créer le mot de passe a ce moment la, autre question est-ce que lorsque j'utilise le lien et que le compte est deja ouvert cela fonctionne aussi pour rajouter un mot de passe ?) - P-2 : Valider - P-3 : A - P-4 : A (pas de voix c'est beaucoup de risque de mal noté car ces souvent des mots mal reconnu et pas générique, pour l'instant on peut toujours ajouter si demander) - P-5 : A (est-ce utile de proposer un mode pour faire tout d'un coup et un mode au fur et à mesure) - P-6 : A - Chronos : acte 1 1:14, acte 2 1:32, acte 3 1:25 ».
- 2026-11-30 : vérifié pour lui répondre. Le compte gratuit garde les offres et clients d'exemple de la démo (`DepotEquipe::devenirCompteGratuit` ne change que des champs de `artisan`). Le lien du mot de passe marche avec une session ouverte (`MotDePasseControleur::lien` ne lit pas la session) ; le choix du mot de passe incrémente `version_session` (`DepotArtisans::remplacerMotDePasse`) et ferme donc la session d'un autre appareil. LTVA art. 26 (Fedlex, état du 2025-03-31) : le numéro TVA est exigé sur la facture ; rien ne l'exige sur l'offre. La dictée est limitée à 30 minutes (`DUREE_MAX_SECONDES`, 1800) ; transcription et extraction chez Infomaniak (`TranscripteurApi`, `ExtracteurApi`).
- 2026-11-30 : deuxième version du prototype. Offres d'exemple retirées de l'acte 1 (proposé : Q-2), voix retirée de la mise en route, numéro de TVA « plus tard » (avant la première facture), courriel sans offre (15 minutes après la création), écran « Lien expiré » en service, fenêtre de la dernière offre (Q-3), six points sur chaque carte et bloc « Dans toutes les formules » retiré (Q-4), écran de création d'un code avec sa portée (Q-5). « Créer » le mot de passe remplace « choisir » (mot de Xavier, et du relecteur). Relecteur XtraDev : trois tours. Version du 29.11 gardée dans `_controle/MAQUETTE-parcours-compte-gratuit-v1-2026-11-29.html`.

- 2026-11-30, Xavier, planche de la deuxième version : « Q-1 : Valider - Q-2 : A - Q-3 : Valider - Q-4 : Valider (rajoute pour le sur mesure nombre d'offre qu'il vous faut) - Q-5 : A (si je gère les codes chez moi je peux mettre le chiffre que je veux non ?) - Q-6 : A - Q-7 : A - Chronos : acte 1 0:00, acte 2 16:47, acte 3 14:46 ». Chronos inutilisables : l'acte 1 n'a pas été rejoué, les actes 2 et 3 ont tourné pendant la lecture ; la mesure reste celle du 29.11 (2:46, puis 4:11). Ligne « Le nombre d'offres qu'il vous faut » ajoutée à la carte Sur mesure du prototype.

- 2026-12-01, matin, Xavier, dicté, sur la maquette de la mise en route : téléchargement « combien de temps », « pas que je me fasse bannir », « regarde dans les conditions générales avant si c'est autorisé » ; carte « votre entreprise n'est pas sur vos offres. Ça suffit » ; hors registre, « le détail où on peut remplir nous-mêmes à la main, de manière grande », « on peut avoir un numéro IDE même si on n'est pas au registre du commerce » ; TVA : « laisse comme c'est là, ça va bien, on reste dans le même style » ; première offre : « au lieu de mettre TVA, tu mets juste entreprise non définie, pas de TVA. Puis là, s'il clique, il doit pouvoir rajouter une TVA » ; « un article qui était hors TVA ou à un autre statut TVA, si ça fonctionne toujours » ; logo : « choisir à ce moment-là le type d'offre, le design de l'offre » ; envoi : « me semble être bien ». Puis : « Tu pourras commit et push directement après. Une fois que c'est tout corrigé, tout mis. »
- 2026-12-01, nuit : lot 15 codé. Migration `Version20261201120001` (`registre_le`, `tva_pour_dix_mille` NULL), jouée sur `offregen_onboarding_test` et `offregen_dev` (base partagée avec `~/offreGen` : elle y voit une migration de plus). Nouveaux : `Compte\DonneesDeBase`, `Entreprise\` (registre LINDAS et factice), `RegistreControleur`, étapes `joindre` et `catalogue`, `bienvenue_entreprise.html.twig`, `registre.js`. Réponse réelle du registre enregistrée pour le test (`tests/fixtures/registre-commerce-morel.json`, 0,23 s). Mesuré au passage : « mor » (trois lettres) 1,72 s, sous le délai de 3 s mais près ; une adresse « c/o » vient sur deux lignes (la rue est la dernière) ; une entreprise « en liquidation » sort comme les autres. Choix de Claude : l'émission d'une facture est bloquée aussi (numéro et taux figés) ; l'adresse exigée = NPA et localité ; « Choix de TVA enregistré » (relecteur, au choix de Xavier : « TVA enregistrée » se lit « assujetti »). Relecteur XtraDev sur les cinq textes neufs : « À retoucher » au tour 1 (« tapez votre entreprise » devient « remplissez les champs vous-même »), « Prêt » au tour 2. Erreur de Claude, corrigée : `REGISTRE_COMMERCE=lindas` posé dans le `.env` local n'était pas retiré par `BaseDeTest::env()` ; une suite complète et une relance ont interrogé le vrai registre (une dizaine de requêtes). Variable retirée, test garde-fou ajouté. Non fait : les instantanés de `public/relecture-textes/ecrans/` montrent l'ancien avertissement et l'ancien assistant (outil du chantier relecture-textes).
- 2026-12-01, soir, Xavier, planche de la mise en route : « Mise en route par le registre, troisième tour, réponses du 01.12.2026 - F-1 : Valider - O-2 : Valider - Z-1 : A », puis « puis commit et push ». Lot 15 écrit dans PLAN.md. Import d'anciennes offres vérifié : 3 imports par mois et 5 offres par import pour tous les comptes (`ImportCatalogueControleur::PAR_MOIS`, `OFFRES_MAX`), environ CHF 0.01 l'import, CHF 0.25 par mois au plus (banc du 20.11). Hors lot, signalé : l'IBAN « à la première facture » (P-5 A) n'existe pas ; la date de l'aperçu sans localité.
- 2026-12-01, Xavier, dicté, troisième tour : « non, on va pas télécharger le registre. Si c'est 0,25 secondes. L'avertissement, il faut que ce soit dans tous les cas, qu'on ne puisse pas envoyer si on n'a pas configuré ces données. Après, si la personne veut mettre n'importe quoi, ça c'est son problème. Mais elle ne doit pas pouvoir envoyer, si les données de base ne sont pas remplies. » ; « Il faut juste vérifier si on peut mettre d'autres types de TVA et puis si ça monte. Ça doit être bon. » ; « Oui, il faut demander. » ; « proposer […] voulez-vous remplir votre catalogue avec vos précédentes offres » ; « fait le logo sur une étape, tu rajoutes une étape pour le modèle. Donc ça c'est vraiment suivi de bout en bout. Et puis rajoute à la fin un point pour soit finir, en point 4 ou 5, soit importer les offres. Donc ça il peut le faire en un clic. Et après ça lui propose où c'est. » Lecture de Claude : M-5 B ; V-1 A ; envoi bloqué sans nom, adresse et TVA pour tous les comptes (remplace l'avertissement O7) ; cinq étapes ; l'étape 5 mène à l'import d'anciennes offres en service (`/import-catalogue`). Autres taux par ligne : couverts par `TvaTest` et `TvaHorsTvaTest`, verts. Z-1 reposé. À vérifier avant le code : coût et plafond de l'import pour un compte gratuit.
- 2026-12-01, matin : règles du registre lues (base de connaissances LINDAS, rendue par Chromium, page « How to Use LINDAS Efficiently and Responsibly ») : requêtes coupées à 120 s, scans larges déconseillés, IP bloquée sur charge soutenue sans retenue, User-Agent demandé, « We might be able to provide a dump » ; licence Zefix « Open use. Must provide the source ». Erreur de Claude du 30.11 : les 9,5 s venaient d'un FILTER CONTAINS ; l'index Lucene du registre (`luc-index:lindas_label`) répond en 0,23 à 0,72 s, trouvé ou non, préfixes et mots exigés. Téléchargement complet non lancé pour le mesurer. LIDE art. 3 let. c ch. 2 et 3 lu : IDE possible hors registre du commerce. Ligne hors TVA : calcul juste, libellé « TVA 0 % » ; nouveau test `tests/Http/TvaHorsTvaTest.php`. Base de test locale migrée (Version20261130180001, relance), qui faisait échouer 12 tests. Suite complète 1 774 tests verte, phpstan sans erreur. Relecteur XtraDev sur les nouveaux textes.
- 2026-11-30, nuit, Xavier, planche de la mise en route : « Mise en route par le registre, réponses du 30.11.2026 - M-1 : A (qu'est-ce que ça coute en terme de place peut on télécharger seulement les différences) - M-2 : A - M-3 : A - M-4 : C (il faut simplifier le text juste le taux suffit pas besoin du détail, je préfère l'ancien tva avec la ligne numéro tva si affilié. ça doit etre agréable a utiliser et ui/ux) ».
- 2026-11-30, nuit : réponse à M-1 dans la page. Place : 83 octets utiles par entreprise (Jura, 7 279 lignes), 66 Mo pour la Suisse, 150 à 250 Mo estimés avec l'index, sur 267 Go libres. Différences : aucune date par entreprise dans LINDAS (le jeu de données seul est daté, quotidien, 29.11) ; proposé : téléchargement hebdomadaire compressé par canton (275 Ko pour le Jura, environ 30 Mo pour la Suisse, estimé) puis écriture des seules lignes changées. Piège pour le lot : un import de plusieurs minutes tombe sur le `wait_timeout` de 60 s (mémoire « Limites du serveur Cloud »). Étape 2 refaite : taux en pastilles (`.puces deux`, comme les conditions de paiement), sans explications, ligne du numéro de TVA seulement avec un taux.
- 2026-11-30, nuit : `MAQUETTE-mise-en-route-registre.html` (assembleur `_controle/registre-assembler.py`, captures `_controle/registre-captures.js` sur le serveur local, vraies pages retouchées). Constats vérifiés : le registre fédéral (LINDAS, graphe foj/zefix) donne nom, raison de commerce, forme juridique, IDE, adresse du siège, commune ; ni TVA, ni téléphone, ni courriel ; 798 098 entreprises ; recherche par nom sur toute la Suisse en 1,3 à 1,7 s quand le nom existe, 9,5 s quand il n'existe pas ; pas de recherche plein texte. CO art. 954a (raison inscrite complète et inchangée) et art. 931 (inscription obligatoire dès CHF 100 000) lus sur Fedlex. Défauts trouvés : une offre de compte gratuit part sans adresse et sans avertissement (`Demos::estNomProvisoire` ne vise que « Démo … ») ; la première offre porte 8,1 % de TVA sans que la question soit posée ; sans localité, l'aperçu signe « Peinture Morel, le 30.11.2026 ». Contradiction relevée : P-3 A « exigé avant le premier envoi » contre O7 « Envoyer quand même » (M-3). Relecteur XtraDev : « À retoucher », puis « Prêt » ; écarté : « Envoyer sans » (contredit M-3 A).
- 2026-11-30 : lot 13 b codé (PLAN.md, R11 à R15). Migration `Version20261130090001` (`artisan.bienvenue_le`, `artisan.fin_gratuite_vue_le`), jouée sur la base de test et la base locale. Offres, clients et factures d'exemple effacés à la création (`CompteGratuit::creer`), prix d'exemple gardés. Courriel de bienvenue en deux versions (`Compte\BienvenueGratuite`), lancé chaque minute par `bin/traiter-file` : avec la première offre dès qu'elle existe, sans offre 15 minutes après la création si aucune dictée n'est en traitement ; plus rien à la création. « Offre prête » coupé pour un compte sans mot de passe (`Traiteur::prevenir`). Écran « Créez votre mot de passe » en un champ pour le premier mot de passe d'un compte gratuit, bouton vers la première offre (`MotDePasseControleur::creation`). Fenêtre de la dernière offre gratuite sur la page de l'offre, une fois, sans JavaScript. Trois cartes sur `/formules`, Sur mesure compris, cinq points communs ; la dictée lit `DUREE_MAX_SECONDES`. Phrase du registre du commerce retirée du courriel (fonction absente). Preuves : suite complète 1723 tests verts, `phpstan` sans erreur, `TextesOnboardingTest` vert ; parcours au navigateur `_controle/lot13b-parcours.js` sur le serveur local (création, mot de passe à un champ, courriel lu dans `var/courriels`, fenêtre à 390 et 1280, formules), 0 erreur, 0 débordement, captures regardées. Relecteur XtraDev : « À retoucher », puis « Prêt » ; repris : « pour votre métier, peintre, », « CHF 44 » dans la fenêtre ; écarté : retirer la phrase qui dit au client que le commercial reçoit son adresse. Constat hors lot : une dictée en échec consomme une des 5 offres (`PlafondEssai` compte tous les imports).

- 2026-11-30, soir, Xavier, de vive voix (dictée), sur les points à trancher : « Alors, on rend l'offre. Toute offre qui n'est pas allée jusqu'au bout de la démarche, on la rend. C'est aussi simple que ça. Non, mon numéro, il ne faut pas qu'il soit accessible comme ça facilement. Pour l'instant, je veux pas. Oui, c'est en franc suisse hors TVA. Il faut que ça écrit. Oui. On crée compte gratuit depuis l'administration, c'est bien. Aujourd'hui, toutes les démos, elles sont dans le système de test, donc on va pas tout décaler. Quand on mettra la production, il y aura tout qui sera propre. Tu transformes les démos en offres, en gratuit. [...] on peut noter le commercial peut faire une relance lui-même, mais moi, je ne sais pas si cette information, je vais l'utiliser. [...] s'il y a plus dans les offres déjà offertes, ça s'ajoute aux 5 gratuites. Si on ajoute, si le commercial en ajoute. Il faut peut-être juste voir pour limiter à 10, pour éviter que les gens y fassent trop. Et puis s'il y a déjà plus que 5 offres, et ben faut prendre le chiffre, mais il ne faut pas rajouter 5 offres. Par exemple, s'il y a quelqu'un qui a 8 offres, déjà, on lui laisse les 8. Mais on n'en rajoute pas 5. Voilà. Le texte, il faut mettre votre offre gratuite alors quand c'est plus qu'un. Ouais, tu peux raccourcir le libellé. J'ai envoyé des mails par Payrex parce qu'ils ne sont pas disponibles par téléphone. [...] Pour l'instant, on va pas faire de prélèvement à zéro. Je ne ferai pas de gratuit. On peut faire du remboursé sous 30 jours. On peut faire du moitié prix. Si on veut. Mais je ne ferai pas de gratuit. Ça, c'est une décision que j'ai prise. Les gens payent. Moi, je veux bien rembourser après, même si ça me coûte 1 franc, c'est égal. L'idée, c'est que les gens ils aient payé. [...] Dans l'idéal, je pense que le plus intéressant, c'est que ça fasse un mail direct. Et une fois que le gars a fait sa première offre, il reçoit un deuxième mail avec votre première offre, blablabla. Et s'il n'a pas créé de compte entre-temps, ben, on peut lui dire « Ah, n'hésitez pas à créer un compte [...] mettez un mot de passe à votre compte. » Et s'il l'a déjà créé, ben, on ne lui dit juste pas. [...] je ne veux pas qu'il doive attendre 15 minutes pour faire le mot de passe. »
- 2026-11-30, soir : codé d'après ces mots (PLAN.md, R12 revu, R16 à R18). Ma lecture, à confirmer : les démos ouvertes du test restent telles quelles, rien à migrer ; pas de relance automatique d'un compte préparé jamais ouvert ; « 8 offres » = 5 plus 3 offertes, gardées, sans en rajouter 5. Codes de réduction (Origin 641) : jamais 100 %, jamais de prélèvement à zéro ; remboursement sous 30 jours ou moitié prix possibles. La colonne `bienvenue_le` devient `premiere_offre_courriel_le` (migration réécrite, jamais déployée, rejouée sur les deux bases locales). Suite complète 1727 tests verts, `phpstan` sans erreur. Les tests de ce second passage ont été écrits après le code.

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-11-21 | Styles neufs dans un fichier à part (comme `demo.css`, `admin.css`) | `public/css/app.css` modifié sans commit par d'autres sessions |
| 2026-11-21 | Base de test du chantier : `offregen_onboarding_test` (à créer en phase 5) | la base `offregen_test` est partagée entre sessions |
| 2026-11-21 | Ordre des lots : kit de vente et suivi d'abord, arrivée du commercial (A1, A2) en dernier, à couper si aucun commercial n'arrive | point 1, recommandation acceptée par Xavier |
| 2026-11-21 | Démo d'entraînement marquée « entraînement » : hors limite des 10 démos par jour, sans commission (`apporte_par` vide), supprimée avec les autres démos | point 2, idem |
| 2026-11-21 | Trois repères sur la première offre, montrés une fois, un seul bouton « Compris » | point 3, idem |
| 2026-11-21 | Passage à l'essai : « Plus tard » gardé dans l'assistant ; envoi d'une offre bloqué tant que l'entreprise porte le nom provisoire « Démo <métier> » | point 4, idem |
| 2026-11-21 | Kit de vente : une page dans `/admin`, imprimable par le navigateur, sans PDF à part | point 5, idem |
| 2026-11-21 | Le commercial voit ses chiffres (amenés, passés à l'essai), sans montant | point 6, idem |
| 2026-11-21 | Hors périmètre de la section 4 de `SPEC.md` confirmé | « ok pour tes recommandations » |
| 2026-11-22 | O12 : une vraie démo d'entraînement, avec retour direct sans mot de passe (B) ; pas de fausse démo simulée | Une simulation recopie les écrans de l'artisan et diverge à chaque changement de l'application ; le commercial apprendrait un écran qui n'existe pas. Le retour direct donne la même fluidité. Coût d'une dictée d'entraînement : quelques centimes. Xavier laissait le choix (« si tu penses que c'est bien ») |
| 2026-11-22 | Guide de découverte de l'artisan : à l'ouverture d'une démo, et d'un essai sans démo ; jamais au passage d'une démo à l'essai | O1 et O13, réponse de Xavier |
| 2026-11-22 | O7 : avertissement avant l'envoi d'une offre au nom provisoire, envoi possible (remplace l'envoi bloqué du point 4) | « c'est l'utilisateur qui gère ses envois, mais un warning est le bienvenue » |
| 2026-11-22 | O4 (métiers ou catégories) hors de ce chantier, tâche Origin 538 ; l'étape du métier reste dans le guide jusqu'à sa décision | décision produit qui touche le chantier des métiers en service sur le test |
| 2026-11-22 | Point 7 : ce chantier reprend les lots 6 et 7 de l'administration | vérifié : aucune activité depuis le 20.11, Xavier : « je sais pas regarde » |
| 2026-11-22 | O20 : les textes passent par la page des textes, puis par le code | réponse A de Xavier |
| 2026-11-22 | O23 : « Ma marque » des réglages devient le même carrousel ; balayer compare, le modèle change au bouton « Prendre ce modèle », la couleur s'enregistre au toucher | réponse de Xavier ; dans des réglages enregistrés seuls, balayer ne doit rien changer |
| 2026-11-22 | O24 : « Demander de l'aide » = la question et le numéro, puis un rappel ; plus de carte du commercial ni d'appel direct | réponse de Xavier : « juste écrire un message et être rappelé » |
| 2026-11-22 | O25 : « Ce qu'on ne dit pas » gardé, trois lignes, en dernière rubrique | réponse de Xavier |
| 2026-11-22 | O26 : suivi en « payé » hors TVA, détail par paiement, estimation en second ; montants seulement après le lot B3 ; ils suivent `apporte_par` | analyse demandée par Xavier, à confirmer en O32 |
| 2026-11-22 | O28 (corrigé « non partout ») : modèles en blocs partout ; la mise en route passe à cinq étapes, « Votre logo » puis « Modèle et couleur » ; les réglages gardent « Ma marque » telle qu'elle est ; le carrousel est abandonné. Remplace O23 | réponse de Xavier |
| 2026-11-22 | T11 du chantier support : « Demander de l'aide » mène à « Aide et questions » du chantier support ; ce chantier ne construit ni écran d'aide ni circuit. O29 et O30 y passent ; le modérateur de la SPEC (B3) devient l'équipe Support | décision T11, transmise par Xavier |
| 2026-11-22 | O31 : « Ce qu'on ne dit pas » en attente, hors du code de ce chantier tant que Xavier ne l'a pas traitée | « je gère pas cela maintenant » |
| 2026-11-22 | O32 : le commercial voit seulement sa part ; l'annuel sur une ligne « En plus », le mois où son paiement arrive, jamais ajouté au mensuel ; paiements arrivés seulement, hors TVA, détail par paiement. Remplace la décision O26 | réponse de Xavier, à confirmer en O35 |
| 2026-11-22 | O33 : 10 %, taux propre possible pour un commercial, fixé par l'administrateur ; proposition de Claude : un changement vaut pour les paiements à venir et reste noté. La règle complète (durée, départ, remboursement), Xavier l'écrit ailleurs | réponse de Xavier, à confirmer en O36 |
| 2026-11-22 | « Demander un appel » du lot 6 de l'administration n'est pas construit : l'écran de fin et la fenêtre mènent vers « Aide et questions » (T11) ; `demande_appel` reste inutilisée | décision fragile 1 de `PLAN.md` |
| 2026-11-22 | L'assistant de tous les comptes devient : entreprise, TVA, logo, marque, puis « Vos prix » ; « Vos conditions » reste dans les réglages | décision fragile 2 de `PLAN.md` |
| 2026-11-22 | Retour direct du commercial par une marque en session contrôlée par la `version_session` du membre | décision fragile 3 de `PLAN.md` ; revue lourde au lot 11 |
| 2026-11-22 | E1 lu dans les tables existantes, sans table d'événements | les quatre dates existent déjà (`enregistrement`, `offre.envoyee_le`, `journal_admin`) |
| 2026-11-22 | Démo d'entraînement : trois en 24 heures au plus, seulement sous la marque à usage unique posée par « Faire ma démo d'entraînement » | Claude, revue du 2026-11-22 : sans cela, une démo de prospect pouvait devenir d'entraînement |
| 2026-11-22 | Retour direct : marque valable deux heures ; ouverture de la démo d'entraînement par un POST depuis la page du code | revue du 2026-11-22 (sécurité, OWASP) ; décision fragile 3 du plan précisée |
| 2026-11-22 | Après la fin d'une démo : dictée, import, import du catalogue et relance d'une dictée refusés | revue du 2026-11-22 ; ce qui coûte de l'IA s'arrête avec la démo |
| 2026-11-22 | Ruban, fenêtre et suivi comptent les jours au calendrier de Zurich | revue du 2026-11-22 : le ruban (heures) contredisait la fenêtre (jours) |
| 2026-11-23 | E1 : le texte K1 de l'écran de fin revient tel que validé ; ses trois promesses (suppression à 30 jours, mois gratuit, « Demander un appel ») se construisent dans ce chantier | réponse de Xavier (« il faut pas retirer, on laisse et on note que c'est à faire et on fait » ; « Texte maintenant, ici ») ; remplace T11 pour « Demander un appel » sur l'écran de fin |
| 2026-11-23 | E2 : dans l'administration, la personne à qui le commercial vend s'appelle « client » | réponse de Xavier (« démo du client », « Tout l'espace commercial ») |
| 2026-11-23 | E3 : le guide du commercial passe par l'onglet « Clients », puis « Créer une démo » ; pas de rond + | réponse de Xavier |
| 2026-11-23 | E5 : trois démos d'entraînement au total, puis une par mois civil (Zurich) | réponse de Xavier ; remplace « trois en 24 heures » |
| 2026-11-23 | E7a : 95 % dans k.o3.r ; E7b, E9 : gardés tels quels ; E4 validé | réponses de Xavier ; 95 % est l'objectif du sous-chantier 29, pas une mesure (signalé une fois) |
| 2026-11-23 | E8 : « Vos prix » est la cinquième étape de la mise en route quand on y arrive depuis l'assistant | réponse de Xavier |
| 2026-11-27 | Lot 12 codé avant la validation des textes, sans commit | Xavier demande d'implémenter ; O20 (« la page des textes, puis le code ») est tenu par la page de validation avant tout commit |
| 2026-11-27 | La bienvenue passe de trois à cinq écrans ; entorse à O11 (« 2 ou 3 »), posée à Xavier en AR-2 | l'animation et les arguments ne tiennent pas sur les écrans existants au téléphone |
| 2026-11-27 | Dans l'application, l'animation s'arrête à 44 s sans la carte de fin (AR-4) | la carte dessinait un bouton « Faire ma démo d'entraînement » qui ne se touche pas, trois écrans avant le vrai |
| 2026-11-27 | Au téléphone, l'en-tête, le titre et le menu du bas se retirent sur l'écran de l'animation (AR-3) | sans cela la légende passe sous la barre du bas |
| 2026-11-27 | La règle d'arrivée s'applique après la connexion et après le mot de passe, pas sur `/` | sur `/`, l'onglet « Mon espace » ramènerait sans fin à la bienvenue |
| 2026-11-27 | « Premium », « sécurisé », la commission et « Ce qu'on ne dit pas » restent hors de l'application (AR-6, AR-8, AR-9) | décision de Xavier du 19.11 (`docs/strategie/usp.md`) sur les mots seuls ; O31 en attente ; règle de commission incomplète |
| 2026-11-27 | Les libellés dessinés dans l'animation sont comparés aux vrais écrans par un test | le dessin ne suit pas le produit tout seul |
| 2026-11-28 | La bienvenue se recentre sur le client : « Ce que votre client y gagne » et « Le prix à annoncer » remplacent deux écrans ; proposition, en attente de V-2 | demande de Xavier du 28.11 |
| 2026-11-28 | Les valeurs non arrêtées (prix plein, date de fin) s'affichent en jaune dans la maquette et ne vont dans aucun texte de l'application | elles sont ouvertes dans le chantier du site de vente (T2, T6) |
| 2026-11-28 | Réponses V-1 à V-13 de Xavier appliquées ; V-1 renvoyée au chantier des commerciaux (sous-tâche 557) | renommer l'onglet « Ma démo » avant que l'espace soit un espace de démonstration serait faux |
| 2026-11-28 | Les prix (44, 88, 55, 110) et le nombre 50 vivent dans `config/textes-onboarding.json`, sans constante | aucune formule n'est codée ; à relier aux constantes du lot B quand il existera |
| 2026-11-28 | La calculette pose ses chiffres de départ côté serveur et recompte côté navigateur ; aucun temps gagné mesuré | mêmes chiffres que la calculette du site de vente (G1 y reste ouvert) |
| 2026-11-28 | La première dictée d'une démo est offerte : le plafond compte à partir de la suivante | Xavier : « en démo la première ne coûte rien, celle qui apprend à utiliser » |
| 2026-11-28 | Prix de lancement réservé aux 50 premiers abonnés, Solo et Équipe ensemble (hypothèse de Claude pour « ensemble ») | Xavier : « ça peut encore changer, mais allons là-dessus » |
| 2026-11-28 | La démo ouverte par un commercial devient le compte gratuit du site : 5 offres après la dictée du rendez-vous, sans carte | Xavier : « la démo devient créer un compte free » |
| 2026-11-28 | Les 50 premiers abonnés comptent Solo et Équipe ensemble | Xavier : « oui 50 abonnés tout compris » |
| 2026-11-28 | La dictée du rendez-vous reste hors des 5 offres gratuites, comme l'offre dictée sur le site | Xavier : « comme dans l'autre format » |
| 2026-11-28 | Un compte gratuit a 5 offres en tout, celle du rendez-vous comprise ; la « première dictée offerte » est retirée | Xavier : « on peut faire plutôt 5 gratuit et c'est tout » |
| 2026-11-28 | Mot de passe par le lien du courriel ; le commercial prépare, le client crée ; garde de 12 mois et de 30 jours ; aucune relance automatique ; données d'exemple effacées à l'abonnement | Xavier : G-1 A, G-2, G-3, G-6 A, G-7 A, G-8 A |
| 2026-11-28 | L'écran de fin est écrit pour un client qui peut payer | Xavier : « il y aura le paiement, au pire ce sera un QR code » |
| 2026-11-28 | Un compte à plafond total, sans mois gratuit et hors démo, est traité comme un compte gratuit, d'où qu'il vienne (choix de Claude, à confirmer) | éviter deux rubans et deux messages pour la même chose |
| 2026-11-29 | Codes de réduction : un pourcentage pendant une durée ; appliqué au prix payé, prix de lancement compris ; Xavier seul les donne | Xavier : H-2 A, H-3 A, H-4 A |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `SPEC.md` | 1 | validée le 2026-11-21 ; section 3 mise à jour le 2026-11-22 |
| `PLAN.md` | 4 | écrit le 2026-11-22 ; lots 0 à 8 et 11 faits, 9 et 10 bloqués |
| `REVUE.md` | 7 | 2026-11-22, revue lourde, corrections faites |
| `RECETTE.md` | 8 | 2026-11-22, en attente de Xavier |
| `MAQUETTE-onboarding.html` | 3 | v6, validée le 2026-11-22 (gate visuel franchi) |
| `MAQUETTE-onboarding-v5.html` | 3 | v5, répondue le 2026-11-22 |
| `MAQUETTE-onboarding-v4.html` | 3 | v4, répondue le 2026-11-22 |
| `MAQUETTE-onboarding-v3.html` | 3 | v3 entière, répondue le 2026-11-22 |
| `TEXTES-onboarding.html` | 3 | page de validation des 112 textes |
| `MAQUETTE-onboarding-v2.html` | 3 | v2, répondue le 2026-11-22, gardée pour l'historique |
| `MAQUETTE-arrivee-commercial.html` | 3 | lot 12, 2026-11-27 : captures du code et décisions AR-1 à AR-9, en attente de Xavier |
| `MAQUETTE-animation-commercial.html` | 3 | maquette de l'animation du 26.11 (48 s, avec carte de fin) et son MP4 ; AN-1 à AN-4 sans réponse |
| `_controle/arrivee-parcours.js` | 6 | lot 12 : parcours Playwright, de l'ajout du membre au départ du guide |
| `MAQUETTE-arrivee-commercial-v2.html` | 3 | 2026-11-28 : maquette cliquable, treize choix V-1 à V-13, en attente de Xavier ; remplace `MAQUETTE-arrivee-commercial.html` |

## Preuves

### Phase 1

```
$ git show origin/chantier-voix-offre:src/Compte/Comptes.php | grep -A40 "function passerEnEssai" | grep -i -E "assistant|reglages"
(aucune ligne)
$ git show origin/chantier-voix-offre:src/Http/Controleur/ImportControleur.php | grep -n -i "demo"
46:        if ($artisan !== null && $artisan['demo'] === 1 && $artisan['plafond_jour'] !== null
48:            return $this->page("Ce compte de démonstration a atteint ses {$artisan['plafond_jour']} imports du jour. Réessayez demain.", 429);
```

### Phase 3

```
$ node check.js MAQUETTE-onboarding.html
bureau : largeur 1440/1440, images 0, cassées 0, kit oui
telephone : largeur 390/390, images 0, cassées 0, kit oui
$ node captures.js (14 blocs par vue, bureau clair, bureau sombre, téléphone ; images regardées)
bureau blocs 14 défauts [] erreurs JS []
sombre blocs 14 défauts [] erreurs JS []
tel blocs 14 défauts [] erreurs JS []
$ comptage sur la page injectée
nbsp 230, espaces ordinaires avant : ; ? ! 0, tirets longs 0, BOM non, décisions 12
```

Défauts vus sur les captures et corrigés (les sondes ne les relevaient pas) : grand micro décentré, pastille 3 cachée sous la légende, titre d'une feuille sous la croix, étiquettes « Exemple » étirées, jours restants coupés en deux lignes, lien décentré.

### Phase 3, version 2

```
$ node parcours-guide.js (le guide joué en touchant chaque cible, téléphone clair et PC sombre)
14 étapes, anneau et bulle dans le téléphone à chaque étape, aucun chevauchement anneau et bulle, erreurs JS []
$ node check.js MAQUETTE-onboarding.html
bureau : largeur 1440/1440, images 0, cassées 0, kit oui
telephone : largeur 390/390, images 0, cassées 0, kit oui
$ comptage
tirets 0, nbsp 251, décisions 13
```

Vu sur les captures et corrigé : bulle de l'étape 9 posée sur les trois conseils (remontée en haut), anneau statique de O13 décalé (calculé sur la position du micro). Faux positif de la sonde « texte coupé » sur l'anneau, élément vide.

### Phase 3, version 3

```
$ node parcours3.js (trois guides joués en touchant chaque cible, téléphone clair et PC sombre)
étapes jouées 50, anomalies 0 (anneau et bulle dans l'écran, sans chevauchement ; pastilles 1, 2, 3 et légende toutes visibles, 6 sur 6)
tel erreurs JS [] ; sombre erreurs JS []
$ node textes-test.js TEXTES-onboarding.html (Valider, Réécrire, frappe, filtre)
largeur 390 et 1440, filtre artisan 40 textes tous artisan, copie : « - k.o1.r : Valider / - k.o3.r : Réécrire : « … » », erreurs JS []
$ node check.js (les deux pages)
bureau : largeur 1440/1440, kit oui ; telephone : largeur 390/390, kit oui
$ comptage
MAQUETTE tirets 0, nbsp 177, espaces avant ponctuation 0 ; TEXTES tirets 0, nbsp 110, espaces avant ponctuation 0 ; BOM non
```

Vu sur les captures et corrigé : bulles posées sur leur cible (règle CSS restée sur l'ancien `#guide`), bulle qui cachait le code QR, chiffres du suivi sur trois colonnes.

### Phase 3, version 4

```
$ node parcours3.js (guides de l'artisan et de la mise en route)
étapes 18, anomalies 0, erreurs JS [] (téléphone clair, PC sombre)
$ node marque-test.js (au doigt et à la souris)
flèche : Sobre -> Atelier ; glisser : -> Bandeau ; couleur : #2E7D32 ; agrandir : zoom ouvert sur grand/bandeau.jpg ; fermer ; erreurs JS []
$ node textes-test.js ; node check.js (les deux pages)
largeur 390 et 1440, filtre artisan 51 textes, erreurs JS [] ; kit oui
$ comptage
MAQUETTE tirets 0, nbsp 76, espaces avant ponctuation 0, décisions 6 ; TEXTES tirets 0, nbsp 112 ; BOM non
```

Vu sur les captures et corrigé : le guide de l'artisan s'arrêtait sur « Terminer » (étape d'attente ajoutée).

### Phase 3, version 5

```
$ node marque5-test.js (téléphone au doigt, PC sombre à la souris)
mise en route : départ Marge (Simples), famille Couleur -> Bandeau, flèche -> Moderne, glisser -> Latéral, Autre #F5E663 -> avis « se lit mal » 1,2:1, Bien visible -> #5A5525, agrandir ; cibles sous 48 px : 0
réglages : départ Lettre (« Modèle de vos documents », phrases de la lettre visibles), flèche -> Atelier (« Prendre ce modèle »), prendre -> Atelier « Votre modèle », « Enregistré », phrases masquées ; Celle du logo #E0A526 -> avis 2,1:1 ; erreurs JS []
$ node parcours3.js : 5 étapes, erreurs JS [] (téléphone, PC sombre)
$ node textes-test.js : filtre artisan 55, copie juste, erreurs JS []
$ node check.js (les deux pages) : images cassées 0, kit oui
$ node captures.js : 4 blocs par vue, seuls débords : les pages voisines du carrousel, voulus
$ comptage : MAQUETTE tirets 0, BOM non ; TEXTES tirets 0, BOM non
```

### Phase 3, version 6

```
$ node bloc6-test.js (téléphone au doigt, PC sombre à la souris)
logo : étape 3 ; Suivant -> « Modèle et couleur » : 12 blocs, 4 familles, Marge coché, couleur du logo #7A2E1C
toucher Bandeau -> coché ; Autre #F5E663 -> avis « se lit mal » 1,2:1 ; Bien visible -> #5A5525 ; Voir en grand Technique -> technique.jpg ; fermer ; Suivant -> « Les prix »
cibles sous 48 px : 0 ; débord horizontal : 0 ; erreurs JS []
$ node parcours3.js : 6 étapes jouées, erreurs JS [] (téléphone, PC sombre)
$ node captures.js : défauts [], erreurs JS [] (clair, sombre, téléphone)
$ node textes-test.js : filtre artisan 39, erreurs JS [] ; node check.js (les deux pages) : OK
$ comptage : MAQUETTE tirets 0, BOM non, décisions 3 ; TEXTES tirets 0, BOM non
```

Vu sur les captures et corrigé : « Voir en grand » à 44 px, lien « Changer » du logo sous 48 px.

### Phase 5, lots 0 à 3

```
$ php vendor/bin/phpunit (avant tout code)
OK (1075 tests, 9241 assertions)
$ php vendor/bin/phpunit --filter "GuideTest|PassageDemo|PassageEssai|FinDeDemo|DemoTest|DemosTest"
OK (52 tests, 519 assertions)
$ php vendor/bin/phpunit --filter "FinDeDemo|TextesOnboarding|GuideTest|DroitsEquipe|IsolationRoutes|PagesTest|EcransTest"
OK (80 tests, 2091 assertions)
$ php vendor/bin/phpstan analyse
[OK] No errors
$ node lot3.js (micro simulé, téléphone clair et PC sombre, démo créée par Nina dans l'interface)
tel 1-micro GUIDE · 1 SUR 5 ; 2-conseils 2 SUR 5, conseils visibles true ; 3-terminer ; 4-attente ; 5-reperes ; Compris 204 ; guide_artisan_le posé ; guide absent ensuite ; erreurs []
pc  idem, erreurs []
$ node lot2.js
fenêtre visible true « Votre démo se termine demain » ; après Continuer, le même jour false ; ouverture après la fin /fin-de-demo ; micro « Votre démo est terminée. Pour dicter de nouveau, passez à l'essai. » ; erreurs []
```

Captures ouvertes et regardées : anneau du micro (téléphone et PC), conseils, « Terminer », attente, repères, fenêtre, écran de fin.

### Phase 5, lots 4 à 7

```
$ php vendor/bin/phpunit --filter "ReglagesRangesTest|GuideTest|MarqueEcran"
OK (27 tests, 294 assertions)
$ php vendor/bin/phpunit --filter "AvertissementEnvoi|RenvoiOffre|ApercuPdf"
OK (9 tests, 42 assertions)
$ php vendor/bin/phpunit --filter "AideVenteTest" ; --filter "TextesOnboarding|DroitsEquipe" ; --filter "SuiviTest"
OK (1 test, 9 assertions) ; OK (12 tests, 430 assertions) ; OK (5 tests, 19 assertions)
$ php vendor/bin/phpstan analyse
[OK] No errors
$ node lot4.js (démo, passage à l'essai, mot de passe, mise en route ; téléphone et PC sombre)
entreprise > tva > logo > marque puis /vos-prix, message « Votre compte est prêt. … », un seul bouton en bas, aucun débord, erreurs []
$ node lot5.js
avertissement visible true « Votre offre porte encore « Démo Peintre » » ; POST envoyee 303 ; offre notée envoyée 1 ; erreurs []
$ node lot67.js (Nina, téléphone et PC sombre)
suivi : 16 démos, chiffres 19 / 2 / 0, aucun débord ; kit : une rubrique ouverte à la fois, aucun débord, erreurs []
```

### Phase 5, lot 8

```
$ php vendor/bin/phpunit --filter ArriveeCommercialTest
OK (6 tests, 56 assertions)
$ php vendor/bin/phpunit (suite complète, avant correction du test d'accueil par rôle)
Tests: 1111, Failures: 1 (DroitsEquipeTest::testLAccueilRenvoieChaqueRoleASaPage : commercial neuf vers /admin/bienvenue, attendu ; test mis à jour)
$ php vendor/bin/phpunit --filter "DroitsEquipeTest" ; --filter "TextesOnboarding|ArriveeCommercial|GuideTest|SuiviTest"
OK (9 tests, 129 assertions) ; OK (23 tests, 447 assertions)
$ php vendor/bin/phpstan analyse
[OK] No errors
$ node lot8.js (commerciale neuve, téléphone, micro simulé)
bienvenue 1, 2, 3 ; guide 1 à 10 sur 10, anneau présent, aucun chevauchement bulle-anneau ; carte « Le guide est terminé » ; démo entrainement=1 apporte_par=NULL ; erreurs [] ; 26 s en automatique (critère de la SPEC : moins de dix minutes, à chronométrer par Xavier)
```

### Phase 6 et 7, après la revue

```
$ php vendor/bin/phpstan analyse
[OK] No errors
$ php vendor/bin/phpunit
OK (1114 tests, 9826 assertions)
$ php vendor/bin/phpunit --filter ArriveeCommercialTest ; --filter FinDeDemoTest ; --filter TextesOnboarding
OK (8 tests, 82 assertions) ; OK (9 tests, 39 assertions) ; OK (3 tests, 348 assertions)
$ node lot8.js ; lot2.js ; lot3.js ; lot4.js
guide de l'équipe 1 à 10 sur 10, carte « Le guide est terminé », démo entrainement=1 apporte_par=NULL ; fenêtre « Votre démo se termine demain », micro « … Pour dicter ou importer de nouveau … » ; guide de l'artisan Compris 204 ; mise en route jusqu'à /vos-prix ; erreurs [] partout
```

### Phase 5 et 6, lot 12 (2026-11-27, copie `~/offreGen-onboarding`, base `offregen_onboarding_test`)

Tests neufs lancés avant le code (`vendor/bin/phpunit --no-progress --filter "AnimationDemoTest|QuestionsEquipeTest"`) :

```
Tests: 32, Assertions: 64, Failures: 7.
```

Après le code, suite complète (`vendor/bin/phpunit --no-progress`) :

```
Time: 04:03.978, Memory: 146.50 MB
OK (1689 tests, 13816 assertions)
```

Après la dernière retouche d'un test (`--filter "ArriveeCommercialTest|AnimationDemoTest|QuestionsEquipeTest"`) et `vendor/bin/phpstan analyse` :

```
OK (43 tests, 219 assertions)
 [OK] No errors
```

Mutation de `Http\Arrivee::page` (toujours `/`), `--filter "testApresSaConnexion|testApresLeChoix"` :

```
1) ...ArriveeCommercialTest::testApresSaConnexionLeCommercialArriveSurLaBienvenueTantQuIlNeLAPasVue
2) ...ArriveeCommercialTest::testApresLeChoixDeSonMotDePasseLeCommercialArriveSurLaBienvenue
Tests: 14, Assertions: 88, Failures: 2.
```

Parcours au navigateur, serveur local (`node _controle/arrivee-parcours.js <dossier>`, Chromium) :

```
1. membre créé : Nina Rey Commercial · <courriel> ; lien d'accès : http://localhost:8000/mot-de-passe/<jeton>
2. après le mot de passe : /admin/bienvenue
3. écran 2, après 3,2 s : {"n":1,"bouton":"Mettre en pause","traits":"0.38 0.00 0.00 0.00","legende":"Vous créez la démo du client pendant le rendez-vous.","scene":470,"largeurPage":390,"hautDoc":844,"hautFen":844,"sceneHaut":102,"legendeBas":672,"basHaut":747}
   fin : bouton = Revoir l'animation ; légende = Vous ne voyez jamais le contenu de leurs offres.
4. questions : 9 rubriques ; ouverte : Qu'est-ce que je vends ?
   après un toucher sur la 4e : 1 ouverte : 10 par jour. Vos démos d'entraînement comptent à part : 3 à votre arrivée, puis 1 par mois.
5. « Faire ma démo d'entraînement » mène à : /admin/suivi ; guide = 1
7. mouvements réduits : immobile = true 0.88 0.00 0.00 0.00
8. 390 x 664 : {"scene":333,"legendeBas":538,"barreHaut":567,"tient":true,"defile":false}
8. 375 x 553 : {"scene":320,"legendeBas":525,"barreHaut":456,"tient":false,"defile":true}
8. 360 x 740 : {"scene":409,"legendeBas":614,"barreHaut":643,"tient":true,"defile":false}
8. 820 x 1180 : {"scene":580,"legendeBas":890,"barreHaut":1013,"tient":true,"defile":false}
erreurs relevées : []
```

Avant la correction de l'arrivée, la ligne 2 disait `/bienvenue/entreprise`. Non vérifié : iPhone, Safari, site de test, courriel d'accès réel.

### Phase 5 et 6, lot 12, version 2 (2026-11-28, copie `~/offreGen-onboarding`)

Tests retouchés avant le code (`--filter 'QuestionsEquipeTest|ArriveeCommercialTest::testLaBienvenueSeMontre'`) :

```
Tests: 5, Assertions: 18, Failures: 4.
```

Après le code, suite complète (`vendor/bin/phpunit --no-progress`) et `vendor/bin/phpstan analyse` :

```
Time: 03:52.807, Memory: 146.50 MB
OK (1690 tests, 13983 assertions)
 [OK] No errors
```

Parcours au navigateur, serveur local (`node _controle/arrivee-parcours.js <dossier>`, Chromium) :

```
2. après le mot de passe : /admin/bienvenue
   3 sur 5 : Ce que votre client y gagne
   4 sur 5 : Le prix à annoncer
4. questions : 11 rubriques ; ouverte : Qu'est-ce que je vends ?
   calculette, départ : Temps gagné par mois 10 heures Ce que vaut ce temps CHF 900 Dicta Solo : CHF 44 par mois
   calculette, 25 offres et 35 minutes : Temps gagné par mois 14 heures 35 minutes Ce que vaut ce temps CHF 1’313 Dicta Équipe : CHF 88 par mois
   calculette, 1 offre et 5 minutes : Temps gagné par mois 5 minutes Ce que vaut ce temps CHF 8 Dicta Solo : CHF 44 par mois
   objections : « C'est combien ? » | « C'est cher. » | « Je vais réfléchir. » | « Où vont mes enregistrements ? » | « Et si elle se trompe ? » | « Je n'ai pas de catalogue. » | « Mon client sera là pendant la visite. »
5. « Faire ma démo d'entraînement » mène à : /admin/suivi ; guide = 1
erreurs relevées : []
```

Maquette (`node _controle/arrivee-v2-parcours.js <dossier>`) : `décisions : 15 dont réglées : 13`, `erreurs JS []`, `check.js` vert à 1440 et 390 px, 0 tiret long. Non vérifié : iPhone, Safari, site de test, courriel d'accès réel.

### Première dictée offerte (2026-11-28, copie `~/offreGen-onboarding`)

`vendor/bin/phpunit --no-progress --filter PremiereOfferteTest`, avant le code, puis avec `Demos::OFFERTES = 0` (mutation) :

```
Tests: 4, Assertions: 5, Failures: 4.
Tests: 4, Assertions: 10, Failures: 2.
```

Après le code, suite complète et `vendor/bin/phpstan analyse` :

```
Time: 03:48.374, Memory: 146.50 MB
OK (1695 tests, 14012 assertions)
 [OK] No errors
```

Parcours au navigateur (`node _controle/arrivee-parcours.js <dossier>`) : `4. questions : 12 rubriques`, `erreurs relevées : []` ; l'animation dessine « première offre faite » (capture regardée).

### Maquette du compte gratuit (2026-11-28, copie `~/offreGen-onboarding`)

`node _controle/compte-gratuit-captures.js MAQUETTE-compte-gratuit-img` (serveur local, Chromium) :

```
images : 10
sélecteurs introuvables : []
erreurs relevées : []
```

`check.js` du kit de maquette, puis un parcours des boutons de décision :

```
bureau : largeur 1440/1440, images 10, cassées 0, kit oui
telephone : largeur 390/390, images 10, cassées 0, kit oui
décisions : 8 ; images : 10
après rechargement, G-1 gardé : A
bureau débordement : 0
tel débordement : 0
erreurs JS []
```

0 tiret long. Les écrans « proposés » sont des retouches de capture : aucun n'est codé, aucun n'a de test.

### Prototype du parcours (2026-11-29)

`node _controle/parcours-compte-gratuit.js <dossier>` (Chromium, 1280 et 390 px) : chaque écran atteint par les gestes d'un utilisateur.

```
en-tête de l'offre : PM Peinture Morel Sàrl Rue du Stand 12, 2800 Delémont 079 555 01 23 · luc@peinture-morel.example
après la voix : Repris de votre dictée. Vérifiez chaque ligne : Dicta entend parfois mal les noms propres.
barre du bas : à l'année = Continuer avec Solo · 39 francs par mois | avec le code = Continuer avec Solo · 35.20 francs par mois | mauvais code refusé = true
texte à copier :
Parcours du compte gratuit, réponses du 29.11.2026
- P-1 : sans réponse
- P-2 : sans réponse
- P-3 : sans réponse
- P-4 : A
- P-5 : sans réponse
- P-6 : sans réponse (ça tient)
- Chronos : acte 1 0:06, acte 2 0:02, acte 3 0:02
« Voir l'écran » de P-2 mène à : f1
après « Recommencer » : c1 ; chronos 0:00 0:00 0:00
bureau débordement : 0
tel débordement : 0
écrans jamais atteints : []
erreurs relevées : []
```

Écrans « proposés » : aucun n'est codé. Vu dans Chromium seulement.

### Lot 13, contrôle de Claude (2026-11-29, copie `~/offreGen-onboarding`)

`vendor/bin/phpunit --no-progress` et `vendor/bin/phpstan analyse`, avant toute retouche de Claude, puis après :

```
OK (1712 tests, 14458 assertions)
 [OK] No errors
OK (1713 tests, 14466 assertions)
 [OK] No errors
```

Mutations (`--filter CompteGratuitTest`), puis fichier restauré à l'identique (somme md5) :

```
M1, OFFRES = 6 : Tests: 15, Assertions: 185, Failures: 3.
M2, courriel déjà pris non contrôlé : Tests: 15, Assertions: 200, Failures: 2.
OK (15 tests, 217 assertions)
```

Parcours par l'interface (`node _controle/lot13-parcours.js <dossier>`, Chromium, serveur local, captures regardées) :

```
1. préparer : Nouveau compte gratuit | champ : Courriel du client facultatif | bouton : Préparer le compte
2. code QR : Peinture Morel Compte gratuit · Peintre | lien en clair sur la page : 0
   message : Peinture Morel Compte gratuit · Peintre Message Envoyer par WhatsApp Envoyer par courriel Copier le message Le lien est valable 24 heures et sert une seule fois.
3. écran du client : Votre compte gratuit vous attend. Un catalogue et deux offres d'exemple (peintre) s'y trouvent déjà. Vous avez 5 offres gratuites à dicter, sans carte bancaire. Votre courriel C'est l'adresse de votre compte. Vous choisissez votre mot de passe juste après. Admin, qui vous a présenté Dicta, reçoit aus
   courriel déjà pris : Un compte existe déjà avec ce courriel. Connectez-vous, ou indiquez un autre courriel.
4. après la création : /mot-de-passe/<jeton> | Compte Nouveau mot de passe 10 caractères au moins. Une phrase facile à retenir convient. Le même, une seconde fois
5. ruban : Compte gratuit · 5 offres restantes Voir les formules
6. formules, par le ruban : /formules | Dicta Solo 20 offres par mois CHF 44 par mois au lieu de CHF 55 Dicta Équipe 100 offres par mois, pour 3 personnes CHF 88 par mois au lieu de CHF 110 Prix de lancement, réservé aux 50 premiers abonnés. Vous le gardez tant que vous restez abonné. Au mois, sans engagement.
   compte <id> : 5 dictées posées ; {"demo":0,"offres_max":5,"acces_en_attente":1,"gratuit":1}
7. ruban au plafond : Compte gratuit · 5 offres utilisées Voir les formules
   micro : A/formules visible | guide à l'écran : non
8. le micro au plafond mène à : /formules | Vous avez utilisé vos 5 offres gratuites Elles restent dans votre compte : vous pouvez toujours les corriger et les envoyer. Pour continuer à dicter vos offres comme jusqu'ici, choisissez votre formule. Dicta Solo 20 offres par mois CHF 44 par mois au lieu de CHF 55 Dicta Équipe 1
9. suivi : Suivi Novembre DÉMOS EN COURS Peinture Morel luc@peinture-morel.example · Peintre · ouverte le 28.11.2026 · 6 jours restants COMPTES GRATUITS Peinture Morel <courriel> · Peintre · 5 offres sur 5, la dernière le 29.11.2026 Peinture Morel luc.1795949456064@peinture-morel.example · Peintre · 5 offres sur 5, la d
10. fiche : Peinture Morel Compte gratuit · <courriel> · amené par Admin Lot 12 Dictées reçues 5 / 5 Plafond atteint +2 +5 +10 29.11.2026 11:51 Dictée reçue 29.11.2026 11:51 Dictée reçue 29.11.2026 11:51 Dictée reçue 29.11.2026 11:51 Dictée reçue 29.11.2026 11:51 Dictée reçue 29.11.2026 11:51 Compte gratuit créé
erreurs relevées : []
```

Non vérifié : iPhone, Safari, site de test, un vrai courriel de confirmation (le serveur local n'envoie pas de courriels : le choix du mot de passe s'ouvre tout de suite).

- 2026-12-06 : reprise. État lu : lots 0 à 15 poussés (`8dff411`, compris dans `1330a7a`), lot 14 jamais commencé, `RECETTE.md` jamais déroulée. 31 textes de `config/textes-onboarding.json` parlent encore de démo, de 7 jours, de 10 offres ou d'essai, plus quatre libellés écrits en dur dans les gabarits du commercial (« Créer une démo » dans `suivi`, `artisans`, `prospect`, l'animation ; « Démos en cours » ; « À l'essai »). Rapport de l'état : `RAPPORT-parcours-commercial.html` (copie `~/offreGen-onboarding`, non suivi).
- 2026-12-06 : copie `~/offreGen-lot14` sur la branche `onboarding-lot14` (`git worktree add -b`, depuis `9b75b2c`). Conversation Origin rattachée à la sous-tâche 536.
- 2026-12-06 : `TEXTES-lot14.md` : textes proposés, faits vérifiés dans le code (`CompteGratuit::OFFRES` 5, `Demos::PAR_JOUR` 10, `ENTRAINEMENTS_D_ARRIVEE` 3, `ENTRAINEMENTS_PAR_MOIS` 1, `JOURS_GARDEE` 30, « Demander un appel » dans `plus.html.twig` et `formules.html.twig`, aucun bouton « Choisir » sans paiement). Décision de Claude : l'entraînement garde « démo d'entraînement » (D-2, recommandation A), le mot « démo » ne désignant plus rien chez le client. k.o4.r réécrit sur l'import d'anciennes offres en PDF (les factures n'ont jamais été essayées).
- 2026-12-06 : relecture `relecteur-xtradev` : « À retoucher ». Appliqué : k.r1.6 et k.z5 ne promettent plus que le compte « lui reste » (supprimé à 30 jours sans mot de passe) ; k.z4 et q.5.r ne disent plus qu'il « choisit une formule » (impossible sans paiement) ; c.b1.p2 sans « l'abonnement » ; titre « Comptes en attente » sans parenthèse ; courriel des 12 mois sans participe masculin. Au choix de Xavier : la phrase du prix de lancement dans k.o7.r.
- 2026-12-06 : phase 3, `MAQUETTE-parcours-commercial.html`, assemblée par `_controle/commercial-assembler.py` sur la feuille du prototype du 30.11. Contrôles : `check.js` vert à 1440 et 390 px, 0 tiret long ; parcours cliqué (`_controle/commercial-parcours.js`) aux deux largeurs : 43 écrans atteints de `a1` à `r1`, calculette 25, 35, 90 : « 14 heures 35 minutes », « CHF 1’313 », Équipe ; bascule des textes dans les deux sens ; réponses gardées et copiées ; largeur 1440 et 390 sans défilement de côté ; erreurs JavaScript : []. Captures regardées (b1, g2, p2 au téléphone, f1). Gate visuel ouvert.

- 2026-12-06 : Xavier, sur le prototype dessiné : « Est-ce que tu peux faire en sorte que ça ressemble vraiment à une belle interface ? Parce que là c'est un peu crado, je suis pas sûr de comprendre tout ce qu'il y a comme élément. Vraiment que ce soit comme quand ce sera fini. » Méthode changée : le prototype est fait des vrais écrans de la branche, capturés en jouant le parcours.
- 2026-12-06 : environnement du prototype, à moi seul : base `offregen_lot14_vue` (droits copiés de `offregen_dev`), `.env` de `~/offreGen-lot14` sur cette base, `php -S localhost:8141` (`PHP_CLI_SERVER_WORKERS=6`), `MESSAGERIE=smtp` vers un serveur SMTP de poche (`_controle/vrai-smtp.py`, port 2525, écrit les courriels dans `var/courriels-recus`, rien ne part) : sans lui, l'application croit ne pas envoyer de courriel et prend un autre chemin qu'en production (lien affiché à l'écran). Remise à zéro : `_controle/vrai-remettre.sh` (root).
- 2026-12-06 : chaîne : `vrai-capturer.js` joue le parcours dans la vraie application (Xavier administrateur ajoute Nina, arrivée, bienvenue, guide, aide, questions, compte gratuit, dictée réelle au faux micro de Chromium, offres posées par `vrai-offre.php` sans IA, courriels lus par `vrai-courriel.py`, mise en route, suivi, 5 offres, appel) et garde le HTML de chaque écran (canevas figés en image, feuille de la marque versée, champs tapés écrits) ; `vrai-assembler.py` en fait `MAQUETTE-parcours-commercial.html` et `MAQUETTE-parcours-commercial-app/` (50 écrans, 73 fichiers de la branche) ; `vrai-colle.js` relie les écrans par le geste attendu et pose les textes de `vrai-textes.js`. Nom d'entreprise inventé (« Peinture Morelet ») : « Peinture Morel » renvoyait une vraie entreprise du registre.
- 2026-12-06 : trouvé en jouant le vrai parcours, ajouté au lot 14 : le compte gratuit de Luc compte « À l'essai » dans le suivi (le code range un compte à plafond avec les essais, `DepotEquipe::artisans`) ; la carte « À rappeler » et le courriel au commercial écrivent « À l'essai, 5 offres dictées » ; les filtres des clients « Démos » et « Essais » ; la note du prénom dans « Plus » (« courriel qu'un prospect reçoit après une démo ») ; le message par SMS (« voici votre démo Dicta »). g.creer reste inchangé : pendant l'entraînement, le bouton s'appelle « Créer la démo ». Le prototype dessiné du matin et ses sources (`_controle/commercial-*`) sont retirés.
- 2026-12-06 : preuves : capture complète « 0 erreur » ; `vrai-jouer.js` aux largeurs 1440 et 390 : 50 écrans enchaînés en touchant chaque fois la cible attendue, 70 textes corrigés posés, bascule vers les anciens textes vérifiée (p1, p2, p3, r1, g2), bouton hors parcours sans effet, aucun fichier manquant, erreurs : aucune ; `check.js` vert à 1440 et 390 px ; 0 tiret long. Captures regardées (planches de tous les écrans, page entière, champs remplis).
- 2026-12-06 : deuxième relecture `relecteur-xtradev` des textes ajoutés : « À retoucher », un point : le titre « Votre prénom dans les courriels » contredisait la note neuve ; devient « Votre prénom ». Insécables : posées par la colle dans le prototype, à poser dans `config/textes-onboarding.json` au code. Au choix de Xavier : k.o7.r « Créez votre mot de passe et dictez votre prochaine visite… » au lieu de « Gardez votre compte… » (sans mot de passe, le compte part à 30 jours).

- 2026-12-06 : Xavier envoie sa maquette de la bienvenue (écrans 1, 3, 4, 5, et un bloc « À demander au client / Puis, faites le lien / Argument à retenir ») : « voici comment rendre plus jolie » ; puis : « tu peux ajouter le petit calculateur pour le commercial » (image : « Combien Dicta peut-il vous faire gagner ? », 10 offres, 30 min, CHF 80, temps récupéré, valeur, abonnement Solo, valeur nette). Codé dans la copie `~/offreGen-lot14`, sans commit, pour que le prototype montre le vrai rendu : `templates/admin/bienvenue.html.twig` refait (barre de progression nommée, cartes à icône, bouton qui dit la suite, menu du bas retiré par un bloc `menu` dans `admin/base.html.twig`), `public/css/bienvenue-equipe.css`, `templates/admin/_calculette.html.twig` partagé par l'écran 4 et l'aide à la vente (qui y gagne aussi le bloc de la question), `public/js/calculette-gain.js` réécrit (abonnement Solo ou Équipe au-delà de 20 offres, valeur nette), `AdminControleur::CALCULETTE` aux chiffres de Xavier (10, 30, 80) avec les deux prix, 70 textes ajoutés à `config/textes-onboarding.json` (`c.v*`, `k.v.*`, `k.calc.*`), mots de Xavier posés tels quels. L'écran 2 (l'animation) garde sa place, avec l'étiquette « Votre rôle » et le bouton « Voir les arguments » (choix de Claude). Lecture de Claude : le bloc de la question va dans l'aide à la vente, au-dessus du calculateur.
- 2026-12-06 : signalés à Xavier une fois, posés tels quels : « 30 jours satisfait ou remboursé » (aucune décision écrite, conditions en projet, paiement absent ; Origin 606 en piste) ; « Des données en Suisse » avec le sous-titre « Des offres professionnelles à son image » (le sous-titre ne dit pas le titre) ; les cinq gains d'avant restent sous le calculateur dans l'aide à la vente.
- 2026-12-06 : tests alignés sur le nouveau dessin (`ArriveeCommercialTest`, `QuestionsEquipeTest`) ; deux défauts trouvés par eux et corrigés : un attribut `style` sur la barre (refusé par la CSP, `AnimationDemoTest`), l'espace insécable avant « % » (`TextesOnboardingTest`). Base de test à moi : `offregen_lot14_test` (`.env.test.local`). Les quatre suites de ces écrans : OK (51 tests, 1540 assertions). Recapture, réassemblage, parcours rejoué aux deux largeurs : 50 écrans, erreurs : aucune.

- 2026-12-06 : suite complète sur offregen_lot14_test : OK (2092 tests, 18148 assertions) ; phpstan : [OK] No errors. Rien de commité.

- 2026-12-07 : retouches de Xavier sur le prototype : icônes centrées dans leur pastille (une règle `span` du texte écrasait la grille de la pastille) et au milieu des encarts ; « À dire au client » devient « Voyons si l'abonnement coûte moins que le temps qu'il vous ferait gagner. » (Xavier : passe-partout pour d'autres métiers ; relecteur : « À corriger » sur l'affirmation, corrigé) ; « heure de régie » retirée de la réponse à « C'est cher ».
- 2026-12-07 : fusion de `origin/chantier-voix-offre` dans `onboarding-lot14`. Conflits : `config/textes-onboarding.json` fusionné entrée par entrée (lot 14 ajouté, retraits de la branche commune gardés) ; sur `cg.d.solo.pour` et `cg.d.equipe.pour`, la page des formules refaite d'après l'image de Xavier (parcours d'achat, validée) l'emporte sur les phrases de la page de vente posées le 06.12 (« Une personne pour gérer vos offres. », « Gérez vos offres à plusieurs. ») : question reposée à Xavier. La nouvelle page des formules dit encore « Moins d'une heure de régie par mois. ».
- 2026-12-07 : migrations jouées sur les bases locales `offregen_lot14_test` et `_vue` (jusqu'à Version20261206170001).
- 2026-12-07 : après la fusion, suite complète sur offregen_lot14_test : OK (2271 tests, 20020 assertions) ; phpstan : [OK] No errors.
- 2026-12-07 : page des formules, Xavier : « reprendre la même chose que ce qu'il y a sur la page d'accueil » et « reprendre vraiment comment c'est fait dans l'accueil ». Cartes refaites à l'image des tarifs de l'accueil : « Solo » et « Équipe », « Une personne pour gérer vos offres. » et « Gérez vos offres à plusieurs. », grand prix et « francs par mois », « Économisez … francs par an », ligne de facturation (« Au mois, sans engagement. » ou « … francs facturés annuellement. »), bouton, quotas dans un encadré avec les icônes de l'accueil. Chiffres gardés (prix plein barré, économie sur le prix plein) : l'accueil compte son économie sur le prix du mois de lancement (Solo à l'année : 60 francs sur l'accueil, 192 sur les formules), question posée à Xavier. Clé `cg.d.montant` retirée (plus lue).
- 2026-12-07 : note de Solo, Xavier : « moins d'1 heure de votre temps ». Relecteur : « Moins cher qu'une heure de votre temps par mois. » (Prêt) ; raccourcie en « Moins cher qu'une heure de votre temps. » pour tenir sur une ligne au téléphone (« francs par mois » est juste au-dessus). Réserve du relecteur : vrai si l'heure du client vaut plus de 44 francs.
- 2026-12-07 : prototype régénéré sur la branche fusionnée (`vrai-remettre.sh`, `vrai-capturer.js` : 0 erreur, `vrai-assembler.py` : 50 écrans). Notes corrigées : le paiement existe (encadré du haut, D-3, commission, écran f1). `vrai-jouer.js` : 50 écrans enchaînés aux deux largeurs, 66 et 65 textes posés (le prototype commité en posait 65 et 64), erreurs : aucune ; `check.js` vert à 1440 et 390 px ; page des formules regardée en clair et en sombre.
- 2026-12-07 : après les cartes des formules, suite complète sur offregen_lot14_test : OK (2271 tests, 20017 assertions) ; phpstan : [OK] No errors. Non commité : Xavier valide le prototype avant.
- 2026-12-07 : vérification demandée par Xavier (textes du commercial contre le site public, les conditions générales et les mentions, lus dans c1bcd3a, commit servi par dicta.ch ; site non interrogé). Écarts : aide à la vente et questions encore en « démo de 7 jours, 10 offres, Passer à l'essai » contre CG art. 5 (compte gratuit, 5 offres) ; Équipe annoncée à la vente alors qu'elle est « Bientôt disponible » ; prix plein 55 et 110 (« -20 % ») absent du site et des CG ; économie comptée autrement (site 60 et 108, formules 132 et 192) ; « 50 premiers abonnés » contre « clients » ; garantie sans « premier abonnement, une fois » ; « 95 % des lignes correctes » sans source ; « ni conservées » ambigu (Dicta garde les enregistrements) ; « artisans du bâtiment » contre CG 1.2. La branche ne contient pas c1bcd3a (8 commits de retard sur chantier-voix-offre) : la déployer retirerait du test les CG du 07.12. Fusion à refaire avant tout déploiement.
- 2026-12-07 : demande de Xavier : « une fois que les 50 premières personnes auront payé l'abonnement et que l'abonnement monte, il faudra que ce soit annoncé aux commerciaux. Un petit pop-up ». Non codé : déclencheur (manuel ou automatique au 50e abonnement payé) et nouveaux prix à faire trancher.
- 2026-12-07 : décisions de Xavier après la vérification : retirer le prix barré et le pourcentage (« juste dire que c'est un tarif de lancement ») ; aide à la vente et questions en compte gratuit, 5 offres, plus de démo (D-1, D-4, D-5 réglés ; D-2 gardé en A, D-6 hors lot) ; Équipe reste présentée à la vente (comptes Équipe en cours) ; économie comptée à l'année contre le mois ; « 50 premiers clients » (clients qui paient) ; garantie dite « 30 jours satisfait ou remboursé », le détail reste aux CG ; « 95 % » laissé (k.o3.r) ; prix à l'année donné au commercial ; prix lus dans la table ; fin du lancement déclenchée par Xavier lui-même, puis tout bascule et les commerciaux sont prévenus par une fenêtre.
- 2026-12-07 : fait (non commité) : fusion de origin/chantier-voix-offre (e429dca, CG du 07.12 comprises ; migration Version20261206120001 jouée sur les deux bases locales) ; textes du compte gratuit appliqués (fichier des textes, suivi, clients, fiche du prospect, animation, Plus, courriel de demande d'appel, message du lien) ; prix des écrans de l'équipe lus par FormulesControleur::prixAnnonces() (AdminControleur::variablesEquipe(), calculette()) ; nouvelle objection « Et après le lancement ? » (55 et 110) ; prix plein retiré de la page des formules, de la bienvenue, de la fenêtre d'abonnement et de la fin des offres gratuites ; clés cg.d.avant et remise retirées.
- 2026-12-07 : ouverts : fenêtre de fin du lancement et bascule (à placer avec Formules réglables, Origin 685 ?) ; prix à l'année après le lancement (proposition 49 et 99) ; conservation de l'audio (Traiteur::CONSERVATION_AUDIO_JOURS = 30, purge éteinte sans PURGE_AUDIO=1) et texte k.o2.r qui en dépend.
- 2026-12-07 : Xavier : audio « part plutôt sur 14 jours » ; après le lancement « 49 et 99, c'est bien » ; « il faut que les prix viennent de là. Que quand ils changent, ils changent. Et un petit pop-up du style les prix ont évolué ». Fait (non commité) : Traiteur::CONSERVATION_AUDIO_JOURS = 14 et migration Version20261207100002 (dates de suppression avancées de 16 jours pour l'audio encore là) ; colonne artisan.prix_vus (Version20261207100001), DepotEquipe::prixChanges, fenêtre admin/_prix_changes.html.twig vue une fois par membre quand prixAnnonces() change (première visite : notée sans fenêtre) ; réponse « Où vont mes enregistrements ? » en deux versions selon PURGE_AUDIO (k.o2.r, k.o2.r.purge). Tests : PrixChangesTest. La bascule elle-même (clic de Xavier, prix dans la table) reste au chantier Formules réglables (Origin 685), noté dans sa mémoire. La dictée confiée (CG art. 13.2) n'existe pas dans le code.
- 2026-12-07 : corrections du relecteur appliquées (fenêtre : « Ces prix s'appliquent dès maintenant à vos nouveaux clients. », « ou CHF … par mois à l'année » sur les deux lignes) ; TraiteurTest suit les 14 jours. Suite complète : OK (2278 tests, 20091 assertions) ; phpstan : [OK] No errors. Non commité. Reste à vérifier : la source d'Infomaniak sur la conservation et l'entraînement (docs/SECURITE.md, case non cochée).
- 2026-12-07 : prototype régénéré pour la validation écran par écran (boutons Valider / À reprendre et commentaire à côté du téléphone, repris dans « Copier le texte » ; bascule « Textes » retirée : les corrections sont dans le code) ; D-1, D-3, D-4, D-5 passés dans « Réglé ». Capture : 0 erreur ; vrai-jouer.js : 50 écrans aux deux largeurs, 38 anciens textes absents des écrans, validation de p1 reprise, erreurs : aucune ; check.js vert à 1440 et 390 px ; b4, p2, p3, s1 regardés.
- 2026-12-07 : retours de Xavier sur le prototype (D-2 A, D-6 à 6 mois, décisions D-0050 à D-0056 du registre) : plus « artisan » chez le commercial ; bulle de l'étape 5 sous le bouton (elle cachait le code QR) et capture qui garde le défilement ; compte d'entraînement ouvert lu « compte gratuit » ; nom provisoire = le métier seul (« Peintre », l'ancien « Démo Peintre » reste reconnu) ; prénom du commercial obligatoire ; « Comptes préparés » et historique « Compte préparé » (D-0031). Suite complète : 2279 tests, un seul échec attendu corrigé (ActiviteDemoTest), puis tests touchés verts ; phpstan vert. Prototype régénéré : 0 erreur, 50 écrans aux deux largeurs, check.js vert. D-6 (suppression après 6 mois) pas codé.
- 2026-12-07 : Xavier, sur le prototype : réponse « Où vont mes enregistrements ? » à ses mots (« Vos enregistrements sont en Suisse. Ils ne sont ni gardés ni utilisés pour entraîner des modèles. Les données sont confidentielles. »), la version liée à PURGE_AUDIO retirée ; « Combien de comptes gratuits puis-je préparer ? » réécrite (relecteur : Prêt) ; « pour le reste, ça me semble super bien ». Point signalé une fois : Dicta garde l'enregistrement 14 jours si la purge tourne, sans limite sinon. Suite complète : 2278 tests verts et un échec dû à une retouche pendant l'exécution (QuestionsEquipeTest), relancé vert ; phpstan vert. Prototype final régénéré : 0 erreur, check.js vert. Commit et push de onboarding-lot14 ; pas de déploiement.
- 2026-12-07 : Xavier : « Combien de comptes gratuits puis-je préparer ? » répond seulement « 10 par jour. » (« on dit 10 par jour, puis c'est réglé ») ; écran p3 du prototype corrigé à la main.
- 2026-12-07 : D-0063, Xavier : « la seconde, compte d'entraînement dans les 10 par jour ». Fait : « compte d'entraînement » partout (bienvenue, guide, formulaire aux mots du vrai, page du code, historique), « Compte préparé » (D-0031), limite des 10 par 24 heures entraînement compris, fin des 3 à l'arrivée et 1 par mois ; tests de la limite réécrits. Suite complète : OK (2279 tests) ; phpstan vert ; prototype régénéré, aucun « démo » dans les 50 écrans.
- 2026-12-07 : avant le déploiement sur le test : fusion de origin/chantier-voix-offre (bb5ff9c : f1254ff réservation des démos coupée, 976dc82 otphp 11.5.2, que le test sert) ; D-0064 : fenêtre « Les prix ont évolué » réservée aux commerciaux. Suite complète : OK (2282 tests) ; phpstan vert.
- 2026-12-07 : Xavier : « déploie le lot 14 sur le test ». outils/deployer-test.sh : 31674c8 en service (précédente 976dc82, contenue dans la branche : rien de perdu), 2 migrations jouées (Version20261207100001 prix_vus, Version20261207100002 audio 14 jours ; PURGE_AUDIO absent sur le test, rien n'est effacé), /sante : commit 31674c8, base ok, migrations ok ; SONDE VERTE. Prochain pas : recette de Xavier sur le test, puis fusion dans chantier-voix-offre.
- 2026-12-08 : Xavier : « fais-moi un compte pour tester le parcours commercial ». Test en 3047fb6 (test-payrexx, contient 31674c8). Créé recette-commercial@exemple.ch (113, commercial « Xavier Recette ») par Equipe::inviter au nom de Xavier (compte 5) puis LiensAcces::envoyerAcces, les deux appels de « Ajouter un membre » ; redirection des courriels vérifiée, fenêtre d'envoi réel fermée. État lu : role commercial, acces_en_attente 1, offres_max 10.
- 2026-12-08 : Xavier : compte pour Aliette, « commercial, adresse inventée ». Créé recette-aliette@exemple.ch (114, commercial « Aliette Recette ») par le même geste, au nom de Xavier (compte 5) ; courriel d'accès redirigé vers Xavier, qui lui transfère le lien. État lu : role commercial, acces_en_attente 1, offres_max 10.
- 2026-12-08 : Xavier : animation de la bienvenue 50 % plus lente, passer d'une partie à l'autre et revenir en haut ; quatre arguments pour rassurer (ses textes). Fait : `VITESSE = 2/3` dans `animation-demo.js` (66 s, la scène garde ses 44 s de temps écrit), flèches précédente / suivante autour des quatre parties (la précédente revient au début de la partie, ou à la partie d'avant dans les 1,5 premières secondes), écran 3 à quatre lignes (icône « palette » ajoutée), textes c.v3.rassurer, c.v3.d à g, c.an.precedent, c.an.suivant. Le prototype bloquait la lecture et les parties de l'animation (bouton hors parcours) : `vrai-colle.js` les laisse passer. Preuves : AnimationDemo, ArriveeCommercial, QuestionsEquipe, TextesOnboarding verts, phpstan sans erreur ; prototype régénéré (capture 0 erreur, 50 écrans, `vrai-jouer.js` sans erreur, `check.js` vert) ; mesure dans b2 : partie 1 à 0,239 après 3 s réelles (attendu 0,238), suivant, suivant, précédent tombent au début de la partie attendue. Rien de commité, rien sur le test.
- 2026-12-08 : Xavier : « fusionne et déploie sur le test ». origin/accueil-blocs (f88716b, servi par le test, contient Payrexx) fusionné sans conflit dans onboarding-lot14 (e513627) ; suite complète 2406 tests verts, phpstan sans erreur ; aucun phpunit sur le serveur ; outils/deployer-test.sh : sonde verte, /sante sur e513627, migrations à jour ; /js/animation-demo.js du test contient VITESSE.
- 2026-12-09 : le test ne sert plus `e513627` : remplacé à 09:05 par `fa83e1e` (`test-payrexx`, autre session), qui contient le lot 14 du 07.12 et pas `daafb8e` (animation, quatre arguments). Lu par `/sante` et `git merge-base`. Rien redéployé : accord de Xavier attendu. Roadmap de la branche commune : `2674047`.
