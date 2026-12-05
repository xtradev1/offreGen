# Plan du lot 1 : versions automatiques de l'offre, envoi sur PC

Écrit le 2026-12-05 d'après `SPEC.md` (points 1 à 22) et les réponses de Xavier du même jour (`ETAT.md`). Référence visuelle : parcours 1 de `PROTOTYPE-cliquable.html`, variante « Proposé ». Aucune ligne de code n'existe. Les heures sont des estimations de Claude.

Le mot « version » désigne ici un PDF d'offre sorti de Dicta et gardé. Il ne paraît à l'écran que dans « Options avancées ».

> Écart au plan, décidé au lot 0 (05.12) : les PDF gardés vivent en base (`offre_version_pdf`), comme `facture_pdf`, et pas dans un dossier. `StockageVersions` et `VERSIONS_DOSSIER` n'existent pas ; `Versions` s'appelle `Http\VersionsOffre`. Détail : `ETAT.md`, « Décisions prises en codant ».

## Contrat technique

### Existant réutilisé (chemins vérifiés le 05.12, commit `1330a7a`)

| Maillon | Chemin | Ce qu'il fait aujourd'hui |
|---|---|---|
| Rendu du PDF | `OffreControleur::pdf`, `rendrePdf`, `htmlPdf`, `vueDocument` | rend le document de l'offre telle qu'elle est ; date du document : `modifiee_le ?? cree_le` |
| Cache du PDF | `Offre\PdfGarde` (`var/cache/offres-pdf`) | garde le dernier rendu, clé : empreinte du HTML et de la version du code |
| Aperçu | `OffreControleur::apercu`, `templates/apercu_pdf.html.twig` (`#actions-apercu`, formulaire `data-apres-partage`) | barre « Modifier, Facturer, Envoyer » ou « Renvoyer, Retour aux offres » |
| Partage | `public/js/apercu-pdf.js` (`navigator.canShare`, ligne 95 ; `navigator.share`, ligne 117) | partage abouti : POST `/offres/{id}/envoyee` ; sans partage de fichier : le PDF se télécharge, rien n'est noté |
| Envoi noté | `OffreControleur::envoyee`, `DepotSuiviOffres::noterEnvoi`, « Pas envoyée » par `Flash::dire(..., 'annuler', ...)` | écrit `envoyee_le`, `premier_envoi_le`, remet les relances à zéro |
| État du suivi | `SuiviOffre::etat`, `EtatSuivi`, `SuiviOffreControleur::etats` (seul appelant) | « À renvoyer » si `modifiee_le > envoyee_le` |
| Bandeau | `templates/offre.html.twig`, ligne 130 (`bandeau-renvoi`) | « Modifiée depuis l'envoi du … » |
| Panneau du suivi | `templates/suivi/_panneau.html.twig`, `SuiviOffreControleur::panneau` | phrase d'état, gestes, cinq lignes d'historique |
| Relance par message | `public/js/suivi-offres.js` (`data-partager-envoi`, `data-pdf`) | joint `/offres/{id}/pdf`, donc l'offre du moment |
| Acceptation | `SuiviOffreControleur::reponse`, `facturerAccepter`, `DepotSuiviOffres::accepter` | écrit `acceptee_le` ; `SuiviOffreControleur::verrouiller` ferme les routes d'écriture |
| TVA et arrondi | `Reglages::pourOffre($offre['conditions'])`, puis `Totaux::calculer` (douze appels au moins, huit fichiers ; compte à refaire au lot 0) | ceux du compte, à chaque calcul |
| Fichiers hors de `public/` | `Audio\StockageAudio`, paramètre `AUDIO_DOSSIER` | modèle pour un dossier gardé d'une version du code à l'autre |
| Suppressions | `DepotDemosFinies` (`DELETE FROM offre`), `Compte\SuppressionDemos`, `Compte\Comptes`, `DepotOffres::toutEffacer`, `effacerExemples` | effacent des offres pour de bon |
| Geste rejoué | `DepotEnvois` (clé `X-Cle-Envoi`) | un POST rejoué ne s'exécute qu'une fois |

### Structures (migration du lot A, additive)

Table `offre_version` :

