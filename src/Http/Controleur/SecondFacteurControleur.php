<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\AlertesSecondFacteur;
use OffreGen\Compte\Authentification;
use OffreGen\Compte\ResultatConnexion;
use OffreGen\Http\Arrivee;
use OffreGen\Http\Conteneur;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les écrans du second facteur entre le mot de passe et la première page (docs/plans/2026-12-02_second-facteur/PLAN.md,
 * lots 3 et 4 ; maquette, écrans e1, e3, e4). Routes publiques : la session n'est pas encore ouverte, chaque action lit
 * l'attente posée par Authentification::ouvrirSession, et renvoie à la connexion sans elle.
 */
final class SecondFacteurControleur
{
    /** Les codes de secours tout juste tirés, montrés une fois par /admin/securite/codes. */
    public const CODES_A_MONTRER = 'second_facteur_codes';
    /** Où mener après l'écran des codes de secours de l'installation. */
    public const APRES_CODES = 'second_facteur_apres';

    private const CODE_FAUX = "Code incorrect. Tapez le code affiché maintenant\u{00A0}; s'il est toujours refusé, vérifiez que l'heure de votre téléphone est automatique.";
    private const SECOURS_FAUX = 'Code de secours incorrect, ou déjà utilisé.';

    public function __construct(private readonly Conteneur $c)
    {
    }

    public function code(Request $requete): Response
    {
        $attente = $this->c->authentification()->attente($requete);
        if ($attente === null) {
            return self::versConnexion();
        }
        if (!$this->c->secondFacteur()->installe($attente['id'])) {
            return new RedirectResponse('/connexion/installer', 303);
        }
        return $this->page('connexion_code.html.twig', ['erreur' => null, 'retenir' => false]);
    }

    public function verifier(Request $requete): Response
    {
        $attente = $this->c->authentification()->attente($requete);
        if ($attente === null) {
            return self::versConnexion();
        }
        $code = $requete->request->getString('code');
        $retenir = $requete->request->getString('retenir') === '1';
        $sf = $this->c->secondFacteur();
        return match ($this->c->authentification()->essayerCode($requete, $attente['id'], static fn (): bool => $sf->verifierCode($attente['id'], $code))) {
            ResultatConnexion::Reussie => $this->entrer($requete, $retenir),
            ResultatConnexion::TropDEssais => $this->page('connexion_code.html.twig', ['erreur' => $this->tropDEssais($attente['id']), 'retenir' => $retenir], 429),
            default => $this->page('connexion_code.html.twig', ['erreur' => self::CODE_FAUX, 'retenir' => $retenir], 422),
        };
    }

    public function secours(Request $requete): Response
    {
        if ($this->c->authentification()->attente($requete) === null) {
            return self::versConnexion();
        }
        return $this->page('connexion_secours.html.twig', ['erreur' => null]);
    }

    public function verifierSecours(Request $requete): Response
    {
        $attente = $this->c->authentification()->attente($requete);
        if ($attente === null) {
            return self::versConnexion();
        }
        $code = $requete->request->getString('code');
        $sf = $this->c->secondFacteur();
        $resultat = $this->c->authentification()->essayerCode($requete, $attente['id'], static fn (): bool => $sf->utiliserCodeSecours($attente['id'], $code));
        if ($resultat === ResultatConnexion::Reussie) {
            $this->c->alertesSecondFacteur()->prevenir(AlertesSecondFacteur::SECOURS, $attente['id'], $attente['id'], 'connexion');
        }
        return match ($resultat) {
            ResultatConnexion::Reussie => $this->entrer($requete, false),
            ResultatConnexion::TropDEssais => $this->page('connexion_secours.html.twig', ['erreur' => $this->tropDEssais($attente['id'])], 429),
            default => $this->page('connexion_secours.html.twig', ['erreur' => self::SECOURS_FAUX], 422),
        };
    }

    /** Écran e1 : la clé neuve reste dans l'attente jusqu'au premier code juste ; rien n'est écrit en base avant. */
    public function installer(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        $authentification = $this->c->authentification();
        $attente = $authentification->attente($requete);
        if ($attente === null) {
            return self::versConnexion();
        }
        $sf = $this->c->secondFacteur();
        if ($sf->installe($attente['id'])) {
            return new RedirectResponse('/connexion/code', 303);
        }
        $cle = $attente['cle_neuve'];
        if ($cle === null) {
            $cle = $sf->nouvelleCle();
            $authentification->poserCleNeuve($requete, $cle);
        }
        $courriel = $this->c->artisans()->parId($attente['id'])['courriel'] ?? '';
        return $this->page('connexion_installer.html.twig', [
            'qr' => $sf->qrSvg($sf->lienApplication($cle, $courriel)),
            'cle' => implode(' ', str_split($cle, 4)),
            'erreur' => $erreur,
        ], $statut);
    }

