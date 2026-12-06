<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\Abonnement;
use OffreGen\Compte\CompteGratuit;
use OffreGen\Donnees\Dates;
use OffreGen\Donnees\Portee;
use OffreGen\Facture\SectionPaiement;
use OffreGen\Http\Conflit;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Http\Parametres;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'abonnement d'un compte gratuit (docs/plans/2026-12-06_parcours-achat, SPEC A et B) : la fenêtre d'abonnement, la
 * demande, l'écran de la facture, son PDF, l'annulation. Tant que Payrexx n'est pas là, le paiement est une QR-facture.
 *
 * Seul un compte gratuit (CompteGratuit::est) prend un abonnement : tout autre compte va aux formules. Sans VENTE_IBAN
 * (FactureAbonnement::venteOuverte), rien ne se crée : la fenêtre propose un appel.
 */
final class AbonnementControleur
{
    /**
     * Limites par compte (revue du 6 décembre, correction 2) : chaque demande envoie deux courriels et un PDF, chaque
     * téléchargement rend le PDF. Les demandes se comptent dans la table (une nouvelle session n'y change rien) ; les PDF
     * dans la session, comme les appels au registre d'AdresseControleur. symfony/rate-limiter n'est pas installé : il
     * demanderait aussi un stockage partagé (symfony/cache), deux dépendances pour deux compteurs.
     */
    public const DEMANDES_PAR_JOUR = 3;
    public const PDF_PAR_HEURE = 30;

    public function __construct(private readonly Conteneur $c)
    {
    }

    /** La fenêtre d'abonnement, ?rythme=mois (par défaut) ou an. Un abonnement qui court ramène à sa facture (SPEC A6). */
    public function nouveau(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        if (!$this->gratuit($id)) {
            return new RedirectResponse('/formules', 303);
        }
        if ($this->enCours($id) !== null) {
            return new RedirectResponse('/abonnement', 303);
        }
        $rythme = $requete->query->getString('rythme');
        return $this->fenetre(isset(Abonnement::MOIS[$rythme]) ? $rythme : 'mois', null, 200);
    }

    public function creer(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $rythme = $requete->request->getString('rythme');
        if (!$this->gratuit($id)) {
            return new RedirectResponse('/formules', 303);
        }
        if (!isset(Abonnement::MOIS[$rythme])) {
            return $this->fenetre('mois', 'Choisissez au mois ou à l\'année.', 422);
        }
        $facture = $this->c->factureAbonnement();
        if (!$facture->venteOuverte()) {
            return new RedirectResponse('/abonnement/nouveau', 303);
        }
        if ($this->enCours($id) !== null) {
            return new RedirectResponse('/abonnement', 303);
        }
        $portee = new Portee($id);
        $depot = $this->c->abonnements($portee);
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        if ($depot->demandesDepuis($maintenant->modify('-24 hours')) >= self::DEMANDES_PAR_JOUR) {
            return $this->fenetre($rythme, "Trois demandes d'abonnement en un jour\u{00A0}: réessayez demain.", 429);
        }
        // La garantie de 30 jours se rappelle tant que le compte n'a jamais payé (SPEC A7, B5).
        $premier = $depot->premierPaiement() === null;
        try {
            $abonnement = $depot->ouvrir('solo', $rythme, $maintenant, $facture->iban());
        } catch (\DomainException) {
            return new RedirectResponse('/abonnement', 303);
        }
        $this->c->droitDeDicter()->oublier();
        $compte = $this->c->artisans()->parId($id) ?? throw new PageIntrouvable();
        $reglages = $this->c->reglages($portee)->lire();
        $courriels = $this->c->courrielsAbonnement();
        // Le PDF et les deux courriels après la réponse : l'artisan voit sa facture tout de suite.
        $this->c->apresReponse()->ajouter(static function () use ($facture, $courriels, $abonnement, $reglages, $compte, $premier): void {
            $courriels->envoyerFacture($abonnement, $compte['courriel'], $facture->pdf($abonnement, $reglages), $premier);
        });
        $this->c->apresReponse()->ajouter(static function () use ($courriels, $abonnement, $compte, $reglages): void {
            $courriels->avertirDemande($abonnement, $compte['id'], $reglages->entreprise, $compte['courriel']);
        });
        return new RedirectResponse('/abonnement', 303);
    }

    /** L'écran de la facture si un abonnement court (en attente, en retard ou payé), sinon l'état sans abonnement. */
    public function afficher(Request $requete): Response
    {
        $id = $requete->attributes->getInt('_artisan');
        $portee = new Portee($id);
        $abonnement = $this->enCours($id);
        if ($abonnement === null) {
            $gratuit = $this->c->etatCompteGratuit($id);
            return $this->page('abonnement.html.twig', ['abonnement' => null, 'epuise' => $gratuit !== null && $gratuit['epuise'], 'offres' => $gratuit['offres'] ?? 0]);
        }
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $droit = $this->c->droitDeDicter()->pour($id);
        $etat = Abonnement::etat($abonnement, $maintenant);
        $section = $this->c->factureAbonnement()->sectionPaiement($abonnement, $this->c->reglages($portee)->lire());
        // Le compteur de la rubrique (SPEC, lot du 6 décembre) : les offres dictées de ce mois d'abonnement, jusqu'à la
        // veille du jour où il repart. Seulement quand l'abonnement court : en retard, la dictée est fermée.
        $compteur = null;
        if ($etat === 'actif') {
            $quota = Abonnement::offres($abonnement['formule']);
            $compteur = ['dictees' => $quota - ($droit['restantes'] ?? $quota), 'quota' => $quota,
                'jusqu' => Abonnement::dateEnClair(Abonnement::fenetreDuMois($abonnement, $maintenant)['suivante']->modify('-1 day'), $maintenant)];
        }
        return $this->page('abonnement.html.twig', [
            'abonnement' => $abonnement,
            'etat' => $etat,
            'compteur' => $compteur,
            'demande' => Abonnement::dateEnClair(Dates::depuisBase($abonnement['demande_le']), $maintenant),
            'quota_mois' => Abonnement::offres($abonnement['formule']),
            'adresse' => $this->c->adresseDeContact(),
            'echeance' => Abonnement::dateEnClair($abonnement['echeance'], $maintenant),
            'qr' => $section instanceof SectionPaiement ? $section : null,
            'sans_section' => $section instanceof SectionPaiement ? null : $section,
            'courriel' => $this->c->artisans()->parId($id)['courriel'] ?? '',
            'refus' => $droit['ouvert'] ? null : $droit['refus'],
        ]);
    }

