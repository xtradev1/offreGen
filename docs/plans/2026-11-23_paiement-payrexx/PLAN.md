# Paiement de l'abonnement par Payrexx (PLAN)

Entrées : `SPEC.md` (A1 à A7, B1 à B5, C1 à C4, D1 et D2, E1 à E5, F), `MAQUETTE.html` validée le 2026-12-07 (P1 à P9), registre des décisions D-0041 à D-0049 et D-0057.
Branche `payrexx-essai`, copie `~/offreGen-payrexx-essai`, base de test `offregen_payrexx_test` (`.env.test.local`).

**Périmètre du code de ce chantier : Solo.** Équipe reçoit ses réglages (100 offres, 2 jours de délai) et les règles d'accès sont écrites pour elle, mais la souscription Équipe, le membre (C4) et le changement de formule (A6) se codent avec les comptes Équipe (chantier `comptes-equipe`). La maquette en garde l'aspect.

Commande de vérification commune (WSL) :

```
cd ~/offreGen-payrexx-essai && vendor/bin/phpunit && composer analyse
```

Sortie attendue : `OK (… tests, … assertions)` et `[OK] No errors`. Avant le lot 1 : 2295 tests verts (mesuré le 2026-12-07 sur 079bcd1).

## Contrat technique

### Endpoints

| Route | Verbe, chemin | Droit | Entrée | Sortie |
|---|---|---|---|---|
| `abonnement_creer` (existe, change) | POST `/abonnement` | ARTISAN, CSRF | `rythme` (`mois` ou `an`) | régime Payrexx : 303 vers la page de paiement Payrexx (`link` de la réponse Gateway) ; régime QR et appel inchangés |
| `abonnement_retour` (à créer) | GET `/abonnement/retour?payrexx=paye\|echec\|abandon` | ARTISAN | `payrexx` | 303 vers `/` (Mes offres, P1 B) ; `echec` et `abandon` posent le message « Paiement non abouti. Rien n'a été prélevé. » |
| `abonnement` (existe, change) | GET `/abonnement` | ARTISAN | | écran Abonnement selon l'état Payrexx (C1) |
| `abonnement_arreter` (à créer) | POST `/abonnement/arreter` | ARTISAN, CSRF | | résiliation chez Payrexx, 303 vers `/abonnement` |
| `abonnement_carte` (à créer) | GET `/abonnement/carte` | ARTISAN | | 303 vers l'espace client Payrexx de l'abonnement (D-0029) |
| `sur_mesure` (à créer) | POST `/sur-mesure` | ARTISAN, CSRF | `offres`, `utilisateurs`, `entreprise`, `courriel`, `telephone` | 303 vers `/` avec « Demande envoyée. Réponse par courriel. » |
| `payrexx_webhook` (existe, change) | POST `/payrexx/webhook` | SERVICE (signature) | corps Payrexx | 200 `ok` après traitement ; 401, 404, 413, 503 inchangés |
| `payrexx_simule` (à créer) | GET et POST `/payrexx/simule/{reference}` | ARTISAN, CSRF au POST ; 404 si `PAYREXX_MODE` ≠ `simule` ou `APP_ENV` = `prod` | `issue` (`accepte` ou `refuse`) | page imitée ; le POST fabrique un webhook signé et le passe au même traitement |
| `admin_dictee_ouvrir` (à créer) | POST `/admin/artisans/{id}/dictee-ouverte` | ADMIN, CSRF | `jusqu_au` (AAAA-MM-JJ) | 303 vers la fiche, geste `dictee_ouverte` au journal |
| `admin_dictee_fermer` (à créer) | POST `/admin/artisans/{id}/dictee-fermee` | ADMIN, CSRF | | 303 vers la fiche, geste `dictee_fermee` |
| `admin_payrexx_panne` (à créer) | POST `/admin/payrexx/panne` | ADMIN, CSRF | `allume` (0 ou 1) | 303, geste `payrexx_panne` ; interrupteur `payrexx_panne` |

