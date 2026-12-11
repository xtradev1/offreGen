<?php

declare(strict_types=1);

namespace OffreGen\Affiche;

use OffreGen\Donnees\Dates;
use OffreGen\Donnees\DepotAffiches;
use OffreGen\Donnees\DepotParcours;
use Psr\Clock\ClockInterface;

/**
 * Le parcours d'une visite venue d'une affiche (docs/plans/2026-12-11_affiches-qr, D-0259, D-0262) : le scan l'ouvre,
 * chaque étape y est datée une fois, jusqu'au compte. Le jeton voyage dans l'adresse de la page de vente, puis le témoin
 * de l'essai prend le relais : aucun nouveau témoin (hors chantier validé, D-0262).
 */
final class Parcours
{
    /** Les étapes que la page de vente signale elle-même ; les autres s'écrivent côté serveur. */
    public const ETAPES_PAGE = ['page', 'essai', 'micro', 'micro_refuse', 'offre'];
    /** Un jeton ne vaut que le jour du scan : il ne sert qu'à suivre cette visite. */
    public const DUREE_JETON_HEURES = 24;
    /** Un parcours resté sans compte est effacé 12 mois après son scan (D-0262). */
    public const CONSERVATION_MOIS = 12;
    /**
     * Les aperçus de liens (iMessage, WhatsApp, Slack…) et les robots d'indexation ouvrent l'adresse sans personne
     * derrière. Ils se nomment eux-mêmes ; un navigateur sans tête (Playwright, des recettes) n'est pas écarté.
     */
    private const ROBOTS = '/bot\b|bot\/|crawl|spider|slurp|facebookexternalhit|whatsapp|telegram|skypeuripreview|discord|curl\/|wget\/|python-requests|go-http-client|okhttp|httpclient/i';

    public function __construct(
        private readonly DepotParcours $depot,
        private readonly DepotAffiches $affiches,
        private readonly ClockInterface $horloge,
    ) {
    }

    public static function estRobot(?string $agent): bool
    {
        return $agent !== null && preg_match(self::ROBOTS, $agent) === 1;
    }

    /** @return string|null le jeton en clair, seulement pour l'adresse de la page de vente ; null : robot ou code inconnu */
    public function ouvrir(string $code, ?string $agent): ?string
    {
        if (self::estRobot($agent)) {
            return null;
        }
        $affiche = $this->affiches->affiche($code);
        if ($affiche === null) {
            return null;
        }
        $jeton = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $maintenant = $this->maintenant();
        $id = $this->depot->ouvrir(self::empreinte($jeton), $affiche['id'], $this->affiches->lieuActuel($affiche['id'])['lieu'] ?? null, $maintenant);
        $this->depot->noterEtape($id, 'scan', null, $maintenant);
        return $jeton;
    }

    /** Une étape signalée par la page ; un jeton inconnu, ancien ou mal formé, ou une étape hors liste, ne note rien. */
    public function noterEtape(string $jeton, string $etape): void
    {
        $parcours = in_array($etape, self::ETAPES_PAGE, true) ? $this->valide($jeton) : null;
        if ($parcours !== null) {
            $this->depot->noterEtape($parcours, $etape, null, $this->maintenant());
        }
    }

    /**
     * Une dictée d'essai : rattachée au parcours de la page, ou, la page rechargée (le jeton a quitté l'adresse), à celui
     * de la dictée d'avant de ce navigateur.
     */
    public function rattacherEssai(?string $jeton, string $navigateur, int $essaiId, ?int $dureeMs): void
    {
        $parcours = ($jeton === null || $jeton === '' ? null : $this->valide($jeton)) ?? $this->depot->parcoursDuNavigateur($navigateur);
        if ($parcours === null) {
            return;
        }
        $this->depot->rattacherEssai($essaiId, $parcours);
        $this->depot->noterEtape($parcours, 'dictee', $dureeMs === null ? null : (int) round($dureeMs / 1000) . ' s', $this->maintenant());
    }

    /** Une étape de l'essai (métier, courriel) ; le courriel est aussi gardé sur le parcours, qui survit à l'essai. */
    public function noterDepuisEssai(int $essaiId, string $etape, ?string $detail = null): void
    {
        $parcours = $this->depot->parcoursDeLEssai($essaiId);
        if ($parcours === null) {
            return;
        }
        if ($etape === 'courriel' && $detail !== null) {
            $this->depot->poserCourriel($parcours, $detail);
            $detail = null;
        }
        $this->depot->noterEtape($parcours, $etape, $detail === null ? null : mb_substr($detail, 0, 40), $this->maintenant());
    }

    /** Le compte gratuit est créé : chaque parcours de ses essais le note, et le garde. */
    public function noterCompte(int $artisanId): void
    {
        foreach ($this->depot->parcoursDuCompte($artisanId) as $parcours) {
            $this->depot->poserCompte($parcours, $artisanId);
            $this->depot->noterEtape($parcours, 'compte', null, $this->maintenant());
        }
    }

    public function purger(): int
    {
        return $this->depot->purger($this->maintenant()->modify('-' . self::CONSERVATION_MOIS . ' months'));
    }

    public static function empreinte(string $jeton): string
    {
        return hash('sha256', $jeton);
    }

    private function valide(string $jeton): ?int
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/', $jeton) !== 1) {
            return null;
        }
        $parcours = $this->depot->parJeton(self::empreinte($jeton));
        if ($parcours === null || $parcours['commence_le'] < Dates::versBase($this->maintenant()->modify('-' . self::DUREE_JETON_HEURES . ' hours'))) {
            return null;
        }
        return $parcours['id'];
    }

    private function maintenant(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->horloge->now());
    }
}
