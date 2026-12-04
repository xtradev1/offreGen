<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Http\Conteneur;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ce que le site dit aux moteurs de recherche (Xavier, 2026-12-04) : « /robots.txt » et « /sitemap.xml ».
 * L'indexation ne s'ouvre que là où le .env porte INDEXABLE=1, la production. Partout ailleurs, site de test
 * compris, robots.txt ferme tout et le plan du site n'existe pas. Aucune donnée lue ni écrite.
 */
final class ReferencementControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    public static function ouvert(Conteneur $c): bool
    {
        return $c->parametre('INDEXABLE') === '1';
    }

    /** L'adresse publique d'un chemin du site, d'après APP_URL (« https://dicta.ch »). */
    public static function adresse(Conteneur $c, string $chemin): string
    {
        return rtrim($c->parametre('APP_URL'), '/') . $chemin;
    }

    /**
     * Le texte de robots.txt. Ouvert : tout le site public se lit, robots des moteurs d'IA compris (décision du
     * 2026-12-03) ; les pages de l'application portent leur propre « noindex ». Le déploiement l'écrit aussi dans
     * public/robots.txt (bin/robots) : chez Infomaniak, sans ce fichier, un robots.txt par défaut répond à la place
     * de la route (constaté sur le site de test le 2026-12-04).
     */
    public static function texteRobots(Conteneur $c): string
    {
        return self::ouvert($c)
            ? "User-agent: *\nAllow: /\n\nSitemap: " . self::adresse($c, '/sitemap.xml') . "\n"
            : "User-agent: *\nDisallow: /\n";
    }

    public function robots(): Response
    {
        return new Response(self::texteRobots($this->c), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function plan(): Response
    {
        if (!self::ouvert($this->c)) {
            return new Response("Pas de plan du site ici.\n", 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $chemins = ['/'];
        foreach (PresentationControleur::adressesIndexees($this->c->racine()) as $adresse) {
            $chemins[] = '/metiers/' . $adresse;
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($chemins as $chemin) {
            $xml .= '  <url><loc>' . htmlspecialchars(self::adresse($this->c, $chemin), ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc></url>\n";
        }
        return new Response($xml . "</urlset>\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
