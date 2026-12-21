<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\Role;
use OffreGen\Donnees\PorteeEquipe;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\PageIntrouvable;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La liste « Parrains » de l'administration (docs/plans/2026-12-19_parrainage, maquette validée le 21 décembre 2026,
 * D-0536 ; D-0529) : qui recommande, combien de filleuls payants, ce que cela a coûté. Xavier y cherche les parrains
 * par paliers et arrête un code. Administrateur seulement : la liste parle d'argent.
 */
final class ParrainsControleur
{
    /** Les paliers de la recherche : tous, cinq filleuls payants et plus, dix et plus. */
    public const PALIERS = [0 => 'Tous', 5 => '5 et plus', 10 => '10 et plus'];

    public function __construct(private readonly Conteneur $c)
    {
    }

    public function liste(Request $requete): Response
    {
        $min = $requete->query->getInt('min');
        $min = isset(self::PALIERS[$min]) ? $min : 0;
        $tous = $this->c->depotParrainages()->parrains(0);
        $parrains = array_values(array_filter($tous, static fn (array $p): bool => $p['payants'] >= $min));
        return $this->page('admin/parrains.html.twig', [
            'titre' => 'Parrains', 'parrains' => $parrains, 'min' => $min, 'paliers' => self::PALIERS,
            'total' => count($tous), 'payants' => array_sum(array_column($tous, 'payants')),
        ]);
    }

    /**
     * Arrête le code d'un parrain : celui qui le saisit lit « Code non valable. ». « Annuler » reste quelques secondes.
     *
     * @param array<string, string> $p
     */
    public function arreter(Request $requete, array $p): Response
    {
        $parrain = $this->parrain($p);
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        if ($this->c->depotParrainages()->arreter($parrain['id'], $maintenant)) {
            $this->c->journalAdmin()->noter($this->acteur(), $parrain['id'], 'code_parrainage_arrete', $parrain['code'], $maintenant);
            Flash::dire($requete, 'annuler', ['action' => '/admin/parrains/' . $parrain['id'] . '/rouvrir', 'texte' => 'Code ' . $parrain['code'] . ' arrêté.']);
        }
        return new RedirectResponse('/admin/parrains', 303);
    }

    /**
     * « Annuler » après « Arrêter ».
     *
     * @param array<string, string> $p
     */
    public function rouvrir(Request $requete, array $p): Response
    {
        $parrain = $this->parrain($p);
        if ($this->c->depotParrainages()->arreter($parrain['id'], null)) {
            $this->c->journalAdmin()->noter($this->acteur(), $parrain['id'], 'code_parrainage_rouvert', $parrain['code'], \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
        }
        return new RedirectResponse('/admin/parrains', 303);
    }

    /**
     * @param array<string, string> $p
     * @return array{id: int, code: string}
     */
    private function parrain(array $p): array
    {
        return (ctype_digit($p['id'] ?? '') ? $this->c->depotParrainages()->titulaireDuCode((int) $p['id']) : null) ?? throw new PageIntrouvable();
    }

    private function acteur(): int
    {
        return $this->c->garde()->artisanCourant() ?? throw new \LogicException("Route d'administration sans compte.");
    }

    /** @param array<string, mixed> $vars */
    private function page(string $gabarit, array $vars): Response
    {
        $role = $this->c->garde()->roleCourant() ?? throw new \LogicException("Route d'administration sans rôle.");
        // ecran_refait : un écran dessiné aux règles de Dicta (skill design-dicta), sur l'échelle d'espacement.
        $vars += ['role' => $role, 'actif' => 'plus', 'ecran_refait' => true,
            'appels_en_attente' => $this->c->depotAppels()->nombreARappeler(new PorteeEquipe($this->acteur(), $role !== Role::Commercial))];
        $reponse = new Response($this->c->twig()->render($gabarit, $vars));
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
