# ETAT : suites de l'audit d'ergonomie du 5 décembre 2026

Chantier ouvert le 2026-12-05. Branche `audit-ux`, copie de travail `~/offreGen-audit-ux` (WSL). Aucun code : la spécification seule.

## Où on en est

- `SPEC.md` écrite le 05.12, en trois lots ; les sept points à trancher ont reçu « oui » le même jour (point 1 : sans fenêtre). `PLAN-lot1.md` écrit le 05.12 : onze lots, 54 heures (estimation de Claude), à valider par Xavier.
- Référence visuelle : `PROTOTYPE-cliquable.html` et `PROTOTYPE-cliquable-app/` de ce dossier, copiés de la copie SynologyDrive (`docs/audits/2026-12-05-easy-offres/`, non suivie par git). Dans chaque parcours, la variante « Proposé » fait foi ; « Révision à la main » (parcours 1) est une version écartée, gardée pour comparer.
- L'audit lui-même (`rapport.html`, 42 captures) et la planche `MAQUETTE-avant-apres.html` restent dans la copie SynologyDrive. La planche est périmée : elle montre encore des textes que Xavier a retirés.
- Prochain pas : accord de Xavier sur le plan du lot 1, puis le lot 0 (quatre lectures) et le code dans cette copie.

## Suivi Origin

- Projet 44 (offreGen). Aucune tâche pour ce chantier : la question a été posée quatre fois à Xavier le 05.12, sans réponse. Conversation rattachée au projet seul.
- Tâche 676 « Courriels : choisir de quoi être prévenu et à quel rythme être relancé », 6 h (estimation de Claude), créée le 05.12 : hors de ce chantier.

## Mots de Xavier

Collés tels quels (dictée et réponses copiées du prototype, 2026-12-05).

- Sur la planche : « j'aimerais bien, dans l'interface, pouvoir cliquer les deux interfaces et voir la différence, même si c'est que du simulé ».
- Sur « Chaque changement est enregistré aussitôt » : il n'en voit pas la plus-value, à retirer partout.
- Sur les réglages : « ta proposition, je la trouve vraiment mieux. C'est bien, les séparer, c'est clair ».
- Sur le client : cliquer la carte du client menait au PDF, « une erreur de ta part ».
- Sur les questions sous une ligne : une seule ligne, « je ne veux pas un gros bouton, juste un bouton fin », toujours deux choix, « le 2, c'est bien ».
- Deuxième tour : « Vérifier dans l'offre, sans écran de relecture : À discuter (que fais le bouton changer ? sinon c'est bien) » ; « Premier client et « Partager le PDF » : Valider (je dois cliquer 2 fois pour enregistrer sinon top) » ; « Réglages : états, groupes, courriels : Valider (il faut juste vérifier que l'iban est valide et c'est bon) ».
- Troisième tour : « Envoi sur PC, suivi, révision : Valider (super propose une version avec regourpement par produit) ».
- Quatrième tour : la note `NOTE-gestion-des-versions.md`, collée en entier.
- Cinquième tour : « Envoi sur PC : versions automatiques : Valider » ; « Vérifier dans l'offre, sans écran de relecture : Valider » ; « Mise en route : entreprise, modèle, première offre : Valider (il faut que sur mobile ont puisse swipe sinon tip top) » ; « Premier client et « Partager le PDF » : Valider » ; « Mes offres vides sur PC : Sans doublon » ; « Réglages : états, groupes, courriels : Valider » ; « c'est tip top avec une remarques ».
- Puis : « oui écris la spécification ».
- Sur les sept points de la SPEC : « oui pour les sept points, écris le plan du lot 1 ». Point 1 : « pas besoin, on par du principe que c'est la dernière version qui est accepté meme si elle a pas été considéré comme envoyé car les gens peuvent discuter et valier au téléphone. et si maintenant on facture, le client peut changer l'offre l'augementer et facturer plus cher si y'a eu un imprévu. Ce n'est pas le job de l'application de fliquer les utilisateurs juste de mettre a disposition, ça doit rester simple. » Point 2 : « pas sur d'avoir comrpis explique mieux. » Points 3, 4 : « ok ». Point 5 : « ça veut dire quoi ». Point 6 : « oui ». Point 7 : « c'est revenir a une ancienne version ? »

## Constats du code (05.12, `origin/chantier-voix-offre` à `1330a7a`)

- `Offre\PdfGarde` : cache du dernier PDF d'une offre, clé par empreinte du HTML et de la version du code ; aucun PDF envoyé n'est gardé.
- `SuiviOffre::etat` : « À renvoyer » quand `modifiee_le > envoyee_le` ; `DepotOffres` avance `modifiee_le` à chaque écriture.
- `DepotSuiviOffres::acceptee` et `SuiviOffreControleur::verrouiller` : l'offre acceptée refuse toute écriture.
- `OffreControleur::envoyee` : noté après un partage abouti ; « sans partage possible, le PDF se télécharge et rien n'est noté ».
- `Totaux::calculer` reçoit la TVA et l'arrondi du compte : un changement de réglage change les offres existantes.
- `Compte\Iban::lire` contrôle déjà l'IBAN (CH ou LI, 21 caractères, modulo 97).
- Aucune route publique pour le client d'une offre ; l'acceptation en ligne est hors périmètre du suivi.
- Non vérifié : l'existence d'un lien « nom dicté vers produit » en base ; le texte montré quand `Iban::lire` refuse.

## Journal

Append-only. Une ligne datée par événement. On ajoute, on ne réécrit pas.

- 2026-12-05 : audit lu, planche avant / après de 16 propositions (copie SynologyDrive).
- 2026-12-05 : prototype cliquable, six parcours, deux versions par parcours ; cinq tours de retours de Xavier.
- 2026-12-05 : note de Xavier sur les versions ; parcours 1 refait en versions automatiques ; les six parcours validés.
- 2026-12-05 : `SPEC.md` écrite après lecture du code du suivi, du PDF et de la relecture. Branche `audit-ux` créée.
- 2026-12-05 : réponses de Xavier aux sept points ; point 18 de la SPEC réécrit (acceptation sans fenêtre). `PLAN-lot1.md` écrit.
