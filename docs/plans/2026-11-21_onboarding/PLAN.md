# PLAN : onboarding du commercial et de l'artisan

Écrit le 2026-11-22, phase 4, après le gate visuel (maquettes v2 à v6 validées, réponses dans `ETAT.md`). Base : `origin/chantier-voix-offre`, tête `aa5ea49`. Chaque maillon cité ci-dessous a été lu à ce commit, ou porte « à créer ».

Ce que le plan construit, en une phrase par partie :
- **Commercial :** trois écrans de bienvenue, puis un guide à anneau jusqu'à sa démo d'entraînement, avec retour direct dans son espace ; l'aide à la vente ; son suivi (démos en cours et leur activité, chiffres), puis sa part quand les paiements existeront.
- **Artisan en démo :** le guide à anneau (micro, conseils, « Terminer », l'attente, les repères 1, 2, 3), une attente sans promesse de courriel, la fin de démo appliquée (dictée et import refusés après `demo_fin`, écran de fin, fenêtre des deux derniers jours).
- **Artisan qui passe à l'essai :** la mise en route en cinq étapes (entreprise et IBAN, TVA en quatre boutons, logo, modèle et couleur en blocs, prix), sans rejouer le guide ; l'avertissement avant l'envoi d'une offre au nom provisoire.

Ce que le plan ne construit pas : l'aide et les questions (chantier support, décision T11), « Ce qu'on ne dit pas » (O31, en attente), les paiements (lot B3 de l'administration), la règle complète de commission (Xavier l'écrit ailleurs).

## Contrat technique

### Endpoints

| Route | Verbe | Droit | Entrée | Sortie | Lot |
|---|---|---|---|---|---|
| `/guide/fini` | POST | ARTISAN | `_csrf`, `etat` ∈ {`fini`, `quitte`} | 204 ; 422 si `etat` inconnu | 3 |
| `/guide/revoir` | POST | ARTISAN | `_csrf` | 303 vers `/` | 3 |
| `/import` (existant) | POST | ARTISAN | inchangée | 410 + `demo_terminee.html.twig` si démo et `demo_fin` passée | 2 |
| `/fin-de-demo` | GET | ARTISAN | rien | 200 `demo_terminee.html.twig` pour une démo finie, 404 sinon | 2 |
| `/bienvenue/{etape}` (existant) | GET, POST | ARTISAN | étapes `entreprise`, `tva`, `logo`, `marque`, puis renvoi vers `/vos-prix` | inchangée | 4 |
| `/admin/aide-vente` | GET | EQUIPE | rien | 200 `admin/aide_vente.html.twig` | 6 |
| `/admin/suivi` (existant, ossature) | GET | EQUIPE | rien | 200 `admin/suivi.html.twig`, portée de `PorteeEquipe` | 7 |
| `/admin/bienvenue` | GET | EQUIPE | `?ecran=1..3` | 200 `admin/bienvenue.html.twig` | 8 |
| `/admin/bienvenue/vu` | POST | EQUIPE | `_csrf` | 303 vers `Role::accueil()` | 8 |
| `/admin/demos/entrainement` | POST | EQUIPE | `_csrf`, `metier` | 303 vers `/` dans la session de la démo d'entraînement | 8 |
| `/retour-espace` | POST | ARTISAN, et seulement si la session porte un retour d'équipe valide | `_csrf` | 303 vers `/admin/suivi` ; 404 sans retour valide | 8 |
| `/admin/equipe/{id}/part` | POST | ADMIN | `_csrf`, `taux` entier 0 à 50 | 303 vers `/admin/equipe/{id}` ; 422 hors bornes | 9 |

Toute route neuve entre dans `tests/Http/DroitsEquipeTest.php` et `tests/Http/IsolationRoutesTest.php` (les tests qui parcourent toutes les routes, `CODING_RULES.md`, Données et sécurité).

### Structures

Colonnes ajoutées à `artisan` (lot 1, additives, toutes nulles ou avec défaut) :

| Colonne | Type | Sens |
|---|---|---|
| `guide_artisan_le` | `DATETIME NULL` | guide de l'artisan fini ou quitté ; null = à montrer |
| `guide_equipe_le` | `DATETIME NULL` | bienvenue du commercial vue ; null = à montrer à l'entrée dans `/admin` |
| `entrainement` | `TINYINT(1) NOT NULL DEFAULT 0` | démo d'entraînement d'un membre : hors limite de 10 par jour, `apporte_par` vide |

Colonne ajoutée au lot 9 seulement (pas de colonne morte avant) : `artisan.part_pour_cent SMALLINT UNSIGNED NULL` (null = 10 %).

Session (lot 8) : `retour_equipe` = `{membre: int, version: int, demo: int}`, posée par `/admin/demos/entrainement`, lue et effacée par `/retour-espace`.

Ligne du suivi (lot 7), produite par `DepotEquipe::suivi` (à créer) :

```
array{id: int, entreprise: string, metier: string|null, ouverte_le: string|null, demo_fin: string,
      dictees: int, derniere_dictee: string|null, entrainement: int}
```

Chiffres du suivi : `array{amenes: int, essai: int, abonnes: int}` ; « abonné » = compte hors démo sans `offres_max` jusqu'au lot B1 de l'administration (formule), qui redéfinira ce compte.

Part du commercial (lot 9, après B3) : `array{taux: list<int>, mensuels_centimes: int, annuels: list<array{entreprise: string, centimes: int, arrive_le: string, taux: int}>, detail: list<array{entreprise: string, sorte: 'mensuel'|'annuel', centimes: int, arrive_le: string, taux: int}>}`. Montants en centimes, hors TVA.

Textes (lot 1bis) : `config/textes-onboarding.json`, liste `{id, ecran, lecteur, texte}`, versée depuis `textes.json` de la maquette, insécables posées dans le fichier. Lue par la fonction Twig `texte(id)` (à créer) ; un identifiant inconnu lève une exception en test et en développement.

### Flux

1. **Guide de l'artisan.** `DemoControleur::ouvrir` ouvre la session de la démo (existant) → `AccueilControleur::liste` rend « Offres » → la fonction Twig `guide_artisan()` (à créer, `Conteneur`) lit `guide_artisan_le` par `DepotReglages` → si null et que le compte est une démo ou un essai sans démo, le gabarit inclut `_guide_artisan.html.twig` (étapes en `data-guide-*`) → `public/js/guide.js` (à créer) pose l'anneau et la bulle, avance au toucher de la cible, passe d'un écran à l'autre (liste, feuille des conseils, enregistrement, attente, première offre) en gardant l'étape dans `sessionStorage` → au dernier « Compris » ou à « Quitter le guide », `fetch` POST `/guide/fini` → `DepotReglages::guideFini` (à créer) écrit la date. Le passage d'une démo à l'essai ne remet pas la colonne à null : le guide ne se rejoue pas (O1).
2. **Fin de démo.** `ImportControleur::envoyer` lit l'artisan (existant, ligne 46) → si `demo = 1` et `demo_fin` passée selon `Horloge`, 410 et `demo_terminee.html.twig` → le micro et « Importer » de la barre du bas mènent à `/fin-de-demo` quand la fonction Twig `demo()` (existante, `Conteneur.php` ligne 397) rend `jours = 0`.
3. **Passage à l'essai.** `DemoControleur::passer` (existant) → `Comptes::passerEnEssai` (existant) appelle `DepotReglages::rouvrirAssistant` (à créer : `reglages_faits_le = NULL`, IBAN gardé, contrairement à `assistantARefaire`) → `AccueilControleur::liste` renvoie vers `/bienvenue/entreprise` (existant, ligne 37) → étapes `entreprise`, `tva`, `logo`, `marque` → la dernière renvoie vers `/vos-prix` (existant) au lieu de `/`.
4. **Avertissement avant l'envoi.** `apercu_pdf.html.twig` (bouton `data-partager`, lignes 47 et 60) reçoit `nom_provisoire: bool` de son contrôleur, calculé par `Demos::estNomProvisoire(entreprise, metier, metierSaisi)` (à créer, même formule que `Demos::creer` ligne 60) → si vrai, le bouton ouvre la feuille d'avertissement ; « Envoyer quand même » continue le partage existant et le POST `/offres/{id}/envoyee`.
5. **Suivi.** `/admin/suivi` → `AdminControleur::suivi` (à créer, remplace `ossature('suivi')`) → `DepotEquipe::suivi(PorteeEquipe)` et `DepotEquipe::chiffres(PorteeEquipe)` (à créer, même filtre de portée que `COMPTES`, `DepotEquipe.php` ligne 28) → `admin/suivi.html.twig`. « Ouverte le » vient de la date d'usage du lien de démo (`LiensAcces::ouvrirDemo` → `marquerUtilise`, à relire au lot 7) ; « Pas encore dicté » = aucune dictée 48 heures après l'ouverture.
6. **Démo d'entraînement et retour.** `/admin/demos/entrainement` → `Demos::creerEntrainement` (à créer : `Demos::creer` sans la limite, `entrainement = 1`, `apporte_par` null) → `retour_equipe` en session, puis `Authentification::ouvrirSession` sur la démo → le ruban porte « Revenir à mon espace » → POST `/retour-espace` → contrôle : la session porte `retour_equipe`, la démo de la session est `retour_equipe.demo`, le membre existe, a un rôle, et sa `version_session` est inchangée → `ouvrirSession` sur le membre, `retour_equipe` effacé, geste noté par `JournalAdmin::noter`.
7. **Part du commercial (après B3).** La table des paiements du lot B3 porte le taux du commercial au moment où le paiement arrive (exigence de ce chantier sur B3, à écrire dans son plan) → `DepotEquipe::part(PorteeEquipe, mois)` (à créer) somme 10 % ou le taux noté, par paiement → `admin/suivi.html.twig`, encadré « Votre part ».

### Existant réutilisé

| Quoi | Chemin |
|---|---|
| Routes et droits | `config/routes.php`, `Route::ARTISAN`, `Route::EQUIPE`, `Route::ADMIN` |
| Rôles et page d'accueil par rôle | `src/Compte/Role.php` (`accueil()`) |
| Démo : création, limite, nom provisoire | `src/Compte/Demos.php` (`creer`, `PAR_JOUR`, ligne 60) |
| Démo : entrée, passage | `src/Http/Controleur/DemoControleur.php` (`ouvrir`, `passer`) |
| Passage à l'essai | `src/Compte/Comptes.php` (`passerEnEssai`) |
| Session | `src/Compte/Authentification.php` (`ouvrirSession`, `artisanConnecte`) |
| Assistant | `src/Http/Controleur/ReglagesControleur.php` (`ETAPES`, `etape`, `enregistrerEtape`, `passer`), `src/Donnees/DepotReglages.php` (`assistantFait`) |
| Marque | `templates/_reglages_marque.html.twig`, `src/Compte/Marque.php` |
| Prix un par un | `src/Http/Controleur/VosPrixControleur.php`, `templates/vos_prix.html.twig` |
| Ruban de démo | `templates/_ruban_demo.html.twig`, fonction Twig `demo()` |
| Comptes de l'équipe, portée | `src/Donnees/DepotEquipe.php` (`COMPTES`, `evenements`), `PorteeEquipe` |
| Journal des gestes | `src/Donnees/JournalAdmin.php` (`noter`) |
| Import et plafond | `src/Http/Controleur/ImportControleur.php` (ligne 46) |
| Envoi d'une offre | `templates/apercu_pdf.html.twig`, route `offre_envoyee` |

## Signatures

```php
// src/Compte/Demos.php
public static function estNomProvisoire(string $entreprise, ?string $metier, ?string $metierSaisi): bool;
public function creerEntrainement(PorteeEquipe $p, string $metier): int;

// src/Donnees/DepotReglages.php
public function rouvrirAssistant(): void;
public function guideFini(\DateTimeImmutable $quand): void;
public function guideAMontrer(): bool;
public function revoirGuide(): void;

// src/Donnees/DepotEquipe.php
/** @return list<array{id: int, entreprise: string, metier: string|null, ouverte_le: string|null, demo_fin: string, dictees: int, derniere_dictee: string|null, entrainement: int}> */
public function suivi(PorteeEquipe $p): array;
/** @return array{amenes: int, essai: int, abonnes: int} */
public function chiffres(PorteeEquipe $p): array;
public function bienvenueVue(int $membreId, \DateTimeImmutable $quand): void;
public function bienvenueAMontrer(int $membreId): bool;

// src/Compte/RetourEquipe.php (à créer)
public function poser(Request $requete, int $membreId, int $version, int $demoId): void;
/** Le membre à rouvrir, ou null : session sans retour, autre démo, membre sans rôle ou session du membre changée. */
public function membreARouvrir(Request $requete): ?array;
public function effacer(Request $requete): void;

// src/Http/Textes.php (à créer)
public function texte(string $id): string;

// Contrôleurs (à créer)
// GuideControleur::fini(Request): Response ; GuideControleur::revoir(Request): RedirectResponse
// AdminControleur::aideVente(): Response ; AdminControleur::suivi(): Response
// AdminControleur::bienvenue(Request): Response ; AdminControleur::bienvenueVue(Request): RedirectResponse
// AdminControleur::demoEntrainement(Request): RedirectResponse ; DemoControleur::retourEspace(Request): RedirectResponse
// DemoControleur::fin(Request): Response
```

## Décisions fragiles

1. J'ai supposé que « Demander un appel » du lot 6 de l'administration disparaît avec T11 : l'écran de fin et la fenêtre des deux derniers jours mènent vers « Aide et questions » du chantier support, et la table `demande_appel` reste inutilisée. Si Xavier veut garder un « Être rappelé » propre à la démo, le lot 2 gagne un formulaire et son courriel (environ 4 heures).
2. J'ai supposé que l'assistant change pour tous les comptes : `ETAPES` devient entreprise, TVA, logo, marque, puis « Vos prix » ; « Vos conditions » sort de l'assistant et reste dans les réglages. Si un essai sans démo doit garder ses conditions dans l'assistant, le lot 4 garde deux listes d'étapes.
3. J'ai supposé que le retour direct du commercial (O12) se fait par une marque en session, contrôlée par la `version_session` du membre, sans jeton à part. Si la revue lourde du lot 11 le refuse, le retour repasse par la page de connexion (variante A de la v2), et le lot 8 perd `RetourEquipe`.

## Lots

Estimations de Claude, en heures, à revoir en fin de lot. Base de test : `offregen_onboarding_test` (décision du 2026-11-21). Commande de base : `vendor/bin/phpunit --filter '<motif>'` dans `~/offreGen-onboarding`, sous WSL.

| # | Objectif | Fichiers touchés | Test écrit dans ce lot | Vérification | Dépend de | Estimation |
|---|---|---|---|---|---|---|
| 0 | Traceur : une étape de guide en dur sur « Offres », l'anneau et la bulle s'affichent, « Compris » appelle `/guide/fini` qui répond 204 sans rien écrire | `public/js/guide.js`, `public/css/guide.css` (à créer), `templates/base.html.twig`, `templates/accueil.html.twig`, `config/routes.php`, `src/Http/Controleur/GuideControleur.php` (à créer) | `tests/Http/GuideTest.php` : la page porte `data-guide`, POST sans CSRF 403, avec CSRF 204 | `--filter Guide` vert ; capture Playwright au téléphone, anneau sur le micro, image ouverte | rien | 3 |
| 1 | Migration : `guide_artisan_le`, `guide_equipe_le`, `entrainement` ; une démo existante n'est pas touchée | `migrations/Version20261122xxxxxx.php` (à créer) | `tests/Donnees/` : migration jouée, colonnes présentes, valeurs par défaut | `migrations:migrate` puis `migrations:up-to-date` sur la base du chantier, sorties collées | rien | 1 |
| 1bis | Textes : `config/textes-onboarding.json` et `texte(id)` ; insécables dans le fichier | `config/textes-onboarding.json`, `src/Http/Textes.php`, `src/Http/Conteneur.php` | `tests/Regles/TextesOnboardingTest.php` : chaque `texte('…')` des gabarits existe dans le fichier ; aucun tiret long ; insécable avant `: ; ! ?` et dans « » | `--filter TextesOnboarding` vert | rien | 2 |
| 2 | Fin de démo : import et dictée refusés après `demo_fin` (410), écran de fin, micro qui y mène, fenêtre des deux derniers jours une fois par jour et jamais pendant une dictée ; l'attente d'une démo ne promet plus de courriel | `src/Http/Controleur/ImportControleur.php`, `src/Http/Controleur/DemoControleur.php`, `templates/demo_terminee.html.twig` (à créer), `templates/enregistrement.html.twig`, `templates/_ruban_demo.html.twig`, `config/routes.php` | `tests/Http/FinDeDemoTest.php` : horloge avant et après `demo_fin` ; essai et compte jamais refusés ; texte de l'attente sans « courriel » pour une démo | `--filter 'FinDeDemo\|Import'` vert | 1bis | 5 |
| 3 | Guide de l'artisan : micro, conseils, « Terminer », l'attente, repères 1, 2, 3 et « Compris » ; à l'ouverture d'une démo et d'un essai sans démo, jamais après un passage ; « Quitter le guide » ; « Revoir le guide » dans « Plus » | `public/js/guide.js`, `public/css/guide.css`, `templates/_guide_artisan.html.twig` (à créer), `templates/accueil.html.twig`, `templates/enregistrement.html.twig`, `templates/offre.html.twig`, `templates/plus.html.twig`, `src/Donnees/DepotReglages.php`, `src/Http/Controleur/GuideControleur.php`, `src/Http/Conteneur.php` | `tests/Http/GuideTest.php` : montré à une démo neuve, pas après `/guide/fini`, pas après un passage à l'essai, montré à un essai sans démo ; `/guide/revoir` le remet | `--filter Guide` vert ; parcours Playwright au téléphone de bout en bout, captures ouvertes | 0, 1, 1bis | 8 |
| 4 | Mise en route en cinq étapes : entreprise et IBAN, TVA en quatre boutons, logo, modèle et couleur en blocs, puis « Vos prix » ; rouverte au passage à l'essai, IBAN gardé ; « Passer le guide » = « Plus tard » existant | `src/Http/Controleur/ReglagesControleur.php`, `templates/reglages_rubrique.html.twig`, `templates/_reglages_marque.html.twig` (partagé en `_reglages_logo` et `_reglages_modele_couleur`), `templates/_reglages_tva.html.twig`, `src/Compte/Comptes.php`, `src/Donnees/DepotReglages.php` | `tests/Compte/PassageEssaiTest.php` (étendu) : assistant rouvert, IBAN gardé ; `tests/Http/ReglagesRangesTest.php` (étendu) : ordre des étapes, dernière vers `/vos-prix` ; « Ma marque » des réglages inchangée | `--filter 'PassageEssai\|Reglages\|Marque'` vert ; parcours Playwright démo → essai, captures ouvertes | 1bis | 6 |
| 5 | Avertissement avant l'envoi d'une offre au nom provisoire, « Envoyer quand même » | `src/Compte/Demos.php`, `templates/apercu_pdf.html.twig`, contrôleur de l'aperçu, `public/js/guide.js` ou fichier propre | `tests/Compte/DemosTest.php` : `estNomProvisoire` ; `tests/Http/RenvoiOffreTest.php` (étendu) : feuille présente si nom provisoire, absente sinon | `--filter 'Demos\|RenvoiOffre'` vert ; capture | 1bis | 2 |
| 6 | Aide à la vente dans `/admin`, imprimable, sans « Ce qu'on ne dit pas » | `templates/admin/aide_vente.html.twig` (à créer), `templates/admin/_menu.html.twig`, `templates/admin/plus.html.twig`, `src/Http/Controleur/AdminControleur.php`, `config/routes.php`, `public/css/admin.css` | `tests/Http/DroitsEquipeTest.php` (étendu) : les trois rôles l'ouvrent, un artisan reçoit 404 | `--filter DroitsEquipe` vert ; capture téléphone et PC, aperçu d'impression | 1bis | 4 |
| 7 | Suivi : démos en cours et leur activité (ouverte le, dictées, jours restants, « Pas encore dicté » après 48 heures), amenés, à l'essai, abonnés ; l'administrateur voit tout, le commercial les siens ; démos d'entraînement à part | `src/Donnees/DepotEquipe.php`, `src/Http/Controleur/AdminControleur.php`, `templates/admin/suivi.html.twig` (à créer), `config/routes.php` | `tests/Http/SuiviTest.php` : chiffres sur un jeu connu, « Pas encore dicté » à 47 et 49 heures (horloge), isolation : le commercial A ne voit aucune démo du commercial B | `--filter 'Suivi\|IsolationRoutes'` vert | 1 | 6 |
| 8 | Arrivée du commercial : trois écrans de bienvenue au premier passage, guide à anneau jusqu'à la démo d'entraînement, démo d'entraînement hors limite et sans `apporte_par`, retour direct dans l'espace | `templates/admin/bienvenue.html.twig` (à créer), `src/Compte/RetourEquipe.php` (à créer), `src/Compte/Demos.php`, `src/Http/Controleur/AdminControleur.php`, `src/Http/Controleur/DemoControleur.php`, `templates/_ruban_demo.html.twig`, `config/routes.php` | `tests/Http/ArriveeCommercialTest.php` : bienvenue une seule fois ; démo d'entraînement hors limite, `apporte_par` vide ; `/retour-espace` 404 sans retour, 404 depuis une autre démo, 404 après changement de mot de passe du membre, 303 dans le cas normal | `--filter 'ArriveeCommercial\|DroitsEquipe\|IsolationRoutes'` vert ; parcours Playwright chronométré (critère : moins de dix minutes) | 0, 1, 3, 7 | 10 |
| 9 | Part du commercial et taux par commercial | migration `part_pour_cent`, `src/Donnees/DepotEquipe.php`, `templates/admin/suivi.html.twig`, `templates/admin/equipe.html.twig`, `src/Http/Controleur/AdminControleur.php` | `tests/Http/PartCommercialTest.php` : 10 % par défaut ; annuel compté une fois, le mois de son arrivée ; changement de taux sans effet sur le passé | `--filter PartCommercial` vert | lot B3 de l'administration | 5 |
| 10 | « Demander de l'aide » et l'écran de fin mènent à « Aide et questions » | `templates/plus.html.twig`, `templates/demo_terminee.html.twig`, `templates/_ruban_demo.html.twig` | `tests/Http/PagesTest.php` (étendu) : lien présent | `--filter Pages` vert | route du chantier support | 1 |
| 11 | Vérification, revue lourde (droits, session, retour d'équipe, isolation), recette | `REVUE.md`, `RECETTE.md` | suite complète | `vendor/bin/phpunit` et `vendor/bin/phpstan analyse`, sorties collées | 0 à 8 (9 et 10 s'ils sont débloqués) | 6 |

Ordre : 0, 1, 1bis, puis 2, 3, 4, 5, 6, 7, 8. Les lots 9 et 10 attendent des chantiers voisins ; la recette des lots 0 à 8 ne les attend pas. Total des lots 0 à 8 et 11 : 53 heures, estimation de Claude.

## Migrations et préalables de la recette

- Lot 1 : une migration additive, à jouer sur la base du chantier, puis sur le test au déploiement (`docs/DEPLOIEMENT.md`).
- Lot 9 : une migration additive, après celle du lot B3.
- Préalable de recette : un compte commercial sur le site de test, créé par Xavier depuis `/admin/equipe`, et une démo neuve.

## Coordination avec les chantiers voisins

- Administration (`2026-11-19_admin-comptes`) : ligne de reprise des lots 6 et 7 dans son `ETAT.md`, écrite au premier commit de code de ce chantier. Exigence pour B3 : la table des paiements note le taux du commercial à l'arrivée du paiement.
- Support (`2026-11-21_support`) : la route de « Aide et questions » débloque le lot 10. Le passage de `role` à `equipe_membre` (T5) touche `Role` et `PorteeEquipe`, que les lots 6 à 8 lisent : relire au début du lot 6 si son code est arrivé sur la branche.
- `public/js/app.js` et `public/css/app.css` restent intouchés (modifiés par d'autres sessions) : le guide vit dans `guide.js` et `guide.css`.

## Lot 12 : arrivée du commercial, version 2 (2026-11-27)

Ajouté après coup, sur la demande de Xavier du 27.11. Fait en code, en attente de ses réponses (`MAQUETTE-arrivee-commercial.html`).

- Arrivée : après la connexion ou le choix du mot de passe, un commercial qui n'a pas vu la bienvenue y arrive (`src/Http/Arrivee.php`, `ConnexionControleur`, `MotDePasseControleur`).
- Bienvenue en cinq écrans (`AdminControleur::ECRANS_BIENVENUE`, `templates/admin/bienvenue.html.twig`) : l'animation en 2 (`_animation_demo.html.twig`, `animation-demo.css`, `animation-demo.js`), les arguments en 4.
- « Vos questions » : `/admin/questions`, `templates/admin/questions.html.twig`, entrée dans « Plus », liens depuis la bienvenue et l'aide à la vente. Une question de plus : deux textes `q.N.q` et `q.N.r`.
- Aide à la vente : rubrique « Ce qui fait la différence », avec « À montrer ».
- Textes : `c.an.*`, `c.v*.*`, `q.*` dans `config/textes-onboarding.json`.
- Tests : `AnimationDemoTest`, `QuestionsEquipeTest`, deux tests de l'arrivée et les numéros d'écran dans `ArriveeCommercialTest`.
- Reste après les réponses de Xavier : appliquer ses choix de texte, commit, déploiement sur le test, recette sur iPhone avec un vrai courriel d'accès.

## Lot 13 : le compte gratuit ouvert par un commercial (2026-11-28)

Décidé par Xavier le 28.11 (« la démo devient créer un compte free »), maquette `MAQUETTE-compte-gratuit.html`, réponses G-1 à G-8 dans `ETAT.md`. Les textes des écrans sont dans `TEXTES-compte-gratuit.md` (relus par le relecteur XtraDev) : ils se copient tels quels dans `config/textes-onboarding.json`.

### Règles

- **R1, 5 offres en tout.** Un compte gratuit reçoit `CompteGratuit::OFFRES = 5` dictées, celle du rendez-vous comprise (Xavier, 28.11 : « 5 gratuit et c'est tout »). La règle « première dictée offerte » du même soir est retirée : `Demos::OFFERTES`, `Demos::comptees()`, leur emploi dans `Conteneur::plafondEssai` et dans les gabarits `admin/suivi`, `admin/artisan`, `admin/artisans`, la question `q.12`, le libellé « première offre faite » de l'animation et `PremiereOfferteTest`.
- **R2, le commercial prépare.** `/admin/demos/nouvelle` hors démo d'entraînement : titre « Nouveau compte gratuit », « Courriel du client », bouton « Préparer le compte ». Le compte préparé reste techniquement une démo (`demo = 1`, adresse fabriquée, `demo_fin` à 7 jours) tant que le client ne l'a pas ouvert ; jamais ouvert, il est supprimé par `SuppressionDemos` comme aujourd'hui.
- **R3, l'écran du code QR.** Sous-titre « Compte gratuit · métier », texte F. Le lien « Ouvrir la démo sur cet appareil » ne reste que pour la démo d'entraînement (G-2).
- **R4, le client crée son compte.** `GET /d/{jeton}` d'un compte préparé : écran A, avec le nom de la personne qui a présenté Dicta, le métier, les liens `/conditions` et `/protection-des-donnees`. `POST /d/{jeton}` : le courriel (tapé, ou déjà saisi par le commercial) ne doit appartenir à aucun compte, sinon 422 et le message du fichier de textes. Dans une transaction : `courriel` = le courriel tapé, `demo = 0`, `demo_fin = NULL`, `offres_max = CompteGratuit::OFFRES`, `cree_par` et `apporte_par` gardés, journal `compte_gratuit_cree`. La session s'ouvre, le client arrive sur ses offres. La démo d'entraînement d'un membre garde tout son parcours actuel.
- **R5, le courriel de confirmation (G-1 A, G-3).** Après la réponse : le courriel B, avec un lien de premier accès (7 jours, une fois) pour choisir le mot de passe, la réponse dirigée vers l'adresse de contact de XtraDev. Si le site n'envoie pas de courriels : le choix du mot de passe s'ouvre tout de suite, comme dans `DemoControleur::passer`. « Mot de passe oublié » doit marcher pour un compte qui n'a encore choisi aucun mot de passe.
- **R6, le ruban.** Un compte à plafond total, sans mois gratuit et hors démo, est un compte gratuit, qu'il vienne d'un commercial ou de l'administration : ruban « Compte gratuit · n offres restantes » (textes C), bouton « Voir les formules » vers `/formules`. Le ruban de la démo ne sert plus qu'à la démo d'entraînement.
- **R7, les formules et la fin (G-5).** Page `/formules` (compte connecté) : les deux formules et la phrase du prix de lancement (textes D), « Demander un appel », « Voir mes offres ». Quand les 5 offres sont utilisées, la même page porte le titre « Vous avez utilisé vos 5 offres gratuites » ; toucher le micro y mène, et le refus de l'import dit la phrase du fichier de textes. Le bouton « Choisir ma formule » attend le paiement (tâche Origin 469) : il n'est pas rendu tant qu'aucune route de paiement n'existe. Corriger et envoyer une offre restent possibles au plafond : un test le prouve.
- **R8, le suivi du commercial.** Un compte gratuit qu'il a amené reste dans son suivi et dans sa liste de clients, avec « n offres sur 5, la dernière le … ». Les libellés dessinés par l'animation de la bienvenue suivent les vrais écrans (`AnimationDemoTest` fait foi).
- **R9, la garde (G-6 A), première moitié.** Un compte gratuit dont aucun mot de passe n'a été choisi est supprimé 30 jours après sa création, par le passage de nuit qui supprime déjà les démos. La règle des 12 mois sans connexion vient au lot 14.
- **R10, ce qui ne bouge pas.** La démo d'entraînement (trois, puis une par mois), « Offrir des offres », le mois gratuit et « Passer à l'essai » (devenus inatteignables pour un client : retirés au lot 14), les rappels de fin de démo (ils ne trouvent plus de démo de client).

### Preuves attendues

- Tests écrits avant le code, par règle ; un test de non-régression pour la démo d'entraînement.
- Suite complète et `vendor/bin/phpstan analyse` verts ; `TextesOnboardingTest` vert (identifiants appelés, typographie).
- Parcours au navigateur sur le serveur local : préparer, scanner, créer, dicter jusqu'au plafond, page des formules.

### Lot 14, ensuite

Les 33 textes du commercial qui parlent encore de démo, de 7 jours et de 10 offres (aide à la vente, questions, bienvenue), passés par le relecteur ; la garde de 12 mois avec son courriel 30 jours avant ; le retrait du code mort (mois gratuit, passage à l'essai, rappels, écran de fin de démo pour un client) ; le chiffre 4 des conditions et la page Protection des données ; les données d'exemple effacées à l'abonnement (G-8 A, avec le paiement).

## Lot 13 b : retouches après la deuxième version du parcours (2026-11-30)

Décidé par Xavier le 30.11 sur `MAQUETTE-parcours-compte-gratuit.html` (Q-1 à Q-7, réponses dans `ETAT.md`). Les textes sont ceux du prototype, passés trois fois par le relecteur XtraDev ; ce qui en change ici repasse par lui.

### Règles

- **R11, les offres d'exemple partent à la création (Q-2 A).** Dans la transaction de `CompteGratuit::creer` : factures des offres d'exemple, offres d'exemple, clients d'exemple sans offre effacés, par les méthodes du passage à l'essai (`effacerDesOffresExemple`, `effacerExemples`, `effacerExemplesSansOffre`). Le catalogue garde ses lignes et ses prix d'exemple : ils chiffrent la première offre. La première offre dictée porte le numéro 1.
- **R12, deux courriels (Q-1, revu par Xavier le 30.11 au soir : « que ça fasse un mail direct. Et une fois que le gars a fait sa première offre, il reçoit un deuxième mail »).** Le premier part dès la création (prototype m1b) : créer son mot de passe, lien de premier accès (7 jours, une fois). Le second part à la première offre, par la passe de chaque minute de `bin/traiter-file` (`artisan.premiere_offre_courriel_le`) : sans mot de passe créé, il le redemande (prototype m1) ; mot de passe créé, il mène à l'offre (« Voir mon offre »). Aucun délai d'attente. Le courriel « offre prête » ne part ni à un compte sans mot de passe, ni pour la première offre d'un compte gratuit. Le site qui n'envoie pas de courriels ouvre le choix du mot de passe tout de suite. La phrase du registre du commerce attend le lot de la mise en route.
- **R13, la fenêtre de la dernière offre (Q-3).** La page d'une offre d'un compte gratuit dont les offres sont utilisées ouvre une fois (`artisan.fin_gratuite_vue_le`) la fenêtre du bas du prototype (d5) : « C'était votre dernière offre gratuite », la phrase des offres gardées, Solo et son prix (prix de lancement s'il est allumé), « Voir les formules » vers `/formules`, « Plus tard » vers la même offre. Sans JavaScript.
- **R14, les cartes des formules (Q-4).** `/formules` montre trois cartes : Solo, Équipe, Sur mesure. Chacune : sa phrase « pour », son quota, sa liste (le nombre de comptes, puis les cinq points communs : données en Suisse, dictée jusqu'à 30 minutes, offre en PDF à votre en-tête, facture avec QR-facture, lignes et prix d'exemple pour votre métier). Sur mesure : « Parlons-en », « Le nombre de comptes qu'il vous faut », « Le nombre d'offres qu'il vous faut » (ajout de Xavier), « Réserver un appel » vers `/demander-un-appel`. Les cinq points existent dans le code (vérifié le 30.11 : `DUREE_MAX_SECONDES` 1800, `Facture\QrFacture`, PDF de l'offre, `CatalogueFictif` pour 13 métiers, hébergement Infomaniak).
- **R16, une dictée en échec est rendue** (Xavier, 30.11 : « Toute offre qui n'est pas allée jusqu'au bout de la démarche, on la rend »). Le plafond ne compte pas les imports en échec (`DepotEnregistrements::recus`), pour tous les comptes à plafond.
- **R17, 10 offres au plus pour un compte gratuit** (Xavier, 30.11 : « limiter à 10 »). À la création : 5, plus les offres déjà offertes par le commercial, 10 au plus (8 offertes avant : 10 ; 3 : 8). Après : « Offrir des offres » par un commercial s'arrête à 10 en tout. L'administration n'a pas cette limite.
- **R18, retouches de texte** (Xavier, 30.11) : le singulier quand le compte n'a qu'une offre (« votre offre gratuite ») ; « En francs suisses. TVA en sus dès l'assujettissement. » sous les formules (Xavier : « il paye hors TVA. Et puis dès que la TVA s'ajoute, ben, j'ajouterai les éléments ») ; pas de numéro de téléphone dans la signature (« pour l'instant, je veux pas ») ; le métier « Paysagiste » au lieu de « Jardinier, paysagiste ».
- **Sans code pour l'instant.** Q-5 (portée des codes, tâche Origin 641, après l'appel Payrexx 568), Q-6 A (comportement actuel, rien à faire), Q-7 A (arrêt de l'abonnement à l'année : conditions et paiement), la bascule « À l'année », le titre « Vous avez chiffré », la mise en route par le registre (lot suivant).

