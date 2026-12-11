# RECETTE : suivi des affiches par code QR

Sur le test (https://easy-offres.xtradev.ch, commit 7599832), à la main, avec ton iPhone. Les codes d'un lot du test mènent au test : ces affiches-là ne servent qu'à la recette.

## Préalables

- Le test sert `test-affiches` à 7599832 (registre D-0288) ; migration `Version20261211100001` jouée (journal du déploiement).
- Ton compte administrateur du test, connecté sur l'iPhone dans Safari.
- Un second téléphone, ou Safari en navigation privée (non connecté), pour jouer le visiteur.

## Parcours

1. **Préparer.** Plus, Affiches, « Préparer des affiches » : 2, A4, « Préparer le PDF ». « Télécharger le PDF » : deux pages, l'affiche validée, un code différent sur chacune. Imprime une page, ou affiche-la sur l'écran de l'ordinateur.
2. **Remettre.** Appareil photo de l'iPhone sur le code : l'écran « Affiche XXXXX » s'ouvre. « Nouveau lieu », un nom et une localité, « Remettre ici » : « Remise à … » avec « Annuler ». Touche « Annuler » : l'affiche n'a plus de lieu. Remets-la.
3. **Visiter.** Avec le second téléphone (non connecté), scanne le même code : la page de vente s'ouvre, l'adresse ne garde pas de jeton. Lance l'essai, dicte, choisis le métier, donne un courriel.
4. **Lire.** Plus, Affiches : la ligne du lieu compte 1 scan, 1 essai, 1 courriel. Ouvre le lieu : le parcours, avec ton courriel ; ouvre-le : chaque étape et son heure.
5. **Distance.** Une épreuve imprimée en A4, puis en A3 : jusqu'où l'appareil photo lit le code, au comptoir.

## Ce qui n'a pas pu être vérifié par Claude

- L'appareil photo d'un vrai iPhone et d'un Android sur le code en capitales (`HTTPS://…/A/XXXXX`).
- Le compte créé par le lien du courriel, puis la première offre et l'abonnement, sur le test (prouvés par les tests automatiques seulement).
