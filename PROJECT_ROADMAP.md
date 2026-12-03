# PROJECT_ROADMAP

> Seul roadmap du projet depuis le 2026-12-01 : celui de la branche `chantier-voix-offre`. Le `PROJECT_ROADMAP.md` non commité de `~/offreGen` et ceux des copies de chantier sont absorbés par ce fichier (fusion du 01.12) ; ne plus y écrire. Une session ajoute ses lignes ici, par commit sur la branche.

## Project identity
- Name : offreGen (produit : Dicta)
- Goal : application d'offres vocales pour artisans. L'artisan décrit les travaux à voix haute pendant la visite, l'application produit une offre à partir de son catalogue, il la corrige à la voix ou à l'écran.
- Owner : Xavier Frelechoz (XtraDev)
- Created : 2026-11-05
- Last updated : 2026-12-03

## Executive summary
- L'application tourne de bout en bout sur le site de test (`easy-offres.xtradev.ch`, commit `df041df` ou plus récent) : dictée ou import, Whisper et Qwen 27B chez Infomaniak, offre rangée par pièce, options et variantes, lignes offertes et rabais, douze modèles, clients, PDF, facture avec QR-facture, administration, démo et compte gratuit, mise en route par le registre du commerce, prospects des commerciaux, suivi et relance des offres. Suite de 1807 tests verte au dernier déploiement.
- Tout est sur la branche `chantier-voix-offre` (PR #3), 287 commits hors de `main`. Validés par Xavier : la page d'accueil (20.11), l'écran « Vos prix » sur iPhone (20.11), le responsive (22.11), le clavier et le zoom de l'iPhone (25.11). Tout le reste attend sa recette sur le test.
- Production : site à créer par Xavier chez Infomaniak le 2026-12-02 (annoncé le 01.12). Paiement : Payrexx, compte ouvert par Xavier le 01.12, aucun code. XtraDev hors TVA (confirmé par Xavier le 01.12).
- Qualité réelle de la dictée inconnue : 96 % de lignes justes sur un banc inventé, une seule vraie dictée mesurée (Luigi, 5 à 7 lignes justes sur 7). Les dictées des testeurs sont utilisables (Xavier, 01.12) : le corpus du sous-chantier 29 peut partir d'elles.
- Premier artisan intéressé : Luigi, peintre (`docs/terrain/2026-11-17_luigi-peintre.md`). Marché : trois concurrents romands déjà en ligne ; argument retenu le 19.11 : la voix et l'IA restent en Suisse (`docs/strategie/`).

## Context
- Données : adresses et état des logements des clients de l'artisan, transmis à Infomaniak. Une dictée peut contenir par accident des données sensibles (santé d'un occupant, par exemple).
- Hébergement Infomaniak, serveur Cloud. IA chez Infomaniak (produit 357) : Whisper pour la transcription, Qwen 3.8 27B (bêta) pour l'extraction.
- Dépôt GitHub privé `xtradev1/offreGen`, plan Free. Copie de référence dans WSL ; chaque chantier code dans sa propre copie (`git worktree`, `~/offreGen-<chantier>`). `~/offreGen` porte des fichiers non commités d'anciennes sessions : ne rien y coder ni commiter. La copie de SynologyDrive n'est plus tenue à jour.
- Suivi du temps : projet Origin 44. Voix à l'offre : tâches 315, 400, 403, 414, 422, 428, 434, 438, 442, 447, 452. Mise en production : 458 (459 production, 460 comptes, 463 juridique, 467 import, 469 paiement, 472 site de vente, 473 tenue en charge). Responsive 478. Métiers 483. Modèles 488. Options 547. Sans rechargement 593. Dictée mal comprise 514. Langues 521. Onboarding 530. Activités 539. Commerciaux 555. Chronomètre 607. Prospects 616. Relecture des textes 622. Parcours de la dictée 626, 630, 631. Transcription de secours 642. Sans tâche : lignes et conditions, documents et réglages, fluidité suite, relance des offres.
- Règles opposables : `CODING_RULES.md`, `docs/SECURITE.md`, `docs/DEPLOIEMENT.md`.

