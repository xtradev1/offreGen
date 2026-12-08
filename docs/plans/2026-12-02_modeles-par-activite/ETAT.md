---
chantier: Modèles d'offre par activité
slug: 2026-12-02_modeles-par-activite
phase: 3
statut: gate_ouvert
gate_attendu: visuel
profil: .claude/atoz-profile.md
---

## Suivi Origin

- Projet 44 (offreGen). Aucune tâche créée : question posée à Xavier le 2026-12-02. Conversation rattachée au projet seul.

## Prochaine action

Appliquer les réponses de Xavier aux trois maquettes, puis écrire le plan : traitement du logo à l'envoi (rognage, refus du logo clair), boîtes par forme dans `document.css`, pluriel des unités, exemple du peintre ; essai par dompdf avec de vrais fichiers avant tout « c'est fait ».

## En attente de toi

- `MAQUETTE-logos.html` (reprise) : valider les six feuilles corrigées (logos 2, 4, 5, 6, 8, 9) ; le logo 10 est sans réponse. Les règles du logo sont réglées : D-0073 à D-0077 du registre.
- `MAQUETTE-avis-prestations.html` : 15 décisions (six feuilles, neuf décisions transverses). Ses quatre décisions « Logo » sont remplacées par celles de `MAQUETTE-logos.html`. « Première ligne » (Proposition) : à redemander à la lectrice.
- `MAQUETTE-modeles-activites.html` : 30 décisions (principe, tri des douze actuels, douze nouveaux modèles, Q1 à Q5).
- Faut-il créer la tâche Origin de ce chantier ? (question du 2026-12-02)
- Page d'avis du 03.12 : un artefact claude.ai, contraire à la règle écrite le 04.12. La retirer ou la garder ?
- Depuis le 2026-12-08 le dossier est commité sur la branche `modeles-par-activite` (règle des branches du 05.12), créée sur `97a8dd2`.

## Journal

- 2026-12-02 : demande de Xavier : rester à douze modèles ; ranger les douze actuels en deux groupes (artisanat et bâtiment, généraux) ; viser six généraux et six propres au métier ; dessiner des offres pour l'informatique, les prestations et l'extérieur ; maquette. Phase 1 (SPEC) sautée : il a demandé la maquette d'emblée, comme le 2026-11-19. Phase 2 sautée : un seul chantier.
- 2026-12-02 : lecture de la demande retenue par Claude : chaque compte voit douze modèles, six communs et six de son activité (`Compte\Activite` : bâtiment, extérieur, prestations), soit vingt-quatre gabarits dont douze nouveaux. À confirmer par la décision « Principe » de la maquette.
- 2026-12-02 : tri proposé. Communs : Sobre, Lettre, Bandeau, Moderne, Latéral, Épuré. Bâtiment : Chantier, Récapitulatif, Marge (par la structure), Technique, Enseigne, Atelier (par le ton).
- 2026-12-02 : douze feuilles dessinées (`MAQUETTE-modeles-activites-src/feuilles.js`), cinq offres inventées aux lignes et aux prix de `Catalogue\CatalogueFictif`. Prestations : Proposition, Étapes, Régie, Abonnement, Forfait, Articles. Extérieur : Jardin, Terrain, Zones, Plan, Carnet, Saison. Forfait reprend la structure d'« En bloc », écarté le 2026-11-19 pour le bâtiment : dit dans la maquette.
- 2026-12-02 : copie de travail `~/offreGen-activites` créée sur 7f84102, tête de `origin/chantier-voix-offre`. Rien de commité.
- 2026-12-04 : avis d'Aliette (conseil) sur les six communs et les six Prestations : 4 « je l'enverrais », 6 « avec retouches », 2 « pas pour moi » (Régie, Lettre), son choix : Forfait. Trois défauts réels relevés : unités sans pluriel (« 2 forfait », aussi dans `_blocs.html.twig`), durée de six semaines sous un abonnement de douze mois, exemple du peintre incohérent (« Peinture de finition » non comprise, `Activite.php`). Planche avant / après des six Prestations : `MAQUETTE-avis-prestations.html`, 15 décisions ouvertes. Rien de changé dans l'application.
- 2026-12-04 : demande de Xavier : que le logo du compte s'intègre bien à la feuille. Constat lu dans le code : une seule boîte de 250 x 50 px (`document.css`), logo aplati sur blanc (`TraitementLogo`). Section « Logo » ajoutée à `MAQUETTE-avis-prestations.html` : cinq logos inventés (large, carré, en hauteur, avec marges, blanc sur transparent), règle actuelle reproduite contre règle proposée (boîte selon la forme, marges rognées, logo clair refusé ou posé sur la couleur). 4 décisions de plus, 19 en tout. Sans preuve : un vrai fichier dans l'application, dompdf, Bandeau et Latéral.
- 2026-12-04 : à la demande de Xavier, `MAQUETTE-logos.html` : dix logos inventés dans quatre gabarits reproduits (en-tête courant, Bandeau, Latéral, Atelier), règle actuelle contre règle proposée, 16 réponses. Relevé (`MAQUETTE-logos-src/logos10-releve.json`) : 80 en-têtes, adresse du client à 182 et 446 px partout, aucun logo hors cadre. Constats : Atelier ne peut pas agrandir un logo carré sans déplacer la ligne des coordonnées ; un logo très large tombe à 19 px de haut dans Latéral ; le logo clair posé sur la couleur est lourd dans Bandeau et Latéral.

