# Revue : code de parrainage

Revue lourde du 21 décembre 2026 : le diff touche l'argent, les droits et l'isolation entre comptes. Trois relecteurs indépendants sous Opus, en lecture seule, une lentille chacun : argent, sécurité (OWASP), conformité à la SPEC et qualité des tests. Leurs rapports complets sont dans le scratchpad de la session (`revue/argent.md`, `revue/securite.md`, `revue/conformite.md`) ; ce fichier garde les trouvailles et mes verdicts. Chaque trouvaille retenue a été vérifiée dans le code avant d'être retenue. Neuf ont été reproduites par un test rouge avant la correction ; les corrections sans test sont dites dans le tableau.

Bilan, doublons retirés : 3 constats hauts (dont un retrouvé par deux relecteurs), une dizaine de moyens, une quinzaine de bas. 14 retenus et corrigés, 5 à trancher par Xavier, le reste écarté avec sa raison.

## Trouvailles retenues et corrigées

| Trouvaille | Lentille | Gravité | Verdict | Suite |
|---|---|---|---|---|
| Un parrain à l'année ne cumulait pas ses mois : dès qu'un mois était posé, les suivants attendaient l'année d'après (3 filleuls : 385.00 prélevés au lieu de 315.00). Le test du plafond confirmait ses huit filleuls le même jour et masquait le défaut. | argent, conformité | haute | retenu | `DepotParrainages::abonnementAPoser` et `poser`, `Parrainages::poser` : les mois se cumulent jusqu'à six sur le même prélèvement annuel. Test `testUnParrainALAnneeCumuleSesMoisAuFilDeLAnnee`. |
| Parrain en Équipe avec un mois posé qui programme son passage à Solo : prélevé au prix plein de Solo, le mois était marqué pris, la facture affichait un rabais de 40.00 jamais reçu. | argent, conformité | haute | retenu | « Passer à Solo » rend le mois (`Parrainages::rendre`), « Garder Équipe » le repose ; un mois posé n'est pris que par le prélèvement qu'il a réduit (`DepotPayrexx::prendreLesMoisDuParrain`). Deux tests. Le clic lui-même n'est pas joué par un test HTTP. |
| Le paiement d'un passage de Solo à Équipe, quelques jours après le premier, comptait comme « deuxième mois » : parrain payé pendant la garantie du filleul. | argent, conformité | moyenne | retenu | Le deuxième mois est un paiement venu au moins 27 jours après le premier (`Parrainage::SECOND_PAIEMENT_JOURS`). Test `testLePaiementDUnPassageAEquipeNEstPasUnDeuxiemeMois`. |
| Un remboursement ne défaisait jamais une confirmation ; un remboursement en cours n'était pas lu au jour 30. | argent | moyenne | retenu | Un remboursement demandé retient la confirmation ; un filleul remboursé après coup perd sa confirmation tant que le mois n'est pas pris (`defaireApresRemboursement`, appelé par l'écran de remboursement). Test `testUnFilleulRembourseApresCoupNeDonneRien`. Un mois déjà pris reste pris (P9). |
| Un mois posé sur un abonnement arrêté ou remplacé restait bloqué jusqu'à 30 jours ; le parrain qui revenait payait le prix plein alors que sa rubrique annonçait un mois. | argent, conformité | moyenne | retenu | `liberer` rend tout de suite les mois d'un abonnement arrêté, résilié ou remplacé ; la fenêtre d'abonnement les libère avant de calculer. Test `testUnParrainQuiRevientRetrouveSonMois`. |
| « Payer » après un refus remettait le prix normal sur l'abonnement refusé : un essai réduit encore en attente chez Payrexx tombait en « montant faux » (double paiement). Défaut introduit par mon lot 6. | argent | moyenne | retenu | L'abonnement refusé n'est plus touché ; la reprise part de son prix normal, les mois le quittent quand la reprise est payée. Test du lot 6 mis à jour. |
| Le témoin `parrain` contournait le frein : un compte gratuit pouvait essayer des codes sans limite par l'en-tête du témoin et lire le nom d'une entreprise cliente. | sécurité | moyenne | retenu | Le témoin compte comme une saisie : frein, essai compté, puis témoin effacé une fois lu ; saisie fermée, il n'est pas lu. Test `testLeTemoinNeContournePasLeFrein`. Ferme aussi le témoin qui passait d'une personne à l'autre sur un appareil partagé. |
| Le code d'un compte fermé valait encore ; un compte effacé gardait son code, et son parrain lisait toujours son nom. | sécurité | moyenne | retenu | `parCode` ignore un compte fermé ; l'effacement vide `code_parrainage` et `code_recu` ; le parrain lit « Compte supprimé ». Test `testUnCompteFermeOuEffaceNeSeLitPlus`. |
| Une exception du parrainage dans `bin/prelever` arrêtait tous les prélèvements de la minute. | argent, conformité | moyenne | retenu | `try/catch` avec journal autour de la confirmation à l'année. Sans test. |
| La rubrique d'un parrain à l'année annonçait « 8 mois offerts » alors que le prélèvement en porte six. | conformité | moyenne | retenu | Annonce plafonnée à six. Test unitaire. |
| Cas 6, 7, 12 et 16 du tableau chiffré sans test de bout en bout. | conformité | moyenne | retenu | Quatre tests ajoutés (Équipe des deux côtés, parrain lui-même filleul, prélèvement refusé puis payé). Les cas 4, 5 et 9 restent couverts par extension seulement. |
| Pose possible sur un abonnement tenu par Payrexx (anciens abonnements du site de test) : Payrexx aurait prélevé le prix normal. | argent, conformité | basse | retenu | Filtre `payrexx_abonnement_id IS NULL`. Sans test. |
| Les essais refusés de plus de deux jours ne partaient qu'au refus suivant. | sécurité | basse | retenu | Purge par la tâche de chaque minute (`purgerEssais`). |
| Phrase de la maquette validée absente : « Votre mois à moitié prix, grâce à … » ; « Lien copié » sans point. | conformité | basse | retenu | Ajoutées telles que la maquette les écrit. La phrase « grâce à » n'est montrée qu'au mois (seul texte validé) et n'a pas de test. |

## À trancher par Xavier

| Trouvaille | Lentille | Gravité | Verdict | Suite |
|---|---|---|---|---|
| Le code d'un commercial tapé par un inconnu ne s'écrit que dans `parrainage` (nature « commercial »), jamais dans `artisan.apporte_par`, que la commission lit. Aucun écran ne montre ce client au commercial. | conformité | haute | hors périmètre | La commission et le suivi du commercial se codent dans le chat « feuille-commercial » (D-0539). À lui transmettre : l'origine est lisible dans `parrainage`, à lire en plus de `apporte_par`. |
| Cas 16 : après un refus, par « Payer », le parrain paie 39.00 ce jour-là et son mois passe au prélèvement suivant ; la SPEC disait « consommé au paiement ». Par les essais automatiques, le mois reste bien sur l'échéance. | argent, conformité | moyenne | à trancher | Total identique, décalé d'un mois. Suivi par défaut : le comportement du code ; la SPEC est à réécrire si Xavier le garde. |
| Textes d'interface sans validation : « Trop d'essais. Réessayez dans une heure. », « Compte supprimé », les pluriels de la rubrique, la ligne de facture du parrain (« Parrainage, un mois à moitié prix »), la phrase d'un commercial, le courriel du mois acquis (dont le titre « Votre prochain mois est à moitié prix », inexact quand un autre mois est déjà posé), « Qui recommande Dicta » dans l'administration. | conformité | moyenne | à trancher | Listés dans `RECETTE.md`. |
| Un code arrêté n'a plus de geste pour le rouvrir une fois le message « Annuler » parti. | recette visuelle | basse | à trancher | Conforme à la maquette validée ; un bouton « Rouvrir » sur la ligne coûte peu. |
| Le remboursement d'un prélèvement réduit du parrain ne lui rend pas ses mois. | argent | basse | à trancher | P9 dit « un mois acquis reste acquis » ; rien n'est codé. |

## Écartées

| Trouvaille | Lentille | Gravité | Verdict | Suite |
|---|---|---|---|---|
| Un site tiers peut poser son code par le lien ; le premier code reçu gagne pour toujours. | sécurité | basse | écarté | P10 : une seule origine, la première. Le client lit le nom du parrain avant de payer et peut retirer le code. |
| Course entre la lecture du frein et l'écriture d'un essai (jusqu'à 40 requêtes parallèles au lieu de 10). | sécurité | basse | écarté | Sans effet sur un espace de 887 millions de codes ; le frein par adresse reste. |
| Le frein par adresse bloque une adresse partagée, promotions comprises, et repart à zéro à minuit (empreinte du jour). | sécurité | basse | écarté | Seuls les codes refusés comptent ; trente en une heure ne viennent pas d'un usage honnête. Limite écrite ici. |
| `palierFranchi` ne rend que le palier le plus haut (de 9 à 26 filleuls en un jour). | conformité | basse | écarté | Ne peut pas arriver en vrai : une ligne par palier suffit. |
| Code arrêté entre la fenêtre et le paiement : le parrainage naît quand même. | conformité | basse | écarté | P9 : l'arrêt vaut pour les nouveaux filleuls ; celui-ci avait déjà vu son prix. |
| Un filleul à l'année qui arrête son renouvellement sans remboursement est confirmé. | conformité | basse | écarté | Il a payé son année : c'est un client payant (P5). |
| La fin d'une réduction se joue après la transaction du webhook : un processus tué entre les deux laisse un second prélèvement réduit. | argent | basse | hors périmètre | Mécanique d'avant ce chantier (codes de promotion compris). À reprendre dans un chantier des prélèvements. |
| `liberer` peut remettre le prix normal pendant un essai sur une carte neuve, 30 jours après l'échéance. | argent | basse | écarté | Deux événements rares à la même minute ; le pire cas est un paiement à rapprocher à la main. |
| Clé étrangère absente sur `abonnement.parrain_id`. | sécurité | basse | écarté | Sans effet : la lecture passe par une jointure. |
| Écarts de forme entre `PLAN.md` et le code (signatures, fichier de test). | conformité | basse | écarté | Le plan est un document de travail ; le code et ses tests font foi. |

## Ce que les relecteurs ont vérifié et tenu pour sûr

- Les montants des tableaux 4.1 et 4.3 au centime ; la ligne de rabais de la facture vaut toujours le rabais réel.
- Un mois ne se prend pas deux fois (webhook rejoué ou doublé, `bin/prelever` lancé deux fois).
- La pose ne change jamais le montant d'un prélèvement déjà parti.
- Un seul code par abonnement ; un filleul n'a qu'un parrain ; son propre code est refusé.
- Les routes neuves refusent le membre d'une Équipe, la démonstration, le commercial et le visiteur sans session ; tout le SQL est paramétré ; les sorties sont échappées ; chaque formulaire porte son jeton ; le lien `/p/CODE` répond de la même façon que le code existe ou non.

## Ce que personne n'a vérifié

- L'adresse du client derrière le mandataire de l'hébergeur : si PHP reçoit celle du mandataire, le frein par adresse (et les limites de connexion d'avant ce chantier) vaut pour tout le monde à la fois.
- L'absence d'abonnements tenus par Payrexx en production.
- L'ordre exact, au passage de Solo à Équipe, entre l'annulation de l'ancien Solo et la pose des mois.