    public function confirmerInstallation(Request $requete): Response
    {
        $authentification = $this->c->authentification();
        $attente = $authentification->attente($requete);
        if ($attente === null) {
            return self::versConnexion();
        }
        $cle = $attente['cle_neuve'];
        if ($cle === null) {
            return new RedirectResponse('/connexion/installer', 303);
        }
        $sf = $this->c->secondFacteur();
        if ($sf->installe($attente['id'])) {
            // Installé entre-temps depuis un autre appareil : cette clé-ci ne sert plus, on tape le code de la bonne.
            return new RedirectResponse('/connexion/code', 303);
        }
        $code = $requete->request->getString('code');
        $codes = null;
        try {
            $resultat = $authentification->essayerCode($requete, $attente['id'], static function () use ($sf, $attente, $cle, $code, &$codes): bool {
                $codes = $sf->confirmerInstallation($attente['id'], $cle, $code);
                return $codes !== null;
            });
        } catch (\DomainException) {
            return new RedirectResponse('/connexion/code', 303);
        }
        if ($resultat === ResultatConnexion::TropDEssais) {
            return $this->installer($requete, $this->tropDEssais($attente['id']), 429);
        }
        if ($resultat !== ResultatConnexion::Reussie || $codes === null) {
            return $this->installer($requete, self::CODE_FAUX, 422);
        }
        $this->c->alertesSecondFacteur()->prevenir(AlertesSecondFacteur::INSTALLE, $attente['id'], $attente['id']);
        $ouverte = $authentification->confirmerAttente($requete);
        if ($ouverte === null) {
            return self::versConnexion();
        }
        $requete->getSession()->set(self::CODES_A_MONTRER, $codes);
        $requete->getSession()->set(self::APRES_CODES, $ouverte['apres'] ?? Arrivee::page($this->c, $ouverte['id']));
        return new RedirectResponse('/admin/securite/codes', 303);
    }

    /**
     * Le lien du courriel de remise à zéro : une page qui demande de confirmer. Ouvrir le lien ne change rien.
     *
     * @param array<string, string> $p
     */
    public function remise(array $p): Response
    {
        $demande = $this->c->remiseSecondFacteur()->demande($p['jeton']);
        if ($demande === null) {
            return $this->page('second_facteur_remise.html.twig', ['etat' => 'perime'], 410);
        }
        return $this->page('second_facteur_remise.html.twig', [
            'etat' => 'demande',
            'jeton' => $p['jeton'],
            'demandeur' => $demande['demandeur']['entreprise'],
            'courriel' => $demande['artisan']['courriel'],
            'contact' => $this->c->alertesSecondFacteur()->contact(),
        ]);
    }

    /** @param array<string, string> $p */
    public function confirmerRemise(array $p): Response
    {
        if ($this->c->remiseSecondFacteur()->confirmer($p['jeton']) === null) {
            return $this->page('second_facteur_remise.html.twig', ['etat' => 'perime'], 410);
        }
        return $this->page('second_facteur_remise.html.twig', ['etat' => 'faite']);
    }

    /** « Pas votre compte ? Se déconnecter » : l'attente se jette, retour à la connexion. */
    public function abandonner(Request $requete): Response
    {
        $this->c->authentification()->deconnecter($requete);
        return self::versConnexion();
    }

    /** Le code est juste : la session s'ouvre, l'appareil est retenu si la case est cochée. */
    private function entrer(Request $requete, bool $retenir): Response
    {
        $ouverte = $this->c->authentification()->confirmerAttente($requete);
        if ($ouverte === null) {
            return self::versConnexion();
        }
        $reponse = new RedirectResponse($ouverte['apres'] ?? Arrivee::page($this->c, $ouverte['id']), 303);
        if ($retenir) {
            $reponse->headers->setCookie($this->c->secondFacteur()->retenirAppareil($ouverte['id'], $ouverte['version'], (string) $requete->headers->get('User-Agent', '')));
        }
        return $reponse;
    }

    private static function versConnexion(): RedirectResponse
    {
        return new RedirectResponse('/connexion', 303);
    }

    private function tropDEssais(int $artisanId): string
    {
        return $this->c->authentification()->messageBlocage($artisanId);
    }

    /** @param array<string, mixed> $vars */
    private function page(string $gabarit, array $vars, int $statut = 200): Response
    {
        $reponse = new Response($this->c->twig()->render($gabarit, $vars), $statut);
        // Une clé, un QR code, un code : rien ne reste dans le cache du navigateur.
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