| Colonne | Type | Rôle |
|---|---|---|
| `id` | BIGINT, clé | |
| `artisan_id`, `offre_id` | INT | toute lecture filtre sur l'artisan |
| `rang` | SMALLINT UNSIGNED | 1, 2, 3 ; unique avec `artisan_id` et `offre_id` ; la référence affichée s'en déduit (1, 1-B, 1-C) |
| `sortie` | VARCHAR(16) | `partage`, `telechargement`, `acceptation` |
| `sortie_le` | DATETIME | UTC |
| `envoyee_le` | DATETIME NULL | l'envoi noté de cette version ; vidé par « Pas envoyée » |
| `empreinte` | CHAR(16) | empreinte du contenu (ci-dessous) |
| `contenu` | JSON | le contenu gardé, pour « Ce qui a changé » et « Reprendre » |
| `total_ttc` | INT | centimes |
| `octets` | INT UNSIGNED | taille du fichier, pour suivre la place prise |

Table `offre`, colonnes ajoutées : `version_empreinte` CHAR(16) NULL (celle de la dernière version, pour la liste), `tva_figee` SMALLINT UNSIGNED NULL, `arrondi_fige` TINYINT(1) NULL.

Le fichier : `<VERSIONS_DOSSIER>/<artisan>/<offre>/<rang>.pdf`, hors de `public/` et hors de `var/cache`. `VERSIONS_DOSSIER` se règle comme `AUDIO_DOSSIER`.

### Ce qu'est le « contenu »

Ce que l'artisan écrit dans l'offre et que le client lit : titre, lieu et dates du chantier, client (nom et adresse tels qu'imprimés), représentant, lignes (désignation, quantité, unité, prix, offerte, option ou variante, retenue, pièce, taux), rabais, conditions, textes, TVA et arrondi appliqués.

N'en font pas partie : le modèle, le logo, les couleurs, les coordonnées de l'entreprise, la date du document. Changer de logo ne passe aucune offre « Modifications à envoyer ».

### Endpoints

Tous `Route::ARTISAN`, filtrés par l'artisan de la session ; les POST portent le jeton CSRF et la clé d'envoi.

| Route | Verbe | Effet et sortie |
|---|---|---|
| `/offres/{id}/pdf` (existante) | GET | contenu égal à la dernière version : le fichier gardé ; sinon le rendu du moment, comme aujourd'hui |
| `/offres/{id}/envoyee` (existante) | POST | garde une version (`partage`) si le contenu diffère de la dernière, puis note l'envoi |
| `/offres/{id}/versions` | POST | garde une version (`telechargement`) si le contenu diffère ; 303 vers son fichier, en pièce à télécharger |
| `/offres/{id}/versions/{rang}/pdf` | GET | le fichier gardé ; `?telecharger=1` le donne en pièce jointe (`Offre-1-B.pdf`) |
| `/offres/{id}/versions/{rang}/apercu` | GET | l'aperçu d'une ancienne version : « Télécharger », « Reprendre cette version », « Retour à l'offre » |
| `/offres/{id}/versions/{rang}/ecarts` | GET | la fenêtre « Ce qui a changé », entre ce rang et le précédent |
| `/offres/{id}/versions/{rang}/reprendre` | POST | recopie le contenu dans l'offre ; 409 si l'offre est acceptée |
| `/offres/{id}/reponse` (existante) | POST | `acceptee` : garde d'abord une version (`acceptation`) si le contenu diffère de la dernière, ou s'il n'y en a aucune |

Aucun GET n'écrit. `reprendre` rejoint la liste de `SuiviOffreControleur::verrouiller`.

### Flux, de bout en bout

1. **Sortir.** Téléphone : partage abouti, POST `/envoyee`, `Versions::sortir` puis `noterEnvoi`, dans une transaction. PC sans partage de fichier : POST `/versions`, le fichier se télécharge, la barre revient avec « Marquer comme envoyée » (POST `/envoyee`, qui ne refait pas de version).
2. **Garder.** `Versions::sortir` calcule l'empreinte du contenu ; égale à `offre.version_empreinte`, il ne fait rien. Sinon il rend le PDF (`OffreControleur::rendrePdf`, ou les octets de `PdfGarde` s'ils sont là), écrit le fichier, la ligne `offre_version`, puis `version_empreinte`, `tva_figee` et `arrondi_fige` sur l'offre.
3. **Lire l'état.** La liste et l'offre calculent l'empreinte du moment (les lignes sont déjà lues pour les totaux) et la comparent à `version_empreinte`. Sans empreinte gardée (offre d'avant le lot), la règle des dates reste.
4. **Accepter.** `Versions::sortir(..., 'acceptation')`, puis `DepotSuiviOffres::accepter` ; l'historique note la référence et le montant. L'offre se verrouille comme aujourd'hui.
5. **Effacer.** Une offre effacée pour de bon emporte ses lignes `offre_version` et son dossier ; une offre mise à la corbeille les garde.

