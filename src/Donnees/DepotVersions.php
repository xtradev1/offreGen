<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Les versions des offres d'un artisan (docs/plans/2026-12-05_audit-ux/PLAN-lot1.md) : une par PDF sorti de Dicta, avec
 * le contenu de l'offre à cet instant et le PDF lui-même. Rien ne s'y réécrit, sauf la date d'envoi de la dernière.
 *
 * @phpstan-type Version array{id: int, offre_id: int, rang: int, sortie: string, sortie_le: string, envoyee_le: string|null, empreinte: string, contenu: array<string, mixed>, total_ttc: int, octets: int}
 */
final class DepotVersions
{
    public const PARTAGE = 'partage';
    public const TELECHARGEMENT = 'telechargement';
    public const ACCEPTATION = 'acceptation';

    private const COLONNES = 'v.id, v.offre_id, v.rang, v.sortie, v.sortie_le, v.envoyee_le, v.empreinte, v.contenu, v.total_ttc, v.octets';

    public function __construct(private readonly Base $base, private readonly Portee $portee)
    {
    }

    /**
     * Garde une version : sa ligne, son PDF, et sur l'offre l'empreinte, la TVA et l'arrondi de cette sortie. Rend son
     * rang ; null si l'offre n'est pas à l'artisan, ou si sa dernière version a déjà cette empreinte (deux sorties du
     * même contenu n'en font qu'une, même rejouées en même temps : l'offre est verrouillée le temps de l'écriture).
     *
     * @param array<string, mixed> $contenu
     * @param int|null $tvaPourDixMille null tant que l'artisan n'a pas choisi sa TVA : rien ne se fige à 0 (revue du 05.12, J2)
     */
    public function ajouter(int $offreId, string $sortie, string $empreinte, array $contenu, int $totalTtc, ?int $tvaPourDixMille, bool $arrondiCinq, string $pdf, \DateTimeImmutable $quand): ?int
    {
        return $this->base->transaction(function () use ($offreId, $sortie, $empreinte, $contenu, $totalTtc, $tvaPourDixMille, $arrondiCinq, $pdf, $quand): ?int {
            $offre = $this->base->un(
                'SELECT version_empreinte FROM offre WHERE id = :o AND artisan_id = :a AND supprimee_le IS NULL FOR UPDATE',
                ['o' => $offreId, 'a' => $this->portee->artisanId],
            );
            if ($offre === null || $offre['version_empreinte'] === $empreinte) {
                return null;
            }
            $rang = 1 + (int) $this->base->valeur(
                'SELECT COALESCE(MAX(rang), 0) FROM offre_version WHERE artisan_id = :a AND offre_id = :o',
                ['a' => $this->portee->artisanId, 'o' => $offreId],
            );
            $this->base->ecrire(
                'INSERT INTO offre_version (artisan_id, offre_id, rang, sortie, sortie_le, empreinte, contenu, total_ttc, octets)
                 VALUES (:a, :o, :r, :s, :q, :e, :c, :t, :n)',
                ['a' => $this->portee->artisanId, 'o' => $offreId, 'r' => $rang, 's' => $sortie, 'q' => Dates::versBase($quand), 'e' => $empreinte,
                 'c' => json_encode($contenu, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 't' => $totalTtc, 'n' => strlen($pdf)],
            );
            $this->base->ecrire(
                'INSERT INTO offre_version_pdf (version_id, artisan_id, contenu) VALUES (:v, :a, :c)',
                ['v' => $this->base->dernierId(), 'a' => $this->portee->artisanId, 'c' => $pdf],
            );
            $this->base->ecrire(
                'UPDATE offre SET version_empreinte = :e, tva_figee = :t, arrondi_fige = :r WHERE id = :o AND artisan_id = :a',
                ['e' => $empreinte, 't' => $tvaPourDixMille, 'r' => $arrondiCinq ? 1 : 0, 'o' => $offreId, 'a' => $this->portee->artisanId],
            );
            return $rang;
        });
    }

    /** @return list<Version> de la plus récente à la plus ancienne */
    public function deOffre(int $offreId): array
    {
        return array_map(self::lue(...), $this->base->lire(
            'SELECT ' . self::COLONNES . ' FROM offre_version v WHERE v.artisan_id = :a AND v.offre_id = :o ORDER BY v.rang DESC',
            ['a' => $this->portee->artisanId, 'o' => $offreId],
        ));
    }

    /** @return Version|null */
    public function parRang(int $offreId, int $rang): ?array
    {
        $ligne = $this->base->un(
            'SELECT ' . self::COLONNES . ' FROM offre_version v WHERE v.artisan_id = :a AND v.offre_id = :o AND v.rang = :r',
            ['a' => $this->portee->artisanId, 'o' => $offreId, 'r' => $rang],
        );
        return $ligne === null ? null : self::lue($ligne);
    }

    /** @return Version|null la dernière sortie */
    public function derniere(int $offreId): ?array
    {
        $ligne = $this->base->un(
            'SELECT ' . self::COLONNES . ' FROM offre_version v WHERE v.artisan_id = :a AND v.offre_id = :o ORDER BY v.rang DESC LIMIT 1',
            ['a' => $this->portee->artisanId, 'o' => $offreId],
        );
        return $ligne === null ? null : self::lue($ligne);
    }

    /**
     * La dernière version notée envoyée : celle que le client a en main.
     *
     * @return Version|null
     */
    public function derniereEnvoyee(int $offreId): ?array
    {
        $ligne = $this->base->un(
            'SELECT ' . self::COLONNES . ' FROM offre_version v WHERE v.artisan_id = :a AND v.offre_id = :o AND v.envoyee_le IS NOT NULL ORDER BY v.rang DESC LIMIT 1',
            ['a' => $this->portee->artisanId, 'o' => $offreId],
        );
        return $ligne === null ? null : self::lue($ligne);
    }

    /** Le PDF gardé d'une version, tel qu'il est sorti. */
    public function pdf(int $offreId, int $rang): ?string
    {
        $c = $this->base->valeur(
            'SELECT p.contenu FROM offre_version_pdf p JOIN offre_version v ON v.id = p.version_id AND v.artisan_id = p.artisan_id
             WHERE v.artisan_id = :a AND v.offre_id = :o AND v.rang = :r',
            ['a' => $this->portee->artisanId, 'o' => $offreId, 'r' => $rang],
        );
        return $c === false || $c === null ? null : (string) $c;
    }

    /** L'envoi est noté : il vaut pour la dernière version sortie, qui devient ce que le client a en main. */
    public function noterEnvoi(int $offreId, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire(
            'UPDATE offre_version SET envoyee_le = :q WHERE artisan_id = :a AND offre_id = :o ORDER BY rang DESC LIMIT 1',
            ['q' => Dates::versBase($quand), 'a' => $this->portee->artisanId, 'o' => $offreId],
        );
        $this->retenirLEnvoyee($offreId);
    }

    /** L'offre retient l'empreinte de sa dernière version envoyée : « Modifications à envoyer » se lit contre elle. */
    private function retenirLEnvoyee(int $offreId): void
    {
        $this->base->ecrire(
            'UPDATE offre SET envoyee_empreinte = (SELECT v.empreinte FROM offre_version v WHERE v.artisan_id = :a AND v.offre_id = :o
                AND v.envoyee_le IS NOT NULL ORDER BY v.rang DESC LIMIT 1) WHERE id = :o2 AND artisan_id = :a2',
            ['a' => $this->portee->artisanId, 'o' => $offreId, 'o2' => $offreId, 'a2' => $this->portee->artisanId],
        );
    }

