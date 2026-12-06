# Parcours d'achat : rapport du lot 5 (écrans de l'artisan)

Copie `~/offreGen-parcours-ecrans`, branche `parcours-achat-ecrans`, base de test `offregen_parcoursecrans_test`, base
de vue `offregen_parcoursecrans_vue`. Rien n'est poussé ni déployé. Aucune dictée réelle : les comptes de la base de
vue sont posés par des scripts jetables hors du dépôt, par les dépôts de l'application.

## État

Les écrans de la section C de la SPEC sont faits, testés et regardés au navigateur (390 × 844 tactile, thème sombre,
1440 × 900). Le parcours complet a été joué au clic sur un compte à une offre restante : ruban, « S'abonner », fenêtre
en feuille, « S'abonner · CHF 44 », écran de la facture (capture 08), puis « Mes offres » sans ruban, sans carte,
micro qui dicte (capture 10).

Les sous-lots n'ont pas eu chacun leur commit : le travail est dans un commit de code, puis un commit du rapport et des
captures. La suite complète et l'analyse ont tourné sur l'ensemble (dernières lignes dans la réponse à la session).

## Ce qui est fait, écran par écran

| Écran (SPEC) | Où | Remarques |
|---|---|---|
| C1 Ruban | `templates/_ruban_demo.html.twig`, `public/css/achat.css` | « Plus que N offres gratuites » et jauge, « Dernière offre gratuite », « Vos 5 offres gratuites sont faites » ; alerte à 2 et moins ; « S'abonner » en feuille. Facture en retard : « Paiement en attente · dictée fermée », « Voir la facture » (vers `/abonnement`). Abonnement terminé : « Abonnement terminé le {fin} », « Reprendre un abonnement ». Choix du ruban par `droit_de_dicter().motif`. |
| C2 Carte | `templates/accueil.html.twig`, `AccueilControleur::bilan` | `BilanGratuit::calculer`, montant arrondi au franc (filtre `chf_rond`). Dès la première offre, tant que `compte_gratuit()` n'est pas nul ; absente en retard de paiement. |
| C3 Fenêtre après l'offre | `OffreControleur::rappelAchat`, `templates/offre.html.twig` | Rang de la dictée de l'offre parmi celles qui comptent (`DepotEnregistrements::rangDe`, échecs exclus) ; 3e et 4e, s'il reste des offres ; une fois par rang (`DepotEquipe::noterRappelOffreVu`, `UPDATE … WHERE rappel_offre_vu < rang`). Minutes : `duree_ms` de la dictée, sinon le temps entre réception et offre prête, 1 au moins. |
| C4 Dernière offre gratuite | `templates/offre.html.twig` | « S'abonner à Solo » (feuille), « 30 jours satisfait ou remboursé. », « Voir les formules », « Plus tard » en lien. |
| C5 Micro au cadenas | `templates/_onglets.html.twig` | Voir « Choix » plus bas pour chaque motif. |
| C6 Fenêtre d'abonnement | `templates/abonnement_nouveau.html.twig` | Habillage de la maquette ; le formulaire porte `data-sortir` (la demande faite, la feuille cède la place à la facture). |
| C7 Formules | `FormulesControleur`, `templates/formules.html.twig` | Bascule (liens `?rythme=`), « Choisir Solo » sous le prix (feuille, au rythme choisi), garantie sous les cartes, Équipe et Sur mesure sur « Réserver un appel ». Réservé à un compte gratuit pas abonné ; tout autre compte garde la page d'avant. |
| C8 Facture et rubrique | `AbonnementControleur::afficher`, `templates/abonnement.html.twig`, `templates/reglages.html.twig` | Rubrique « Abonnement » des réglages (résumé : état, ou offres gratuites). Écran : état, compteur « N offres dictées sur 20 jusqu'au {date} », « Facture du {demande} : payée / à payer d'ici le {echeance} », remboursement par courriel, flèche « Réglages ». |
| C9 Abonné | ruban, carte, micro | Plus de ruban ni de carte, le micro dicte (captures 10 et 22). |