## Signatures

```php
namespace OffreGen\Offre;

/** Le contenu d'une offre, mis en forme stable : même contenu, même empreinte, quel que soit l'ordre de lecture. */
final class Contenu
{
    /** @param array<string, mixed> $offre @param list<array<string, mixed>> $lignes @return array<string, mixed> */
    public static function de(array $offre, array $lignes, int $tvaPourDixMille, bool $arrondiCinq): array;
    /** @param array<string, mixed> $contenu */
    public static function empreinte(array $contenu): string;
}

/** Ce qui sépare deux contenus : une entrée par produit, ses changements dessous ; puis rabais, TVA, conditions, client. */
final class Ecarts
{
    /** @return list<array{nom: string, changements: list<array{quoi: string, avant: string, apres: string}>}> */
    public static function entre(array $avant, array $apres): array;
}

final class StockageVersions
{
    public function __construct(private readonly string $dossier);
    public function ecrire(int $artisanId, int $offreId, int $rang, string $pdf): int;   // octets écrits
    public function lire(int $artisanId, int $offreId, int $rang): ?string;
    public function effacerOffre(int $artisanId, int $offreId): void;
    public function effacerArtisan(int $artisanId): void;
}

final class Versions
{
    /** Garde une version si le contenu diffère de la dernière. Rend son rang, ou null si rien n'a changé. */
    public function sortir(Portee $portee, int $offreId, string $sortie, \DateTimeImmutable $quand): ?int;
    public static function reference(int $numero, int $rang): string;                    // 1, 1-B, 1-C
}
```

```php
namespace OffreGen\Donnees;

final class DepotVersions
{
    public function __construct(private readonly Base $base, private readonly Portee $portee);
    public function ajouter(int $offreId, string $sortie, string $empreinte, array $contenu, int $totalTtc, int $octets, \DateTimeImmutable $quand): int;
    /** @return list<array<string, mixed>> de la plus récente à la plus ancienne */
    public function deOffre(int $offreId): array;
    public function parRang(int $offreId, int $rang): ?array;
    public function noterEnvoi(int $offreId, \DateTimeImmutable $quand): void;           // sur la dernière version
    public function retirerEnvoi(int $offreId): void;
    public function effacerOffre(int $offreId): void;
}
```

`SuiviOffre::etat` reçoit un paramètre de plus, `?bool $differe` : vrai ou faux quand l'offre a une empreinte gardée, null pour une offre d'avant le lot.

## Lots

Chaque lot : un test qui échoue avant et passe après, la suite et PHPStan verts, un commit.