    /**
     * « Pas envoyée » : la version reste (le PDF est sorti), son envoi revient à ce qu'il était avant l'envoi retiré (null,
     * ou la date d'un envoi plus ancien du même contenu). L'envoi retiré désigne sa version par son rang
     * (DepotSuiviOffres::noterEnvoi) : aucune règle sur les heures (revue du 05.12, J4).
     */
    public function remettreEnvoi(int $offreId, int $rang, ?string $avant): void
    {
        $this->base->ecrire(
            'UPDATE offre_version SET envoyee_le = :e WHERE artisan_id = :a AND offre_id = :o AND rang = :r',
            ['e' => $avant, 'a' => $this->portee->artisanId, 'o' => $offreId, 'r' => $rang],
        );
        $this->retenirLEnvoyee($offreId);
    }

    /** Le PDF de la dernière version : ce que le client a en main quand l'offre n'a pas changé depuis. */
    public function dernierPdf(int $offreId): ?string
    {
        $c = $this->base->valeur(
            'SELECT p.contenu FROM offre_version_pdf p JOIN offre_version v ON v.id = p.version_id AND v.artisan_id = p.artisan_id
             WHERE v.artisan_id = :a AND v.offre_id = :o ORDER BY v.rang DESC LIMIT 1',
            ['a' => $this->portee->artisanId, 'o' => $offreId],
        );
        return $c === false || $c === null ? null : (string) $c;
    }

    /**
     * @param array<string, mixed> $ligne
     * @return Version
     */
    private static function lue(array $ligne): array
    {
        $contenu = json_decode((string) $ligne['contenu'], true);
        return [
            'id' => (int) $ligne['id'], 'offre_id' => (int) $ligne['offre_id'], 'rang' => (int) $ligne['rang'], 'sortie' => (string) $ligne['sortie'],
            'sortie_le' => (string) $ligne['sortie_le'], 'envoyee_le' => $ligne['envoyee_le'] === null ? null : (string) $ligne['envoyee_le'],
            'empreinte' => (string) $ligne['empreinte'], 'contenu' => is_array($contenu) ? $contenu : [], 'total_ttc' => (int) $ligne['total_ttc'],
            'octets' => (int) $ligne['octets'],
        ];
    }
}
