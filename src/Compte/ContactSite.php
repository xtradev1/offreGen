<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotContactSite;
use OffreGen\Systeme\Courriel;
use OffreGen\Systeme\Messagerie;
use Psr\Clock\ClockInterface;

/**
 * Le contact de la page de vente (chantier 2026-11-27_site-vente, lot 4) : « Poser une question » et « Réserver une
 * démo ». Chaque demande est notée, puis part par courriel à l'exploitant ; rien n'est envoyé au visiteur.
 *
 * Les créneaux d'une démonstration (Xavier, 2026-11-28 : un agenda dans Dicta, sans service tiers) : les cinq
 * prochains jours ouvrables, six heures par jour, à l'heure de Zurich. Un créneau réservé n'est plus proposé.
 */
final class ContactSite
{
    public const HEURES = ['07:30', '10:00', '12:15', '13:30', '16:30', '17:30'];
    public const JOURS = 5;
    public const QUESTION_MAX = 1000;
    public const NOM_MAX = 120;
    /** Par adresse IP : 3 questions par heure, 3 réservations par jour ; 50 de chaque par jour en tout. */
    public const PAR_IP = 3;
    public const PAR_JOUR = 50;
    private const FUSEAU = 'Europe/Zurich';

    public function __construct(
        private readonly DepotContactSite $depot,
        private readonly Messagerie $messagerie,
        private readonly ClockInterface $horloge,
        private readonly string $destinataire,
        private readonly string $nomApplication,
        private readonly string $adresseApplication,
    ) {
    }

    /**
     * @return array{courriel: string, texte: string} ce qui part à l'exploitant
     * @throws \InvalidArgumentException avec la phrase à montrer
     * @throws LimiteEssai trop de questions
     */
    public function question(string $ip, string $courriel, string $texte): array
    {
        if (trim($courriel) === '') {
            throw new \InvalidArgumentException('Indiquez votre courriel.');
        }
        $courriel = Demos::courrielDuVisiteur($courriel);
        $texte = self::ligneOuTexte($texte, true);
        if ($texte === '') {
            throw new \InvalidArgumentException('Écrivez votre question.');
        }
        if (mb_strlen($texte) > self::QUESTION_MAX) {
            throw new \InvalidArgumentException("Votre question est trop longue\u{00A0}: " . self::QUESTION_MAX . ' caractères au plus.');
        }
        $maintenant = $this->maintenant();
        if ($this->depot->compter(DepotContactSite::QUESTION, $ip, $maintenant->modify('-1 hour'))['ip'] >= self::PAR_IP
            || $this->depot->compter(DepotContactSite::QUESTION, $ip, $maintenant->modify('-24 hours'))['tous'] >= self::PAR_JOUR) {
            throw new LimiteEssai('contact', 'Trop de questions pour le moment. Réessayez dans une heure.');
        }
        $this->depot->question($ip, $courriel, $texte, $maintenant);
        return ['courriel' => $courriel, 'texte' => $texte];
    }

    /** La question part à l'exploitant ; sa réponse ira au visiteur (Reply-To). Appelé après la réponse. */
    public function transmettreQuestion(string $courriel, string $texte): void
    {
        (new Courriel('Question depuis le site de Dicta', "Une question de $courriel", $texte, '', '', [], null, null, $courriel))
            ->envoyer($this->messagerie, $this->destinataire, $this->nomApplication, $this->adresseApplication);
    }

    /**
     * Les créneaux proposés : JOURS jours ouvrables à partir de demain, HEURES chaque jour.
     *
     * @return list<array{jour: string, heures: list<array{heure: string, libre: bool}>}>
     */
    public function creneaux(): array
    {
        $jours = $this->jours();
        $premier = self::instant($jours[0], '00:00');
        $pris = array_flip($this->depot->reserves($premier, self::instant($jours[self::JOURS - 1], '23:59')->modify('+1 minute')));
        return array_map(static fn (string $jour): array => ['jour' => $jour, 'heures' => array_map(
            static fn (string $heure): array => ['heure' => $heure, 'libre' => !isset($pris[self::instant($jour, $heure)->format('Y-m-d H:i:s')])],
            self::HEURES,
        )], $jours);
    }