La fenêtre du bas : `base.html.twig` pose `_feuille.html.twig` pour un compte gratuit sur tout écran qui n'a pas la
sienne (`feuille_propre` posé dans `offre`, `facture`, `clients`, `catalogue`, `apercu_pdf`) ; une seule par écran
(testé). Les styles du parcours sont dans `public/css/achat.css`, chargé par `base.html.twig` (app.css change avec
d'autres chantiers).

## Défaut signalé par la session principale : « Compte d'essai » chez un abonné

Confirmé avant correction : contre le code d'avant, `ParcoursAchatTest::testAbonneNiRubanNiCarteNiCompteurDEssai`
échoue à la ligne de `Compte d'essai`, la page contient `<p class="muted ent">Compte d'essai : 0 offre restante</p>`.
Correction : `accueil.html.twig`, `compte_gratuit() or abonnement() ? null : essai()`. Test vert depuis.

Autres lecteurs de `essai()` / `plafondEssai()` pour un compte gratuit abonné, en retard ou terminé (grep sur `src/` et
`templates/`) :

- `templates/plus.html.twig` : `demo() or essai()` montre « Demander un appel » dans « Plus » à tout compte gratuit,
  abonné compris. Inoffensif, laissé tel quel.
- `src/Compte/BienvenueGratuite.php:65` : le nombre d'offres restantes du courriel de la première offre. Un compte
  abonné avant sa première offre lirait le plafond gratuit : cas improbable, non traité, non testé.
- `src/Http/Controleur/DemoControleur.php:187` : à la création du compte, aucun abonnement ne peut exister.
- `Conteneur::etatCompteGratuit` et `DroitDeDicter` : déjà corrects (lot 2). En retard ou terminé, `compte_gratuit()`
  n'est pas nul : la ligne « Compte d'essai » ne paraît pas (testé, retard).

## Défauts trouvés en regardant les écrans, corrigés

1. Le guide de l'artisan (`guide.js`, au-dessus de tout) couvrait la fenêtre après l'offre et prenait le toucher de
   « S'abonner » (Playwright : « guide-bulle intercepts pointer events », capture d'avant non gardée). Correction : sur
   l'écran de l'offre, le guide n'est pas rendu quand une fenêtre du parcours s'ouvre (vaut aussi pour la fenêtre de
   la dernière offre gratuite, même défaut latent depuis le lot 13 b) ; il revient à l'ouverture suivante. Test rouge
   puis vert (`testFenetreApresLaTroisieme…`, `testFenetreDeLaDerniereOffreGratuite`).
2. Le même guide couvrait la fenêtre d'abonnement ouverte en feuille depuis « Mes offres ». Correction CSS
   (`achat.css`) : ses éléments se cachent tant que la feuille ouverte porte la fenêtre d'abonnement. Vu au navigateur
   (capture 27, compte avec guide en cours) ; aucun test automatique ne le couvre.
