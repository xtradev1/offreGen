# Journal de session archivé : décembre 2026

Entrées sorties de `PROJECT_ROADMAP.md`, telles quelles.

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
- [2026-12-02] **Site de vente : la page suit le métier, maquette, rien de codé**
  - Décision de Xavier : Dicta spécialisée par métier ; lien `?metier=`, bouton au-dessus du titre, treize métiers de l'application, essai réglé sur le métier.
  - Page A par métier (`_controle/generer_metier_a.py`) ; PDF des prestations rendus par l'application ; exemples de 3 ou 4 lignes, option ou variante, dictées parlées ; analyse UX, fiche du test de cinq secondes.
  - 03.12, session de la relecture des textes : le choix et ses textes passent dans la page A. Détail : `docs/plans/2026-11-27_site-vente/ETAT.md`.
- [2026-12-03] **Site de vente : la technique est en place en local, rien de déployé**
  - Lots 0 à 5 du chantier : page A générée dans l'application, essai sans compte (`EssaisSite`, `EssaiControleur`, tables `essai_site` et `essai_site_courriel`), contact (`ContactSite`, table `contact_site`), 13 adresses par métier. L'ancien formulaire « Bon pour essai » et l'état `?etat=avant` sont retirés.
  - Une dictée de visiteur attend le choix du métier au statut « transcrit », hors de la file et de la veille (`FileTraitement`, trois lignes dans `Traiteur`).
  - Revue lourde (sécurité, correction, régression) : un défaut critique (envois de courriel sans borne par essai) et deux hauts corrigés ; le compte ouvert sans courriel confirmé attend la décision de Xavier.
  - Détail : `docs/plans/2026-11-27_site-vente/ETAT.md`, `SPEC.md`, `PLAN.md`, `REVUE.md`, `RECETTE.md`. Code dans `~/offreGen-vente-code`, non commité.
- [2026-12-03] **Relecture des textes et site de vente A : textes de Xavier appliqués, relecture redéployée**
  - Courriel « dictée en échec » au texte de Xavier (`7f84102`) ; page A : fil, compte, tarifs, garantie, études, Lachat, choix du métier, montants par métier.
  - Relecture du test `e0de1bf`, 561 textes, sonde verte. Site de vente non commité. Détail : `docs/plans/2026-11-24_relecture-textes/ETAT.md`, `docs/plans/2026-11-27_site-vente/ETAT.md`.
- [2026-12-04] **Modèles par activité : maquette et page d'avis, rien de codé**
  - Proposition : douze modèles par compte, six communs à tous les métiers et six de l'activité (bâtiment, extérieur, prestations), vingt-quatre gabarits dont douze nouveaux.
  - Douze feuilles dessinées et mesurées (une page chacune, adresse à la place de la fenêtre) ; maquette avec démo par métier et cinq questions.
  - Page d'avis mobile publiée en artefact le 03.12, relue (ton), parcours joué sur iPhone. Détail : `docs/plans/2026-12-02_modeles-par-activite/ETAT.md` (copie `~/offreGen-activites`, non commité).
- [2026-12-04] **Site de vente : la page d'accueil d'après la maquette de Chat, en service sur le test**
  - Planche de Chat validée par Xavier, puis portée par une couche du générateur (`couche_chat.py`, `chat.css`) ; micro de la carte, ordre des blocs sur téléphone.
  - Retouches du soir : en-tête de ses captures, « FAQ », navigation identique partout, textes des formules, de la Suisse, du fil et de la calculette (heures dites en calcul), logo qui remonte.
  - Sept déploiements, du `ab97a44` au `0b5835d`, chacun sur son accord, sonde verte, vérifié au navigateur. Recette de Xavier attendue. Détail : `docs/plans/2026-11-27_site-vente/ETAT.md`.
- [2026-12-04] **Mesure du tunnel de vente : deux maquettes, rien de codé**
  - Question de Xavier sur Umami : écarté pour le lancement (PostgreSQL absent du serveur Cloud) ; événements du navigateur et origine écrits dans la base, Search Console pour le référencement.
  - Écran « Tunnel » maquetté (silhouette, un écran par étape, seuils, liens étiquetés) ; V1 et V2 répondues, six décisions ouvertes. Détail : `docs/plans/2026-12-04_mesure-tunnel/` (copie `~/offreGen-mesure-tunnel`, non commité).
