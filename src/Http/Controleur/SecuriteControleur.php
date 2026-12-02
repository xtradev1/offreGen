<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\AlertesSecondFacteur;
use OffreGen\Compte\Authentification;
use OffreGen\Compte\ResultatConnexion;
use OffreGen\Compte\Role;
use OffreGen\Compte\SecondFacteur;
use OffreGen\Donnees\PorteeEquipe;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La rubrique « Sécurité » de chaque membre de l'équipe, dans « Plus » de l'administration (S1 A de Xavier, 2026-12-02 ;
 * docs/plans/2026-12-02_second-facteur/PLAN.md, lots 4 et 5 ; maquette, écrans e2 et e5) : codes de secours restants,
 * les refaire, changer de téléphone, oublier ses appareils.
 */
final class SecuriteControleur
{
    /** La nouvelle clé du changement de téléphone, entre l'étape 1 (ancien code) et l'étape 2 (nouveau code). */
    private const TELEPHONE = 'second_facteur_telephone';

    public function __construct(private readonly Conteneur $c)
    {
    }

    /** Écran e5. */
    public function page(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        $moi = $this->acteur();
        $sf = $this->c->secondFacteur();
        $resume = $sf->resume($moi);
        return $this->rendre('admin/securite.html.twig', [
            'titre' => 'Sécurité',
            'courriel' => $this->c->artisans()->parId($moi)['courriel'] ?? '',
            'resume' => $resume,
            'appareils' => $sf->appareils($moi),
            'rappel' => $resume['installe_le'] !== null && $resume['codes'] <= SecondFacteur::RAPPEL_CODES,
            'interrupteur' => $sf->interrupteurAllume(),
            'erreur' => $erreur,
        ], $statut);
    }

    /** Écran e2 : les codes de secours tout juste tirés, une seule fois ; rechargée, la page n'a plus rien à montrer. */
    public function codes(Request $requete): Response
    {
        $session = $requete->getSession();
        $codes = $session->get(SecondFacteurControleur::CODES_A_MONTRER);
        $apres = $session->get(SecondFacteurControleur::APRES_CODES);
        $session->remove(SecondFacteurControleur::CODES_A_MONTRER);
        $session->remove(SecondFacteurControleur::APRES_CODES);
        if (!is_array($codes) || $codes === []) {
            return new RedirectResponse('/admin/securite', 303);
        }
        $reponse = new Response($this->c->twig()->render('securite_codes.html.twig', [
            'codes' => array_values(array_filter($codes, 'is_string')),
            'apres' => is_string($apres) && str_starts_with($apres, '/') && !str_starts_with($apres, '//') ? $apres : '/admin/securite',
        ]));
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }

    /** « Refaire mes codes de secours » : avec le code de l'application, pas un code de secours (décision du plan). */
    public function regenerer(Request $requete): Response
    {
        $moi = $this->acteur();
        $sf = $this->c->secondFacteur();
        if (!$sf->installe($moi)) {
            return new RedirectResponse('/admin/securite', 303);
        }
        $code = $requete->request->getString('code');
        $resultat = $this->c->authentification()->essayerCode($requete, $moi, static fn (): bool => $sf->verifierCode($moi, $code));
        if ($resultat !== ResultatConnexion::Reussie) {
            return $this->page($requete, self::refus($resultat), self::statut($resultat));
        }
        $requete->getSession()->set(SecondFacteurControleur::CODES_A_MONTRER, $sf->regenererCodes($moi));
        $this->c->alertesSecondFacteur()->prevenir(AlertesSecondFacteur::CODES, $moi, $moi);
        $requete->getSession()->set(SecondFacteurControleur::APRES_CODES, '/admin/securite');
        return new RedirectResponse('/admin/securite/codes', 303);
    }

    /** Changer de téléphone, étape 1 : le code de l'ancien téléphone, ou un code de secours (téléphone perdu). */
    public function telephone(Request $requete, ?string $erreur = null, int $statut = 200): Response
    {
        if (!$this->c->secondFacteur()->installe($this->acteur())) {
            return new RedirectResponse('/admin/securite', 303);
        }
        $requete->getSession()->remove(self::TELEPHONE);
        return $this->rendre('admin/securite_telephone.html.twig', ['titre' => 'Changer de téléphone', 'etape' => 1, 'erreur' => $erreur], $statut);
    }

    public function verifierTelephone(Request $requete): Response
    {
        $moi = $this->acteur();
        $sf = $this->c->secondFacteur();
        if (!$sf->installe($moi)) {
            return new RedirectResponse('/admin/securite', 303);
        }
        $code = $requete->request->getString('code');
        $secours = false;
        $resultat = $this->c->authentification()->essayerCode($requete, $moi, static function () use ($sf, $moi, $code, &$secours): bool {
            if ($sf->verifierCode($moi, $code)) {
                return true;
            }
            return $secours = $sf->utiliserCodeSecours($moi, $code);
        });
        if ($resultat !== ResultatConnexion::Reussie) {
            return $this->telephone($requete, self::refus($resultat), self::statut($resultat));
        }
        if ($secours) {
            $this->c->alertesSecondFacteur()->prevenir(AlertesSecondFacteur::SECOURS, $moi, $moi, 'changement de téléphone');
        }
        $requete->getSession()->set(self::TELEPHONE, ['cle' => $sf->nouvelleCle(), 'depuis' => $this->c->horloge()->now()->getTimestamp()]);
        return $this->etapeNouveau($requete, null, 200);
    }

