# Journal du roadmap, novembre 2026

Entrées sorties de `PROJECT_ROADMAP.md`, telles quelles.

- [2026-11-05] Roadmap initialized. Cadrage, choix de la pile, pose du socle.
- [2026-11-06] Cadrage produit reçu et archivé. Règle d'ergonomie, relecture par Fable, report de l'audit externe, GitHub Free, import audio prioritaire. Premier commit. Maquette v1, réponses de Xavier, maquette v2 (lignes, ajout, ligne libre, majoration, acomptes, catalogue, aperçu), réponses de Xavier, maquette v3 (unité, acompte à l'envoi).
- [2026-11-07] Réponses sur la v3, maquette v4 (acompte à part, offre figée après l'envoi), validée et fusionnée. Environnement WSL installé, clone de travail. Chantier « de la voix à l'offre » ouvert, phase 0.

## Archivées le 2026-11-24
- [2026-11-07] Chantier : cadrage, découpage en neuf sous-chantiers, sous-chantier 01 enchaîné jusqu'au lot 8 (Xavier : « enchaîne jusqu'au dernier lot »). Défauts trouvés en route : variables d'environnement ignorées sous Ubuntu, en-têtes de sécurité absents hors Apache, purge oubliée pour les échecs, variable PHP avalée par une espace insécable.
- [2026-11-12] Sous-chantier 10 : documentation d'Infomaniak lue, Whisper local au même protocole, extraction par Qwen dans Ollama, test de bout en bout et parcours cliqué sur les vrais services.
- [2026-11-12 au 16] **Sous-chantiers 11 à 25**, écrans, offre, clients, facture, ergonomie, site de test monté (14.11) et branché sur Infomaniak.
  - Détail : `docs/plans/2026-11-07_voix-offre/ETAT.md`.
- [2026-11-17] Stratégie d'acquisition discutée et notée (`docs/strategie/acquisition.md`), tâche Origin 458 créée (19 sous-tâches).
- [2026-11-17] **Luigi, limites, pièces, prix dicté, formules**
  - Réunion avec Luigi ; limites 30 min et 300 postes ; plafond des comptes d'essai ; sous-chantier 28 (pièces) et prix dicté livrés sur le test.
  - Coûts, prix, paiement et formules étudiés. Détail : `26-couts-ia/`, `docs/terrain/2026-11-17_luigi-peintre.md`.

## Archivées le 2026-11-26
- [2026-11-18] **Mise en production ouverte**
  - Inventaire, plan, recette regroupée ; `ETAT.md` des sous-chantiers remis à jour ; démo du test remise à zéro, compte `essai-recette` créé.
  - Détail : `docs/plans/2026-11-17_mise-en-production/`.
- [2026-11-20] **Page d'accueil de Dicta en ligne sur le test**
  - Page à `/` (visiteur) et `/decouvrir`, formulaire d'essai, connexion en carte, logo de l'application vers le site, scène qui avance aussi avec « Réduire les animations ».
  - Validée par Xavier ; restent la phrase « ni conservées », les pages légales, les vignettes.
  - Détail : `docs/plans/2026-11-17_mise-en-production/ETAT.md`.
- [2026-11-22] **Responsive livré sur le test**
  - Audit, cinq tours de maquette et de décisions, corrections au téléphone, sur tablette et au PC ; recette par l'écran, 980 tests.
  - Reporté depuis une copie propre après le commit des modèles ; 2a et 2b gardés dans leur version du chantier des modèles.
  - Détail : `docs/plans/2026-11-19_responsive/ETAT.md`.
