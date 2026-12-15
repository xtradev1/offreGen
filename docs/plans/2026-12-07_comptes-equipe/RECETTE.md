# Comptes Équipe : recette sur le test

Site : https://easy-offres.xtradev.ch. Branche `comptes-equipe-2` (commit `4a155e9`, refonte et fiche client compris).

## Préalables

- Migrations jouées par `outils/deployer-test.sh` : `Version20261214200001`, `Version20261214210001`,
  `Version20261215080001`.
- Paiement : la page de Payrexx du test, carte de test.
- Deux ou trois adresses de courriel à toi pour les membres (une adresse ne sert qu'à un compte).

## Parcours, au téléphone d'abord

1. **Acheter Équipe** : un compte gratuit, Réglages, Abonnement, les formules. Glisser les cartes, passer à l'année,
   « Choisir Équipe », payer. Attendu : « Abonnement ouvert. 100 offres par mois. », l'encart « Invitez vos collègues ».
2. **Inviter** : Réglages, Équipe, « Inviter une personne ». Essayer l'adresse d'un compte Dicta existant (refus sous
   le champ), puis une adresse libre. Attendu : « Invitée jusqu'au … », « Renvoyer », « Annuler l'invitation ».
3. **Rejoindre** : ouvrir le courriel d'invitation sur un autre téléphone ou un autre navigateur, choisir le mot de
   passe. Attendu : les offres, « Mes offres » sélectionné, pas de Mes prix, Réglages réduits à Courriels et Mot de
   passe.
4. **Dicter en membre** : une dictée. Attendu : l'offre dans « Mes offres » ; chez le titulaire, dans « Toutes », avec
   le prénom du membre ; le courriel « offre prête » arrive au membre, pas au titulaire.
5. **Retirer** : le titulaire retire le membre. Attendu : chez le membre, la page suivante mène à la connexion avec
   « Votre accès à … a été retiré. »
6. **Passer de Solo à Équipe** : un compte Solo payé, Abonnement, « Passer à Équipe ». Attendu : trois lignes (Équipe,
   Solo non utilisé, à payer aujourd'hui), paiement, puis Équipe ouvert ; dans Payrexx, l'abonnement Solo résilié et
   l'Équipe au prix normal pour le prélèvement suivant ; la facture du paiement porte les trois lignes.
7. **Administration** (toi) : fiche du client, Utilisateurs, « Faire titulaire », « Fermer le compte », « Rouvrir ».

## Points non prouvés avant la recette

- Le paiement réel du passage chez Payrexx (montant réduit puis prix normal remis par PUT Subscription).
- Le rattrapage d'un webhook perdu pendant un passage (aucun test automatique).
