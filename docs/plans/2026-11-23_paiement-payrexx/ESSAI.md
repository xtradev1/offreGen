# Essai de Payrexx en mode test

Préparé le 2026-12-07 (Origin 469), branche `payrexx-essai`. But : voir, avant d'écrire la vraie intégration, ce que Payrexx fait vraiment : la doc des abonnements est marquée « Experimental documentation state ». L'essai ne touche pas la vente actuelle : la QR-facture reste le seul paiement de Dicta, un webhook reçu n'ouvre ni ne ferme aucun accès.

## Ce qui est prêt dans le code

- `bin/payrexx` : la commande qui pilote l'essai depuis le serveur de test (`verifier`, `page`, `lire-page`, `abonnements`, `abonnement`, `montant`, `resilier`, `webhooks`). Elle refuse d'écrire chez Payrexx sans `PAYREXX_MODE=test` dans le `.env`.
- `src/Paiement/Payrexx.php` : les appels à l'API (clé dans l'en-tête `X-API-KEY`, instance dans l'adresse, version 1.19).
- `/payrexx/webhook` : reçoit les webhooks, vérifie la signature (`X-Webhook-Signature`, HMAC SHA-256 du corps), écrit chaque envoi dans `var/payrexx/webhooks.jsonl`. Sans clé dans le `.env`, l'adresse répond 404 : la production ne l'a pas.
- Nouveau droit de route `Route::SERVICE` : ni session ni jeton CSRF, signature obligatoire. Un test vérifie que le webhook est la seule route qui l'utilise.

## Avant la clé : chez Payrexx

1. **Compte vérifié.** Le mode test exige un compte dont la vérification (KYC) est faite. Sans elle, pas de mode test, donc pas de carte d'essai.
2. **Mode test.** Fournisseurs de paiement, Payrexx Pay, « Configurer », champ « Mode » : « Test ». Ce réglage vaut pour tout le compte.
3. **Clé d'API.** La créer dans l'administration de Payrexx (section API), noter le nom de l'instance (ce qui précède `.payrexx.com`).
4. **Webhook.** Adresse `https://easy-offres.xtradev.ch/payrexx/webhook`, format JSON, rattaché à la clé de l'étape 3, renvois activés.
5. **Courriels de test.** Settings, Notifications, Test Transactions : ajouter ton adresse, sinon aucun courriel « client » ne part en mode test.

## Brancher le site de test

1. Toi, dans WSL : créer `~/.offregen-test-payrexx` (droits 600) avec ces lignes, la clé tapée par toi :

   ```
   PAYREXX_INSTANCE=<nom de l'instance>
   PAYREXX_CLE=<clé d'API>
   PAYREXX_MODE=test
   PAYREXX_RETOUR_URL=https://easy-offres.xtradev.ch/
   ```

2. Claude, sur ton accord : déployer `payrexx-essai` sur le test, ajouter ces lignes au `.env` du test, relire `/sante`.
3. Les commandes se lancent sur le serveur de test, dans `sites/easy-offres.xtradev.ch/current` : `php-8.5 bin/payrexx <commande>`. Claude peut les lancer pour toi ; les paiements, eux, se font à la main dans la page de Payrexx.

## Cartes d'essai (doc de Payrexx, page « testing »)

| Carte | Numéro | Résultat |
|---|---|---|
| Visa | 4242 4242 4242 4242 | acceptée |
| Visa | 4000 0000 0000 0002 | refusée |
| Mastercard | 5555 5555 5555 4444 | acceptée |
| Mastercard | 5200 0000 0000 0007 | refusée |
| Amex | 3782 822463 10005 | acceptée |
| Amex | 3700 000000 00002 | refusée |

Date d'expiration : n'importe quelle date future. CVC : trois chiffres au choix (quatre pour Amex). TWINT en mode test : toujours « confirmé », un échec TWINT ne se simule pas. Aucun argent ne bouge.

## Les tests

Après chaque test : `php-8.5 bin/payrexx webhooks` montre ce que Payrexx a envoyé. Noter le résultat dans la dernière colonne (ou me le dire, je le note).

### A. Branchement

| N° | Faire | Attendu | Constaté |
|---|---|---|---|
| A1 | `bin/payrexx verifier` | « Clé acceptée par l'instance » | |
| A2 | `bin/payrexx page unique`, ouvrir le lien, payer avec 4242 | page de paiement en français ; retour sur le site (`?payrexx=paye`) ; un webhook `transaction`, statut `confirmed`, signature « cle api » | |
| A3 | Si A2 montre « fausse » | la clé qui signe n'est pas celle de l'API : poser `PAYREXX_WEBHOOK_CLE`, refaire A2 | |