    /**
     * @return array{creneau: \DateTimeImmutable, nom: string, telephone: string} ce qui part à l'exploitant
     * @throws \InvalidArgumentException avec la phrase à montrer
     * @throws \DomainException le créneau vient d'être pris
     * @throws LimiteEssai trop de réservations
     */
    public function reserver(string $ip, string $jour, string $heure, string $nom, string $telephone): array
    {
        if (!in_array($jour, $this->jours(), true) || !in_array($heure, self::HEURES, true)) {
            throw new \InvalidArgumentException('Choisissez un jour et une heure dans la liste.');
        }
        $nom = mb_substr(self::ligneOuTexte($nom, false), 0, self::NOM_MAX);
        if ($nom === '') {
            throw new \InvalidArgumentException('Indiquez votre nom.');
        }
        $telephone = DemandesAppel::telephone($telephone);
        $maintenant = $this->maintenant();
        $compte = $this->depot->compter(DepotContactSite::DEMO, $ip, $maintenant->modify('-24 hours'));
        if ($compte['ip'] >= self::PAR_IP || $compte['tous'] >= self::PAR_JOUR) {
            throw new LimiteEssai('contact', 'Trop de réservations pour aujourd\'hui. Posez votre question par écrit.');
        }
        $creneau = self::instant($jour, $heure);
        if (!$this->depot->reserver($ip, $nom, $telephone, $creneau, $maintenant)) {
            throw new \DomainException("Ce créneau vient d'être pris. Choisissez-en un autre.");
        }
        return ['creneau' => $creneau, 'nom' => $nom, 'telephone' => $telephone];
    }

    /** La réservation part à l'exploitant. Appelé après la réponse. */
    public function transmettreReservation(\DateTimeImmutable $creneau, string $nom, string $telephone): void
    {
        $quand = Courriel::moment($creneau);
        (new Courriel('Démonstration réservée depuis le site de Dicta', "Démonstration\u{00A0}: $quand", "$nom attend votre appel au $telephone.\n\nDurée prévue\u{00A0}: 15 minutes.", '', ''))
            ->envoyer($this->messagerie, $this->destinataire, $this->nomApplication, $this->adresseApplication);
    }

    /** @return non-empty-list<string> les JOURS prochains jours ouvrables (AAAA-MM-JJ), à l'heure de Zurich */
    private function jours(): array
    {
        $jour = $this->maintenant()->setTimezone(new \DateTimeZone(self::FUSEAU))->setTime(12, 0);
        $jours = [];
        while (count($jours) < self::JOURS) {
            $jour = $jour->modify('+1 day');
            if ((int) $jour->format('N') <= 5) {
                $jours[] = $jour->format('Y-m-d');
            }
        }
        return $jours;
    }

    /** Un jour et une heure de Zurich, en UTC comme la base les garde. */
    private static function instant(string $jour, string $heure): \DateTimeImmutable
    {
        return (new \DateTimeImmutable("$jour $heure", new \DateTimeZone(self::FUSEAU)))->setTimezone(new \DateTimeZone('UTC'));
    }

    /** Un texte tapé par un visiteur : UTF-8 valide, sans caractère de commande ; les sauts de ligne restent si demandé. */
    private static function ligneOuTexte(string $saisi, bool $lignes): string
    {
        if (!mb_check_encoding($saisi, 'UTF-8')) {
            return '';
        }
        $propre = (string) preg_replace($lignes ? '/[^\P{C}\n]+/u' : '/[\p{C}\s]+/u', ' ', str_replace("\r\n", "\n", $saisi));
        return trim($propre);
    }

    private function maintenant(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->horloge->now());
    }
}