    /** Étape 2 : le code du nouveau téléphone ; l'ancienne clé reste valable jusque-là. */
    public function confirmerTelephone(Request $requete): Response
    {
        $moi = $this->acteur();
        $cle = $this->cleNeuve($requete);
        if ($cle === null) {
            Flash::dire($requete, 'erreur', 'Délai dépassé : recommencez le changement de téléphone.');
            return new RedirectResponse('/admin/securite/telephone', 303);
        }
        $sf = $this->c->secondFacteur();
        $code = $requete->request->getString('code');
        $resultat = $this->c->authentification()->essayerCode($requete, $moi, static fn (): bool => $sf->changerCle($moi, $cle, $code));
        if ($resultat !== ResultatConnexion::Reussie) {
            return $this->etapeNouveau($requete, self::refus($resultat), self::statut($resultat));
        }
        $requete->getSession()->remove(self::TELEPHONE);
        // Téléphone changé, souvent parce que l'ancien est perdu ou volé : les autres sessions et appareils tombent.
        $this->c->authentification()->garderCetteSession($requete, $sf->fermerAutresSessions($moi));
        $this->c->alertesSecondFacteur()->prevenir(AlertesSecondFacteur::TELEPHONE, $moi, $moi);
        Flash::dire($requete, 'info', 'Nouveau téléphone enregistré. Les autres appareils sont déconnectés.');
        return new RedirectResponse('/admin/securite', 303);
    }

    /** « Oublier mes appareils » : tous redemandent le code, celui-ci compris. */
    public function oublierAppareils(Request $requete): Response
    {
        $this->c->secondFacteur()->oublierAppareils($this->acteur());
        $this->c->alertesSecondFacteur()->prevenir(AlertesSecondFacteur::APPAREILS, $this->acteur(), $this->acteur());
        Flash::dire($requete, 'info', 'Appareils oubliés : ils redemanderont le code à la prochaine connexion.');
        $reponse = new RedirectResponse('/admin/securite', 303);
        $reponse->headers->clearCookie(SecondFacteur::TEMOIN, '/', null, $this->c->secondFacteur()->temoinSecurise(), true, Cookie::SAMESITE_LAX);
        return $reponse;
    }

    private function etapeNouveau(Request $requete, ?string $erreur, int $statut): Response
    {
        $cle = $this->cleNeuve($requete);
        if ($cle === null) {
            return new RedirectResponse('/admin/securite/telephone', 303);
        }
        $sf = $this->c->secondFacteur();
        $courriel = $this->c->artisans()->parId($this->acteur())['courriel'] ?? '';
        return $this->rendre('admin/securite_telephone.html.twig', [
            'titre' => 'Changer de téléphone',
            'etape' => 2,
            'qr' => $sf->qrSvg($sf->lienApplication($cle, $courriel)),
            'cle' => implode(' ', str_split($cle, 4)),
            'erreur' => $erreur,
        ], $statut);
    }

    /** La clé de l'étape 2, tant que l'étape 1 date de moins de SecondFacteur::ATTENTE_MINUTES. */
    private function cleNeuve(Request $requete): ?string
    {
        $tel = $requete->getSession()->get(self::TELEPHONE);
        if (!is_array($tel) || !is_string($tel['cle'] ?? null) || !is_int($tel['depuis'] ?? null)) {
            return null;
        }
        if ($this->c->horloge()->now()->getTimestamp() - $tel['depuis'] > SecondFacteur::ATTENTE_MINUTES * 60) {
            $requete->getSession()->remove(self::TELEPHONE);
            return null;
        }
        return $tel['cle'];
    }

    private static function refus(ResultatConnexion $resultat): string
    {
        return $resultat === ResultatConnexion::TropDEssais
            ? "Trop d'essais. Réessayez dans " . Authentification::FENETRE_MINUTES . ' minutes.'
            : "Code incorrect. Tapez le code affiché maintenant\u{00A0}; s'il est toujours refusé, vérifiez que l'heure de votre téléphone est automatique.";
    }

    private static function statut(ResultatConnexion $resultat): int
    {
        return $resultat === ResultatConnexion::TropDEssais ? 429 : 422;
    }

    /** @param array<string, mixed> $vars */
    private function rendre(string $gabarit, array $vars, int $statut = 200): Response
    {
        $role = $this->c->garde()->roleCourant() ?? throw new \LogicException("Route d'administration sans rôle.");
        $vars += [
            'actif' => 'plus',
            'role' => $role,
            'appels_en_attente' => $this->c->depotAppels()->nombreARappeler(new PorteeEquipe($this->acteur(), $role !== Role::Commercial)),
        ];
        $reponse = new Response($this->c->twig()->render($gabarit, $vars), $statut);
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }

    private function acteur(): int
    {
        return $this->c->garde()->artisanCourant() ?? throw new \LogicException("Route d'administration sans compte.");
    }
}
