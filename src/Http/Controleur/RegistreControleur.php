<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Entreprise\EntrepriseInscrite;
use OffreGen\Entreprise\RegistreIndisponible;
use OffreGen\Http\Conteneur;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * La recherche au registre du commerce de l'étape 1 de la mise en route (lot 15, R19) : registre.js l'appelle pendant
 * la frappe ; sans JavaScript, ReglagesControleur la fait au serveur. Rien n'est écrit. Un registre muet ou trop
 * sollicité répond « indisponible » : l'écran ouvre la saisie à la main.
 */
final class RegistreControleur
{
    /** Entreprises montrées pour un texte tapé. */
    public const NOMBRE = 8;

    public function __construct(private readonly Conteneur $c)
    {
    }

    /** ?q=peinture morel : jusqu'à huit entreprises du registre. */
    public function recherche(Request $requete): JsonResponse
    {
        try {
            $entreprises = self::chercher($this->c, $requete, $requete->query->getString('q'));
        } catch (RegistreIndisponible) {
            return new JsonResponse(['entreprises' => [], 'indisponible' => true]);
        }
        return new JsonResponse(['entreprises' => array_map(static fn (EntrepriseInscrite $e): array => $e->versJson(), $entreprises)]);
    }

    /**
     * @return list<EntrepriseInscrite>
     * @throws RegistreIndisponible si le registre ne répond pas, ou au-delà de AdresseControleur::APPELS_PAR_MINUTE
     *         recherches dans la minute pour cette session (règles d'usage de LINDAS : pas de charge soutenue)
     */
    public static function chercher(Conteneur $c, Request $requete, string $texte): array
    {
        $texte = trim((string) preg_replace('/\s+/u', ' ', mb_substr($texte, 0, 120)));
        if (mb_strlen($texte) < 3) {
            return [];
        }
        $maintenant = $c->horloge()->now()->getTimestamp();
        $session = $requete->getSession();
        $appels = array_values(array_filter((array) $session->get('registre_appels', []), static fn (mixed $t): bool => is_int($t) && $t > $maintenant - 60));
        if (count($appels) >= AdresseControleur::APPELS_PAR_MINUTE) {
            throw new RegistreIndisponible('Trop de recherches au registre en une minute.');
        }
        $appels[] = $maintenant;
        $session->set('registre_appels', $appels);
        return $c->registreEntreprises()->chercher($texte, self::NOMBRE);
    }
}
