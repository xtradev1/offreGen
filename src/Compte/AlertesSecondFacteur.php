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
    /** À part de GESTES : il porte le nombre de codes faux et la durée (bloque()). */
    public const BLOQUE = 'second_facteur_bloque';
    /** À part de GESTES : son courriel porte le lien de confirmation (remiseDemandee()). */
    public const REMISE_DEMANDEE = 'second_facteur_remise_demandee';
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
        /** L'adresse où arrivent les réponses (Reply-To) et la copie des blocages ; vide ou invalide : ni l'une ni l'autre. */
        private readonly string $courrielContact = '',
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
        $this->envoyer($geste, $courriel, $quand);
    }

    /**
     * Des codes faux bloquent le compte (paliers de SecondFacteur::PALIERS) : journal, courriel à la personne, copie au
     * contact. Appelé par Authentification::essayerCode.
     */
    public function bloque(int $artisanId, int $nombre, int $minutes): void
    {
        $quand = $this->horloge->now();
        $precision = "$nombre\u{00A0}codes faux, compte bloqué " . SecondFacteur::duree($minutes);
        $this->journal->noter($artisanId, $artisanId, self::BLOQUE, str_replace("\u{00A0}", ' ', $precision), $quand);
        $artisan = $this->artisans->parId($artisanId);
        if ($artisan === null) {
            return;
        }
        $this->envoyer(self::BLOQUE, $artisan['courriel'], $quand, "$nombre\u{00A0}codes faux ont été tapés sur votre compte le " . Courriel::moment($quand) . "\u{00A0}: il est bloqué " . SecondFacteur::duree($minutes) . '.');
        $copie = $this->repondreA();
        if ($copie !== null) {
            $messagerie = $this->messagerie;
            $sujet = "Second facteur\u{00A0}: {$artisan['courriel']} bloqué " . SecondFacteur::duree($minutes);
            $texte = "$precision sur le compte {$artisan['courriel']} ({$artisan['entreprise']}), le " . Courriel::moment($quand) . ".\r\n"
                . "La personne a reçu un courriel\u{00A0}; sa réponse vous arrive directement.\r\n"
                . 'Remise à zéro si besoin : fiche du membre dans Équipe, ou bin/second-facteur ' . $artisan['courriel'] . ' reinitialiser.';
            $this->apresReponse->ajouter(static fn () => $messagerie->envoyer($copie, $sujet, $texte));
        }
    }

    /**
     * Un administrateur demande de remettre à zéro le second facteur d'un autre compte (RemiseSecondFacteur) : une
     * ligne au journal, puis le courriel qui porte le lien de confirmation, à la personne seule.
     */
    public function remiseDemandee(int $artisanId, int $demandeurId, string $demandeur, string $lien): void
    {
        $quand = $this->horloge->now();
        $this->journal->noter($demandeurId, $artisanId, self::REMISE_DEMANDEE, null, $quand);
        $courriel = $this->artisans->parId($artisanId)['courriel'] ?? null;
        if ($courriel === null) {
            return;
        }
        $this->poster(Courriel::remiseSecondFacteur($demandeur, $quand, $lien, $this->contact(), $this->repondreA()), $courriel);
    }

    /** Qui prévenir, tel que l'écrivent les courriels et la page de confirmation. */
    public function contact(): string
    {
        return trim($this->contact) !== '' ? trim($this->contact) : self::CONTACT_PAR_DEFAUT;
    }

    private function envoyer(string $geste, string $courriel, \DateTimeImmutable $quand, string $precision = ''): void
    {
        $racine = rtrim($this->adresseApplication, '/');
        $this->poster(Courriel::secondFacteur($geste, $quand, $this->contact(), $racine . '/admin/securite', $racine . '/connexion', $precision, $this->repondreA()), $courriel);
    }

    private function poster(Courriel $message, string $courriel): void
    {
        $messagerie = $this->messagerie;
        $nom = $this->nomApplication;
        $adresse = $this->adresseApplication;
        $this->apresReponse->ajouter(static fn () => $message->envoyer($messagerie, $courriel, $nom, $adresse));
    }

    private function repondreA(): ?string
    {
        $adresse = trim($this->courrielContact);
        return filter_var($adresse, FILTER_VALIDATE_EMAIL) === false ? null : $adresse;
    }
}
