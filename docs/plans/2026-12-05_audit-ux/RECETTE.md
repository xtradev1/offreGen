# Recette du lot 1 : versions automatiques de l'offre, envoi sur PC

Pour Xavier, sur le site de test, avec le compte inventé ci-dessous. Chaque parcours tient en quelques gestes ; à droite de chaque geste, ce que tu dois voir. Un écart, même petit : note le numéro du geste.

## Compte

- Site de test : `https://easy-offres.xtradev.ch`, version `9f8a4ac` déployée le 2026-12-05, sonde verte.
- Compte inventé : `audit-versions@exemple.ch` (démonstration Peintre, « Peinture Essai Sarl », entreprise et TVA remplies, accueil passé). Mot de passe : donné à Xavier dans la conversation, gardé dans `~/.offregen-test-audit-versions-compte` (WSL), jamais dans le dépôt.
- Le compte porte deux offres d'exemple (270 et 271), jamais envoyées. Les montants de ce document sont des exemples : lis les tiens.

## A. Sur l'iPhone : envoyer, modifier, renvoyer

| # | Geste | Tu dois voir |
|---|---|---|
| A1 | Ouvre l'offre, touche « Générer l'offre » | Le PDF, et en bas le bouton « Partager le PDF » |
| A2 | Touche « Partager le PDF », choisis Mail ou Messages, envoie-toi le PDF | Retour dans Dicta : « Envoi noté », bouton « Retour aux offres » |
| A3 | « Modifier », change le prix d'une ligne | Bandeau jaune « Modifications à envoyer. Votre offre précédente est conservée automatiquement. » ; pastille « Modifications à envoyer » ; le bouton du bas dit « Générer l'offre » |
| A4 | Remets l'ancien prix | Le bandeau part, la pastille redit « Envoyée le … », le bouton redit « Facturer » |
| A5 | Change-le de nouveau, ouvre l'onglet « Suivi » | « Votre client a l'offre du … », le montant de l'offre qu'il a reçue, et « Renvoyer l'offre » |
| A6 | Onglet « Offre », « Générer l'offre » | Le nouveau PDF, au nouveau total, avec sous son titre « Mise à jour du … Remplace la version précédente. » ; la phrase « Ce PDF contient vos modifications. » |
| A7 | « Partager le PDF », envoie-le-toi | Deux PDF dans ta messagerie : le premier à l'ancien total, sans mention, nommé `Offre-N.pdf` ; le second au nouveau total, avec la mention, nommé `Offre-N-B.pdf` |

## B. Sur le PC : télécharger, marquer envoyée

| # | Geste | Tu dois voir |
|---|---|---|
| B1 | Ouvre l'offre, change une quantité, « Générer l'offre » | Le PDF, et le bouton « Télécharger le PDF » (jamais la fenêtre de partage de Windows) |
| B2 | Clique « Télécharger le PDF » | Le fichier de l'offre dans tes téléchargements (`Offre-N.pdf`, ou `Offre-N-B.pdf` si elle était déjà sortie) ; au-dessus des boutons, « PDF téléchargé. Une fois l'offre envoyée à votre client, marquez-la » ; le bouton « Marquer comme envoyée » |
| B3 | Retourne à « Mes offres » sans marquer | L'offre n'est pas dans « En attente » : elle n'est pas notée envoyée |
| B4 | Rouvre l'offre, onglet « Suivi » | « PDF téléchargé le …, pas encore marquée envoyée », et le bouton « Marquer comme envoyée » |
| B5 | Clique « Marquer comme envoyée » | « Envoyée le … », rappel dans 7 jours |

## C. Options avancées

| # | Geste | Tu dois voir |
|---|---|---|
| C1 | Onglet « Suivi » d'une offre envoyée deux fois | Sous les boutons, « Options avancées », fermées, avec « 2 versions, anciens PDF, historique » |
| C2 | Ouvre « Options avancées » | Chaque version : son nom, sa référence (1, 1-B), son montant, l'écart avec la précédente, sa date |
| C3 | « Ce qui a changé » | Une fenêtre : une carte par produit, l'ancienne valeur barrée, une flèche, la nouvelle en gras ; le total avant et après |
| C4 | « Voir le PDF » de l'ancienne version | Le premier PDF, intact ; « Télécharger », « Reprendre cette version », « Retour à l'offre » |
| C5 | « Reprendre cette version » | L'offre a retrouvé ses anciens prix, et dit « Modifications à envoyer » ; les deux PDF gardés sont toujours là |

## D. Acceptée

| # | Geste | Tu dois voir |
|---|---|---|
| D1 | Sur une offre envoyée, change un prix sans la renvoyer, puis « Suivi », « Acceptée » | « Offre acceptée. », aucune fenêtre ; dans « Options avancées », l'historique dit « Acceptée, réf. …, CHF … » au nouveau montant, et une « Version acceptée » de plus |
| D2 | Touche un prix de cette offre | La fenêtre « Offre acceptée, verrouillée » |

## E. Réglages

| # | Geste | Tu dois voir |
|---|---|---|
| E1 | Dans « Réglages », « TVA et arrondi », passe à 8,1 % | Une offre déjà sortie garde son total ; une offre jamais sortie prend la TVA |

## Ce que je n'ai pas pu vérifier

- Le partage réel d'un iPhone (Mail, Messages, WhatsApp) : dans ma recette, le partage est simulé et aboutit toujours.
- Safari : ma recette tourne sur Chromium.
- « Renvoyer l'offre » du panneau « Suivi » sur un PC dont le navigateur sait partager : il ouvre peut-être la fenêtre de partage de Windows. Ce bouton existait avant le lot et je ne l'ai pas changé.