## Décisions

| Date | Décision | Raison |
|---|---|---|
| 2026-12-02 | Les feuilles sont générées dans le scratchpad de la session, les polices de `public/fonts` copiées à côté : `feuilles.js` attend un dossier `fonts/` voisin de `feuilles/` et de `img/`. | Chromium de Windows et chemins de WSL : plus simple à contrôler sur place. |
| 2026-12-02 | L'adresse du client est posée en position absolue dans les feuilles de la maquette. | Maquette seulement : le gabarit la remettra dans le flux, comme les douze actuels. |
| 2026-12-02 | Les six communs sont montrés avec les images de `public/img/modeles/grand` (offre du peintre), sans nouveau rendu. | Leur dessin ne change pas ; les mots de l'activité y sont déjà (`Activite::mots`). |
| 2026-12-04 | Logo : boîte selon la forme (très large 300 x 50, large 250 x 50, intermédiaire 190 x 64, carré ou en hauteur 114 x 76 ; Latéral 170 x 70, 170 x 90, 120 x 110 ; Atelier reste à 50 px de haut). | Réponses de Xavier à `MAQUETTE-logos.html` : « Valider », « Laisser à 50 px ». |
| 2026-12-04 | Logo : marges blanches rognées à l'envoi. | Xavier : « Valider ». |
| 2026-12-04 | Logo clair sur fond transparent : refusé à l'envoi avec un message ; le compte reste sans logo. | Xavier : « Refuser avec un message ». |
| 2026-12-04 | Logo plus bas que 50 px : centré dans cette hauteur, par une marge intérieure (une marge extérieure fusionne et déplace l'adresse, constaté sur Atelier). Dans Latéral : logo plus étroit que la carte centré. | Commentaires de Xavier sur les logos 2, 4, 5 et 9 ; étendu par Claude aux logos 6 et 8, à valider. |
| 2026-12-04 | Couleur du compte tirée d'un logo sombre : rien ne change. Conseiller un gabarit selon la forme du logo : à creuser, hors de ce chantier. | Xavier : « Laisser », « À creuser ». |

## Artefacts

| Chemin | Phase | État |
|---|---|---|
| `MAQUETTE-modeles-activites.html` | 3 | gate visuel ouvert |
| `MAQUETTE-modeles-activites-img/` | 3 | 12 feuilles nouvelles, 12 images des modèles actuels |
| `MAQUETTE-modeles-activites-src/` | 3 | `feuilles.js`, `page.js`, `parcours.js` |
| `MAQUETTE-avis-prestations.html`, `-img/`, `-src/feuilles-apres.js` | 3 | gate visuel ouvert (04.12) : six feuilles TIENT (bas 1000 à 1046 sur 1053), check.js 1440 et 390, 12 images, 0 cassée |

## Preuves

### Phase 3

```
feuilles.js : 12 feuilles TIENT ; bas de 894 a 1047 px pour une limite de 1053 ; adresse 182,446 dans les douze ; bord droit max 730/730 ; 104 a 158 elements lus par feuille
check.js : bureau largeur 1440/1440, telephone 390/390, images 60, cassees 0, kit oui
parcours.js : PC et telephone, quatre vues de 12 modeles (12, puis 6 + 6 trois fois), reponse et commentaire relus dans le recapitulatif (32 lignes), aucune erreur JS
ouvre.js : depuis file://wsl.localhost/..., 60 images chargees sur 61 (la 61e est la visionneuse vide), 73 boutons de reponse
grep -cP des tirets longs (WSL) : 0 dans le html et les trois scripts
```

Sans preuve : le rendu par dompdf, une offre longue, une facture avec sa section QR, un logo réel, une couleur claire, l'avis d'un prestataire ou d'un paysagiste.
