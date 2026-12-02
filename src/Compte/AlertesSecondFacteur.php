<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\JournalAdmin;
use OffreGen\Http\ApresReponse;
use OffreGen\Systeme\Courriel;
use OffreGen\Systeme\Messagerie;
use Psr\Clock\ClockInterface;

/**
 * Chaque geste sur le second facteur (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 7 ; SPEC 10) : une ligne au
 * journal des gestes de l'équipe, tout de suite, avec son auteur ; un courriel à la personne, après la réponse (une
 * messagerie en panne ne bloque pas le geste, ApresReponse journalise l'erreur).
 */
final class AlertesSecondFacteur
{
    public const INSTALLE = 'second_facteur_installe';
    public const TELEPHONE = 'second_facteur_telephone';
    public const SECOURS = 'second_facteur_secours';
    public const CODES = 'second_facteur_codes';
    public const APPAREILS = 'second_facteur_appareils';
    public const REMIS_A_ZERO = 'second_facteur_reinitialise';
    public const DISPENSE = 'second_facteur_dispense';
    public const SOUMIS = 'second_facteur_soumis';
    public const ADMIN_DONNE = 'droit_admin_donne';
    public const ADMIN_RETIRE = 'droit_admin_retire';
    public const GESTES = [self::INSTALLE, self::TELEPHONE, self::SECOURS, self::CODES, self::APPAREILS, self::REMIS_A_ZERO, self::DISPENSE, self::SOUMIS, self::ADMIN_DONNE, self::ADMIN_RETIRE];

    private const CONTACT_PAR_DEFAUT = 'un administrateur de Dicta';

    public function __construct(
        private readonly DepotArtisans $artisans,
        private readonly JournalAdmin $journal,
        private readonly Messagerie $messagerie,
        private readonly ApresReponse $apresReponse,
        private readonly ClockInterface $horloge,
        private readonly string $nomApplication,
        private readonly string $adresseApplication,
        private readonly string $contact,
    ) {
    }

    /**
     * @param int $acteurId qui a fait le geste : la personne elle-même, un administrateur, ou la personne pour une
     *                      commande serveur (le détail le dit)
     */
    public function prevenir(string $geste, int $artisanId, int $acteurId, ?string $detail = null): void
    {
        if (!in_array($geste, self::GESTES, true)) {
            throw new \InvalidArgumentException("Geste du second facteur inconnu : $geste");
        }
        $quand = $this->horloge->now();
        $this->journal->noter($acteurId, $artisanId, $geste, $detail, $quand);
        $courriel = $this->artisans->parId($artisanId)['courriel'] ?? null;
        if ($courriel === null) {
            return;
        }
        $racine = rtrim($this->adresseApplication, '/');
        $message = Courriel::secondFacteur($geste, $quand, trim($this->contact) !== '' ? trim($this->contact) : self::CONTACT_PAR_DEFAUT, $racine . '/admin/securite', $racine . '/connexion');
        $messagerie = $this->messagerie;
        $nom = $this->nomApplication;
        $adresse = $this->adresseApplication;
        $this->apresReponse->ajouter(static fn () => $message->envoyer($messagerie, $courriel, $nom, $adresse));
    }
}