## Decisions
- Décisions du 05.11 au 22.11 → `docs/roadmap-archive-decisions.md` (dont l'entorse au protocole de déploiement du 14.11, toujours en vigueur : le test est déployé par Claude en SSH tant que le workflow GitHub n'existe pas).
- [2026-11-23] Options et variantes (décisions de Xavier, planche des douze modèles) : une variante retenue efface ses sœurs sur le document, l'écran garde la ligne remplacée barrée ; facture : ligne « Payé jusqu'au …, escompte de 2 % » sous le total, offre : phrase du paiement seule ; la facture garde la pièce (`facture_ligne.piece`) ; PDF resserré gardé s'il gagne une page, page 2 de signature gardée sinon. Dépendance : faces italiques IBM Plex (OFL) dans `public/fonts/`. Détail : `docs/plans/2026-11-22_options-variantes/ETAT.md`.
- [2026-11-23] Commerciaux (Xavier) : deux codes par commercial. Le code de parrainage donne un mois gratuit à l'artisan et la commission au commercial (pourcentage réservé aux commerciaux). Le code personnel ouvre un seul compte, payant : prix plein sous 5 artisans payants, moitié dès 5, offert dès 10, aucune commission pour personne. Échange de codes entre commerciaux : fraude des deux, repérée au passage au paiement (IBAN, IDE, adresse, téléphone). Espace de démonstration marqué « Démonstration », envoi bloqué ; 200 dictées de démonstration par mois et par commercial, alerte à Xavier à 80 %, ajouter ou bloquer d'un clic. Règles C1, C9, C13 à C17 de `docs/commerciaux/PROJET-regles-commission.md`, tâche Origin 555.
- [2026-11-23] Paiement (Xavier) : Payrexx plutôt que Stripe, abonnements gérés par Payrexx (voie A) ; plus d'offre supplémentaire à l'unité. XtraDev est une raison individuelle non assujettie à la TVA ; Sàrl envisagée pour la protection, sans lien avec la TVA. Détail : `docs/plans/2026-11-23_paiement-payrexx/ETAT.md` (copie SynologyDrive, hors git).
- [2026-11-24] **Sans rechargement** (choix D1 à D10 du 23.11) : morceaux de page découpés dans le noyau, script maison `fluide.js`, file d'envoi à clé unique (table `envoi`), service worker (copies par compte, 14 jours au plus), fichiers versionnés par l'empreinte de leur contenu (`fichier()`). Les fenêtres de l'offre et « Prendre » attendent le serveur (choix A de Xavier, 24.11). Détail : `docs/plans/2026-11-23_sans-rechargement/ETAT.md`.
- [2026-11-24] Dictée et vocabulaire du métier (sous-chantier 30, recette MP-A8) : le catalogue de l'artisan part en `prompt` de Whisper (produits les plus utilisés d'abord, 500 caractères au plus). Écartés après mesure : un lexique par métier écrit à la main, une couche phonétique en code, une règle de « réflexion » dans la consigne. Détail : `docs/plans/2026-11-07_voix-offre/30-dictee-mal-comprise/ETAT.md`.
- [2026-11-24] **Prospects** (réponses de Xavier à la maquette, P1 à P9, puis sa décision du même jour) : un catalogue pour que les commerciaux s'organisent entre eux, sans ordres ; chacun prend lui-même une fiche ; un collègue voit le nom, la localité, le métier, qui la suit et depuis quand, sans téléphone ni notes (P2 = A) ; les notes suivent la fiche (P6 = A) ; la liste ne donne aucun droit, la commission reste réglée par C1. Une fiche reste suivie tant qu'on ne la lâche pas, sans plafond, « pour l'instant ». À confirmer : un compte d'un collègue se voit en cherchant son nom. Détail : `docs/plans/2026-11-24_prospects/ETAT.md`.
- [2026-11-25] Mise sur le marché (Xavier) : publicité hors plan ; artisans d'abord, entreprises jusqu'à 20 personnes environ ; fin décembre 2026, la production ouverte et une vingtaine de personnes prêtes à payer ; 100 clients payants au 31.03.2027. Commission : un mois de la formule après deux mois payés, puis un second au douzième mois payé. Export : l'artisan repart avec ses données. Prix de ce jour (Solo 39, 29 pour les 20 premiers, QR-facture à la main) remplacés par les formules du 28.11. Détail : `docs/strategie/mise-sur-le-marche-2026-11-25.md`.
- [2026-11-25] **Fluidité sur iPhone** (Xavier, 24 et 25.11) : `fluide.js` chargé dès l'en-tête et `app.js` injecté par lui, pour que les gestes marchent dès que l'offre paraît ; zoom de Safari à l'entrée d'un champ coupé par `maximum-scale=1`, posé dans Safari sur iOS seulement ; le service worker garde les anciennes versions des scripts tant qu'une page gardée les cite (M7). Détail : `docs/plans/2026-11-24_fluidite-suite/ETAT.md`.
- [2026-11-26] **Parcours de la dictée** (Xavier, maquettes v1 et v2, puis huit constats « À faire ») : enregistrement en plein écran sombre avec onde, conseils, alerte après 5 s de silence et pause ; attente avec anneau et trois étapes ; dès que l'offre est propre (aucune ligne à relire, client rattaché), le PDF s'ouvre ; « Offre prête » sans le prix quand il reste des lignes ; bouton « Mettre en arrière-plan ». Un seul compte des lignes à relire, partout (`Offre\Arrivee`). Détail : `docs/plans/2026-11-25_parcours-dictee/ETAT.md`.
- [2026-11-27] **Formules** (Xavier, maquette du site de vente) : Solo, Équipe, « Sur mesure » par un appel, 5 offres gratuites sur un compte que le visiteur ouvre lui-même après avoir dicté une offre sans inscription. Remplace la base du 17.11 (Solo 44.90 pour 50 offres, Pro, Entreprise), le premier mois offert du 20.11 et l'essai de 20 offres ouvert par XtraDev. Détail : `docs/plans/2026-11-27_site-vente/ETAT.md` (copie `~/offreGen-site-vente`, non commité).
- [2026-11-28] **Formules, suite** (Xavier, réponses à la planche) : Solo 44 (55 barré, 20 offres), Équipe 88 (110 barré, 100 offres), 3 comptes ; prix pleins 55 et 110 dits « au lieu de » ; à l'année 10 % arrondi vers le bas, soit 39 et 79 francs par mois, remise dite en francs, 44 et 88 barrés ; prix de lancement pour les 50 premiers abonnés payants, gardé tant que l'abonnement court, repris au changement de formule ; au mois sans engagement, la formule au-dessus proposée au dépassement ; 5 offres gratuites en plus de celle dictée sur le site ; essai sans compte : 2 dictées par navigateur et par jour, 3 par adresse, 300 par jour ; mot de passe de 8 caractères pour tous les comptes (l'application en demande 10) ; agenda du rendez-vous dans Dicta ; appel de 15 minutes par téléphone ; une quantité à zéro retire la ligne. Aucune relance par courriel promise sur la page tant que la question de droit n'est pas réglée (Origin 463).
- [2026-11-29] **Essai et compte** (Xavier) : compte en un clic, sans mot de passe à cet écran, le mot de passe vient par le courriel de confirmation (« c'est bien, mais il faudra améliorer les textes ») ; le prix de chaque ligne se corrige dans l'offre d'essai et le compte garde ces prix ; « Gratuit, sans compte. » en haut de page ; « prix d'exemple » remplace « catalogue de départ » ; relance par courriel à la main, une personne à la fois, après avis juridique.
- [2026-12-01] **Relance des offres** (Xavier, maquettes v1 à v4, puis recette sur le test le 01.12) : onglets « Offre | Suivi » sur toute offre, collés en haut, bascule sans rechargement ; Envoyer et Facturer restent en bas ; l'offre acceptée se verrouille, facturer l'accepte ; deux rappels au plus, puis classement 14 jours après la fin de validité du PDF ; courriel le lundi et le mercredi. Détail : `docs/plans/2026-11-28_relance-offres/ETAT.md`.
- [2026-12-01] **« Mes offres » et Suivi** (Xavier, L1 à L3 et S1 à S3) : la liste en quatre blocs, Nouvelles (dictées aujourd'hui ou hier, pas encore envoyées, trois au plus), À envoyer, À relancer, Les autres, pastille « Depuis N jours », même ordre dans la colonne du PC ; boutons du suivi pleine largeur et de même taille ; « Voir l'offre » ouvre le PDF, « Renvoyer » ouvre le partage ; « Réactualiser l'offre » retiré. Détail : `docs/plans/2026-11-28_relance-offres/ETAT.md`.
- [2026-12-01] Point de situation (Xavier) : XtraDev reste hors TVA ; le site de production se crée le 02.12 ; compte Payrexx ouvert, en cours d'examen ; un second prestataire de transcription est contacté (Origin 642, suite à ses réponses) ; les dictées des personnes qui testent sont des données utilisables pour le test (« toutes des données qui sont OK »). La recette se fera sur des vidéos de chaque parcours, téléphone et PC, préparées par une session dédiée, et commentées par Xavier.
- [2026-12-02] **Second facteur des comptes d'équipe** (Xavier : « A, avec l'appareil retenu 60 jours ») : code à 6 chiffres d'une application du téléphone (TOTP, Google ou Microsoft Authenticator), installé par un QR code, codes de secours à l'installation ; case « se souvenir de cet appareil » valable 60 jours. Comptes d'équipe seulement (administrateur, modérateur, commercial), pas les artisans. Le code par courriel est écarté.
- [2026-12-02] **Second facteur, réinitialisations** (Xavier : « il faut pouvoir réinitialiser […] il faut le faire ») : le chantier livre aussi tous les chemins de secours. Existant, à garder : mot de passe oublié par lien de courriel (1 heure, une fois, ferme les autres sessions), changement dans les réglages, lien d'accès envoyé par l'administrateur, commande `bin/administrateur`. À ajouter : (1) un mot de passe réinitialisé ne retire jamais le second facteur ; (2) codes de secours à usage unique, régénérables depuis le compte ; (3) changer de téléphone depuis le compte, avec le code actuel ; (4) « Oublier mes appareils » par la personne et par l'administrateur ; (5) l'administrateur remet à zéro le second facteur d'un membre (après l'avoir appelé), la personne le réinstalle à la connexion suivante ; (6) commande serveur de secours si le seul administrateur est bloqué ; (7) courriel à la personne et ligne au journal à chaque réinitialisation.
- [2026-12-02] **Second facteur, dépendances** : `spomky-labs/otphp` 11.5 (déjà retenue par `CODING_RULES.md`, tire `paragonie/constant_time_encoding`) pour les codes TOTP ; `endroid/qr-code` 6.2, déjà installée par `sprain/swiss-qr-bill`, déclarée directement pour le QR code de l'installation (une mise à jour de la QR-facture ne doit pas la retirer). Interrupteur général et dispenses dans la base, sans écran (Xavier, 02.12) ; la migration pose l'interrupteur coupé, allumé par `bin/second-facteur --tous allumer` après les dispenses des comptes de recette. Détail : `docs/plans/2026-12-02_second-facteur/PLAN.md`.
- [2026-12-02] **Second facteur, codes faux et remise à zéro** (Xavier) : 3 codes faux bloquent 5 minutes, 5 un quart d'heure, puis 7 une heure, 9 quatre heures, 11 un jour (paliers au-delà de 5 choisis par Claude, à corriger si besoin) ; courriel à la personne, copie et réponses à Xavier. Remise à zéro du second facteur d'un autre compte : code de l'auteur, puis confirmation de la personne par un lien reçu par courriel, pour tout compte de l'équipe (« Tout le monde » : remplace le simple bouton de M2, ferme le contournement par le retrait du droit administrateur). Détail : `docs/plans/2026-12-02_second-facteur/ETAT.md`.
- [2026-12-02] **Localités dictées** (Xavier : « je préfère que ça donne une information qui est correcte […] plutôt que j'ai un truc vraiment bizarre qui soit écrit ») : le lieu dicté reprend le nom officiel le plus proche à l'oreille, sans IA, même au risque d'un faux ; recherche limitée à la région de l'artisan (premier chiffre du NPA), seuil 0,4 ; le client dicté reste « à confirmer ». Code `09a3c11`. Détail : `docs/plans/2026-12-01_recette-video/ETAT.md`.

## Current state
### Done
- Livré avant le 2026-11-12 (socle, maquette, environnement, sous-chantiers 01 et 10) → `docs/roadmap-archive-done.md`.
- [x] Sous-chantiers 11 à 18, 21, 22, 24, 25, 28 livrés en code sur la branche, déployés sur le test. État de chacun : `docs/plans/2026-11-07_voix-offre/ETAT.md` et les `ETAT.md` des sous-chantiers.
- [x] Responsive (tâche 478) : cinq tours livrés sur le test (`57068d7`, sonde verte), 7a validé, « tout bon pour l'instant » (Xavier, 2026-11-22). Détail : `docs/plans/2026-11-19_responsive/ETAT.md`.
- [x] Inventaire de ce qui manque avant la production, plan en 9 étapes, recette regroupée (`docs/plans/2026-11-17_mise-en-production/`).

### In progress
Tous les chantiers ci-dessous sont en service sur le test (vérifié le 01.12 : leurs commits sont contenus dans `df041df`) et attendent la recette de Xavier, sauf mention contraire.
- [ ] Mise en production : étapes 1 et 2 faites, contrôles GitHub en place. Le 18.11 : courriels, liens d'accès et mot de passe, droit administrateur, purge écrite et éteinte, alertes, dictée à l'abri (`475ef57`, `PLAN-completer.md`, `REVUE.md`). Le 20.11 : page d'accueil de Dicta validée par Xavier (« je te valide le tout »), connexion en carte sur grand écran, `/decouvrir` (`2091e9b`). Trois pages juridiques en projet (`docs/plans/2026-11-20_pages-juridiques/`), bandeau « Projet de texte », réponses P1 et D1 à D11 attendues.
- [ ] Administration des comptes et des démos (`docs/plans/2026-11-19_admin-comptes/`, Origin 460) : lots 0 à 4 du lot A et écran Équipe (`bc9f3ca`). Reste : lots 5 à 9 (démo par QR et par message, ruban, fin de démo, suivi, tableau de bord, suppression des démos, revue de sécurité), puis le lot B (formule, abonnement, inscription), à refaire avec Payrexx : `PLAN-lot-A.md`, `DECOUPAGE-lot-B.md`.
- [ ] Métiers de la démo et de l'essai (`docs/plans/2026-11-19_metiers-demo/`, Origin 483) : lots 0 à 10 et revue (`163af05`). Reste : lot 11 (une dictée d'essai par nouveau métier), recette, décision D4 de `REVUE.md`.
- [ ] Douze modèles d'offre et phrases de la Lettre (`docs/plans/2026-11-19_modeles-offre/`, Origin 488, 510) : livrés (`4848073`). Reste : trois choix du 23.11, recette (scénarios 2, 2 bis, 8 bis, 8 ter).
- [ ] Import du catalogue depuis d'anciennes offres en PDF (`docs/plans/2026-11-20_import-catalogue/`, Origin 467) : prototype `8bb70cc`. Reste : l'essai de Xavier sur ses propres offres.
- [ ] Lignes offertes, rabais, conditions par offre, représentant, acomptes, escompte, renvoi (`docs/plans/2026-11-21_lignes-conditions/`, sans tâche Origin) : lots 1 à 7 (`d9f61e5`, `8385e78`). Reste : recette, D17, D18, M2, M5 ; les deux correctifs trouvés par le parcours sur le test sont en service sur le test (constaté par la recette vidéo, LC-6 et LC-7, 01.12).
- [ ] Activités, au-delà du bâtiment (`docs/plans/2026-11-22_familles-activite/`, Origin 539) : `cedc573`, trois activités, quatre catalogues de prestations, réglage « Votre activité ». Reste : recette (sept scénarios, cinq dictées par activité). Justesse hors bâtiment jamais mesurée.
- [ ] Options et variantes (Origin 547) : `e046e57`, planche close. Reste : le banc sur de vraies dictées (fiches 21 à 28), puis la clôture.
- [ ] Sans rechargement (Origin 593) : `93a61d1`. Reste : recette, deux choix (mention dans la politique de confidentialité, durée de garde de 14 jours).
- [ ] Documents et réglages (`docs/plans/2026-11-24_documents-reglages/`, sans tâche Origin) : `2ddda06`, recette de Claude conforme. Reste : recette de Xavier (quatre scénarios).
- [ ] Fluidité, suite de la recette du 24.11 (`docs/plans/2026-11-24_fluidite-suite/`, sans tâche Origin) : `1c5929e`. Xavier, 25.11 : « c'est top » sur le clavier et le zoom. Reste : F-1 à F-11.
- [ ] Prospects, le catalogue des commerciaux (`docs/plans/2026-11-24_prospects/`, Origin 616) : `ec8bab0`. Reste : recette (sept scénarios), trois questions. Les vrais prospects attendent la production.
- [ ] Dictée mal comprise (sous-chantier 30, Origin 514) : lots 1, 2 et 8 (catalogue en `prompt` de Whisper), correcteur des localités (`09a3c11`, 02.12). Reste : la dictée A6 refaite par Xavier, puis les lots 3 à 7, pas codés (fenêtre de choix, verdict, jauge, revue).
- [ ] Enregistrement à l'abri dans le téléphone (sous-chantier 27, Origin 428) : correctif sur le test depuis le 24.11. Reste : AB-1 bis sur iPhone, puis la fenêtre aux couleurs de la marque.
- [ ] Chronomètre des dictées (sous-chantier 31, Origin 607) : `0ec9fff`, recette de Claude faite. Reste : recette de Xavier et S1.
- [ ] Parcours de la dictée et constats des parcours (`docs/plans/2026-11-25_parcours-dictee/`, Origin 626, 630, 631) : `34cfb23`, recette de Claude conforme. Reste : douze scénarios sur iPhone ; textes des conseils « extérieur » et « prestations », « en quelques minutes » du guide, pièce sous « Plus de réglages ».
- [ ] Relecture des textes par un correcteur (`docs/plans/2026-11-24_relecture-textes/`, Origin 622) : page `/relecture` sur le test (385 textes, 36 écrans). Reste : corrections du correcteur, report dans le code, retrait de la page.
- [ ] Onboarding du commercial et de l'artisan (`docs/plans/2026-11-21_onboarding/`, Origin 530) : lots jusqu'au 15 (`8dff411`), compte gratuit, mise en route par le registre du commerce. Reste : recette, pile de questions de l'`ETAT.md` ; l'IBAN « à la première facture » n'existe pas encore.
- [ ] Relance des offres (`docs/plans/2026-11-28_relance-offres/`, sans tâche Origin) : lots 0 à 7, onglets « Offre | Suivi » (`9ee1b66`), « Mes offres » par blocs (`df041df`), colonne du PC par blocs (`638f6f8`, poussé ; en service sur le test d'après le journal du chantier). Reste : recette en cours, lot 8 (écran « Nouveau », page publique, à l'arrêt jusqu'à la validation de l'onboarding), lot 9 (revue lourde).
- [ ] Recette par vidéos (`docs/plans/2026-12-01_recette-video/`) : page livrée le 02.12 (94 fiches, 155 vidéos, hors dépôt dans `C:\Users\xavie\recette-dicta\`). Xavier, 02.12 : vidéos trop longues, fenêtres du système absentes ; méthode changée pour quatre parcours qu'il fait lui-même sur iPhone (`PARCOURS.md`, même dossier local, mots de passe dedans). Reste : ses retours, à écrire mot pour mot dans l'`ETAT.md` de chaque chantier.
- [ ] Site de vente (`docs/plans/2026-11-27_site-vente/`, Origin 472) : **pas en test, rien de codé.** Maquette A retenue, vidéo montée sur le test qui attend la voix de Xavier. Dossier non commité dans `~/offreGen-site-vente`. Bloquant avant la mise en ligne : le témoignage inventé, la voix de synthèse, la phrase « ni conservées ».
- [ ] Second facteur des comptes d'équipe (`docs/plans/2026-12-02_second-facteur/`, Origin 651) : code d'une application du téléphone, appareil retenu 60 jours, codes de secours, interrupteur et dispense, administrateur créé depuis l'interface avec un code, paliers de codes faux, remise à zéro confirmée par la personne (`a08779f`). Interrupteur allumé sur le test, cinq comptes inventés dispensés. Reste : recette de Xavier (`RECETTE.md`, neuf gestes) ; Aliette et l'école Tremplin à prévenir ou dispenser ; en production, clé et contact dans le `.env` (`docs/DEPLOIEMENT.md`).

### Next
- [ ] Production, dès le site créé par Xavier (02.12) : base, domaine, boîte d'envoi, produit IA et accès SSH dédiés ; support de sauvegarde ; workflow « Mettre en production » à écrire ; neuf essais « À prouver » de `docs/DEPLOIEMENT.md` ; test déployé depuis `main` pour que le commit recetté porte `controles-test-verts` ; fusion de la PR #3 dans `main`, sur accord de Xavier.
- [ ] Paiement par Payrexx (Origin 469) : compte ouvert par Xavier le 01.12 ; ensuite lot B de l'administration réécrit pour Payrexx (abonnement, webhook signé, relances, espace client).
- [ ] Juridique (Origin 463) : conditions d'utilisation (chiffres 4 à 6 « À décider »), politique de confidentialité (copies du téléphone, audio gardé, prospects), convention de sous-traitance (art. 9 LPD), relecture par un juriste avec les affirmations « 100 % » et la relance par courriel.
- [ ] Transcription de secours (Origin 642, échéance 07.12) : file Whisper d'Infomaniak bouchée les 25.11 et 01.12 ; second prestataire contacté par Xavier, suite à ses réponses.
- [ ] Corpus de vraies dictées (sous-chantier 29) à partir des dictées des testeurs ; puis extraction allégée (sous-chantier 20, quatre décisions de Xavier en retard, Origin 546) et banc des options.
- [ ] Page d'accueil avant la production : pages légales, vraies vignettes des douze modèles, correction du sceau qui pousse la page sur téléphone (prête dans la maquette du site de vente).
- [ ] Commerciaux (Origin 555) : règles C13 à C17 à coder (espace de démonstration, plafond de 200 dictées, compte personnel, remise). Avant le code : questions 12 et 14 du juriste, effet du blocage sur les démos ouvertes, R3 et R4.
- [ ] Tenue en charge (Origin 473) : `SPEC.md` du 22.11 non commitée (`~/offreGen-tenue-en-charge`), gate intention ouvert.
- [ ] Coût de l'IA (sous-chantier 26, Origin 422) : maquette validée (G1 à G5), `PLAN.md` à écrire.
- [ ] Démo lancée par le mail du prospect (demande de Xavier, 20.11) : lot 5 de l'administration.
- [ ] Supprimer une offre depuis son écran (Origin 503). Zoom de l'iPhone sur une quantité ou un prix (Origin 502) : probablement réglé par la fluidité du 25.11, à fermer si la recette le confirme.
- [ ] Bilan de chantier, demande d'un prospect (19.11) : cinq questions au prospect, maquette si Xavier le décide ; code après la production et le paiement. Détail : `docs/terrain/2026-11-19_prospect-marge-chantier.md`.
- [ ] Essai par les artisans : fiche d'essai à relire avant l'envoi (`docs/terrain/2026-11-18_essai-artisans.txt` : nom Dicta, adresse, nombre d'offres, formules du 28.11), puis noter chaque discussion dans `docs/terrain/`.
- [ ] Amélioration continue par l'usage : proposition du 15.11, réponses de Xavier attendues (`docs/plans/2026-11-15_amelioration-continue/PROPOSITION.md`).

### Future work
- [ ] Après l'offre, cinq étapes (réflexion du 24.11) : 1. suivi des offres (fait par le chantier relance) ; 2. courriel envoyé par l'application, puis acceptation en ligne par le client ; 3. être payé (payée, impayées, rappel, import camt.054) ; 4. suppléments et régie dictés pendant le chantier, photos jointes ; 5. tableau du mois, export pour la fiduciaire, bilan de chantier. Détail : `docs/strategie/apres-offre-2026-11-24.md`.
- [ ] Application iOS (réflexion du 27.11, aucune tâche Origin) : pas d'application native pour l'instant ; installation par « Partager », puis « Sur l'écran d'accueil ». Détail : `docs/strategie/app-ios-2026-11-27.md`.
- [ ] Langues (Origin 521), codes de réduction (641), parrainage (470), message joint au partage d'une offre (567), QR de démonstration sans IBAN (509).

### Blocked
- [ ] Mesure de la qualité réelle (sous-chantier 29).
- reason : il faut des dictées réelles et les offres attendues écrites à la main ; débloqué en principe par l'accord de Xavier du 01.12 sur les dictées des testeurs (choix des dictées et offres attendues à faire avec lui).
- [ ] Site de production.
- reason : à créer par Xavier dans le Manager Infomaniak, prévu le 02.12 ; Claude n'y a aucun accès.

## References and links
- Title : Cadrage produit et mesures
- Link : docs/plans/2026-11-05_mesures-ia/
- Notes : mesures sur la RTX 3090 de Xavier, prix Infomaniak lus le 2026-11-05.
- Title : Packagist, état des bibliothèques
- Link : https://packagist.org/
- Notes : relevé du 2026-11-05 (versions, téléchargements, avis).
- Title : Symfony 7.4
- Link : https://symfony.com/releases/7.4
- Notes : correctifs de sécurité jusqu'en novembre 2029. Une autre page de Symfony parle de 3 ans au lieu de 4, à contrôler.
- Title : GitHub, secrets par environnement
- Link : https://docs.github.com/actions/security-guides/using-secrets-in-github-actions
- Notes : sur dépôt privé, réservés à Pro, Team ou Enterprise.
- Title : Stratégie d'acquisition
- Link : docs/strategie/acquisition.md
- Notes : discussion du 2026-11-17. Objectifs de Xavier, estimations de Claude (hypothèses, sans mesure), trois portes, canaux, règles de pub, événements.
- Title : Coûts de l'IA, prix, paiement, concurrents
- Link : docs/plans/2026-11-07_voix-offre/26-couts-ia/
- Notes : `PROFILS-USAGE.md`, `PRIX-ABONNEMENT.md`, `OFFRES-ABONNEMENT.md` (17.11). Relevé Infomaniak `GET /1/ai/357/consumptions` : total par jour et par modèle.
- Title : Mise en production
- Link : docs/plans/2026-11-17_mise-en-production/
- Notes : `INVENTAIRE.md` (A1 à A13, B, C, D), `PLAN.md`, `RECETTE.md`, `ETAT.md`.
- Title : Page d'accueil de Dicta, maquette v3
- Link : docs/plans/2026-11-17_mise-en-production/MAQUETTE-site-v3.html
- Notes : planche et page ; questions ouvertes S1, R5, R6.
- Title : Terrain, essais et discussions avec les artisans
- Link : docs/terrain/
- Notes : notes de la réunion avec Luigi (17.11), fiche d'essai en deux messages et aide-mémoire de discussion (18.11, commit `96aaa2b`). Fiche à remplir (`fiches-discussion.html`) et à imprimer (PDF) dans `OffreGen/terrain/`, hors dépôt.
- Title : Concurrents et argument unique
- Link : docs/strategie/concurrents.md, docs/strategie/usp.md
- Notes : relevé du 18.11 (Chiffr, SecretarIA, Opus, Offerto ; fiches dans `concurrents-2026-11-18/`), argument unique décidé le 19.11.
- Title : Magic Heidi et la suite après l'offre
- Link : docs/strategie/magic-heidi-2026-11-24.md, docs/strategie/chiffr-secretaria-2026-11-24.md, docs/strategie/apres-offre-2026-11-24.md
- Notes : relevés du 24.11. Chiffres des éditeurs, aucune application essayée.
- Title : France et Allemagne
- Link : docs/strategie/france-allemagne-2026-11-26.md
- Notes : question du 26.11. Connaissance de Claude, aucune page officielle lue.

## Risks / points to clarify
- 2026-12-01, fusion des roadmaps : les copies `~/offreGen-onboarding`, `~/offreGen-site-vente` et `~/offreGen-lignes` portent encore leurs ajouts non commités au roadmap, repris ici. Leur session doit les jeter (`git checkout -- PROJECT_ROADMAP.md docs/roadmap-archive-decisions.md`) avant de se recaler sur la branche, sinon conflit. Les notes de stratégie de `~/offreGen/docs/strategie/` restent non suivies par git (convention) ; le dossier `docs/plans/2026-11-27_site-vente/` n'existe que dans sa copie.
- 2026-12-01 : « hors TVA » est écrit sur la page de vente et sur les lignes du compte gratuit (onboarding, lot 15). XtraDev n'étant pas assujettie, la mention laisse croire qu'une TVA s'ajoutera : formulation à trancher par Xavier (avec sa fiduciaire).
- 2026-11-18 : trois concurrents romands en français déjà en ligne (Chiffr, SecretarIA, Opus), moins chers. Avec les formules du 28.11, Dicta est le plus cher au plus petit volume. Détail : `docs/strategie/concurrents.md`, `docs/strategie/chiffr-secretaria-2026-11-24.md`.
- 2026-11-27 : formules. Le prix d'une offre en Solo passe de 90 ct à 220 ct (+ 130 ct, + 145 %) ; l'artisan qui fait 21 à 50 offres par mois passe de CHF 44.90 à 88 francs (+ 43.10, + 96 %). Le mois gratuit après une démonstration et le parrainage (23.11) sont à revoir avec ces formules. Deux points de droit non vérifiés, à poser dans la tâche juridique (Origin 463) : le prix barré d'un prix de lancement (ordonnance sur l'indication des prix, art. 16) et la relance par courriel des visiteurs de l'essai (loi contre la concurrence déloyale, art. 3).
- 2026-11-20 : **affirmations maintenues par Xavier contre l'avis du relecteur** : « 100% » dans la croix du tampon, « 100 % conçue en Suisse », « l'une des seules applications de ce genre dont l'IA tourne en Suisse ». À faire relire par un juriste avant la production, avec la croix suisse.
- 2026-11-20 : la phrase « Vos dictées ne sont ni conservées ni utilisées pour entraîner ses modèles » (page d'accueil, reprise sur la page de vente) est fausse aujourd'hui : l'audio reste sur le serveur (`PURGE_AUDIO=0`) et la transcription est gardée. Question S1 ouverte.
- Enregistrement dans l'application web : un navigateur mobile peut couper le micro quand l'écran se verrouille (hypothèse, à tester sur iPhone et Android), et le réseau manque souvent sur un chantier. L'import d'un fichier natif contourne ces deux problèmes.
- Enregistrement d'une conversation : si le client parle pendant l'enregistrement, son accord est requis (art. 179ter du Code pénal suisse, à faire confirmer par un juriste). L'application doit le rappeler à l'artisan.
- Délai après la visite : la file d'attente de Whisper chez Infomaniak varie (47 s puis 5 min pour le même fichier, 17.11) ; bloquée sans erreur les 25.11 et 01.12 (dictées 58 et 59 du test, plus de 15 minutes). Secours : Origin 642.
- Qualité : 96 % de lignes justes sur le banc inventé ; la seule vraie dictée mesurée (Luigi) a donné 5 à 7 lignes justes sur 7. Qwen à température 0 varie d'une passe à l'autre. Deux objectifs de Xavier (« 95 % de lignes justes », « une ou deux lignes à corriger par offre ») ne concordent que pour une offre de 20 à 40 lignes : lequel fait foi reste à choisir.
- Qwen 3.8 27B est en bêta (« coming_soon ») chez Infomaniak : modèle de secours et réglage de bascule à prévoir.
- Extraction allégée (sous-chantier 20, 20.11) : mesurée sur des dictées inventées seulement. La sortie JSON d'Infomaniak se remet en page d'une passe à l'autre ; `json_object` y est refusé, `json_schema` accepté. Détail : `20-extraction-optimisee/SPEC.md`, risques 7 à 9.
- Transcriptions (2026-11-21) : 4 sur 8 ce jour-là ont leur dernière phrase en double (enregistrements 21, 22, 25 et 27 du test). Cause non cherchée, aucune tâche Origin.
- Langues (2026-11-21) : la dictée est forcée en français (`src/Audio/TranscripteurApi.php`) ; une dictée en suisse-allemand ressort en français à moitié traduit et inventé. Aucune couche de traduction dans l'interface. Origin 521.
- Connexion à la base (2026-11-21) : MariaDB chez Infomaniak ferme une connexion muette après 60 s ; une extraction d'une minute a fait perdre l'écriture d'une offre, rattrapée par cron 15 minutes plus tard. Correctif (`wait_timeout` à 1800 par session) commité le 24.11 (`afd225b`), en service sur le test (vérifié sur le serveur le 01.12) ; la mention « ni commité ni déployé » était périmée. Reste fragile : une connexion tombée pour une autre raison n'est notée qu'à l'expiration du verrou.
- GitHub Free : un push direct sur `main` reste possible, et tout job qui cite un secret le reçoit. Les compensations ne sont pas encore prouvées.
- Pilote sans audit externe : le cœur de la sécurité n'est éprouvé que par nos tests et la relecture par Fable. Audit externe : prestataire et budget à définir (CHF 4 500 à 15 000 lu chez un vendeur, sans devis). `docs/SECURITE.md` porte 6 lignes cochées sur 48.
- `.htaccess` exécuté sur le test, mais les neuf essais « À prouver » de `docs/DEPLOIEMENT.md` ne sont pas faits. Le workflow « Mettre en production » n'est pas écrit, et le test est déployé depuis la branche : aucun commit ne porte `controles-test-verts`.
- Conservation : tranchée le 18.11 (Q1 = A) : audio effacé 30 jours après l'offre, texte gardé ; purge écrite, éteinte tant que `PURGE_AUDIO=1` n'est pas dans le `.env`. À écrire dans la politique de confidentialité, avec la dictée gardée dans le navigateur du téléphone et les pages gardées 14 jours (noms, adresses, prix des clients).
- Frein de connexion : une connexion réussie ne remet pas à zéro les échecs du même courriel.
- Acquisition (2026-11-17) : selon Claude, 300 à 400 abonnés fin avril 2027 est irréaliste ; l'objectif du 25.11 (100 payants au 31.03.2027) reste à confronter au marché. Taille du marché non vérifiée : à compter dans STATENT (Origin 475).
- Domaine : le test s'appelle `easy-offres` (avec un s), la production envisagée `easy-offre.ch` ou `dicta.ch`. Un seul nom à choisir à la création du site.
- Coût de l'IA : le tarif des jetons en cache (`cached_tokens`) n'est pas publié, et le schéma des éléments de `/consumptions` n'est pas documenté. Détail : `26-couts-ia/ETAT.md`, 18.11.
- Une correction écrase la proposition du modèle (`DepotOffres::corrigerLigne`) : ce que l'artisan corrige ne se mesure pas (constaté le 19.11).
- Notes de terrain dans le site de test (demande de Xavier, 18.11) : non codé. Recommandation de Claude : un écran de notes dans l'administration, en production. Décision de Xavier attendue.
- Charte Dicta en retard sur la décision boutons du 19.11 (56 px, « doigt ganté ») : corrections dans `docs/plans/2026-11-19_contrastes-boutons/DECISIONS.md`, `CHARTE.pdf` à régénérer.
- Déploiements du test en parallèle : plusieurs sessions déploient la tête de la branche ; `outils/deployer-test.sh` prend un verrou et teste sur `offregen_deploiement_test` depuis `f05cf95` (23.11).
- Passage d'une démo à l'essai (20.11) : une offre d'exemple envoyée ou facturée part avec ses factures (D4 de `docs/plans/2026-11-19_metiers-demo/REVUE.md`, décision attendue) ; `demo-peintre` et `audit-responsive` sont refusées au passage tant qu'elles ne sont pas remises à zéro.
- Écran « Vos prix » : son script n'a aucun test automatique. Catalogues de démonstration : 32 prix sur 84 sans repère suisse ; l'extraction n'a jamais été essayée hors du peintre (lot 11 non fait).
- Démo par le mail (20.11) : contredit « une démo ne reçoit jamais de courriel » (18.11).
- Suivi des paiements par relevé bancaire (19.11) : import camt.053 ou camt.054, rapprochement exact seulement avec une référence QRR ou SCOR (non vérifié dans le code). Pièges : écritures groupées, paiements sans référence, doublons (`AcctSvcrRef`), XXE à l'import. bLink de SIX hors de portée avant une Sàrl. Rien décidé.
- Bilan de chantier (19.11) : un seul prospect le demande ; c'est du suivi de chantier, hors de « Dicter, vérifier, envoyer », et Opus le fait déjà.
- Import du catalogue (20.11) : le texte des offres importées, noms des clients compris, passe chez Infomaniak ; seuls produits, unités et prix sont gardés. Deux formulations d'un même travail restent parfois séparées (11 paires justes sur 12 au banc).
- Magic Heidi (24.11) : CHF 24.90 par mois TTC payé à l'année, devis, acompte, facture QR et positions optionnelles déjà faits, sans dictée. Liaison bexio (25.11) : déclaration à bexio dès 5 comptes connectés, API restreignable à tout moment ; contradiction à trancher par Xavier avec `concurrents.md`. Détail : `docs/strategie/`.
- Acceptation en ligne (24.11) : valable sans forme en droit suisse d'après la lecture de Claude, à faire confirmer par un juriste. Ne jamais l'appeler « signature ». Elle exige une copie figée de la version acceptée.
- Chiffr comparé à Dicta (24.11) : les quatre avantages de Dicta (dictée longue, rien d'inventé, IA chez Infomaniak, hors réseau) restent à prouver. Détail : `docs/strategie/chiffr-dicta-webie-2026-11-24.md`.
- Prospects (24.11) : les fiches portent des données personnelles ; mention dans la politique de confidentialité et durée de garde à fixer (Origin 463). Ni plafond ni libération : rien n'empêche un commercial de garder 100 fiches ; question posée à Xavier.
- Documents (24.11) : les PDF d'une démo ne portent aucune marque « Démonstration ». Suite : Origin 557 et 509.
- Fluidité (25.11) : cause du zoom de Safari non trouvée, `maximum-scale=1` le coupe ; recalage après le clavier d'iOS prouvé au banc, pas sur l'appareil ; M10 (« Envoyer » touché dans les premières dizaines de millisecondes) ouvert. « Se déconnecter » sans réseau tombe sur la page d'erreur de Chrome.
- Parcours de la dictée (26.11) : rien prouvé sur iPhone (pause, niveau du micro, alerte de silence, clavier). Le guide de la démo n'est couvert par aucun test : à rejouer par Playwright dès qu'un écran de dictée change.
- France et Allemagne (26.11), application iOS (27.11) : questions générales, estimations de Claude à revérifier. Détail : `docs/strategie/`.
- 2026-11-27 : page d'accueil en service sur le test. Au chargement sur téléphone, le sceau du haut de page pousse la page de 68 px sur le côté pendant 0,7 s. Correction prête dans `docs/plans/2026-11-27_site-vente/sources/vente.css`, non reportée dans `public/css/site.css`. Texte du sceau (3,97:1) et une pastille de la démonstration (4,48:1) sous le seuil de 7:1.
- 2026-12-01 : registre du commerce (LINDAS) en direct à la mise en route. Réponse en 1,72 s pour un délai de 3 s ; au-delà, saisie à la main. « En liquidation » sort comme les autres.
- Relance des offres (01.12) : « Copier » dans la feuille de partage de l'iPhone compte comme un envoi ; question posée à Xavier (« Envoyée à votre client ? » après chaque partage). « Renvoyer l'offre » télécharge le PDF puis ouvre le partage ; Safari peut refuser ce partage. Joué dans Chromium seulement.
- Obsolètes (résolus) : accès de Claude au test (14.11) ; jeton Infomaniak (14.11) ; format `data` et envoi multipart de Whisper (14.11) ; ffmpeg sur le test (14.11) ; prix d'une démo passée à l'essai (20.11) ; offre figée après l'envoi (une offre reste modifiable, bandeau « Renvoyer », 22.11) ; trois prix qui coexistaient (formules du 28.11) ; statut TVA de XtraDev (hors TVA, Xavier, 23.11 et 01.12).
- Correcteur des localités (02.12) : sans NPA d'entreprise (compte neuf), il cherche dans toute la Suisse, et « Belfort » devient Belfaux ; dans la région 2, Paris, Héricourt, Audincourt, Colmar et Montbéliard sont remplacés à tort ; une fiche client enregistrée avant lui garde sa faute (offre 254 du test, fiche 113). Seuil réglé sur 23 exemples choisis par Claude, à revoir sur de vraies dictées.

## Archives
- Décisions anciennes → `docs/roadmap-archive-decisions.md`
- Livré archivé → `docs/roadmap-archive-done.md`
- Journal de session ancien → `docs/roadmap-archive-2026-11.md`

## Session log
- Entrées du 05.11 au 25.11 → `docs/roadmap-archive-2026-11.md`.
- [2026-11-26] **Parcours de la dictée et huit constats en service sur le test**
  - Micro immédiat (25.11), deux maquettes validées, analyse des parcours (rapport, huit constats « À faire »), onze lots, revue indépendante (six défauts corrigés), 1655 tests.
  - Arrivée sur le PDF sans toucher quand l'offre est propre ; enregistrement plein écran avec pause et alerte de silence ; « Mettre en arrière-plan ». `34cfb23` déployé, sonde verte.
  - Non vérifié sur iPhone. Détail : `docs/plans/2026-11-25_parcours-dictee/ETAT.md`.
- [2026-11-26] **France et Allemagne : ce qu'il faudrait adapter, question générale**
  - France : facture électronique par plateforme agréée, rétractation sans paiement pendant 7 jours ; Allemagne : facture plus légère, langue et support lourds. Aucun code, aucune décision. Détail : `docs/strategie/france-allemagne-2026-11-26.md`.
- [2026-11-27] **Application iOS : coût, effet sur les ventes, installation par « Partager », question générale**
  - Pas d'application native pour l'instant ; manifeste web et notification poussée absents. Aucun code, aucune tâche Origin. Détail : `docs/strategie/app-ios-2026-11-27.md`.
- [2026-11-27] **Site de vente : maquette, quatre tours de jugement, trois passages de 200 avis simulés, rien de codé**
  - Page d'accueil proposée : essai sans inscription (dicter, métier, vérifier, recevoir), tarifs au mois et à l'année, rendez-vous ; PDF de l'essai produits par le code de l'application.
  - Avis simulés (28 et 29.11, Haiku et Sonnet, à l'aveugle aux deux derniers) : aucun compte créé sur le moment ; raisons dites : témoignage inventé, prix à retaper, prix de l'abonnement. Ces agents ne valent pas des artisans.
  - 30.11 et 01.12 : A retenue, vidéo calme filmée sur le test, en attente de la voix de Xavier. Dossier non commité dans `~/offreGen-site-vente`. Détail : `docs/plans/2026-11-27_site-vente/ETAT.md`.
- [2026-12-01] **Onboarding, lot 15 : la mise en route par le registre, en service sur le test**
  - Recherche au registre du commerce en direct, nom et IDE figés, cinq étapes ; compte gratuit neuf sans TVA ; rien ne part ni ne s'émet sans nom, adresse et TVA ; « hors TVA » sur la ligne.
  - 1799 tests, phpstan, parcours au navigateur avec le vrai registre ; `8dff411` déployé, sonde verte, `REGISTRE_COMMERCE=lindas` sur le test. Détail : `docs/plans/2026-11-21_onboarding/ETAT.md`.
- [2026-12-01] **Relance des offres en service sur le test**
  - Suivi après « Envoyer », relance par message ou appel, verrou de l'offre acceptée, liste jaune et rouge, « Mes chiffres », courriel du lundi et du mercredi (`ecafa6d`, 30.11). Onglets collés en haut, bascule sans rechargement (`9ee1b66`).
  - « Mes offres » par blocs, boutons du suivi de même taille, colonne du PC par blocs (`df041df`, `638f6f8`), 1807 tests. Non vérifié sur iPhone. Détail : `docs/plans/2026-11-28_relance-offres/ETAT.md`.
- [2026-12-01] **Fusion des deux roadmaps, point de situation**
  - Le roadmap de la branche, celui de `~/offreGen` (non commité depuis le 19.11) et les ajouts des copies `onboarding`, `site-vente` et `lignes` réunis en un seul fichier ; décisions d'avant le 21.11 et journal d'avant le 26.11 passés aux archives, par union des deux versions.
  - Vérifié : les commits de chaque chantier en recette sont contenus dans `df041df`. Point de Xavier noté en décision (production le 02.12, Payrexx, hors TVA, dictées des testeurs, recette par vidéos).
- [2026-12-02] **Second facteur des comptes d'équipe en service sur le test**
  - Application du téléphone, appareil retenu 60 jours, codes de secours, interrupteur et dispense ; revue en quatre lentilles, seize défauts corrigés.
  - Ajouts de Xavier du 02.12 : paliers de codes faux avec courriel et copie ; remise à zéro d'un autre compte confirmée par la personne.
  - `a08779f` déployé, sonde verte, 1954 tests, PHPStan propre. Recette attendue. Détail : `docs/plans/2026-12-02_second-facteur/ETAT.md`.
- [2026-12-02] **Recette par vidéos livrée, puis remplacée par des parcours ; correcteur des localités en service sur le test**
  - Page de 94 fiches et 155 vidéos (téléphone et PC) ; Xavier la juge trop lente à regarder : quatre parcours à faire lui-même sur iPhone, comptes fournis.
  - Correcteur des localités dictées, sans IA (« Port-Entruy » donne Porrentruy), `09a3c11` : 2021 tests, phpstan, trois mutations attrapées, sonde verte, dictée de contrôle (offre 254). Détail : `docs/plans/2026-12-01_recette-video/ETAT.md`.
