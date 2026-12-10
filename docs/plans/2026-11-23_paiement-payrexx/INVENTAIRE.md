# Paiement par Payrexx : inventaire au 9 décembre 2026

Demandé par Xavier le 09.12 : ce qui marche, ce qui a été corrigé, ce qui reste à tester, ce qui manque pour que ce soit
simple et bien fait. Site de test : `2a65614` (branches `test-payrexx` et `accueil-blocs` assemblées).

Trois niveaux de preuve, à ne pas confondre :

- **Vu en vrai** : passé par Payrexx en mode test, relevé dans la base du test (`payrexx_evenement`) ou à l'écran par Xavier.
- **Tests seuls** : codé, couvert par les tests automatiques (suite : 2409 verts le 09.12), jamais passé par Payrexx.
- **Pas fait** : ni codé, ni décidé.

## 1. Vu en vrai, fonctionne

| Fonction | Preuve |
|---|---|
| S'abonner au mois, carte acceptée | 6 paiements ouverts du 08.12 au 09.12 ; dernier : compte 92, 44 francs |
| S'abonner à l'année | DICTA-2026-0014, 468 francs, le 08.12 |
| Première carte refusée : rien ne s'ouvre, rien n'est prélevé | DICTA-2026-0013, le 08.12 ; le compte a pu payer ensuite |
| Retour dans Dicta, dictée ouverte à la confirmation | chaque paiement ; 20 offres au compteur |
| Paiement dont le webhook se perd : rattrapé par l'API | essai du webhook coupé, compte 3, le 08.12 |
| Renouvellement automatique | 3 prélèvements le 09.12 à 01 h 45, compteurs revenus à 20 |
| Arrêter le renouvellement, résiliation chez Payrexx | comptes 99 et 116 : statut « cancelled », accès gardé jusqu'à la fin payée |
| Récapitulatif du matin à Xavier | reçu le 09.12 à 07 h 05 |
| Webhook d'un autre site ou de l'essai : ignoré | 1 cas le 09.12 (bouton de test de Payrexx) |
| Date de fin égale à celle de Payrexx | compte 92 : 9 janvier des deux côtés |

## 2. Corrigé pendant les essais, en ligne sur le test

| Défaut | Correction | Preuve |
|---|---|---|
| Webhook en JSON refusé (413) | accepté | paiements du 08.12 |
| Un second paiement possible quand le webhook se perd | Dicta questionne Payrexx avant toute nouvelle page | essai du 08.12, 10 tests |
| « Fermer la dictée » ne coupait qu'après les offres gratuites | coupe tout de suite (D-0100) | lu sur le serveur, compte 118 |
| Liste des comptes : « Compte gratuit » pour un abonné | étiquette « Abonné » | test automatique ; à revoir à l'écran |
| Fiche : un premier paiement refusé illisible, « u00a0 » affiché | « Premier paiement refusé le…, rien de prélevé » | test automatique ; à revoir à l'écran |
| Journal des webhooks vidé à chaque déploiement | rangé dans le dossier partagé | relu après 4 déploiements |
| Fins de mois : dates de Dicta et de Payrexx pouvaient s'écarter | la période suit Payrexx, retour au jour du premier paiement, alerte au-delà de 3 jours (D-0177) | tests seuls (31 janvier, 29 février, changement d'année) |
| Site de test écrasé deux fois par l'autre chat | branches réassemblées et redéployées | `/sante` : `2a65614` |

## 3. Codé, jamais passé par Payrexx (à tester)

| Fonction | Pourquoi pas encore | Comment le tester |
|---|---|---|
| Prélèvement refusé au renouvellement (Solo bloqué, ruban, fenêtre) | il faut une carte qui passe puis qui échoue | changer la carte d'un abonnement au jour pour 4000 0000 0000 0002 : demande le lien « Gérer l'abonnement » |
| Courriels d'alerte à Xavier (7 sortes, plus « date ») | aucune alerte ne s'est déclenchée | prévu cette nuit : voir « À savoir » |
| Sans nouvelle 24 h après l'échéance : question à Payrexx, alerte | aucun cas | couper le webhook une nuit sur un abonnement au jour |
| « Ouvrir la dictée jusqu'au », « Payrexx en panne » | gestes d'administration non essayés | deux clics dans l'administration du test |
| Abandon de la page de paiement (fermer sans payer) | pas relevé | ouvrir la page, revenir en arrière |
| TWINT, premier paiement puis renouvellement | pas essayé | un abonnement au jour payé par TWINT (toujours accepté en test) |
| Page de paiement sur iPhone, Apple Pay | pas essayé | un abonnement depuis l'iPhone |
| Remboursement (garantie de 30 jours) : effet sur l'accès | pas essayé | rembourser un paiement de test dans Payrexx, lire ce que Dicta reçoit |
| Formulaire « sur mesure » | essai réel non relevé | l'envoyer une fois depuis le test |
| Liste « Ouvrir Payrexx en production » (`docs/DEPLOIEMENT.md`) | jamais jouée | le jour de l'ouverture |
| Délai de 2 jours et 10 % d'offres d'Équipe | Équipe ne se vend pas en ligne | avec les comptes Équipe |

