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
