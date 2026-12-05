<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\EssaisSite;
use OffreGen\Compte\LimiteEssai;
use OffreGen\Http\Conteneur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Le contact de la page de vente (chantier 2026-11-27_site-vente, lot 4) : une question par écrit, une démonstration
 * sur un créneau libre. Routes publiques, réponses en JSON pour public/js/vente.js. Tout POST passe par le contrôle
 * CSRF du noyau. Le courriel à l'exploitant part après la réponse.
 */
final class ContactControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    public function question(Request $requete): JsonResponse
    {
        try {
            $q = $this->c->contactSite()->question($this->ip($requete), $requete->request->getString('courriel'), $requete->request->getString('question'));
        } catch (\InvalidArgumentException $e) {
            return self::json(['erreur' => $e->getMessage()], 422);
        } catch (LimiteEssai $e) {
            return self::json(['erreur' => $e->getMessage()], 429);
        }
        $this->c->apresReponse()->ajouter(fn () => $this->c->contactSite()->transmettreQuestion($q['courriel'], $q['texte']));
        return self::json(['ok' => true]);
    }

    public function creneaux(): JsonResponse
    {
        return self::json(['jours' => $this->c->contactSite()->creneaux()]);
    }

    public function reserver(Request $requete): JsonResponse
    {
        try {
            $r = $this->c->contactSite()->reserver($this->ip($requete), $requete->request->getString('jour'), $requete->request->getString('heure'),
                $requete->request->getString('nom'), $requete->request->getString('telephone'));
        } catch (\InvalidArgumentException $e) {
            return self::json(['erreur' => $e->getMessage()], 422);
        } catch (\DomainException $e) {
            return self::json(['erreur' => $e->getMessage()], 409);
        } catch (LimiteEssai $e) {
            return self::json(['erreur' => $e->getMessage()], 429);
        }
        $this->c->apresReponse()->ajouter(fn () => $this->c->contactSite()->transmettreReservation($r['creneau'], $r['nom'], $r['telephone']));
        return self::json(['ok' => true]);
    }

    /**
     * Le jeton de la session du moment, pour une page restée ouverte pendant que la session changeait (compte créé
     * par le lien du courriel dans un autre onglet, constaté le 2026-12-04). Seul un script de la même origine lit
     * cette réponse.
     */
    public function jeton(): JsonResponse
    {
        return self::json(['jeton' => $this->c->garde()->jeton()]);
    }

    private function ip(Request $requete): string
    {
        return EssaisSite::empreinteIp($requete->getClientIp() ?? '0.0.0.0', $this->c->horloge()->now(), $this->c->cleEmpreintes());
    }

    /** @param array<string, mixed> $donnees */
    private static function json(array $donnees, int $code = 200): JsonResponse
    {
        $reponse = new JsonResponse($donnees, $code);
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
