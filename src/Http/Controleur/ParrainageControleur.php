<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\Abonnement;
use OffreGen\Compte\Parrainage;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\PageIntrouvable;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La rubrique « Parrainage » des réglages (docs/plans/2026-12-19_parrainage, maquette validée le 21 décembre 2026,
 * D-0536) : le code du compte, son lien, ses filleuls et les mois à venir. La route est réservée au titulaire
 * (Http\ReserveAuTitulaire) : le code est celui de l'entreprise. Une démonstration n'a pas de code.
 */
final class ParrainageControleur
{
    /** Le témoin qui retient le code d'un lien jusqu'à l'abonnement. */
    public const TEMOIN = 'parrain';
    public const TEMOIN_JOURS = 90;

    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * Le lien d'un parrain, /p/CODE (SPEC P1, P3) : un témoin retient le code, puis retour à l'accueil. Public : la
     * réponse est la même que le code existe ou non, elle ne dit rien d'un compte. Un code mal formé ne pose rien.
     *
     * @param array<string, string> $parametres
     */
    public function lien(Request $requete, array $parametres): Response
    {
        $reponse = new RedirectResponse('/', 303);
        $code = strtoupper(trim($parametres['code'] ?? ''));
        if (Parrainage::forme($code)) {
            // « Secure » d'après l'adresse du site, comme le témoin de l'essai (EssaiControleur).
            $reponse->headers->setCookie(Cookie::create(self::TEMOIN, $code, $this->c->horloge()->now()->modify('+' . self::TEMOIN_JOURS . ' days'), '/', null,
                $requete->isSecure() || str_starts_with($this->c->parametre('APP_URL'), 'https://'), true, false, Cookie::SAMESITE_LAX));
        }
        return $reponse;
    }

    public function rubrique(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $compte = $this->c->artisans()->parId($id);
        if ($compte === null || $compte['demo'] === 1) {
            throw new PageIntrouvable();
        }
        $portee = new Portee($id);
        $depot = $this->c->depotParrainages();
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $abonnement = $this->c->abonnements($portee)->enVigueur($maintenant);
        $abonne = $abonnement !== null && $abonnement['statut'] === Abonnement::PAYE && Abonnement::court(Abonnement::etat($abonnement, $maintenant));
        // Un commercial reçoit sa prime, pas de mois (D-0528) : sa phrase ne promet que l'avantage de celui qui s'abonne.
        $commercial = $compte['role'] === Parrainage::COMMERCIAL;
        $code = $depot->codeDe($id);
        $reponse = new Response($this->c->twig()->render('reglages_parrainage.html.twig', [
            'code' => $code,
            'lien' => rtrim($this->c->parametre('APP_URL', 'http://localhost:8000'), '/') . '/p/' . $code,
            'phrase' => $commercial ? Parrainage::PHRASE_COMMERCIAL : ($abonne && $abonnement['rythme'] === 'an' ? Parrainage::PHRASE_AN : Parrainage::PHRASE_MOIS),
            'filleuls' => $depot->filleulsDe($id, $maintenant),
            'resume' => $commercial ? null : Parrainage::resume($depot->moisAVenir($id), $abonne ? $abonnement['rythme'] : 'gratuit'),
            'sommaire' => ReglagesControleur::sommaire($this->c, $portee),
        ]));
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