## 4. Ne marche pas, ou manque

| Sujet | État | Proposition |
|---|---|---|
| **Changer de carte** (D-0029) | Payrexx ne donne aucun lien par l'API ; Dicta affiche une phrase qui renvoie à un courriel que personne n'a reçu | voir « Le plus simple », point 1 |
| **Courriels au client** (D-0083, D-0026) | Dicta n'en envoie aucun : ni « abonnement ouvert », ni « paiement refusé », ni « renouvellement arrêté » | trois courriels courts, envoyés par Dicta |
| Courriels de Payrexx (reçu, « Gérer l'abonnement ») | rien reçu en test | ajouter l'adresse dans Payrexx : Settings, Notifications, Test Transactions (ESSAI.md, étape 5), puis refaire un paiement |
| Webhook au format « Normal » | signature refusée, cause non trouvée (doc muette) | le supprimer, garder le JSON |
| Codes de réduction de Payrexx | n'apparaissent pas sur une page créée par l'API (essais de Xavier, 08.12) | voir « Le plus simple », point 3 |
| Prix réduit au départ (22 puis 44, D-0082) | pas codé ; seule voie : changer le montant de l'abonnement après le premier paiement, jamais essayé (ESSAI C5) | essai C5 d'abord |
| Prix de lancement pour les 50 premiers (D-0007) | un interrupteur dans le code (`FormulesControleur::PRIX_DE_LANCEMENT`), à éteindre à la main au 50e abonné ; personne ne compte les 50 | le chantier des formules réglables en fait un clic (D-0051) ; le récapitulatif du matin peut dire « abonné n° 37 sur 50 » |
| Changement de formule avec prorata (D-0049) | pas codé, attend les comptes Équipe | chantier des comptes Équipe |
| Reçu valable comme quittance (R4) | contenu du courriel de Payrexx jamais vu | à lire au premier courriel reçu |
| Deux modes à la fois, test et réel (R3) | pas de réponse de Payrexx | après l'ouverture, le site de test passe en paiement simulé |
| Conditions générales : résiliation par carte (R7) | texte à relire avant l'ouverture | relecture, puis version et diff |
| Objet du récapitulatif sur le test | sans « (test) » | une ligne |

## 5. Le plus simple, dans l'ordre

1. **Changer de carte.** C'est le seul trou qui laisse un client sans issue : carte expirée, dictée bloquée, aucun bouton.
   Deux voies. (a) Obtenir de Payrexx le lien de l'espace client (support, ou le courriel une fois reçu en test) et
   l'ouvrir depuis Dicta. (b) Sans lien : « Payer avec une autre carte » ouvre une nouvelle page de paiement et résilie
   l'ancien abonnement une fois le paiement confirmé. La voie (b) ne dépend de personne et sert aussi au prélèvement refusé.
2. **Trois courriels de Dicta au client** : abonnement ouvert (avec la date du prochain prélèvement), paiement refusé (avec
   le bouton pour payer), renouvellement arrêté (avec la date de fin). Le client n'a pas à chercher dans les courriels de
   Payrexx.
3. **Réductions tenues par Dicta, pas par Payrexx.** C'est Dicta qui fixe le montant en créant la page de paiement : un
   prix de lancement ou un code se règle donc chez nous, sans rien activer chez Payrexx. Le plus simple : pas de code du
   tout, le prix de lancement est le prix affiché, pour les 50 premiers. Un code personnel (un lien que Xavier donne) peut
   venir ensuite. « 22 puis 44 » demande l'essai C5.
4. **Un seul format de webhook** : JSON.
5. **Les essais qui manquent avant la production**, par ordre d'importance : prélèvement refusé au renouvellement ; TWINT ;
   remboursement ; iPhone ; alerte reçue ; fin de mois réelle (un abonnement pris entre le 29 et le 31 janvier dit en une
   minute comment Payrexx compte).

## À savoir

- Trois abonnements d'essai se renouvellent encore chaque jour (DICTA-2026-0010, 0012, 0014). Le réglage « au jour » étant
  coupé depuis le 09.12, le contrôle des dates les verra comme des écarts : Xavier recevra un courriel d'alerte « date »
  dans la nuit du 09 au 10.12 vers 01 h 45. C'est attendu, et c'est le premier essai réel d'une alerte. Pour l'éviter :
  résilier ces trois abonnements, ou remettre `PAYREXX_INTERVALLE_TEST=P1D`.
- Leurs dates (débuts et fins en 2027 et 2028) sont des traces des essais au jour, pas un défaut.
- Rien n'est en production : aucune ligne `PAYREXX_*` dans le `.env` de la production.