### Preuves attendues

- Tests écrits avant le code, par règle ; migration additive (`bienvenue_le`, `fin_gratuite_vue_le`) ; suite complète, `phpstan` et `TextesOnboardingTest` verts.
- Les deux courriels lus dans `var/` (version texte et HTML), puis relus par le relecteur XtraDev.
- Parcours au navigateur : créer, dicter, recevoir le courriel, dicter jusqu'à la 5e offre, la fenêtre, les formules.

## Lot 15 : la mise en route par le registre (2026-12-01)

Décidé par Xavier les 30.11 et 01.12 sur `MAQUETTE-mise-en-route-registre.html` : P-3, P-4 et P-5 du prototype, puis M-1 à M-5, C-1, E-3, T-1, L-1, F-1, M-4, O-2, V-1, Z-1 et B-1 (réponses mot pour mot dans `ETAT.md`). Les textes d'écran sont ceux de la maquette, relus trois fois par le relecteur XtraDev (« Prêt ») ; ce qui en change ici repasse par lui.

### Règles

- **R19, la recherche au registre en direct (M-5 B).** `src/Entreprise/RegistreCommerce.php` (à créer, sur le modèle de `Adresse\RegistreSwisstopo`) interroge `https://lindas.admin.ch/query` depuis notre serveur, jamais depuis le navigateur. Requête SPARQL par l'index plein texte du registre (`luc-index:lindas_label`, début de chaque mot, tous les mots exigés), graphe `https://lindas.admin.ch/foj/zefix`, type `admin:ZefixOrganisation`, 8 résultats, une ligne par entreprise : raison de commerce (`schema:legalName`), rue, NPA, localité, IDE (identifiant `/UID/CHE…`). Délai de 3 secondes, en-tête User-Agent qui nomme Dicta (règles du registre). Route `GET /registre/recherche?q=` (`Route::ARTISAN`), JSON. Trois lettres au moins et une courte pause de frappe avant l'appel. Registre en panne ou délai dépassé : la saisie à la main s'ouvre. Sous les résultats : « Source : registre du commerce (Zefix) » (licence « Open use. Must provide the source. »). Mesuré le 01.12 : 0,23 à 0,72 seconde, trouvé ou non.
- **R20, le nom repris est figé (M-2 A).** `artisan.registre_le` (DATETIME NULL, à créer) note la reprise. Tant qu'il est posé, Nom et IDE sont en lecture seule, à l'étape 1 comme dans les réglages « Votre entreprise », avec « Ce n'est pas la bonne : chercher à nouveau ». L'adresse reste modifiable (le registre donne le siège, parfois celui d'une fiduciaire).
- **R21, hors registre (E-3).** Nom, adresse (suggestions swisstopo en service), IDE facultatif (LIDE art. 3 let. c ch. 2 et 3). Seul contrôle : le champ est rempli (B-1 : « si la personne veut mettre n'importe quoi, ça c'est son problème »).
- **R22, cinq étapes (L-1, F-1, T-1, P-4).** 1 « Votre entreprise » : un champ prérempli du nom tapé au rendez-vous, la recherche part à l'ouverture, « Elle n'est pas au registre » ouvre la saisie à la main ; pas de voix. 2 « Pour vous joindre » : téléphone, courriel pour vos clients, personne de contact, TVA en pastilles (`.puces deux` : Non assujetti, 8,1 %, 2,6 %, 3,8 %), ligne « Numéro de TVA » seulement avec un taux, préremplie « IDE suivi de TVA » quand l'IDE est connu. 3 « Votre logo » et 4 « Modèle et couleur » : les écrans d'aujourd'hui, renumérotés. 5 « Votre catalogue » : « Importer mes anciennes offres » vers `/import-catalogue` (en service, 3 imports par mois et 5 offres par import, environ CHF 0.01 l'import, banc du 20.11), « Terminer », et « Plus tard : menu Plus, « Importer d'anciennes offres ». » « Plus tard » à chaque étape ; « Passer le guide » disparaît ; l'IBAN, l'arrondi et l'activité quittent l'étape 1 pour les réglages ; « Vos prix » sort de la mise en route (P-5). « Terminer » et « Plus tard » ramènent à la page d'où l'artisan est venu (`retour`).
- **R23, la carte de l'offre (C-1, P-3).** En tête de chaque offre, tant qu'une donnée de base de R25 manque : « Votre entreprise n'est pas sur vos offres. » et « Ajouter mon entreprise ». Rien au rendez-vous.
- **R24, la TVA non définie (M-4, O-2).** `artisan.tva_pour_dix_mille` accepte NULL (migration additive ; les comptes existants gardent leur taux). Un compte gratuit créé après ce lot naît sans taux. Son offre est calculée sans TVA ; la ligne de TVA devient « Entreprise non définie, pas de TVA » avec « + TVA », qui ouvre la feuille « TVA de l'entreprise » (les pastilles de l'étape 2, « Enregistrer ») et règle le taux de l'entreprise, donc de toutes ses offres.
- **R25, pas d'envoi sans les données de base (M-3 A, V-1 A, B-1).** Données de base : le nom (le nom provisoire d'une démo ne compte pas), l'adresse, la TVA définie (« Non assujetti » compte). Sans elles, « Envoyer » de l'aperçu ouvre la feuille « Votre entreprise d'abord » (« Ajoutez le nom, l'adresse et la TVA de votre entreprise, puis envoyez. », « Ajouter mon entreprise », « Revenir à l'aperçu ») et rien ne part ; la route qui note l'envoi refuse aussi (409). Pour tous les comptes : démo, essai, gratuit, abonné (Xavier : « dans tous les cas »). L'avertissement du nom provisoire (O7, textes `w.*`, « Envoyer quand même ») est retiré.
- **R26, une ligne hors TVA (Z-1 A).** « hors TVA » sur la ligne du document au lieu de « TVA 0 % » ; aucune ligne « TVA 0 % sur … : 0.00 » dans les totaux, ni sur le document, ni sur l'écran de l'offre. `tests/Http/TvaHorsTvaTest.php` passe à ces libellés avant le code.

