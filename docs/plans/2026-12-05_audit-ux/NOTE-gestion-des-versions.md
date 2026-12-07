<!-- Note de Xavier collée dans la conversation le 2026-12-05, mot pour mot, sauf le tiret long de son titre,
remplacé par deux-points (règle du projet). Elle parle d'un « système de
versionnement existant » : il n'existe pas dans l'application, voir SPEC.md, risque 8. -->

# Simplification UX/UI : Gestion des versions des offres

## Objectif

Simplifier la modification des offres dans Dicta en rendant le système de versionnement automatique et transparent pour l'utilisateur.

Dicta s'adresse principalement aux artisans. L'utilisateur souhaite modifier son offre, et non gérer des révisions de documents. La complexité technique doit être prise en charge par l'application.

## 1. Parcours utilisateur standard

- Supprimer la notion de révision A, B, C, etc. de l'interface principale.
- Utiliser simplement le terme « Modifier l'offre ».
- Supprimer la fenêtre de confirmation de création d'une révision.
- Supprimer l'affichage systématique du comparatif des modifications.
- Ne pas demander à l'utilisateur de créer manuellement une nouvelle version.
- Conserver le même numéro d'offre principal.

L'utilisateur doit pouvoir modifier son offre de manière naturelle, qu'elle ait déjà été envoyée ou non.

## 2. Gestion automatique des versions

Conserver le système de versionnement existant en arrière-plan.

**Offre en brouillon :**
- Autoriser les modifications librement.
- Ne pas créer de version définitive à chaque modification ou sauvegarde.

**Offre déjà envoyée :**
- Conserver automatiquement la version envoyée ainsi que son PDF original.
- Créer automatiquement un nouveau brouillon lors de sa modification.
- Permettre à l'utilisateur de modifier, vérifier et valider son offre comme habituellement.
- Enregistrer une nouvelle version définitive lors de son envoi.
- Ne jamais écraser un PDF précédemment envoyé au client.
- Ne jamais déclencher automatiquement un nouvel envoi à la suite d'une modification.

Si une information est nécessaire lors de la modification, privilégier un message discret et non bloquant :

« Votre offre précédente est conservée automatiquement. »

## 3. Options avancées

Déplacer les fonctionnalités liées au versionnement dans une section « Options avancées », accessible depuis les détails de l'offre et fermée par défaut.

Cette section contient :
- L'historique des versions.
- Les dates de création et d'envoi.
- Les références des révisions.
- Les montants des différentes versions.
- La différence de montant entre les versions.
- La consultation et le téléchargement des anciens PDF.
- Le comparatif détaillé des modifications, accessible uniquement à la demande.

Ces fonctionnalités doivent rester disponibles sans encombrer l'interface principale.

## 4. Gestion des statuts

Lorsqu'une offre déjà envoyée est modifiée, distinguer clairement la dernière version envoyée du brouillon en cours.

L'utilisateur doit pouvoir comprendre immédiatement si les dernières modifications ont été transmises au client.

Utiliser des formulations simples, par exemple :

- Brouillon
- Envoyée
- Modifications à envoyer
- Acceptée
- Refusée

Adapter ces statuts au fonctionnement existant, sans multiplier inutilement les états.

Une acceptation du client doit toujours rester associée à la version exacte qu'il a acceptée.

## 5. Exigences UX/UI

- Privilégier la simplicité et la rapidité d'utilisation.
- Réduire le nombre de clics nécessaires.
- Éviter les fenêtres de confirmation non indispensables.
- Éviter le vocabulaire technique dans le parcours standard.
- Respecter le design system actuel de Dicta.
- Garantir une expérience optimale sur mobile et ordinateur.
- Appliquer le principe de divulgation progressive : afficher uniquement les informations nécessaires à l'action en cours et rendre les fonctionnalités avancées accessibles à la demande.

## 6. Exigences techniques

Analyser l'implémentation actuelle avant d'effectuer les modifications.

Réutiliser autant que possible le système de versionnement existant. Il ne s'agit pas de supprimer cette fonctionnalité, mais de la rendre transparente pour l'utilisateur.

Garantir la conservation des données existantes, des anciens PDF, des références, des statuts et de l'historique des envois.

Vérifier également les conséquences sur les relances automatiques, les liens clients et l'acceptation des offres.

Ne pas réécrire inutilement la logique métier existante.

## Résultat attendu

L'artisan ne doit jamais avoir besoin de comprendre le système de révision pour utiliser Dicta.

Son parcours doit se résumer à :

**Modifier → Vérifier → Envoyer**

Dicta s'occupe automatiquement de la conservation des versions et de l'historique.

Les fonctionnalités avancées restent disponibles pour les utilisateurs qui en ont besoin, sans pénaliser l'expérience des autres.
