# Plan : suivi et relance des offres

Écrit le 2026-11-30 d'après `SPEC.md` et `MAQUETTE-relances-v4.html`. Il remplace le plan provisoire du 28.11 et ses deux sections de corrections (gardés dans `_archives/PLAN-2026-11-28-provisoire.md`). Aucune ligne de code n'existe.

Le mot « suivi » désigne déjà, dans le code, le suivi d'un commercial (`tests/Http/SuiviTest.php`). Tout ce chantier s'appelle donc `SuiviOffre`.

## Contrat technique

### Existant réutilisé (chemins vérifiés le 30.11, commit `72c58ca`)

| Maillon | Chemin | Ce qu'il fait aujourd'hui |
|---|---|---|
| Route de l'envoi | `config/routes.php` ligne 157, `OffreControleur::envoyee` | écrit `envoyee_le`, message « Offre N envoyée », renvoie sur l'offre |
| Écriture de l'envoi | `DepotOffres::marquerEnvoyee` (ligne 295) | `UPDATE offre SET envoyee_le` : écrase la date précédente |
| Partage du téléphone | `templates/apercu_pdf.html.twig` (formulaire `data-apres-partage`), `public/js/apercu-pdf.js` (`navigator.share`, ligne 117) | envoie le formulaire quand le partage aboutit |
| Date de fin de validité | `OffreControleur::vueDocument` (ligne 250) | `(modifiee_le ?? cree_le)`, à Zurich, plus `validiteJours` des conditions de l'offre |
| Lignes à relire | `AccueilControleur::totauxEtARelire` | donne le nombre de lignes à relire par offre |
| Liste et tris | `AccueilControleur::liste`, `TRIS`, `templates/accueil.html.twig` (pastille ligne 80) | « N à relire » ou « Prête » |
| Offre | `templates/offre.html.twig` : `#etat-offre` (ligne 33), `bandeau-renvoi` (ligne 103), `#actions-offre` (ligne 106) | |
| Facturer | `FactureControleur::nouvelle` (fenêtre), `creer` (transaction, `DepotOffres::verrouiller`) | |
| Message avec action | `Flash::dire($requete, 'annuler', ['action' => ..., 'texte' => ...])`, rendu dans `templates/base.html.twig` (ligne 36) | bouton « Annuler » : son libellé est à rendre réglable pour « Pas envoyée » |
| Refus d'un geste | `Http\Conflit`, attrapé par `Noyau` (ligne 184) | |
| Morceaux de page | `Http\Morceaux`, `public/js/fluide.js` | une action renvoie les éléments changés |
| Fenêtre | `templates/_feuille.html.twig`, liens `data-en-feuille` | |
| Geste rejoué | `DepotEnvois` (clé unique `X-Cle-Envoi`) | |
| Courriel | `Systeme\Courriel` (fabriques statiques), `Messagerie`, `MessagerieRedirigee` | |
| Cases des courriels | `ReglagesCourrielsControleur`, `DepotReglages::courrielOffrePrete` | |
| Cron | `bin/rappeler-demos`, `Compte\RappelsDemo::envoyer` (noté avant l'envoi) ; pose du cron dans `docs/DEPLOIEMENT.md` ligne 57 | |
| Écritures des lignes | interface `Donnees\SupportLignes`, mise en œuvre par `DepotOffres` | |

### Structures (migration du lot 1)

Table `offre`, colonnes ajoutées (dates en UTC, comme le reste) :

| Colonne | Type | Rôle |
|---|---|---|
| `premier_envoi_le` | DATETIME NULL | repris de `envoyee_le` pour les offres déjà envoyées |
| `acceptee_le` | DATETIME NULL | |
| `acceptee_apres_relance` | TINYINT(1) NOT NULL DEFAULT 0 | une relance au moins était notée depuis le dernier envoi |
| `refusee_le` | DATETIME NULL | |
| `refus_motif` | VARCHAR(20) NULL | `prix`, `autre_artisan`, `reporte` |
| `classee_le` | DATETIME NULL | écrit par le cron, lu par le récapitulatif |
| `rouverte_le` | DATETIME NULL | remise en attente après la fin de validité : ni rappel ni classement ensuite |
| `rappel_reporte_au` | DATE NULL | jour de Zurich |
| `relances_depuis_envoi` | TINYINT UNSIGNED NOT NULL DEFAULT 0 | |
| `derniere_relance_le` | DATETIME NULL | |

Table `offre_evenement` (l'historique, et ce qu'un envoi a remplacé) : `id` BIGINT, `artisan_id` INT, `offre_id` INT, `quand` DATETIME, `genre` VARCHAR(24), `detail` JSON NULL, `annule_le` DATETIME NULL ; index `(artisan_id, offre_id, quand)`. Genres : `envoi` (détail : les colonnes de suivi d'avant), `envoi_retire`, `relance_message`, `relance_telephone`, `appel_sans_reponse`, `rappel_reporte`, `acceptee`, `refusee` (détail : motif), `classee`, `attente`.

Réglages de l'artisan : `courriel_suivi` TINYINT(1) NOT NULL DEFAULT 1, `courriel_suivi_envoye_le` DATETIME NULL, `suivi_presente_le` DATETIME NULL.

### Endpoints

Tous `Route::ARTISAN`, filtrés par l'artisan de la session ; les POST portent le jeton CSRF et la clé d'envoi, répondent 303 vers l'onglet « Suivi » de l'offre (ou la liste), morceaux de page compris.

| Route | Verbe | Entrée | Effet et sortie |
|---|---|---|---|
| `/offres/{id}/envoyee` (existante) | POST | rien | note l'envoi et ce qu'il remplace ; message « Envoi noté. Rappel dans 7 jours si le client ne répond pas. » avec « Pas envoyée » |
| `/offres/{id}/envoi/retirer` | POST | rien | rend l'état d'avant ; 409 si une relance ou une réponse est notée depuis |
| `/offres/{id}/suivi` | GET | | l'offre, onglet « Suivi » |
| `/offres/{id}/relancer` | GET | | fenêtre : message prêt, « Envoyer ce message », « Appeler », report |
| `/offres/{id}/relances` | POST | `canal` = `message` ou `telephone` | note la relance ; message « Relance notée. » et la suite |
| `/offres/{id}/appel` | GET | | fenêtre « Résultat de l'appel » |
| `/offres/{id}/rappel` | POST | `jours` = 1 ou 3 | reporte le rappel ; `jours=1` note « appel sans réponse » |
| `/offres/{id}/refus` | GET | | fenêtre des trois motifs |
| `/offres/{id}/reponse` | POST | `reponse` = `acceptee`, `refusee`, `classee` ou `attente` ; `motif` ; `suite` = `facturer` | note la réponse, « Annuler » dans le message ; `suite=facturer` renvoie sur `/offres/{id}/facturer` |
| `/offres/{id}/reactualiser` | POST | rien | remet l'offre à la date du jour (`modifiee_le`), la rouvre si elle était classée ; elle passe « À renvoyer » |
| `/offres/{id}/verrou` | GET | | fenêtre « Offre acceptée, verrouillée » |
| `/offres/{id}/facturer` (existante) | GET | | offre pas encore acceptée : la fenêtre « Cette offre n'est pas encore acceptée » à la place du formulaire |
| `/offres/{id}/facturer` (existante) | POST | inchangé | note l'offre acceptée dans la même transaction si elle ne l'était pas |
| `/` (existante) | GET | `filtre` = `afaire`, `attente`, `acceptees` | la liste filtrée ; `tri` inchangé |
| `/chiffres` | GET | | « Mes chiffres » |
| `/suivi/nouveau` | GET, POST | | l'écran « Nouveau » ; POST le marque vu |
| `/reglages/courriels` (existantes) | GET, POST | case `courriel_suivi` | |
| `/suivi-des-offres` | GET | | page publique, `Route::PUBLIC`, lot 8 |

Toute route d'écriture d'une offre acceptée répond 409 (`Conflit`) avec le texte du verrou.

### Flux, de bout en bout

1. **Envoyer.** `apercu-pdf.js` (partage abouti) envoie le formulaire `data-apres-partage` : `OffreControleur::envoyee`, puis `DepotSuiviOffres::noterEnvoi` (transaction : événement `envoi` avec l'état remplacé, colonnes remises à zéro), puis `Flash` avec action, puis l'offre. La liste et l'offre lisent `SuiviOffre::etat`.
2. **Relancer.** L'onglet « Suivi » ouvre la fenêtre (`data-en-feuille`). « Envoyer ce message » : `navigator.share` avec le texte et le PDF (à créer dans `apercu-pdf.js` ou un fichier voisin), puis POST `/relances`. « Appeler » : lien `tel:`, puis au retour (`visibilitychange`) la fenêtre « Résultat de l'appel ».
3. **Répondre.** POST `/reponse` : `DepotSuiviOffres::repondre`. Les écritures de `DepotOffres` refusent ensuite l'offre acceptée.
4. **Le temps.** `bin/rappeler-offres` (cron, à créer) : classe les offres échues depuis 14 jours (`classee_le`), puis, le lundi et le mercredi après 7 h à Zurich, envoie le courriel groupé aux comptes dont la case est cochée, une fois par jour au plus (`courriel_suivi_envoye_le`, écrit avant l'envoi).
5. **Lire.** `/chiffres` et l'aperçu de la liste lisent `DepotSuiviOffres::chiffres`.

## Signatures

```php
namespace OffreGen\Offre;

final class SuiviOffre
{
    public const PRETE_JOURS = 2;
    public const PRETE_FIN_JOURS = 14;
    public const RELANCE_JOURS = 7;
    public const CLASSEMENT_JOURS = 14;

    /** @param array<string, mixed> $offre la ligne de la table offre */
    public static function etat(array $offre, int $aRelire, int $validiteJours, \DateTimeImmutable $maintenant): EtatSuivi;
    public static function finValidite(array $offre, int $validiteJours): \DateTimeImmutable;
    public static function message(EtatSuivi $etat, array $offre, string $signataire): string;
    public static function suite(array $offre, int $validiteJours, \DateTimeImmutable $maintenant): string;
}

final class EtatSuivi
{
    public function __construct(
        public readonly string $cle,        // a_relire, prete, a_envoyer, a_renvoyer, attente, relancee, a_relancer, acceptee, refusee, classee
        public readonly string $pastille,
        public readonly string $phrase,
        public readonly ?string $couleur,   // null, 'jaune', 'rouge'
        public readonly ?string $message,   // null, 'premiere', 'deuxieme'
        public readonly bool $retirable,
        public readonly bool $aClasser,
    ) {}
    public function aFaire(): bool;
}
```

```php
namespace OffreGen\Donnees;

final class DepotSuiviOffres
{
    public function __construct(private readonly Base $base, private readonly Portee $portee);
    public function noterEnvoi(int $offreId, \DateTimeImmutable $quand): void;
    public function retirerEnvoi(int $offreId, \DateTimeImmutable $quand): bool;
    public function noterRelance(int $offreId, string $canal, \DateTimeImmutable $quand): void;
    public function reporter(int $offreId, int $jours, bool $appelSansReponse, \DateTimeImmutable $quand): void;
    public function repondre(int $offreId, string $reponse, ?string $motif, \DateTimeImmutable $quand): void;
    public function classer(int $offreId, \DateTimeImmutable $quand): bool;
    public function reactualiser(int $offreId, \DateTimeImmutable $quand): void;
    /** @return list<array{quand: string, genre: string, detail: array<string, mixed>|null}> */
    public function historique(int $offreId, int $limite = 5): array;
    /** @return array{apres_relance: array{n: int, centimes: int}, acceptees: array{n: int, centimes: int}, attente: array{n: int, centimes: int}, pretes: array{n: int, centimes: int}, perdues: array{n: int, centimes: int}} */
    public function chiffres(\DateTimeImmutable $depuis, \DateTimeImmutable $maintenant): array;
}
```

`DepotOffres` : chaque écriture (les méthodes de `SupportLignes`, `modifierTitre`, `modifierChantier`, `changerRabais`, `changerConditions`, `changerTexte`, `changerRepresentant`, `rattacherClient`, `changerPiece`, `renommerPiece`, `changerNature`, `retenir`, `prendrePrixDicte`, `oublierPrixDicte`) appelle `private function exigerModifiable(int $id): void`, qui lève `Conflit` si `acceptee_le` est posé.

`Compte\RappelsOffres::envoyer(): int` (classement, puis courriel) ; `Systeme\Courriel::offresASuivre(array $aFaire, array $classees, string $lien): self`.

## Décisions fragiles

1. La fin de validité est celle du PDF, date de l'offre (`modifiee_le ?? cree_le`) plus la validité : confirmé par Xavier le 30.11. Reste fragile : j'ai lu « réactualiser » comme un geste qui remet l'offre à la date du jour et la passe « À renvoyer ». S'il voulait seulement la rouvrir, le geste se réduit à « Remettre en attente » et la route `/reactualiser` tombe.
2. J'ai supposé que les colonnes ajoutées à `offre` suffisent pour calculer l'état de 500 offres sans lire `offre_evenement`. Si une règle demande plus que la date de la dernière relance, le lot 5 doit lire l'historique groupé.
3. J'ai supposé que toute écriture d'une offre passe par `DepotOffres`. Si un autre chemin écrit des lignes d'offre (import, facture corrigée ligne par ligne), le verrou fuit : le test du lot 3 liste les méthodes par réflexion, il ne voit pas un `UPDATE` écrit ailleurs.

## Lots

Le chantier traverse la base, le serveur et l'écran : le lot 0 est un traceur.

| Lot | Objectif | Fichiers | Test écrit dans le lot | Vérification | Dépend de | Heures |
|---|---|---|---|---|---|---|
| 0 · Traceur | Une offre envoyée montre les onglets « Offre » et « Suivi » ; « Suivi » affiche une phrase en dur, en morceau de page | `config/routes.php`, `SuiviOffreControleur` (à créer), `templates/offre.html.twig`, `templates/offre_suivi.html.twig` (à créer), `public/css/app.css` | `tests/Http/SuiviOffreEcranTest.php` : les onglets existent pour une offre envoyée, pas pour une offre prête ; l'artisan B reçoit 404 sur l'offre de A | `vendor/bin/phpunit --filter SuiviOffreEcran` vert ; capture de l'offre sur `php -S` | rien | 3 |
| 1 · Migration | Colonnes, table `offre_evenement`, reprise de `premier_envoi_le` | `migrations/Version20261130…php` | `tests/Donnees/ColonnesSuiviTest.php` | migration jouée sur la base de test locale, test vert | rien | 2 |
| 2 · La règle | `SuiviOffre::etat`, `finValidite`, `message`, `suite` | `src/Offre/SuiviOffre.php`, `src/Offre/EtatSuivi.php` | `tests/Offre/SuiviOffreTest.php` : une table de cas jour par jour (J0 à J46) pour une offre sans réponse, avec et sans relances ; prête J0 à J16 ; modifiée ; reportée ; rouverte ; acceptée renvoyée ; minuit à Zurich ; les deux messages ; aucun rappel lié à la validité | `vendor/bin/phpunit --filter SuiviOffreTest` vert, PHPStan vert | 1 | 6 |
| 3 · Les gestes | Envoi et son retrait, relance, report, réponse, verrou, facturer | `src/Donnees/DepotSuiviOffres.php`, `DepotOffres.php`, `OffreControleur.php`, `FactureControleur.php`, `SuiviOffreControleur.php`, `Conteneur.php`, `routes.php`, `base.html.twig` (libellé de l'action) | `tests/Http/SuiviOffreGestesTest.php` : chaque geste et son état ; retrait refusé après une relance ; geste rejoué par clé unique ; `tests/Http/VerrouOffreTest.php` : chaque écriture publique de `DepotOffres` refuse une offre acceptée (liste par réflexion) ; `IsolationRoutesTest` étendu aux routes nouvelles | suite `Http` verte | 1, 2 | 7 |
| 4 · L'offre | Onglet « Suivi » réel, fenêtres (relance, résultat de l'appel, refus, verrou, facturer), partage du message | `offre_suivi.html.twig`, `relancer.html.twig`, `appel_resultat.html.twig`, `refus.html.twig`, `verrou.html.twig`, `facturer_accepter.html.twig` (à créer), `apercu-pdf.js`, `fluide.js`, `app.css` | tests d'écran des cinq fenêtres ; parcours Playwright local avec `navigator.share` simulé (piège du 22.11, mémoire Playwright) | captures regardées (clair, sombre, 390 px) ; mesure : 170 pixels de lignes au moins à l'ouverture | 0, 3 | 7 |
| 5 · La liste | Pastilles, bordures jaune et rouge, ordre, filtre, « Trier », aperçu | `AccueilControleur.php`, `accueil.html.twig`, `_liste_offres_pc.html.twig`, `app.css`, `fluide.js` (le tri se fait dans le navigateur) | `tests/Http/ListeSuiviTest.php` : ordre, couleurs, quatre filtres, états vides | captures regardées ; guide de la démo rejoué | 2, 3 | 5 |
| 6 · Mes chiffres | Écran, entrée dans « Plus », aperçu | `ChiffresControleur.php`, `chiffres.html.twig` (à créer), `plus.html.twig` | `tests/Http/ChiffresTest.php` sur un jeu d'offres connu ; isolation | chiffres de l'écran relus contre la base | 3 | 3 |
| 7 · Le temps | Classement, courriel groupé, case des réglages | `bin/rappeler-offres`, `src/Compte/RappelsOffres.php`, `Courriel.php`, `ReglagesCourrielsControleur.php`, `reglages_courriels.html.twig`, `DepotReglages.php`, `docs/DEPLOIEMENT.md` | `tests/Compte/RappelsOffresTest.php` : lundi et mercredi seulement, un par jour, rien si rien n'attend, récapitulatif des classées, case décochée, compte de démonstration exclu | suite verte ; un courriel lu dans `MessagerieFichier` | 2, 3 | 5 |
| 8 · L'accueil et la page | Écran « Nouveau » montré une fois ; page publique | `suivi_nouveau.html.twig`, `suivi_des_offres.html.twig` (à créer), `site.css`, `site.js` (la calculette, sans script en ligne) | `tests/Http/SuiviNouveauTest.php`, `EcransPublicsTest` étendu | captures regardées | 5, et la validation de l'onboarding par Xavier (page et chiffres à l'arrêt depuis le 30.11) | 3 |
| 9 · Revue et recette | Revue lourde (accès aux données, courriels), recette cliquée, `RECETTE.md` | `REVUE.md`, `RECETTE.md` | | suite complète, PHPStan, sonde d'exposition | tous | 5 |

Total : 46 heures, estimation de Claude sans mesure. Les lots 0 à 5 forment une version utilisable seule (30 heures).

La migration du lot 1 alimente les préalables de la recette : elle se joue sur le test avant tout le reste.

## Ce que ce plan ne sait pas encore

- La fenêtre « Résultat de l'appel » au retour d'un appel, sur un vrai iPhone : `non_verifie` tant que Xavier ne l'a pas essayée.
- L'accord de Xavier sur ma lecture de X3 (lots 2, 3 et 4). Les lots 0 et 1 n'en dépendent pas. Le lot 7 attend deux précisions : le choix des jours par l'artisan, et ce que le courriel nomme (toutes les offres rouges, ou chacune une fois).
- La période de « Mes chiffres » (risque 2 de la SPEC) : année civile par défaut.
