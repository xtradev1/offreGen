<?php

declare(strict_types=1);

namespace OffreGen\Offre;

/**
 * Où en est une offre, pour la liste et l'onglet « Suivi » (SuiviOffre::etat).
 *
 * cle : a_relire, prete, a_envoyer, a_renvoyer, envoyee, relancee, a_relancer, acceptee, refusee, classee.
 * couleur : « jaune » (à envoyer, à renvoyer), « rouge » (à relancer), null sinon.
 * message : le message de relance prêt, « premiere » ou « deuxieme », quand une relance est due.
 * echeance : le jour (Zurich, Y-m-d) où Dicta la rappelle ; classement : le jour où elle se range seule.
 */
final readonly class EtatSuivi
{
    public const JAUNE = 'jaune';
    public const ROUGE = 'rouge';

    public function __construct(
        public string $cle,
        public string $pastille,
        public string $phrase,
        public ?string $couleur = null,
        public ?string $message = null,
        public ?string $echeance = null,
        public ?string $classement = null,
    ) {
    }

    /** Jaune ou rouge : l'offre attend un geste de l'artisan. */
    public function aFaire(): bool
    {
        return $this->couleur !== null;
    }

    /** La classe de la pastille (app.css et suivi-offres.css). */
    public function classe(): string
    {
        return $this->couleur ?? match ($this->cle) {
            'a_relire' => 'a-verifier',
            'prete', 'acceptee' => 'relue',
            'refusee', 'classee' => 'annulee',
            default => 'pret',
        };
    }

    /** Envoyée et sans réponse notée : ni acceptée, ni refusée, ni classée. */
    public function enAttente(): bool
    {
        return in_array($this->cle, ['envoyee', 'relancee', 'a_relancer', 'a_renvoyer'], true);
    }

    /** Le client a répondu, ou l'offre est rangée : elle ne réclame plus rien. */
    public function close(): bool
    {
        return in_array($this->cle, ['acceptee', 'refusee', 'classee'], true);
    }
}
