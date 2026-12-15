<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Http\Conteneur;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le temps d'ouverture d'une fenêtre des réglages, mesuré par le téléphone (D-0379, piste D de MAQUETTE-chargement :
 * « mesurer sur ton iPhone »). Une ligne de niveau « info » dans var/log/app.log (aucune alerte) : la rubrique, d'où
 * venait son contenu (copie préparée d'avance ou réseau), les millisecondes du toucher au contenu à l'écran, le type de
 * connexion quand le navigateur le dit. Rien de personnel : le numéro du compte seul. Tout le reste est refusé.
 */
final class MesuresControleur
{
    private const SOURCES = ['copie', 'reseau'];

    public function __construct(private readonly Conteneur $c)
    {
    }

    public function ouverture(Request $requete): Response
    {
        $page = $requete->request->getString('page');
        $source = $requete->request->getString('source');
        $ms = $requete->request->getString('ms');
        $connexion = $requete->request->getString('connexion');
        if (preg_match('#^/[a-z0-9/-]{1,60}$#', $page) !== 1 || !in_array($source, self::SOURCES, true)
            || preg_match('/^\d{1,5}$/', $ms) !== 1 || preg_match('/^[a-z0-9-]{0,12}$/', $connexion) !== 1) {
            return new Response('', 422);
        }
        $this->c->journal()->info(sprintf('offreGen, mesure ouverture : compte %d, %s, %s, %d ms%s',
            $requete->attributes->getInt('_artisan'), $page, $source, (int) $ms, $connexion !== '' ? ', ' . $connexion : ''));
        return new Response('', 204);
    }
}
