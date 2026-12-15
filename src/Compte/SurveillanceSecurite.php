<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotSurveillance;
use OffreGen\Donnees\JournalSecurite;
use OffreGen\Systeme\Messagerie;
use Psr\Clock\ClockInterface;

/**
 * La surveillance de sécurité (Xavier, 2026-12-15, registres D-0420 et D-0421 : « pouvoir surveiller ensuite et être
 * alerté à un certain seuil »). Lancée chaque heure par bin/surveiller, elle regarde l'heure écoulée et envoie un seul
 * courriel, qui liste tous les seuils franchis. Rien de franchi : aucun courriel. Son courriel ne passe pas par le
 * plafond des alertes d'erreur (Systeme\Alertes) : une attaque bruyante ne masque pas une panne, ni l'inverse.
 */
final class SurveillanceSecurite
{
    /** Vingt échecs en une heure sur un courriel le ferment (Authentification::ESSAIS_COURRIEL_MAX). */
    public const COURRIEL_VISE = Authentification::ESSAIS_COURRIEL_MAX;
    /** Vingt échecs depuis un réseau le ferment (Authentification::ESSAIS_RESEAU_MAX), comptés ici sur l'heure. */
    public const RESEAU_BRUYANT = Authentification::ESSAIS_RESEAU_MAX;
    public const ECHECS_DU_SITE = 50;
    public const ACCES_REFUSES = 5;
    /** Parts du plafond du jour des offres d'essai (ESSAIS_PAR_JOUR, 300 sans réglage) qui préviennent, en pour cent. */
    public const PALIERS_ESSAI = [50, 100];

    public function __construct(
        private readonly DepotSurveillance $depot,
        private readonly Messagerie $messagerie,
        private readonly ClockInterface $horloge,
        private readonly string $destinataire,
        private readonly string $adresseApplication,
        private readonly int $essaisParJour = EssaisSite::PAR_JOUR,
    ) {
    }

    /** @return list<string> les seuils franchis pendant l'heure écoulée, une phrase chacun */
    public function constats(): array
    {
        $jusqua = $this->horloge->now();
        $depuis = $jusqua->modify('-1 hour');
        $constats = [];
        foreach ($this->depot->courrielsVises($depuis, $jusqua, self::COURRIEL_VISE) as $c) {
            $constats[] = "Compte fermé une heure : {$c['echecs']} échecs de connexion sur {$c['courriel']}, depuis {$c['reseaux']} réseau(x).";
        }
        foreach ($this->depot->reseauxBruyants($depuis, $jusqua, self::RESEAU_BRUYANT) as $r) {
            $constats[] = "Réseau fermé : {$r['echecs']} échecs de connexion depuis {$r['reseau']}, sur {$r['courriels']} compte(s).";
        }
        $site = $this->depot->echecsDuSite($depuis, $jusqua);
        if ($site['echecs'] >= self::ECHECS_DU_SITE) {
            $constats[] = "Échecs de connexion sur tout le site : {$site['echecs']} en une heure, sur {$site['courriels']} compte(s), depuis {$site['reseaux']} réseau(x).";
        }
        foreach ($this->depot->comptesAuJournal(JournalSecurite::ACCES_REFUSE, $depuis, $jusqua, self::ACCES_REFUSES) as $a) {
            $constats[] = 'Accès refusés : ' . ($a['courriel'] ?? "compte {$a['artisan_id']}") . " a demandé {$a['nombre']} fois une page qui lui est fermée ({$a['details']}).";
        }
        foreach ($this->depot->comptesAuJournal(JournalSecurite::IMPORT_EPUISE, $depuis, $jusqua, 1) as $i) {
            $constats[] = 'Import du catalogue : ' . ($i['courriel'] ?? "compte {$i['artisan_id']}") . ' a épuisé les lectures d\'un import.';
        }
        // Le plafond se compte sur 24 heures glissantes : le palier prévient dans l'heure où il est franchi, pas ensuite.
        $maintenant = $this->depot->essaisDuSite($jusqua->modify('-24 hours'), $jusqua);
        $avant = $this->depot->essaisDuSite($depuis->modify('-24 hours'), $depuis);
        foreach (self::PALIERS_ESSAI as $pourcent) {
            $palier = (int) ceil($this->essaisParJour * $pourcent / 100);
            if ($maintenant >= $palier && $avant < $palier) {
                $constats[] = "Essai sans compte : $maintenant offres d'essai en 24 heures, soit $pourcent % du plafond ({$this->essaisParJour})."
                    . ($pourcent >= 100 ? ' La page de vente refuse les nouveaux essais.' : '')
                    . ' Le plafond se règle par ESSAIS_PAR_JOUR dans le .env du site, sans déploiement.';
            }
        }
        return $constats;
    }

    /** @return int le nombre de seuils franchis ; le courriel ne part que s'il y en a et qu'un destinataire est réglé */
    public function surveiller(): int
    {
        $constats = $this->constats();
        if ($constats !== [] && $this->destinataire !== '') {
            $this->messagerie->envoyer(
                $this->destinataire,
                'Alerte de sécurité Dicta',
                "Relevé de l'heure écoulée, le {$this->horloge->now()->format('d.m.Y à H:i')} (UTC), sur {$this->adresseApplication}\u{00A0}:\r\n\r\n- "
                . implode("\r\n- ", $constats)
                . "\r\n\r\nLe détail est dans les tables journal_connexion et journal_securite. Un seul courriel par heure, s'il y a quelque chose.",
            );
        }
        return count($constats);
    }
}
