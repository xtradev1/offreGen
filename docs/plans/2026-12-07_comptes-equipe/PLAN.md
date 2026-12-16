# Comptes Équipe : plan

Entrées : `SPEC.md` (mises à jour du 14.12 comprises), prototype `PROTOTYPE-comptes-equipe.html` (dossier Windows du
dépôt), registre D-0356 à D-0362. Base : branche `comptes-equipe-2` (`522c7fb`), copie `~/offreGen-equipe`.
Les chemins et lignes cités ont été relus le 14.12 ; « à créer » marque ce qui n'existe pas.

## Contrat technique

### Le modèle (revu le 14.12 en phase 5, avant le lot 1)

- `artisan` reste **l'entreprise et son titulaire**, exactement comme un compte d'aujourd'hui : connexion, mot de
  passe, second facteur, rôle de l'équipe de Dicta, démos, préférences, tout reste sur `artisan`. Les données gardent
  `artisan_id`, `Portee` et l'attribut `_artisan`. Aucune reprise de données.
- `personne` (à créer) porte **les membres et les invitées seulement**. Un membre se connecte par `personne.courriel`.
- La session garde `artisan_id` (`src/Compte/Authentification.php:21`) et, pour un membre, `personne_id` avec la
  version de session de la personne : retirer un membre fait tomber sa session à la requête suivante sans toucher le
  titulaire. Sans `personne_id`, la session est celle du titulaire, comme aujourd'hui.
- Une adresse sert à un seul compte, sur les deux tables : contrôlé dans le code aux trois endroits qui posent une
  adresse de connexion (`DepotArtisans::creer:37`, `DepotEssaisSite.php:217`, `DepotEquipe.php:224`) et à l'invitation.
- Changer de titulaire (administration, lot 10) échange les champs de connexion entre la ligne `artisan` et la ligne
  `personne`.

Raison du changement : la première version déplaçait la connexion de tous les comptes vers `personne` (reprise de
chaque compte, 79 classes qui lisent `courriel` ou le mot de passe, second facteur et rôles de l'équipe de Dicta à
suivre). Celle-ci ne change rien pour les comptes existants : le premier risque de la SPEC (reprise des données)
disparaît. La SPEC (point 1) dit le besoin, une entreprise à plusieurs personnes ; il est tenu.

### Structures (colonnes ajoutées)

