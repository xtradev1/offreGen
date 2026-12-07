<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\Base;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotClients;
use OffreGen\Donnees\DepotEquipe;
use OffreGen\Donnees\DepotFactures;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\JournalAdmin;
use OffreGen\Donnees\Portee;
use Psr\Clock\ClockInterface;

/**
 * Le compte gratuit (chantier onboarding, lot 13 ; Xavier, 2026-11-28 : « la démo devient créer un compte free »,
 * « 5 gratuit et c'est tout »). Le commercial le prépare : c'est une démo jusqu'à ce que le client l'ouvre. Le client
 * le crée en tapant son courriel sur son téléphone : le compte prend ce courriel et 5 offres en tout, celle du
 * rendez-vous comprise.
 *
 * Est un compte gratuit tout compte à plafond total, sans mois gratuit et hors démo, qu'il vienne d'un commercial ou
 * de l'administration (R6). L'espace artisan d'un membre de l'équipe n'en est pas un.
 */
final class CompteGratuit
{
    public const OFFRES = 5;
    /**
     * Un compte gratuit ne dépasse jamais 10 offres, celles offertes par un commercial comprises (Xavier, 2026-11-30 :
     * « limiter à 10, pour éviter que les gens y fassent trop »). L'administration n'a pas cette limite.
     */
    public const OFFRES_MAX = 10;
    /** Jours après la création au bout desquels un compte sans mot de passe choisi est supprimé (R9, G-6 A). */
    public const JOURS_SANS_MOT_DE_PASSE = 30;

    public function __construct(
        private readonly Base $base,
        private readonly LiensAcces $liens,
        private readonly DepotArtisans $artisans,
        private readonly DepotEquipe $equipe,
        private readonly JournalAdmin $journal,
        private readonly ClockInterface $horloge,
    ) {
    }

    /**
     * @param array{demo: int, offres_max: int|null, essai_fin: string|null, role: string|null, administrateur: int} $compte
     */
    public static function est(array $compte): bool
    {
        return $compte['demo'] === 0 && $compte['offres_max'] !== null && $compte['essai_fin'] === null
            && $compte['role'] === null && $compte['administrateur'] === 0;
    }

    /**
     * Le client crée son compte par le lien du code QR ou du message. Une transaction : le lien est consommé, le compte
     * préparé prend le courriel, quitte la démo, reçoit ses offres et note la version des conditions générales que
     * l'écran vient de faire accepter ; rien de tout cela si le courriel est déjà pris.
     *
     * @param string|null $hache le mot de passe choisi sur l'écran du lien, déjà haché (lien de la page de vente) ;
     *                           null : le client le crée par le lien du courriel de bienvenue
     * @return array{id: int, version: int}|null le compte et son numéro de session ; null si le lien ne vaut plus
     * @throws \DomainException le courriel appartient déjà à un compte
     */
    public function creer(string $jeton, string $courriel, ?string $hache = null): ?array
    {
        $maintenant = \DateTimeImmutable::createFromInterface($this->horloge->now());
        return $this->base->transaction(function () use ($jeton, $courriel, $hache, $maintenant): ?array {
            if ($this->artisans->parCourriel($courriel) !== null) {
                throw new \DomainException('Courriel déjà pris.');
            }
            $ouverte = $this->liens->ouvrirDemo($jeton);
            // Faux : la démo n'est plus préparée (créée entre-temps par un autre appareil, ou démo d'entraînement).
            if ($ouverte === null || !$this->equipe->devenirCompteGratuit($ouverte['artisan'], $courriel, self::OFFRES, self::OFFRES_MAX, ConditionsGenerales::VERSION, $maintenant)) {
                return null;
            }
            // Les offres d'exemple servaient au commercial ; le client y verrait deux faux clients parmi les siens (lot 13 b,
            // R11, Q-2 A de Xavier). Les factures d'abord, elles désignent les offres ; les fiches après, les offres les
            // désignent. Le catalogue garde ses prix d'exemple : ils chiffrent la première offre.
            $portee = new Portee($ouverte['artisan']);
            (new DepotFactures($this->base, $portee))->effacerDesOffresExemple();
            (new DepotOffres($this->base, $portee))->effacerExemples();
            (new DepotClients($this->base, $portee))->effacerExemplesSansOffre();
            $this->journal->noter($ouverte['artisan'], $ouverte['artisan'], 'compte_gratuit_cree', null, $maintenant);
            // Le mot de passe choisi sur l'écran du lien (page de vente, Xavier, 2026-12-03) se pose avec le compte : créé
            // sans lui, le compte attendrait un courriel que ce parcours n'envoie pas. Le poser change le numéro de session.
            $version = $hache === null ? $ouverte['version']
                : ($this->artisans->remplacerMotDePasse($ouverte['artisan'], $hache) ?? throw new \LogicException('Mot de passe non posé à la création du compte.'));
            return ['id' => $ouverte['artisan'], 'version' => $version];
        });
    }
}