3. Depuis l'écran « Abonnement » lui-même, la demande revenait à la même adresse : `app.js` fermait la feuille et
   gardait l'ancien écran. L'ordre des deux cas de `fichesEnFenetre` est inversé (`data-sortir` d'abord) ; aucun
   formulaire existant à `data-sortir` ne revient à son adresse (grep), rien d'autre ne change.
4. L'écran « Abonnement » n'avait aucune sortie au téléphone (pas d'onglets) : flèche « Réglages » ajoutée.

## Écarts avec la maquette, et pourquoi

- Classes sans `mq-`, sauf quatre renommées parce qu'app.css ou admin.css les porte déjà : `mq-alerte` → `ruban-alerte`
  (`.alerte`), `mq-feuille` → `feuille-achat` (`.feuille`), `mq-choix` → `choix-rythme` (`.choix`), `mq-jauge` →
  `jauge-offres` (`.jauge` d'admin.css). `mq-rythme` devient `.achat .rythme` (vente.css a `.rythme`).
- Ruban d'un compte gratuit sans le filet terracotta à gauche du ruban de démo : bordure de couleur entière ou aucune.
- Tailles : bouton du ruban 56 px (maquette 48), bouton de la carte et « Choisir Solo » 56 px (52), action principale
  des fenêtres 64 px, liens et bascule 48 px (44). Mesures relevées au navigateur, toutes conformes. Sur PC, le micro
  au cadenas garde la hauteur du bouton « Dicter une offre » d'app.css (52 px) : non retouché.
- Fenêtre d'abonnement : les boutons TWINT et carte de la maquette deviennent « S'abonner · CHF 44 / 468 » et la phrase
  de la QR-facture (SPEC B). Les cartes au mois et à l'année sont des liens (choix du lot 3, marche sans JavaScript ;
  dans la feuille, le lien s'y recharge). Le lien « Fermer » de la maquette est remplacé par la croix de la feuille. Le
  titre « Dicta Solo » est celui de la feuille ou de la barre : le `h2` répété est retiré.
- Garantie de la fenêtre : « Au mois, sans engagement. » seulement au mois (maquette) ; le lot 3 l'écrivait toujours.
- Formules : la barre du bas d'un compte gratuit garde seulement « Voir mes offres » (maquette) ; « Demander un appel »
  passe sur la carte Équipe (« Réserver un appel », SPEC C7). Les prix d'Équipe à l'année (CHF 79, CHF 948) viennent de
  la maquette : ni la SPEC ni le code ne les avaient.
- L'animation de démonstration de l'administration (`templates/admin/_animation_demo.html.twig`) dessine le ruban avec
  ses nouveaux textes (« Plus que 5 offres gratuites », « S'abonner ») : `AnimationDemoTest` exige que le dessin et le
  vrai ruban appellent les mêmes textes. Les textes `cg.c.*`, sans appelant, sont retirés du fichier des textes. **À
  regarder par Xavier : l'animation montrée aux prospects affiche désormais « S'abonner ».**

## Choix sur des cas que la SPEC ne tranche pas (à confirmer)

- Micro au cadenas par motif : offres gratuites faites et abonnement terminé, fenêtre d'abonnement et bulle « S'abonner
  pour dicter » (SPEC). Facture en retard : il mène à la facture, bulle « Voir la facture » (le texte du bouton du
  ruban) ; la SPEC dit « S'abonner pour dicter », faux pour un compte déjà abonné qui doit payer. Quota du mois :
  cadenas sans bulle, il ouvre la feuille de dictée qui dit quand la dictée reprend (rien à acheter).
- Un compte au plafond qui n'est pas un compte gratuit (essai daté, démo) garde son micro : il ne s'abonne pas ici.
- Fenêtre après l'offre : la 3e et la 4e dictée (rang absolu), comme la SPEC, même pour un compte à plus de 5 offres ;
  rien quand il ne reste plus d'offre (la fenêtre de fin prend la place).
- Carte sans ligne des minutes quand aucune dictée n'a de durée connue (SPEC : « 1 au moins ») : écrire « 1 minute »
  serait inventé. `BilanGratuit` rend 0 dans ce cas.
- Ruban en retard de paiement ou terminé seulement quand la dictée est fermée (motif du droit de dicter) ; un compte
  abonné avant son plafond, en retard, voit le ruban gratuit, dont « S'abonner » mène à sa facture.

## Textes non relus (hors SPEC), à passer à `relecteur-xtradev`

- Singuliers : « Votre offre gratuite est faite » (compte à une offre), « 1 minute de dictée. », « Offre prête en
  1 minute », « Il vous reste 1 offre gratuite. », « 0 offre dictée sur 20 » et « 1 offre dictée sur 20 ».
- Bulle du cadenas en retard : « Voir la facture » (texte du ruban, déjà relu, employé ailleurs).
- Résumé de la rubrique pour un compte qui a encore des offres : le texte du ruban (« Plus que 3 offres gratuites »).
- Lien « Réglages » de l'écran « Abonnement ».

## Point à éclaircir dans la SPEC

À l'année, « Dicta Solo, à l'année, jusqu'au 3 décembre » (capture 24) : la date sans l'année (`Abonnement::dateEnClair`,
lot 2, SPEC « Dates en clair ») se lit comme une date passée. L'année manque dès que la fin n'est pas dans l'année en
cours ; même question pour le courriel « Paiement reçu ». Non changé : la règle vient de la SPEC et sert aux courriels.

## Fichiers

Code : `src/Http/Controleur/{Accueil,Offre,Abonnement,Formules}Controleur.php`, `src/Http/Formats.php` (filtres
`chf_rond`, `jour_en_clair`), `src/Donnees/DepotEnregistrements.php` (`rangDe`), `src/Donnees/DepotEquipe.php`
(`noterRappelOffreVu`), `public/css/achat.css` (neuf), `public/js/app.js`, `config/textes-onboarding.json` (27 textes
`ab.` après les entrées `ab.` existantes, 5 `cg.c.` retirés), gabarits `base`, `_ruban_demo`, `_onglets`, `accueil`,
`offre`, `abonnement`, `abonnement_nouveau`, `formules`, `reglages`, `admin/_animation_demo`, et la ligne
`feuille_propre` de `facture`, `clients`, `catalogue`, `apercu_pdf`.

Tests : `tests/Compte/BilanGratuitTest.php` (5, neuf), `tests/Http/ParcoursAchatTest.php` (22, neuf : un test par écran
et par état). Mis à jour pour le nouveau ruban, le cadenas et les formules : `CompteGratuitTest`, `ImportTest`,
`DroitDeDicterTest`, `AbonnementTest`, `AnimationDemoTest` (assertions négatives sur « Compte gratuit » remplacées par
la classe `ruban-gratuit` : sans quoi elles passaient à vide).

Test d'abord : `ParcoursAchatTest` contre le code d'avant (changements mis de côté par `git stash`) : 18 rouges sur 22 ;
les 4 verts sont les gardes de non-régression (comptes qui ne doivent pas changer). `BilanGratuitTest` était vert dès
l'écriture : `BilanGratuit` existait (commit e918876) ; le test le couvre, il n'a rien eu à corriger.

## Non vérifié

- Safari et un vrai iPhone : seulement Chromium en mode mobile tactile.
- Sans JavaScript : la fenêtre d'abonnement en page, les cartes en liens, la bascule en liens marchent par construction ;
  pas regardé au navigateur.
- Le guide caché par CSS pendant la feuille d'abonnement : regardé, pas testé automatiquement.
- La fenêtre « une fois » est consommée par tout affichage de l'offre côté serveur (comme la fenêtre de fin du lot 13 b) :
  un préchargement de la page de l'offre la consommerait sans que l'artisan la voie. Pas constaté, pas éprouvé.
- Tablette (700 à 1023 px) : bulle du cadenas non regardée.
- Coût : `droit_de_dicter()` est relu par le ruban, les onglets, la feuille de dictée et les réglages (quelques requêtes
  de plus par écran), non mesuré.
- Envoi réel des courriels de la demande (messagerie en fichiers) et PDF à l'œil : hors lot 5.

## Captures

`docs/plans/2026-12-06_parcours-achat/CAPTURES-lot-5/`, 390 × 844 sauf mention :

01 Mes offres, 3 restantes, carte · 02 et 03 fenêtre d'abonnement en feuille, au mois puis à l'année · 04 ruban
d'alerte · 05 fenêtre après la 3e offre · 06 « S'abonner » depuis cette fenêtre · 07 dernière offre gratuite · 08 et 09
écran de la facture après la demande jouée au clic · 10 Mes offres en attente de paiement · 11 fenêtre de la dernière
offre · 12 offres faites, cadenas et bulle · 13 cadenas vers la fenêtre · 14 à 16 formules, au mois, à l'année, bas ·
17 réglages · 18 « Abonnement » sans abonnement · 19 et 20 facture en retard · 21 abonnement terminé · 22 à 24 abonné
payé · 25 vente fermée · 26 et 27 thème sombre (guide en cours, caché par la feuille) · 28 à 30 PC 1440 × 900.