| Lot | Contenu | Fichiers principaux | Preuve | Heures |
|---|---|---|---|---|
| 0 | Lectures qui manquent : tous les appels de `Totaux::calculer`, la purge des offres de la corbeille, où chaque modèle écrit « Offre n° », si dompdf rend deux fois les mêmes octets | aucun code ; une note dans `ETAT.md` | les quatre réponses, avec chemins et lignes | 2 |
| A | Migration ; `Contenu`, `StockageVersions`, `DepotVersions`, `Versions::sortir` | `migrations/`, `src/Offre/`, `src/Donnees/`, `Conteneur` | `tests/Offre/ContenuTest`, `VersionsTest` : même contenu, une version ; contenu changé, deux ; le fichier relu est celui écrit, après un changement de prix, de modèle et de version du code | 8 |
| B | TVA et arrondi figés à la sortie : `pourOffre` reçoit l'offre, tous les appels passent par lui | `src/Compte/Reglages.php`, les contrôleurs et `src/Facture/` | une offre sortie garde son total après un changement de TVA du compte ; une offre jamais sortie le suit | 4 |
| C | Sortie : `/envoyee` garde la version, POST `/versions`, `/pdf` sert le fichier gardé, libellés « Partager le PDF », « Télécharger le PDF », « Marquer comme envoyée », « Pas envoyée » garde la version | `OffreControleur`, `config/routes.php`, `apercu_pdf.html.twig`, `apercu-pdf.js` | `tests/Http/VersionsSortieTest` ; dix ouvertures de l'aperçu, aucune version ; isolation des routes nouvelles | 7 |
| D | État par le contenu, « Modifications à envoyer », bandeau, phrase du suivi (« Votre client a la version du … »), PDF de la relance | `SuiviOffre`, `EtatSuivi`, `SuiviOffreControleur::etats` et `panneau`, `offre.html.twig`, `suivi-offres.js` | `tests/Offre/SuiviOffreTest` : prix changé puis remis, l'état revient ; offre d'avant le lot, règle des dates | 5 |
| E | Acceptation : version gardée sans rien demander, référence et montant dans l'historique | `SuiviOffreControleur::reponse`, `facturerAccepter`, `FactureControleur::creer` | accepter une offre modifiée et pas envoyée : une version `acceptation`, l'offre verrouillée, le PDF gardé au montant accepté | 3 |
| F | « Options avancées » : liste des versions, aperçu d'une ancienne, « Ce qui a changé » (`Ecarts`) | `suivi/_panneau.html.twig`, gabarits nouveaux, `Ecarts`, `suivi-offres.css` | `tests/Offre/EcartsTest` (ligne changée, ajoutée, retirée, rabais, TVA) ; le mot « révision » absent (grep) | 7 |
| G | La ligne « Mise à jour du … Remplace la version précédente. » sur le PDF, pour les douze modèles | `templates/document/` | un PDF de rang 2 la porte, un PDF de rang 1 ne la porte pas, pour chaque modèle | 3 |
| H | Effacements (démo finie, compte supprimé, exemples), `VERSIONS_DOSSIER` dans `docs/DEPLOIEMENT.md`, conservation dans `docs/SECURITE.md`, sonde | `DepotDemosFinies`, `SuppressionDemos`, `Comptes`, `DepotOffres` | une démo effacée ne laisse ni ligne ni fichier ; un artisan ne télécharge pas la version d'un autre | 4 |
| I | « Reprendre cette version » | `Versions`, `DepotOffres`, route, gabarit | reprendre le rang 1 : l'offre a les lignes du rang 1, les fichiers gardés sont intacts ; refus sur une offre acceptée | 5 |
| J | Revue, guide de la démo rejoué, recette par Playwright en cliquant (téléphone et PC), `RECETTE.md` pour Xavier | `tests/Bout/`, `RECETTE.md` | les parcours de la SPEC, captures ouvertes | 6 |

Total : 54 heures. Les lots G et I se détachent sans rien casser (51 et 49 heures sans l'un, 46 sans les deux).

Ordre : 0, A, B, C, D, E, puis F, G, H dans l'ordre qu'on veut, I, J. Le test reçoit la branche après C et D (le parcours se joue déjà), puis après J.

## Ce que ce lot ne fait pas

- Les offres déjà envoyées n'ont aucun PDF à reprendre : elles s'affichent « Envoyée le …, PDF non conservé » jusqu'à leur prochaine sortie.
- `PdfGarde` reste : il sert l'aperçu d'une offre en cours de modification.
- Le lot 2 (vérifier dans l'offre) et le lot 3 ont leur plan à part.

## Risques

1. **dompdf et les octets.** Si deux rendus du même contenu donnent deux fichiers différents, la version garde le second rendu, pas les octets partis du téléphone. Visuellement identique ; à mesurer au lot 0. Parade si cela gêne : le téléphone envoie l'empreinte du fichier qu'il a partagé.
2. **Le partage du PC.** Chrome et Edge sous Windows savent partager un fichier : sur le PC de Xavier, le bouton sera peut-être « Partager le PDF ». Le libellé suit ce que le navigateur sait faire, comme aujourd'hui.
3. **La sauvegarde.** La sauvegarde quotidienne d'Infomaniak couvre la base (`docs/DEPLOIEMENT.md`, ligne 77). Les PDF gardés sont des fichiers : sans sauvegarde des fichiers, une panne de disque perd les versions et laisse leurs lignes en base. À régler avant la production.
4. **Le lot B touche tous les calculs de total.** Un oubli donne deux totaux différents pour la même offre, selon l'écran. Parade : un test qui compare le total de la liste, de l'offre, du PDF et de la facture pour une offre figée.
5. **La liste.** Une empreinte par offre à chaque ouverture de « Mes offres » : les lignes sont déjà lues, le coût est un hachage. À mesurer sur un compte de 500 offres.
6. **`modifiee_le` date le document et sa validité.** Une modification remise à l'identique avance quand même cette date. Le fichier gardé corrige l'affichage ; le classement du suivi (14 jours après la fin de validité) en reste décalé. Accepté pour ce lot.
7. **Un réglage à ouvrir en production** : `VERSIONS_DOSSIER` et son dossier, à créer par Xavier avant la mise en production du lot.
8. **Les données.** Les versions gardent adresses et prix aussi longtemps que l'offre : phrase à ajouter à la politique de confidentialité (Origin 463).
