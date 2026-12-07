# Formules réglables dans l'administration : spécification

Origin : projet 44, tâche 685. Demande de Xavier du 2026-12-07, née du chantier des comptes Équipe (tâche 677) :
« j'aimerais que l'application soit quand même prévue pour que je puisse mettre 20 personnes si je veux, dans une
équipe […] par défaut, le produit, ce soit 3. Mais si demain, je veux le mettre à 5 pour l'équipe, je peux le faire en
3 clics », puis « il faut que ces changements ne soient pas faciles tout de suite, il faut mettre en place un système
de réservation » (précisé : changement programmé). Branche à part, à la demande de Xavier.

## Problème

Constaté dans le dépôt le 2026-12-07 :

- Les formules sont une constante : `Abonnement::FORMULES` (`src/Compte/Abonnement.php`), prix au mois, à l'année,
  prix plein, offres par mois (Solo seulement). `Abonnement::EN_LIGNE = ['solo']`.
- Elle est lue par la page des formules (`FormulesControleur`, dont `remise()` pour le prix de lancement), la fenêtre
  d'abonnement (`AbonnementControleur:218`), `OffreControleur:92`, le droit de dicter (`Abonnement::offres`) et le
  montant facturé (`Abonnement::montant`).
- Chaque demande d'abonnement garde déjà son montant (`abonnement.montant_centimes`) et la clé de sa formule.
- Aucune notion de places. Changer un prix ou un quota demande un déploiement.

## Utilisateurs

| Qui | Ce qu'il fait |
|---|---|
| Xavier (administrateur) | Voit les formules, programme un changement, l'annule avant sa date, crée une formule sur mesure et l'attribue à un client. |
| Client | Voit les formules publiques en vigueur sur la page des formules ; son abonnement suit sa formule. |

## Périmètre

1. **Formules en base.** Une formule : clé, nom, publique ou sur mesure, active ou non. Ses valeurs vivent dans des
   versions datées : prix au mois, à l'année, prix plein, offres par mois, places, et la date dès laquelle la version
   vaut. Le code lit la version en vigueur au jour de la lecture ; aucun plafond de places dans le code.
2. **Reprise.** La migration crée Solo (1 place, 20 offres) et Équipe (3 places, 100 offres) avec les prix actuels,
   en vigueur dès aujourd'hui. Les abonnements existants pointent déjà sur `solo` : rien ne change pour eux. La
   constante disparaît ; écrans, courriels et calculs passent par la table.
3. **Changement programmé.** Sur l'écran des formules, Xavier ouvre une formule, change les valeurs et choisit une
   date d'effet, au plus tôt le lendemain. Le changement reste « programmé », visible avec sa date, annulable jusqu'à
   la veille. Il s'applique seul à minuit (heure de Zurich), sans tâche planifiée : la lecture prend la version en
   vigueur.
4. **Effet sur les abonnés.** Places et offres d'une nouvelle version valent pour tous les abonnés de la formule dès
   sa date. Un prix changé vaut pour les demandes faites dès sa date ; une demande déjà faite garde son montant.
5. **Places en baisse.** Une baisse de places sous le nombre de personnes d'un client est refusée à l'enregistrement,
   avec la liste des clients concernés.
6. **Formule sur mesure.** Xavier la crée (nom et valeurs) ; la création vaut tout de suite, elle ne touche personne.
   Elle ne s'affiche pas sur la page des formules. Xavier l'attribue depuis la fiche d'un client, ce qui crée la
   demande d'abonnement et sa QR-facture comme un achat.
7. **Formule retirée.** Une formule publique désactivée disparaît de la page des formules et reste valable pour ses
   abonnés jusqu'à la fin de leur période.
8. **Trace.** Chaque version garde qui l'a programmée et quand ; l'écran montre l'historique d'une formule.

## Hors périmètre

- Les comptes à plusieurs personnes : chantier des comptes Équipe (677), qui lira les places de cette table.
- Prévenir les clients d'un changement de prix par courriel : Xavier le fait lui-même.
- Une page de paiement en libre service pour une formule sur mesure.
- Payrexx et le renouvellement automatique (Origin 469).

## Critères de succès

- Après la migration, la page des formules, la fenêtre d'abonnement, le quota de 20 offres et les montants facturés
  sont identiques à aujourd'hui ; la suite complète reste verte.
- Xavier programme Équipe à 5 places pour demain : aujourd'hui rien ne change, demain la formule a 5 places.
- Xavier programme un prix, puis l'annule : rien ne change à la date prévue.
- Un prix programmé pour le 1er du mois : une demande du 31 paie l'ancien prix, une demande du 1er le nouveau.
- Une formule sur mesure attribuée à un client crée sa QR-facture ; elle n'apparaît pas sur la page des formules.
- Les écrans des formules sont réservés à l'administrateur (`IsolationRoutesTest`) ; un modérateur ou un commercial
  reçoit 404.

## Contraintes

- `CODING_RULES.md` ; profil `.claude/atoz-profile.md` ; montants en centimes ; dates à minuit de Zurich comme
  `Abonnement::periode`.
- Migration additive, jouable en production sans arrêt.
- Maquette cliquable de l'écran d'administration avant le code (changement de parcours).

## Risques et points à trancher

1. **Prix de lancement.** La pastille « -20 % » se calcule sur le prix plein. Une version qui change le prix change la
   pastille à sa date. Proposé : c'est voulu, la pastille suit le prix en vigueur.
2. **Abonnés en cours de période quand les places baissent** : couvert par le refus du point 5 ; aucun retrait
   automatique de personne.
