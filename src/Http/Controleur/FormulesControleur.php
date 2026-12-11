<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\Abonnement;
use OffreGen\Http\Conteneur;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La page des formules (chantier onboarding, lot 13, R7 ; textes D de TEXTES-compte-gratuit.md). Ouverte à tout compte
 * connecté ; un compte gratuit au bout de ses offres y lit ce qui s'est passé. Corriger et envoyer ses offres restent
 * possibles : seule la dictée est refusée au plafond (ImportControleur).
 */
final class FormulesControleur
{
    /**
     * Le prix de lancement, réservé aux 50 premiers abonnés (V-5 et W-1 de Xavier) : à éteindre au 50e abonné, avec le
     * paiement. Éteint, chaque formule montre son prix plein, sans « au lieu de » ni la phrase des 50 premiers.
     */
    public const PRIX_DE_LANCEMENT = true;

    /**
     * Les formules de la page, en francs : le prix du mois au lancement, le prix plein ; à l'année, le prix par mois et le
     * total facturé ; ce que l'année économise sur douze mois payés au mois (la ligne verte de la carte, comptée comme sur
     * l'accueil : Xavier, 2026-12-07). Le prix plein ne s'affiche plus (« juste dire que c'est un tarif de lancement ») :
     * il sert au jour où le lancement s'éteint. Lues dans Compte\Abonnement::FORMULES (revue du 6 décembre, correction 7).
     *
     * @return list<array{cle: string, lancement: int, plein: int, an: int, total: int, economie_an: int}>
     */
    public static function formules(): array
    {
        $liste = [];
        foreach (Abonnement::FORMULES as $cle => $f) {
            $liste[] = ['cle' => $cle, 'lancement' => intdiv($f['mois'], 100), 'plein' => intdiv($f['plein'], 100),
                'an' => intdiv(Abonnement::parMois($cle, 'an'), 100), 'total' => intdiv($f['an'], 100),
                'economie_an' => intdiv($f['mois'] * 12 - $f['an'], 100)];
        }
        return $liste;
    }

    /**
     * Les prix que l'équipe annonce (bienvenue, aide à la vente, questions, calculette), en francs, lus dans la même table
     * que la page des formules : rien n'est écrit en dur dans les textes (Xavier, 2026-12-07). solo et equipe : le prix du
     * mois en vigueur ; *_an : par mois à l'année ; *_plein : le prix après le lancement, pour « Et après le lancement ? ».
     *
     * @return array{solo: int, solo_an: int, solo_plein: int, equipe: int, equipe_an: int, equipe_plein: int}
     */
    public static function prixAnnonces(): array
    {
        return self::prixEnVigueur(self::PRIX_DE_LANCEMENT);
    }

    /**
     * @return array{solo: int, solo_an: int, solo_plein: int, equipe: int, equipe_an: int, equipe_plein: int}
     */
    public static function prixEnVigueur(bool $lancement): array
    {
        $p = [];
        foreach (self::formules() as $f) {
            $p[$f['cle']] = $lancement ? $f['lancement'] : $f['plein'];
            $p[$f['cle'] . '_an'] = $f['an'];
            $p[$f['cle'] . '_plein'] = $f['plein'];
        }
        return ['solo' => $p['solo'], 'solo_an' => $p['solo_an'], 'solo_plein' => $p['solo_plein'],
            'equipe' => $p['equipe'], 'equipe_an' => $p['equipe_an'], 'equipe_plein' => $p['equipe_plein']];
    }

    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * Un compte gratuit pas abonné y choisit Solo (parcours d'achat, SPEC C7) : la bascule au mois ou à l'année
     * (?rythme=), « Choisir Solo » qui ouvre la fenêtre d'abonnement, la garantie. Tout autre compte lit les prix.
     */
    public function afficher(Request $requete): Response
    {
        $gratuit = $this->c->etatCompteGratuit($requete->attributes->getInt('_artisan'));
        $rythme = $requete->query->getString('rythme') === 'an' ? 'an' : 'mois';
        $reponse = new Response($this->c->twig()->render('formules.html.twig', [
            'epuise' => $gratuit !== null && $gratuit['epuise'],
            'offres' => $gratuit['offres'] ?? 0,
            'formules' => self::formules(),
            'lancement' => self::PRIX_DE_LANCEMENT,
            'achat' => $gratuit !== null,
            'rythme' => $gratuit !== null ? $rythme : 'mois',
        ]));
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