    /** @param array<string, string> $parametres */
    public function pdf(Request $requete, array $parametres): Response
    {
        $portee = new Portee($requete->attributes->getInt('_artisan'));
        $abonnement = $this->c->abonnements($portee)->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
        if (!$this->noterPdf($requete)) {
            return new Response("Trop de téléchargements de la facture\u{00A0}: réessayez dans une heure.", 429,
                ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        return self::reponsePdf($abonnement['numero'], $this->c->factureAbonnement()->pdf($abonnement, $this->c->reglages($portee)->lire()));
    }

    /**
     * L'artisan annule une facture pas encore payée (SPEC B6) : la dictée se referme. Payée ou déjà annulée : 409.
     *
     * @param array<string, string> $parametres
     */
    public function annuler(Request $requete, array $parametres): Response
    {
        $depot = $this->c->abonnements(new Portee($requete->attributes->getInt('_artisan')));
        $abonnement = $depot->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
        if (!$depot->annuler($abonnement['id'], \DateTimeImmutable::createFromInterface($this->c->horloge()->now()))) {
            throw new Conflit("Cette facture est déjà payée ou annulée\u{00A0}: elle ne s'annule plus ici.");
        }
        $this->c->droitDeDicter()->oublier();
        Flash::dire($requete, 'info', 'Abonnement annulé');
        return new RedirectResponse('/abonnement', 303);
    }

    /** Le PDF d'une facture d'abonnement, jamais gardé en cache (il se rend à chaque demande). */
    public static function reponsePdf(string $numero, string $pdf): Response
    {
        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Facture-' . $numero . '.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Un PDF de plus dans l'heure glissante de la session ; faux au-delà de PDF_PAR_HEURE (rien n'est noté). */
    private function noterPdf(Request $requete): bool
    {
        $maintenant = $this->c->horloge()->now()->getTimestamp();
        $session = $requete->getSession();
        $rendus = array_values(array_filter((array) $session->get('abonnement_pdf', []), static fn (mixed $t): bool => is_int($t) && $t > $maintenant - 3600));
        if (count($rendus) >= self::PDF_PAR_HEURE) {
            return false;
        }
        $rendus[] = $maintenant;
        $session->set('abonnement_pdf', $rendus);
        return true;
    }

    private function gratuit(int $id): bool
    {
        $compte = $this->c->artisans()->parId($id);
        return $compte !== null && CompteGratuit::est($compte);
    }

    /**
     * L'abonnement qui court encore : en attente, en retard de paiement ou payé, période pas finie.
     *
     * @return array{id: int, artisan_id: int, formule: string, rythme: string, montant_centimes: int, numero: string, reference: string|null, demande_le: string, debut: string, fin: string, echeance: string, statut: string, paye_le: string|null, marque_par: int|null, annule_le: string|null, dictee_avant_paiement: int}|null
     */
    private function enCours(int $id): ?array
    {
        $abonnement = $this->c->abonnements(new Portee($id))->courant();
        return $abonnement !== null && in_array(Abonnement::etat($abonnement, \DateTimeImmutable::createFromInterface($this->c->horloge()->now())), ['actif', 'retard'], true)
            ? $abonnement : null;
    }

    private function fenetre(string $rythme, ?string $erreur, int $code): Response
    {
        return $this->page('abonnement_nouveau.html.twig', [
            'rythme' => $rythme,
            'prix' => Abonnement::prix(Abonnement::montant('solo', $rythme)),
            // Les deux cartes : les montants de Compte\Abonnement (revue du 6 décembre, correction 7).
            'quota_mois' => Abonnement::offres('solo'),
            'jours_pour_payer' => Abonnement::JOURS_POUR_PAYER,
            'mois' => Abonnement::prix(Abonnement::parMois('solo', 'mois')),
            'plein' => Abonnement::prix(Abonnement::FORMULES['solo']['plein']),
            'an_par_mois' => Abonnement::prix(Abonnement::parMois('solo', 'an')),
            'an' => Abonnement::prix(Abonnement::montant('solo', 'an')),
            'vente' => $this->c->factureAbonnement()->venteOuverte(),
            'erreur' => $erreur,
        ], $code);
    }

    /** @param array<string, mixed> $vars */
    private function page(string $gabarit, array $vars, int $code = 200): Response
    {
        $reponse = new Response($this->c->twig()->render($gabarit, $vars), $code);
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