### Décisions fragiles

- Un seul parcours `/bienvenue` pour tous les comptes qui y passent, pas seulement les comptes gratuits (lecture de Claude : deux parcours divergeraient).
- Les factures suivent R25 (même geste « Envoyer », lecture de Claude). À confirmer par Xavier à la recette.

### Hors lot, signalé à Xavier

- L'IBAN « à la première facture » (P-5 A) n'existe pas : une facture sans IBAN sort sans section de paiement. Ni maquetté ni codé.
- Sans localité, l'aperçu signe « Peinture Morel, le 30.11.2026 ». R25 empêche l'envoi ; l'aperçu l'écrit encore.

### Preuves attendues

- Tests écrits avant le code, par règle. `RegistreCommerce` testé avec un client HTTP simulé et une réponse du registre enregistrée : la suite n'appelle jamais le registre.
- Migration additive (`registre_le`, `tva_pour_dix_mille` NULL), jouée sur la base de test et la base locale ; suite complète, `phpstan` et `TextesOnboardingTest` verts.
- Parcours au navigateur sur le serveur local : compte gratuit, première offre, la carte, les cinq étapes avec le vrai registre (quelques recherches, à la main), la saisie hors registre, « + TVA », l'envoi refusé puis permis, une démo refusée elle aussi. Captures regardées à 390 et 1280 px.