### B. Paiement unique

| N° | Faire | Attendu | Constaté |
|---|---|---|---|
| B1 | `page unique`, carte refusée 4000 0000 0000 0002 | message de refus sur la page ; retour `?payrexx=echec` ? webhook ? | |
| B2 | `page unique`, fermer la page sans payer (bouton retour ou « annuler ») | retour `?payrexx=abandon` ? webhook ? | |
| B3 | `page unique`, payer par TWINT | `confirmed` | |
| B4 | `page unique` sur l'iPhone | page lisible au pouce ; Apple Pay proposé ? | |
| B5 | Rembourser B3 depuis l'administration de Payrexx | webhook ? statut (`refunded` ?) | |
| B6 | `page unique`, payer avec **ta vraie carte**, compte toujours en mode test | refusée, ou acceptée sans aucun débit : vérifier ton relevé bancaire les jours suivants. Si un débit paraît, arrêter l'essai et appeler Payrexx | |

### C. Abonnement

| N° | Faire | Attendu | Constaté |
|---|---|---|---|
| C1 | `page mois` (CHF 44), carte 4242 | webhook `transaction` puis `subscription` `active` ? `bin/payrexx abonnements` le montre ; noter son identifiant, sa date de début, sa prochaine échéance | |
| C2 | `page an` (CHF 468), Mastercard 5555 | même chose, échéance dans un an | |
| C3 | `page jour` (CHF 1 chaque jour), carte 4242, puis attendre 24 à 48 h | **le test qui compte** : le prélèvement du lendemain part-il seul ? quel webhook (nouvelle `transaction` ? même `subscription` ?) | |
| C4 | `page jour` payé par TWINT, attendre 24 à 48 h | TWINT se renouvelle-t-il sans rien demander au client (question 4 de l'appel) ? | |
| C5 | Sur l'abonnement de C3 : `bin/payrexx montant <id> 200` | le prélèvement suivant fait CHF 2 ? Si oui, c'est ainsi que se fait le prorata d'un changement de formule (SPEC A6) : premier prélèvement réduit, puis montant plein. (« au prochain intervalle », question 11) | |
| C6 | Courriel reçu par le « client » après C1 | en français ? quels mots ? sert-il de quittance (question 14) ? lien vers un espace client ? Relever mot pour mot le libellé du lien qui gère l'abonnement (changer de carte) : Dicta le cite quand il ne trouve pas ce lien chez Payrexx (`AbonnementControleur::carte`). | |
| C7 | Dans l'espace client (lien du courriel) : changer de carte pour 4000 0000 0000 0002 sur l'abonnement de C3 | la carte est-elle refusée tout de suite ? Si elle passe : le prélèvement suivant échoue, et c'est la seule façon de voir les webhooks `overdue` puis `failed`, et le nombre de tentatives (question 12) | |
| C8 | Dans l'espace client : « Stop Renewal » sur l'abonnement de C1 | webhook `in_notice` ? l'abonnement court jusqu'au bout de la période ? | |
| C9 | `bin/payrexx resilier <id>` sur l'abonnement de C2 | webhook `cancelled` ? tout de suite ou à la fin de la période (question 33) ? | |
| C10 | Résilier depuis l'administration de Payrexx | même question ; courriel « Subscription Cancelled by Administrator » reçu ? | |

### D. Ce que je contrôle seul, sans toi

- Un envoi sans signature ou mal signé est refusé (401) et son contenu n'est pas gardé : couvert par les tests automatiques, à revoir une fois sur le test par une lecture du journal.
- Les champs réels des webhooks (noms, formats des dates, montants) relevés dans `webhooks.jsonl` : ils fixent le modèle de la vraie intégration.

## Ce que l'essai ne peut pas trancher

- Un échec de prélèvement TWINT (toujours confirmé en test).
- Un litige, les versements, la réserve, le délai de vérification du compte : questions de l'appel (`QUESTIONS-payrexx.md`).
- Le libellé sur le relevé bancaire du client.

## Après l'essai

Les réponses fixent le modèle de la vraie intégration (10 à 14 h estimées le 2026-11-24, sans compte de test) : quels webhooks ouvrent et ferment l'accès, comment l'application retrouve le compte (`referenceId`), le délai de grâce. Les deux autres chantiers ouverts touchent aux formules (`formules-reglables`, `comptes-equipe`) : la vraie intégration part après eux, ou s'aligne sur eux.

À nettoyer à la clôture : la copie `~/offreGen-payrexx-essai`, la base `offregen_payrexx_test`, les lignes `PAYREXX_*` du `.env` du test et `var/payrexx/` sur le serveur de test.