| Table | Colonne | Type | Rôle |
|---|---|---|---|
| `personne` | `id` | INT UNSIGNED, clé | |
| | `artisan_id` | INT UNSIGNED, clé étrangère | l'entreprise |
| | `courriel` | VARCHAR(190) NULL, unique | adresse de connexion ; NULL une fois retirée (l'adresse se libère) |
| | `nom` | VARCHAR(120) | « Dicté par », liste de l'équipe |
| | `mot_de_passe` | VARCHAR(255) NULL | NULL tant que l'invitée n'a pas rejoint |
| | `statut` | VARCHAR(10) : `invitee`, `membre`, `retiree` | |
| | `version_session` | INT UNSIGNED | |
| | `invitee_le`, `rejoint_le`, `retiree_le` | DATETIME NULL | |
| | `vue_offres` | VARCHAR(8) NULL : `miennes`, `toutes` | sélecteur D-0359 ; NULL : ses offres |
| | `courriel_offre_prete`, `courriel_dictee_echec` | TINYINT(1), 1 par défaut | rubrique Courriels du membre |
| `artisan` | `vue_offres` | VARCHAR(8) NULL | sélecteur du titulaire ; NULL : toutes |
| `offre` | `dicte_par` | INT UNSIGNED NULL → `personne.id` | NULL : le titulaire |
| `enregistrement` | `personne_id` | INT UNSIGNED NULL → `personne.id` | NULL : le titulaire |
| `jeton_acces` | `personne_id` | INT UNSIGNED NULL | lien d'invitation (motif `invitation`, à créer) |

### Endpoints

| Route | Verbe | Droit | Entrée | Sortie |
|---|---|---|---|---|
| `/reglages/equipe` (à créer) | GET | titulaire, formule Équipe | | rubrique Équipe : personnes, places prises sur 3 |
| `/equipe/inviter` (à créer) | POST | titulaire | `nom`, `courriel`, jeton CSRF | 303 vers la rubrique ; erreurs sous les champs |
| `/equipe/{id}/renvoyer` (à créer) | POST | titulaire | | 303 ; nouveau lien de 7 jours, l'ancien tombe |
| `/equipe/{id}/annuler` (à créer) | POST | titulaire | | 303 ; la ligne `invitee` part, la place se libère |
| `/equipe/{id}/retirer` (à créer) | POST | titulaire | | 303 ; statut `retiree`, courriel NULL, version de session + 1 |
| `/rejoindre/{jeton}` (à créer) | GET | public | | arrivée, lien expiré, ou adresse prise entre-temps |
| `/rejoindre/{jeton}` (à créer) | POST | public | `nom`, `mot_de_passe` | connexion ouverte, 303 vers `/` |
| `/abonnement` (`config/routes.php:359`) | POST | titulaire | `formule` = `solo` ou `equipe`, `rythme` | page Payrexx (inchangé pour Solo) |
| `/abonnement/passage` (à créer) | POST | titulaire, Solo payé par Payrexx | `rythme` | page Payrexx au montant déduit |
| `/offres/vue` (à créer) | POST | connecté | `vue` = `miennes` ou `toutes` | 303 vers `/` ; choix gardé sur la personne |
| `/admin/artisans/{id}/titulaire` (à créer) | POST | administrateur | `personne_id` | 303 vers la fiche |
| `/admin/artisans/{id}/fermer`, `/rouvrir` (à créer) | POST | administrateur | | 303 vers la fiche |

Un `{id}` de personne d'une autre entreprise répond 404 (règle d'isolation du dépôt). Le droit « titulaire » est un
nouveau droit de route (`src/Http/Route.php:12-26`, contrôlé dans `src/Http/Noyau.php:125-146`) : un membre reçoit
404, comme pour une route d'une autre entreprise. Deviennent « titulaire » : réglages de l'entreprise (`RUBRIQUES`,
`src/Http/Controleur/ReglagesControleur.php:48`), abonnement et factures d'abonnement, formules, catalogue (Mes prix),
équipe.

### Flux

1. **Inviter** : formulaire de la rubrique → `POST /equipe/inviter` → `Collegues::inviter` (à créer) vérifie les places
   (titulaire, membres et invitations comptent, D-0358) et l'adresse (une `personne.courriel` existe : « Cette adresse
   est déjà associée à un compte Dicta. Essayez-en une autre. », D-0360) → ligne `personne` `invitee` → jeton
   `invitation` par `LiensAcces` (`src/Compte/LiensAcces.php`, sur le modèle de `envoyerAcces:85`) → courriel au
   gabarit unique `Courriel::enHtml` → la rubrique montre « Invitée jusqu'au … ».
2. **Rejoindre** : lien → `GET /rejoindre/{jeton}` → `LiensAcces::utiliser:125` (empreinte, 7 jours, usage unique) →
   `POST` : nom, mot de passe → statut `membre` → `Authentification::ouvrirSession` (`:84`, signature changée) → `/`.
3. **Acheter Équipe** : carte des formules → fenêtre → `POST /abonnement` avec `formule=equipe` →
   `AbonnementControleur::creerPayrexx` (`:221`), où `'solo'` est écrit en dur (`:254`, `:316`) →
   `DepotAbonnements::ouvrirPayrexx` → `Payrexx::creerPage` (`src/Paiement/Payrexx.php:44`) → webhook →
   `TraitementPayrexx::traiter` (`:69`) → abonnement payé → rubrique Équipe et encart « Invitez vos collègues ».
