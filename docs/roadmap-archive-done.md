# Livré, archivé du roadmap

Déplacé tel quel de `PROJECT_ROADMAP.md` le 2026-11-18.

- [x] Socle posé : `CODING_RULES.md`, `docs/SECURITE.md`, `docs/DEPLOIEMENT.md`, sonde d'exposition, `public/.htaccess`, fichiers témoins, `.gitignore`, `.gitattributes`.
- [x] Cadrage produit et scripts de mesure archivés dans `docs/plans/2026-11-05_mesures-ia/`.
- [x] Premier commit sur `main`, poussé sur GitHub le 2026-11-06.
- [x] Maquette d'ergonomie cliquable, trois métiers fictifs : `docs/plans/2026-11-06_maquette-ux/MAQUETTE-offre-vocale.html`. Versions 2 et 3 le 2026-11-06, version 4 le 2026-11-07, après les retours de Xavier.
- [x] Maquette fusionnée dans `main` (PR #1, 3a28c6f).
- [x] Environnement de développement dans WSL : PHP 8.5.12, Composer 2.11.1, MariaDB 10.11.14, clone `~/offreGen` (2026-11-07). PR `environnement-wsl` fusionnée par Xavier (9c0ce79). ffmpeg 6.1 ajouté pour les fichiers audio de test.
- [x] Sous-chantier 01 « socle et import » livré en code (2026-11-07), branche `chantier-voix-offre` : 89 tests, PHPStan niveau 8, parcours cliqué avec captures. Preuves dans `docs/plans/2026-11-07_voix-offre/01-socle-import/ETAT.md`.
- [x] Sous-chantier 10 « IA réelle en local » livré en code (2026-11-12) : une dictée fictive de 28 s devient une offre juste en 17 à 28 s. 121 tests, plus un test de bout en bout sur les vrais services.

## Lignes du roadmap remplacées le 2026-12-18

Copiées telles quelles ; elles décrivaient l'état du 9 décembre, avant l'ouverture des ventes.

- L'application tourne de bout en bout sur le site de test (`easy-offres.xtradev.ch`) et en production (`dicta.ch`, ouverte le 04.12), qui servent tous deux `c1bcd3a` depuis le 07.12 : dictée ou import, Whisper et Qwen 27B chez Infomaniak, offre rangée par pièce, options et variantes, lignes offertes et rabais, douze modèles, clients, PDF, facture avec QR-facture, administration, démo et compte gratuit, mise en route par le registre du commerce, prospects des commerciaux, suivi et relance des offres, parcours d'achat, pages juridiques. Suite de 2275 tests verte au dernier déploiement (07.12).
- Chaque travail vit sur sa branche, rejoint `chantier-voix-offre` après la recette de Xavier, puis `main` par une pull request (règle du 05.12, `docs/DEPLOIEMENT.md`). Au 07.12, `main` contient `c1bcd3a` (pull request n° 8). Validés par Xavier : la page d'accueil (20.11), l'écran « Vos prix » sur iPhone (20.11), le responsive (22.11), le clavier et le zoom de l'iPhone (25.11). Les chantiers encore en recette sont sous « In progress ».
- Production : `dicta.ch`, ouverte le 2026-12-04 sur l'hébergement du test, déployée par `outils/deployer-production.sh` sur l'accord de Xavier à chaque fois (`docs/DEPLOIEMENT.md`, « Production »). Paiement : Payrexx, contrat non signé au 06.12 (Xavier) ; en attendant, parcours d'achat par QR-facture, fermé tant que les réglages `VENTE_*` manquent. XtraDev hors TVA (confirmé par Xavier le 01.12).
- [ ] Mise en production : étapes 1 et 2 faites, contrôles GitHub en place. Le 18.11 : courriels, liens d'accès et mot de passe, droit administrateur, purge écrite et éteinte, alertes, dictée à l'abri (`475ef57`, `PLAN-completer.md`, `REVUE.md`). Le 20.11 : page d'accueil de Dicta validée par Xavier (« je te valide le tout »), connexion en carte sur grand écran, `/decouvrir` (`2091e9b`). Trois pages juridiques publiées sur `dicta.ch` le 07.12 (`docs/plans/2026-11-20_pages-juridiques/`).
- [ ] Formules réglables (`docs/plans/2026-12-07_formules-reglables/`, Origin 685, branche `formules-reglables`) : formules en base, versions datées, changement programmé, formules sur mesure, prix de lancement à reprendre. `SPEC.md` écrite, gate intention ouvert ; passe avant les comptes Équipe.
- [ ] Comptes Équipe (`docs/plans/2026-12-07_comptes-equipe/`, Origin 677, branche `comptes-equipe`) : plusieurs personnes par entreprise, invitation, retrait, fermeture de compte par Xavier. `SPEC.md` écrite, gate intention ouvert ; modèle de compte proposé par Xavier le 07.12 (un compte, `entreprise_id`) à confirmer.
- [ ] Production, dès le site créé par Xavier (02.12) : base, domaine, boîte d'envoi, produit IA et accès SSH dédiés ; support de sauvegarde ; workflow « Mettre en production » à écrire ; neuf essais « À prouver » de `docs/DEPLOIEMENT.md` ; test déployé depuis `main` pour que le commit recetté porte `controles-test-verts` ; fusion de la PR #3 dans `main`, sur accord de Xavier. Au 07.12 : production ouverte le 04.12 (`dicta.ch`), pull requests n° 3 à 8 fusionnées dans `main` ; manquent encore la sauvegarde propre (Origin 668) et le workflow « Mettre en production » (`docs/DEPLOIEMENT.md`).
- [ ] Paiement par Payrexx (Origin 469) : compte ouvert par Xavier le 01.12 ; ensuite lot B de l'administration réécrit pour Payrexx (abonnement, webhook signé, relances, espace client).
- [ ] Site de production.
- reason : à créer par Xavier dans le Manager Infomaniak, prévu le 02.12 ; Claude n'y a aucun accès.
- Résumé à recaler (08.12) : il donne `c1bcd3a` pour le test et la production ; la mémoire du lancement donne `976dc82` en production et `397c437` sur le test au 08.12. Non vérifié par la session du 08.12, qui n'a pas lu la production.