### Structures

- `abonnement`, colonnes ajoutées : `moyen VARCHAR(8) NOT NULL DEFAULT 'qr'` (`qr` ou `payrexx`), `payrexx_page_id INT UNSIGNED NULL`, `payrexx_abonnement_id INT UNSIGNED NULL` (index), `payrexx_statut VARCHAR(12) NULL` (`active`, `overdue`, `failed`, `cancelled`, `in_notice`), `refuse_le DATETIME NULL`, `nouvelle_le DATETIME NULL` (dernier signe de Payrexx), `verifie_le DATETIME NULL` (dernière question à l'API, B4).
- `artisan`, colonnes ajoutées : `dictee_ouverte_jusqu_au DATE NULL`, `dictee_fermee_le DATETIME NULL` (D2).
- Table `payrexx_evenement` (à créer) : `id`, `cle CHAR(64) UNIQUE` (empreinte SHA-256 de objet, identifiant, statut, montant), `objet VARCHAR(16)`, `objet_id INT UNSIGNED`, `statut VARCHAR(16)`, `reference VARCHAR(40) NULL`, `abonnement_id INT UNSIGNED NULL`, `recu_le DATETIME`, `resultat VARCHAR(24)`. Sert à l'idempotence (A5) et à l'historique des prélèvements.
- Table `alerte_payrexx` (à créer) : `sorte VARCHAR(24) PRIMARY KEY`, `envoyee_le DATETIME NULL`, `cas INT UNSIGNED NOT NULL DEFAULT 0` (F : un courriel par sorte et par heure).
- Interrupteur `payrexx_panne` (ligne de `interrupteur`, éteint au départ).
- `Abonnement::FORMULES` : `equipe` reçoit `offres => 100` ; chaque formule reçoit `grace_jours` (solo 0, equipe 2).
- Résumé d'un webhook (existe, `WebhookPayrexx::resume`) : `array{objet: string, id: int|null, statut: string|null, reference: string|null}`, complété par `abonnement_payrexx: int|null` et `montant: int|null`.
- Référence d'un abonnement chez Payrexx : `<PAYREXX_PREFIXE>-<numero>`, par exemple `test-DICTA-2026-0007`.
- États d'accès d'un abonnement Payrexx (`AccesPayrexx::etat`) : `attente`, `actif`, `sursis` (Équipe refusée, dans ses 2 jours), `refuse`, `termine`, `annule`. `DroitDeDicter` traite `actif` et `sursis` comme `actif` aujourd'hui.

### Flux

1. Souscription : fenêtre (`templates/abonnement_nouveau.html.twig`) → POST `/abonnement` → `AbonnementControleur::creer` → `DepotAbonnements::ouvrirPayrexx` (ligne `attente`, `moyen = payrexx`) → `Payrexx::creerPage` (référence préfixée, intervalle `P1M`, `P1Y`, ou `PAYREXX_INTERVALLE_TEST` en mode test) → `payrexx_page_id` noté → 303 vers Payrexx.
2. Paiement chez Payrexx → retour navigateur sur `/abonnement/retour` → `/` affiche « Paiement en cours de confirmation. » (le droit reste `attente`, la page se relit seule).
3. Webhook signé → `PayrexxControleur::webhook` (signature, taille, journal, existe) → `TraitementPayrexx::traiter` → préfixe vérifié → `payrexx_evenement` (rejoué : rien) → selon l'objet et le statut : `DepotPayrexx::confirmerPremier`, `renouveler`, `refuser` ou `noterStatut` → `DroitDeDicter::oublier` → courriels et alertes après la réponse.
4. Accès : `DroitDeDicter::calculer` → `DepotAbonnements::courant` → `Abonnement::etat` qui délègue à `AccesPayrexx::etat` quand `moyen = payrexx` (dérogations du compte et interrupteur de panne compris) → droit `actif` ou refus avec sa phrase.
5. Filet (B4) : `DroitDeDicter::calculer`, échéance dépassée de 24 h sans nouvelle et `verifie_le` vieux de plus d'une heure → `VerificationPayrexx::verifier` → `Payrexx::abonnement` → même traitement que le webhook ; pas de réponse → `AlertesPayrexx::signaler('silence')`, accès laissé.
6. Écrans : ruban (`templates/_ruban_demo.html.twig`), feuille de refus, écran `templates/abonnement.html.twig`, réglages (`templates/reglages.html.twig`) lisent `vueAbonnement` calculée par le contrôleur.

### Existant réutilisé (vérifié le 2026-12-07)

- `src/Compte/Abonnement.php` : `FORMULES` (`:25`), `etat` (`:96`), `periode`, `fenetreDuMois`, `montant`, `offres`.
- `src/Compte/DroitDeDicter.php` : `pour` (`:65`), `oublier` (`:83`), `calculer` (`:90`).
- `src/Donnees/DepotAbonnements.php` : `ouvrir` (`:56`), `courant` (`:117`), `parId`, `premierPaiement`, numéros `DICTA-AAAA-NNNN` (`numeroSuivant`).
- `src/Http/Controleur/AbonnementControleur.php` : `creer` (`:57`), `fenetre`, `afficher` ; `FactureAbonnement::venteOuverte` (`src/Compte/FactureAbonnement.php:37`).
- `src/Compte/CourrielsAbonnement.php` (avis à Xavier, `adresseDeContact`, `src/Http/Conteneur.php:384`).
- `src/Donnees/JournalAdmin.php::noter` ; `AdminControleur::artisan` (`:442`), gabarit `templates/admin/artisan.html.twig:40-53`.
- Table `interrupteur` (déjà lue par `SecondFacteur`).
- `src/Paiement/Payrexx.php`, `WebhookPayrexx.php`, `PayrexxControleur.php`, `bin/payrexx` (commit 079bcd1).
- Migrations `migrations/VersionAAAAMMJJHHMMSS.php`, dernière `Version20261206170001.php`.

## Signatures

```php
// src/Paiement/AccesPayrexx.php (à créer), fonctions pures
/** @return 'attente'|'actif'|'sursis'|'refuse'|'termine'|'annule' */
public static function etat(array $abonnement, array $derogation, bool $panne, \DateTimeImmutable $maintenant): string;
public static function aVerifier(array $abonnement, \DateTimeImmutable $maintenant): bool;
public static function finDuSursis(array $abonnement): ?\DateTimeImmutable;

// src/Compte/Abonnement.php (change)
public static function graceJours(string $formule): int;

// src/Donnees/DepotAbonnements.php (ajout)
public function ouvrirPayrexx(string $formule, string $rythme, \DateTimeImmutable $maintenant): array;
public function noterPage(int $id, int $pageId): void;

// src/Donnees/DepotPayrexx.php (à créer, sans portée : le webhook ne connaît pas le compte)
public function parReference(string $reference): ?array;
public function parAbonnementPayrexx(int $payrexxId): ?array;
public function enregistrerEvenement(string $cle, array $resume, ?int $abonnementId, \DateTimeImmutable $recu, string $resultat): bool; // false : déjà reçu
public function confirmerPremier(int $id, ?int $payrexxId, \DateTimeImmutable $quand): bool;
public function renouveler(int $id, \DateTimeImmutable $quand): void;  // nouvelle période depuis $quand, refuse_le effacé
public function refuser(int $id, \DateTimeImmutable $quand): void;
public function noterStatut(int $id, string $statut, \DateTimeImmutable $quand): void;
public function noterVerification(int $id, \DateTimeImmutable $quand): void;

// src/Paiement/TraitementPayrexx.php (à créer)
/** @return 'ouvert'|'renouvele'|'refuse'|'statut'|'rejoue'|'autre_site'|'inconnu' */
public function traiter(array $resume, \DateTimeImmutable $recu): string;

// src/Paiement/VerificationPayrexx.php (à créer)
public function verifier(array $abonnement, \DateTimeImmutable $maintenant): void;

// src/Paiement/AlertesPayrexx.php (à créer)
/** @param 'silence'|'failed'|'api'|'webhook' $sorte */
public function signaler(string $sorte, string $detail, \DateTimeImmutable $maintenant): void;

// src/Http/Conteneur.php (ajouts)
public function payrexx(): ?Payrexx;           // null sans PAYREXX_INSTANCE et PAYREXX_CLE
public function traitementPayrexx(): TraitementPayrexx;
public function alertesPayrexx(): AlertesPayrexx;
```

## Trois décisions fragiles

1. J'ai supposé **une ligne `abonnement` par abonnement Payrexx**, dont `debut` et `fin` avancent à chaque prélèvement confirmé, l'historique allant dans `payrexx_evenement`. Si la comptabilité veut un numéro `DICTA-` par prélèvement, les lots 3 et 4 sont à refaire (une ligne par période).
2. J'ai supposé qu'un **prélèvement de renouvellement arrive en webhook `transaction` portant l'identifiant de l'abonnement Payrexx**, noté au premier paiement. S'il ne porte ni cet identifiant ni notre référence, le rapprochement du lot 4 est faux : seuls les essais C1 et C3 le prouvent. Le lot 4 accepte les deux clés et note tout résumé non rapproché (alerte `webhook`).
3. J'ai supposé que **« Arrêter le renouvellement » par l'API (`DELETE`) laisse courir la période payée**, comme « Stop Renewal » chez Payrexx (question 33, essai C9). Si la résiliation est immédiate, le lot 7 garde l'accès jusqu'à `fin` de son côté, ce qu'il fait déjà par D-0044 ; seul le texte de Payrexx au client peut alors contredire le nôtre.

Autres choix, moins fragiles : l'interrupteur « Payrexx en panne » n'a pas de date de fin (Xavier l'éteint) ; le filet B4 passe par l'ouverture de l'application, sans tâche planifiée.

## Lots

### Lot 1 : migration

- Objectif : le schéma porte Payrexx (colonnes, `payrexx_evenement`, `alerte_payrexx`, interrupteur `payrexx_panne`) sans changer aucun comportement.
- Fichiers : `migrations/Version20261208090001.php` (à créer), `tests/Outils/BaseDeTest.php` (`vider` : les deux tables).
- Test : `tests/Donnees/MigrationPayrexxTest.php` : les colonnes existent, un abonnement QR existant lit `moyen = qr`, l'interrupteur est éteint.
- Vérification : `APP_ENV=test vendor/bin/doctrine-migrations migrate --no-interaction`, puis la commande commune. Puis `migrate prev` et `migrate` à nouveau (le `down` marche).
- Dépend de : rien. Alimente la recette, préalable 1.

### Lot 2 : règles d'accès

- Objectif : `AccesPayrexx::etat` rend l'état d'un abonnement Payrexx selon B1 à B5, D2 et l'interrupteur ; `Abonnement::etat` lui délègue ; `FORMULES` reçoit `offres` d'Équipe et `grace_jours`.
- Fichiers : `src/Paiement/AccesPayrexx.php` (à créer), `src/Compte/Abonnement.php`, `src/Compte/DroitDeDicter.php` (`sursis` traité en `actif`, dérogations lues sur `artisan`).
- Test : `tests/Paiement/AccesPayrexxTest.php`, table de cas : attente ; payé dans la période ; échéance dépassée sans nouvelle (actif, `aVerifier` vrai après 24 h) ; refus Solo (refuse dès la seconde) ; refus Équipe (sursis 47 h 59, refuse à 48 h) ; premier paiement Équipe jamais payé (attente, pas de sursis) ; `in_notice` et `cancelled` (actif jusqu'à `fin`, termine le lendemain) ; `dictee_ouverte_jusqu_au` ; `dictee_fermee_le` ; panne (refuse devient actif). Plus `tests/Compte/AbonnementTest.php` : un abonnement QR rend exactement l'état d'avant (non-régression).
- Vérification : commande commune.
- Dépend de : 1.

### Lot 3 : dépôts

- Objectif : créer, rapprocher et faire avancer un abonnement Payrexx en base.
- Fichiers : `src/Donnees/DepotAbonnements.php` (`ouvrirPayrexx`, `noterPage`), `src/Donnees/DepotPayrexx.php` (à créer), `src/Http/Conteneur.php`.
- Test : `tests/Donnees/DepotPayrexxTest.php` : référence préfixée ; `enregistrerEvenement` deux fois la même clé rend `false` ; `renouveler` avance `debut` et `fin` depuis la date du paiement et efface `refuse_le` ; `refuser` n'écrit qu'une date ; un compte ne voit pas l'abonnement d'un autre (`DepotAbonnements` reste porté).
- Vérification : commande commune.
- Dépend de : 1, 2.

### Lot 4 : traitement des webhooks

- Objectif : un webhook signé ouvre, renouvelle, refuse ou note un statut, une seule fois, et seulement pour le préfixe du site.
- Fichiers : `src/Paiement/TraitementPayrexx.php` (à créer), `src/Paiement/WebhookPayrexx.php` (`resume` : identifiant d'abonnement et montant), `src/Http/Controleur/PayrexxControleur.php`.
- Test : `tests/Paiement/TraitementPayrexxTest.php` (premier paiement, renouvellement par identifiant d'abonnement, refus, `overdue`, `failed` avec courriel à Xavier, rejoué, autre préfixe ignoré, référence inconnue avec alerte) ; `tests/Http/PayrexxWebhookTest.php` étendu : un corps signé rend la dictée ouverte au compte.
- Vérification : commande commune ; mutation à la main : retirer le contrôle du préfixe fait rougir un test.
- Dépend de : 3.

### Lot 5 : souscription

- Objectif : avec `PAYREXX_*`, « S'abonner » ouvre la page de Payrexx et le retour mène à « Mes offres » en attente ; sans eux, QR-facture et appel inchangés (A1).
- Fichiers : `src/Http/Controleur/AbonnementControleur.php` (`creer`, `retour`), `config/routes.php`, `src/Http/Conteneur.php` (`payrexx()`), `.env.example`.
- Test : `tests/Http/AbonnementPayrexxTest.php` avec un `MockHttpClient` : la requête Gateway porte montant, référence préfixée, intervalle ; 303 vers le lien ; API en erreur : message et alerte `api`, aucun abonnement laissé en attente ; trois régimes (Payrexx, QR, appel). `tests/Http/ParcoursAchatTest.php` doit rester vert sans changement.
- Vérification : commande commune.
- Dépend de : 3, 4.

### Lot 6 : mode simulé

- Objectif : sur le test, une page imitée accepte ou refuse et passe par le même traitement ; introuvable en production.
- Fichiers : `src/Http/Controleur/PayrexxControleur.php` (`simule`), `templates/payrexx_simule.html.twig` (à créer), `config/routes.php`.
- Test : `tests/Http/PayrexxSimuleTest.php` : `accepte` ouvre la dictée, `refuse` laisse l'attente, 404 avec `APP_ENV=prod` ou sans `PAYREXX_MODE=simule`, CSRF exigé.
- Vérification : commande commune.
- Dépend de : 4, 5.

### Lot 7 : écrans de l'abonné

- Objectif : les écrans de la maquette validée, Solo : fenêtre d'abonnement (deux cartes, D-0042, D-0052, prix « hors TVA » selon D-0057), attente sur « Mes offres », ruban et feuille de refus qui s'ouvre seule, écran Abonnement (« 3 offres sur 20, repart le 7 janvier », D-0025), « Changer de carte », « Arrêter le renouvellement », sur mesure.
- Fichiers : `templates/abonnement_nouveau.html.twig`, `templates/abonnement.html.twig`, `templates/_ruban_demo.html.twig`, `templates/reglages.html.twig`, `templates/_sur_mesure.html.twig` (à créer), `public/css/achat.css`, `AbonnementControleur` (`afficher`, `arreter`, `carte`, `surMesure`), `config/routes.php`, textes (`config/textes-*.json` selon l'existant).
- Test : `tests/Http/AbonnementPayrexxEcransTest.php` : chaque état rend ses phrases exactes ; `arreter` appelle `Payrexx::resilier` et garde l'accès jusqu'à `fin` ; `sur-mesure` écrit le courriel à Xavier ; CSRF.
- Vérification : commande commune, puis recette visuelle au navigateur (390 et 1440 px, captures regardées) sur un serveur local en mode simulé.
- Dépend de : 5, 6.

### Lot 8 : filet et alertes

- Objectif : sans nouvelle 24 h après l'échéance, Dicta interroge Payrexx et n'en bloque personne ; chaque panne écrit à Xavier, au plus une fois par heure et par sorte.
- Fichiers : `src/Paiement/VerificationPayrexx.php`, `src/Paiement/AlertesPayrexx.php` (à créer), `src/Compte/DroitDeDicter.php`, `src/Compte/CourrielsAbonnement.php`.
- Test : `tests/Paiement/VerificationPayrexxTest.php` (prélèvement trouvé : période ouverte ; API muette : accès laissé et alerte ; une seule question par heure) ; `tests/Paiement/AlertesPayrexxTest.php` (deux cas dans l'heure : un courriel, compteur à 2).
- Vérification : commande commune.
- Dépend de : 4.

### Lot 9 : administration

- Objectif : la fiche montre l'abonnement Payrexx et permet d'ouvrir ou fermer la dictée d'un compte ; l'interrupteur « Payrexx en panne » ; chaque geste au journal.
- Fichiers : `src/Http/Controleur/AdminControleur.php`, `templates/admin/artisan.html.twig`, gabarit de l'administration où vit l'interrupteur `second_facteur`, `config/routes.php`.
- Test : `tests/Http/AdminPayrexxTest.php` : trois gestes, CSRF, droit ADMIN, journal ; « Marquer payé » absent pour un abonnement Payrexx.
- Vérification : commande commune.
- Dépend de : 2, 3.

### Lot 10 : exploitation

- Objectif : le passage en production tient en 2 heures (E3 à E5).
- Fichiers : `bin/payrexx` (`resilier-essais`, `PAYREXX_INTERVALLE_TEST` refusé hors mode test), `docs/DEPLOIEMENT.md` (liste « Ouvrir Payrexx en production »), `docs/SECURITE.md` (route SERVICE, secret du webhook), `.env.example`.
- Test : `tests/Paiement/CommandePayrexxTest.php` : `resilier-essais` ne touche que le préfixe `test`.
- Vérification : commande commune, puis la sonde d'exposition du projet sur le site de test.
- Dépend de : 5.

## Hors de ce plan, à la suite des comptes Équipe

Souscription Équipe, vue du membre (C4, D-0046), changement de formule avec prorata (A6, D-0049, essai C5 et question 35). Le traitement des webhooks et `AccesPayrexx` les portent déjà par la formule.

## Préalables de la recette

1. Migration `Version20261208090001` jouée sur la base du site de test.
2. Fichier `~/.offregen-test-payrexx` créé par Xavier (clé et instance), lignes `PAYREXX_*` posées dans le `.env` du test, webhook réglé chez Payrexx.
