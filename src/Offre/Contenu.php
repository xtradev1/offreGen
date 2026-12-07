<?php

declare(strict_types=1);

namespace OffreGen\Offre;

/**
 * Le contenu d'une offre : ce que l'artisan y écrit et que son client lit (docs/plans/2026-12-05_audit-ux, lot A). Une
 * version le garde tel qu'il était quand le PDF est sorti ; son empreinte dit si l'offre a changé depuis.
 *
 * N'en font pas partie : le modèle, le logo, les coordonnées de l'entreprise, la date du document, la catégorie que le
 * catalogue donne à une ligne, le nom et l'adresse d'une fiche du carnet (la fiche compte par son identité). Changer de logo ne passe aucune offre « Modifications à envoyer ».
 *
 * Les clés « _ » portent ce qu'il faut pour reprendre une version et retrouver une ligne (fiches, produit, rang,
 * identifiant) : elles n'entrent pas dans l'empreinte.
 *
 * @phpstan-type LigneGardee array{designation: string, quantite_milliemes: int, unite: string, prix_centimes: int, offerte: int, piece: string|null, nature: string, remplace: int|null, retenue: int, tva: int|null, _: array<string, mixed>}
 * @phpstan-type Garde array{titre: string, client: array{nom: string|null, adresse: string|null}, representant: array{nom: string|null, adresse: string|null, adressee: string}, chantier: array<string, string|null>, rabais: list<mixed>, conditions: mixed, texte_avant: string|null, texte_apres: string|null, tva: int, arrondi: bool, lignes: list<LigneGardee>, _: array<string, mixed>}
 */
final class Contenu
{
    private const CHANTIER = ['chantier_adresse', 'chantier_contact', 'chantier_acces', 'debut_travaux', 'duree_travaux', 'non_compris', 'visite_le'];

    /**
     * @param array<string, mixed> $offre la ligne de DepotOffres
     * @param list<array<string, mixed>> $lignes ses lignes, dans l'ordre de l'écran
     * @return Garde
     */
    public static function de(array $offre, array $lignes, int $tvaPourDixMille, bool $arrondiCinq): array
    {
        $chantier = [];
        foreach (self::CHANTIER as $c) {
            $chantier[$c] = self::texte($offre[$c] ?? null);
        }
        // Une variante désigne la ligne qu'elle remplace par sa place dans l'offre : l'identifiant change quand une
        // ancienne version est reprise, la place non.
        $places = array_flip(array_map(static fn (array $l): int => (int) $l['id'], $lignes));
        $gardees = [];
        foreach ($lignes as $l) {
            $gardees[] = [
                'designation' => (string) $l['designation'],
                'quantite_milliemes' => (int) $l['quantite_milliemes'],
                'unite' => (string) $l['unite'],
                'prix_centimes' => (int) $l['prix_centimes'],
                'offerte' => (int) $l['offerte'],
                'piece' => self::texte($l['piece'] ?? null),
                'nature' => (string) ($l['nature'] ?? 'normale'),
                'remplace' => isset($l['remplace_id']) ? ($places[(int) $l['remplace_id']] ?? null) : null,
                'retenue' => (int) ($l['retenue'] ?? 1),
                'tva' => isset($l['tva_pour_dix_mille']) ? (int) $l['tva_pour_dix_mille'] : null,
                '_' => [
                    'id' => (int) $l['id'],
                    'rang' => (int) ($l['rang'] ?? 0),
                    'produit_id' => isset($l['produit_id']) ? (int) $l['produit_id'] : null,
                    'tva_ligne' => isset($l['tva_ligne']) ? (int) $l['tva_ligne'] : null,
                    'categorie' => self::texte($l['categorie'] ?? null),
                ],
            ];
        }
        return [
            'titre' => (string) $offre['titre'],
            'client' => ['nom' => self::texte($offre['client_nom'] ?? null), 'adresse' => self::texte($offre['client_adresse'] ?? null)],
            'representant' => [
                'nom' => self::texte($offre['representant_nom'] ?? null),
                'adresse' => self::texte($offre['representant_adresse'] ?? null),
                'adressee' => (string) ($offre['offre_adressee'] ?? 'representant'),
            ],
            'chantier' => $chantier,
            'rabais' => array_values(self::json($offre['rabais'] ?? null) ?? []),
            'conditions' => self::json($offre['conditions'] ?? null) ?: null,
            'texte_avant' => self::texte($offre['texte_avant'] ?? null),
            'texte_apres' => self::texte($offre['texte_apres'] ?? null),
            'tva' => $tvaPourDixMille,
            'arrondi' => $arrondiCinq,
            'lignes' => $gardees,
            '_' => [
                'client_id' => isset($offre['client_id']) ? (int) $offre['client_id'] : null,
                'representant_id' => isset($offre['representant_id']) ? (int) $offre['representant_id'] : null,
                'factures_adressees' => (string) ($offre['factures_adressees'] ?? 'pa'),
            ],
        ];
    }

    /**
     * Seize caractères : la même offre donne la même empreinte, une virgule changée en donne une autre.
     *
     * @param array<string, mixed> $contenu
     */
    public static function empreinte(array $contenu): string
    {
        // Une fiche du carnet (client, représentant) compte par son identité : corriger l'adresse d'un client ne passe pas
        // toutes ses offres envoyées « Modifications à envoyer » (revue du 05.12, J5). Un client seulement dicté compte
        // par son nom et son lieu.
        $reprise = is_array($contenu['_'] ?? null) ? $contenu['_'] : [];
        if (($reprise['client_id'] ?? null) !== null) {
            $contenu['client'] = ['fiche' => $reprise['client_id']];
        }
        if (($reprise['representant_id'] ?? null) !== null && is_array($contenu['representant'] ?? null)) {
            $contenu['representant'] = ['fiche' => $reprise['representant_id'], 'adressee' => $contenu['representant']['adressee'] ?? null];
        }
        return substr(hash('xxh3', json_encode(self::sansReprise($contenu), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), 0, 16);
    }

    /**
     * @param array<array-key, mixed> $valeur
     * @return array<array-key, mixed>
     */
    private static function sansReprise(array $valeur): array
    {
        unset($valeur['_']);
        foreach ($valeur as $cle => $v) {
            if (is_array($v)) {
                $valeur[$cle] = self::sansReprise($v);
            }
        }
        return $valeur;
    }

    /** Vide et null se valent : un champ effacé ne fait pas une modification. */
    private static function texte(mixed $valeur): ?string
    {
        $texte = is_string($valeur) ? trim($valeur) : '';
        return $texte === '' ? null : $texte;
    }

    /** @return array<array-key, mixed>|null */
    private static function json(mixed $valeur): ?array
    {
        if (!is_string($valeur) || $valeur === '') {
            return null;
        }
        $lu = json_decode($valeur, true);
        return is_array($lu) ? $lu : null;
    }
}
