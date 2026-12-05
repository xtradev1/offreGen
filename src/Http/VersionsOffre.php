<?php

declare(strict_types=1);

namespace OffreGen\Http;

use OffreGen\Compte\Reglages;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotVersions;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Controleur\OffreControleur;
use OffreGen\Offre\Contenu;

/**
 * La sortie d'une offre (docs/plans/2026-12-05_audit-ux/PLAN-lot1.md) : quand son PDF quitte Dicta (partage, téléchargement)
 * ou qu'elle est acceptée, Dicta en garde une version, sans rien demander à l'artisan. Deux sorties du même contenu n'en
 * font qu'une.
 *
 * @phpstan-import-type Offre from DepotOffres
 * @phpstan-import-type Ligne from DepotOffres
 */
final class VersionsOffre
{
    /**
     * Le contenu de l'offre aujourd'hui, avec la TVA et l'arrondi qui valent pour elle.
     *
     * @param Offre $offre
     * @param list<Ligne> $lignes
     * @param Reglages|null $compte les réglages du compte, déjà lus (une liste d'offres ne les relit pas à chaque offre)
     * @return array<string, mixed>
     */
    public static function contenu(Conteneur $c, Portee $portee, array $offre, array $lignes, ?Reglages $compte = null): array
    {
        $r = ($compte ?? $c->reglages($portee)->lire())->figesPour($offre);
        return Contenu::de($offre, $lignes, $r->tvaPourDixMille, $r->arrondiCinqCentimes);
    }

    /**
     * Vrai si l'offre a changé depuis son dernier PDF sorti, faux si elle est la même ; null si aucun PDF gardé ne permet
     * de le dire (jamais sortie, ou sortie avant que Dicta ne garde les versions).
     *
     * @param Offre $offre
     * @param list<Ligne> $lignes
     */
    public static function differe(Conteneur $c, Portee $portee, array $offre, array $lignes, ?Reglages $compte = null): ?bool
    {
        return $offre['version_empreinte'] === null ? null : Contenu::empreinte(self::contenu($c, $portee, $offre, $lignes, $compte)) !== $offre['version_empreinte'];
    }

    /**
     * Vrai si l'offre a changé depuis la dernière version ENVOYÉE, celle que le client a en main (revue du 05.12, J3 : un
     * PDF téléchargé et jamais marqué, un envoi retiré, une acceptation annulée ne changent pas ce que le client a reçu).
     * Null si Dicta ne garde aucune version envoyée de cette offre : la date de modification reste alors la mesure.
     *
     * @param Offre $offre
     * @param list<Ligne> $lignes
     */
    public static function differeDeLEnvoyee(Conteneur $c, Portee $portee, array $offre, array $lignes, ?Reglages $compte = null): ?bool
    {
        $envoyee = $offre['envoyee_empreinte'] ?? null;
        return $envoyee === null ? null : Contenu::empreinte(self::contenu($c, $portee, $offre, $lignes, $compte)) !== $envoyee;
    }

    /**
     * Garde la version si le contenu diffère de la dernière sortie. Rend son rang, ou null si rien n'a changé.
     *
     * @param Offre $offre
     */
    public static function sortir(Conteneur $c, Portee $portee, array $offre, string $sortie, \DateTimeImmutable $quand): ?int
    {
        $lignes = $c->offres($portee)->lignes($offre['id']);
        $contenu = self::contenu($c, $portee, $offre, $lignes);
        $empreinte = Contenu::empreinte($contenu);
        if ($empreinte === $offre['version_empreinte']) {
            return null;
        }
        $d = (new OffreControleur($c))->vueDocument($portee, $offre, $lignes, $c->reglages($portee)->lireMarque());
        // Les octets que l'aperçu vient de servir, s'ils sont encore gardés : le fichier qui part est celui qu'on garde.
        $pdf = $c->pdfGarde()->obtenir($portee->artisanId, $offre['id'], $c->pdfGarde()->empreinte(OffreControleur::htmlPdf($c, $d)),
            static fn (): string => OffreControleur::rendrePdf($c, $d));
        return $c->versions($portee)->ajouter($offre['id'], $sortie, $empreinte, $contenu, $d['totaux']['ttc'], $d['r']->tvaDefinie ? $d['r']->tvaPourDixMille : null,
            $d['r']->arrondiCinqCentimes, $pdf, $quand);
    }

    /**
     * « Acceptée » porte sur l'offre telle qu'elle est à cet instant, envoyée ou non (Xavier, 2026-12-05 : « les gens
     * peuvent discuter et valider au téléphone ») : sans rien demander, Dicta garde la copie de ce qui est accepté, puis
     * note l'acceptation avec sa référence et son montant.
     *
     * @param Offre $offre
     */
    public static function accepter(Conteneur $c, Portee $portee, array $offre, \DateTimeImmutable $quand): bool
    {
        self::sortir($c, $portee, $offre, DepotVersions::ACCEPTATION, $quand);
        $v = $c->versions($portee)->derniere($offre['id']);
        return $c->suiviOffres($portee)->accepter($offre['id'], $quand,
            $v === null ? null : ['reference' => self::reference($offre['numero'], $v['rang']), 'total' => $v['total_ttc']]);
    }

    /** La référence d'une version, pour « Options avancées » et le nom du fichier : 12, 12-B, 12-C. */
    public static function reference(int $numero, int $rang): string
    {
        if ($rang <= 1) {
            return (string) $numero;
        }
        $lettres = '';
        for ($n = $rang - 1; $n >= 0; $n = intdiv($n, 26) - 1) {
            $lettres = chr(65 + $n % 26) . $lettres;
        }
        return $numero . '-' . $lettres;
    }
}