4. **Passer de Solo à Équipe** : fenêtre (montants calculés par le serveur, rendus dans la page) →
   `POST /abonnement/passage` → `Prorata::deduction` (à créer) → abonnement Équipe ouvert avec
   `montant_centimes` = prix − déduction, `prix_normal_centimes` = prix, `reduit_restant` = 1 (colonnes des codes de
   promotion, `DepotAbonnements.php:122-147`) → page Payrexx → webhook : `compterPeriodeReduite` passe à 0
   (`DepotPayrexx.php:186`, appelé aussi à l'ouverture, `TraitementPayrexx.php:109`) → `PrixNormalPayrexx::apresPaiement`
   remet 79 chez Payrexx (`TraitementPayrexx.php:138`) → `PassageEquipe::apresPaiement` (à créer) résilie Solo chez
   Payrexx (`Payrexx::resilier:113`) et clôt sa ligne au jour du passage.
5. **Dicter** : l'enregistrement garde `personne_id` → l'offre reçoit `dicte_par` → « offre prête » et « dictée
   échouée » partent à la personne (`src/Audio/Traiteur.php:352`, `:377`) ; le quota reste compté par entreprise
   (`DroitDeDicter.php:112-124`, `DepotEnregistrements::recus:121`), donc partagé sans changement.
6. **Liste des offres** : `AccueilControleur::liste:67` → `DepotOffres::liste:336` reçoit un filtre `dicte_par`
   facultatif → gabarit `accueil.html.twig` (partiels `_liste_offres_pc`, `_rangee`) : sélecteur et colonne « Dicté
   par » quand l'entreprise a plus d'une personne.

### Existant réutilisé

`LiensAcces` et `jeton_acces` (`migrations/Version20261118000003.php:28-37`), `Authentification`, `Abonnement::FORMULES`
(`src/Compte/Abonnement.php:30`), `EN_LIGNE` (`:38`), `DepotAbonnements::ouvrirPayrexx`, `PrixNormalPayrexx`,
`Payrexx::resilier`, `FactureAbonnement` (`:66-117`), `SuppressionDemos` (`:43`) comme modèle de l'effacement à
30 jours, `IsolationRoutesTest` (`tests/Http/IsolationRoutesTest.php:270`, `:366`).

## Signatures (sans corps)

```php
// src/Donnees/DepotPersonnes.php (à créer) ; seule couche qui lit et écrit `personne`
public function parCourriel(string $courriel): ?array;                 // membre ou invitée, adresse non retirée
public function parId(int $id): ?array;
public function adresseUtilisee(string $courriel): bool;               // sur `artisan` et sur `personne`
public function deLEntreprise(int $artisanId): array;                  // membres et invitées, sans les retirées
public function placesPrises(int $artisanId): int;                     // 1 (titulaire) + membres + invitées

// src/Compte/Collegues.php (à créer) ; « Equipe » désigne déjà le personnel de Dicta
public function inviter(int $artisanId, int $titulaireId, string $nom, string $courriel, \DateTimeImmutable $quand): ResultatInvitation;
public function renvoyer(int $artisanId, int $personneId, \DateTimeImmutable $quand): void;
public function annuler(int $artisanId, int $personneId): void;
public function retirer(int $artisanId, int $personneId, \DateTimeImmutable $quand): void;
public function rejoindre(string $jeton, string $nom, string $motDePasse, \DateTimeImmutable $quand): ?array; // la personne, ou null

// src/Compte/Prorata.php (à créer)
public static function deduction(array $abonnementSolo, \DateTimeImmutable $jour): int;  // centimes, arrondi aux 5 ct vers le haut, en faveur du client (D-0112)

// src/Paiement/PassageEquipe.php (à créer)
public function apresPaiement(int $abonnementEquipeId, \DateTimeImmutable $maintenant): void;

// changées
Authentification::connecter(Request, string $courriel, string $motDePasse): ResultatConnexion;  // artisan, puis personne
Authentification::ouvrirSession(Request, int $artisanId, int $versionSession, bool $secondFacteurPasse = false, ?string $apres = null, ?int $personneId = null): Ouverture;
Authentification::personneConnectee(Request): ?int;                    // à créer ; null : le titulaire
DepotOffres::liste(Portee, …, ?int $dictePar = null): array;
FactureAbonnement : 'lignes' => list<array{libelle: string, montant: int}> à la place de 'ligne' et 'montant'
```

## Décisions fragiles

1. J'ai supposé que trois endroits seulement posent une adresse de connexion sur `artisan` (relevé par grep le 14.12).
   S'il en existe un autre, une adresse de membre peut ouvrir un second compte : le lot 2 ajoute le contrôle là aussi.
2. J'ai supposé qu'un abonnement ouvert avec `reduit_restant = 1` sans code de promotion passe tel quel dans
   `TraitementPayrexx` (le contrôle « montant faux » compare au montant réduit, `aRamener` n'exige pas de code, relu).
   Si le webhook refuse ou si `PUT Subscription` échoue sur un abonnement neuf, le lot 6 est à refaire avec deux
   abonnements Payrexx.
3. J'ai supposé qu'une personne retirée n'a besoin du message « Votre accès … a été retiré. » qu'à la chute de sa
   session ; ensuite son adresse est libre et la connexion répond comme pour une adresse inconnue. Si Xavier veut le
   message à chaque essai, il faut garder l'adresse retirée à part (lot 4).

## Lots

Commande de vérification de chaque lot, dans WSL : `cd ~/offreGen-equipe && vendor/bin/phpunit` (suite complète, base
de test à soi, voir la mémoire « Base de test partagée ») et `vendor/bin/phpstan analyse`. Sortie attendue : `OK`, 0
erreur. Le profil `.claude/atoz-profile.md` dit encore « à créer » pour ces deux commandes : à corriger au lot 0.

| # | Objectif | Fichiers touchés | Test écrit dans le lot | Dépend de |
|---|---|---|---|---|
| 0 | Traceur : la rubrique Équipe s'affiche dans les réglages du titulaire avec une liste écrite en dur ; rien d'autre ne change. Profil corrigé. | `config/routes.php`, `ReglagesControleur.php`, `templates/refonte/_reglages_liste.html.twig`, `reglages_cadre.html.twig`, gabarit à créer `_reglages_equipe.html.twig` | `tests/Http/ReglagesEquipeTest.php` (titulaire Équipe la voit, Solo non : D-0127) | |
| 1 | Migration additive : table `personne`, colonnes `dicte_par`, `personne_id`, `vue_offres`. Jouable sans arrêt, annulable, sans reprise. | `migrations/Version20261214200001.php` (à créer) | `tests/Donnees/SchemaPersonneTest.php` (colonnes présentes, une adresse en double refusée, `offre.dicte_par` NULL par défaut) | |
| 2 | Un membre se connecte, change et retrouve son mot de passe ; sa session tombe quand sa version change ; une adresse de membre ne peut ouvrir aucun autre compte. Les comptes existants entrent comme avant, sans retouche de leurs tests. | `Authentification.php`, `LiensAcces.php`, `MotDePasseControleur`, `DepotArtisans.php`, `DepotEssaisSite.php`, `DepotEquipe.php`, `DepotPersonnes.php` (à créer) | `tests/Compte/ConnexionMembreTest.php` | 1 |
| 3 | Droit « titulaire » : un membre reçoit 404 sur chaque route réservée, même par l'adresse. | `Route.php`, `Noyau.php`, `config/routes.php` | `IsolationRoutesTest` étendu : chaque route « titulaire » appelée par un membre répond 404 | 2 |
| 4 | Inviter, renvoyer, annuler, retirer, rejoindre ; refus de l'adresse d'un autre compte ; lien expiré ; adresse prise entre-temps ; 20 invitations par jour au plus par entreprise. | `Collegues.php`, `Personnes.php`, `LiensAcces.php`, contrôleur à créer `EquipeControleur`, gabarits de la rubrique et de `/rejoindre`, courriel d'invitation | `tests/Compte/ColleguesTest.php` (places, 4e refusée, adresse prise, annuler libère, retirer fait tomber la session), `tests/Http/RejoindreTest.php` | 3 |
| 5 | Acheter Équipe dans l'application ; plus de délai de grâce (D-0269). | `Abonnement.php` (`EN_LIGNE`, `grace_jours` à 0), `AbonnementControleur.php` (`:254`, `:316`), gabarits des formules et de la fenêtre | `tests/Http/AchatEquipeTest.php` (mode simulé : la page part à 79 ou 852, l'invitation s'ouvre au paiement confirmé, Q1 A) | 4 |
| 6 | Passer de Solo à Équipe avec la déduction (depuis Solo à l'année : Équipe à l'année seulement, D-0364) ; facture à trois lignes ; Solo résilié chez Payrexx au paiement confirmé. | `Prorata.php`, `PassageEquipe.php`, `AbonnementControleur.php`, `DepotAbonnements.php`, `FactureAbonnement.php`, `templates/document/abonnement*.html.twig`, `Conteneur.php` | `tests/Compte/ProrataTest.php` (14.12, Solo au mois : 2265 ; arrondi vers le haut aux 5 ct, 22.645 donne 22.65 ; 31 et 30 jours ; Solo à l'année vers Équipe à l'année seulement, D-0364), `tests/Paiement/PassageEquipeTest.php` (webhook simulé : 5635 puis 7900, Solo résilié) | 5 |
| 7 | Qui a dicté : la dictée garde la personne ; « Dicté par » et sélecteur « Mes offres » / « Toutes » ; courriels de dictée à la personne. | `DepotEnregistrements`, `DepotOffres.php:336`, `AccueilControleur.php:67`, `accueil.html.twig`, `_liste_offres_pc`, `_rangee`, `Traiteur.php:352`, `:377` | `tests/Http/ListeOffresEquipeTest.php`, `tests/Offre/CourrielDicteeTest.php` | 2 |
| 8 | Ce que voit un membre : menu sans Mes prix, réglages réduits (I2), bloc « Géré par », message de retard D-0361, ordre des rubriques (I1). | gabarits de la coquille et des réglages, `ReglagesControleur.php` | `tests/Http/VueMembreTest.php` | 3, 7 |
| 9 | Formules au téléphone : carrousel à deux points, montant facturé en petit (D-0356), pour Solo comme pour Équipe. | gabarit des formules, `public/css/refonte-app.css` | contrôle `design-dicta` à 390, 1024, 1440 px ; glissement au doigt joué par Playwright | 5 |
| 10 | Administration : personnes de l'entreprise, changer de titulaire, fermer, rouvrir, effacement 30 jours après (sur le modèle de `SuppressionDemos`). | `AdminControleur.php:522`, `templates/admin/artisan.html.twig`, `SuppressionComptes.php` (à créer), migration de `ferme_le` sur `artisan` (lot à part, 10a) | `tests/Http/AdminEquipeTest.php`, `tests/Compte/SuppressionComptesTest.php` | 2 |

Les migrations (lots 1 et 10a) sont jouées à la main sur le test, puis en production par `outils/deployer-production.sh`,
sur accord de Xavier : elles vont dans les préalables de `RECETTE.md`.

## Ordre et charge

0 → 1 → 2 → 3 → 4 → 5 → 6, puis 7, 8, 9, 10 dans cet ordre. Le lot 2 est le premier risque de régression (SPEC,
risque 1) : il passe seul, suite complète verte, avant d'aller plus loin. Estimation : environ 34 h, dont 8 h pour les
lots 1 et 2.

## Hors de ce plan

- Réponses A2, C3, E1, F2, F3, I1, I2 du prototype : elles touchent les lots 4, 8 et 9, pas les lots 0 à 3.
