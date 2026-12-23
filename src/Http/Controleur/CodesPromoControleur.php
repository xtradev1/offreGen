<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Compte\Abonnement;
use OffreGen\Compte\CodePromo;
use OffreGen\Compte\Role;
use OffreGen\Donnees\PorteeEquipe;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\PageIntrouvable;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les codes de promotion dans l'administration (registre D-0223, D-0318, D-0338 ; écrans validés sur maquette le 12
 * décembre 2026) : la liste, « Nouveau code », la modification, l'arrêt avant la date. Administrateur seulement.
 */
final class CodesPromoControleur
{
    private const DEPART = ['code' => '', 'mois' => '20', 'duree' => '3', 'an' => '10', 'fin' => '', 'cible' => CodePromo::NOUVEAUX];

    public function __construct(private readonly Conteneur $c)
    {
    }

    public function liste(): Response
    {
        $maintenant = $this->maintenant();
        $codes = [];
        foreach ($this->c->codesPromo()->tous() as $code) {
            $ouvert = CodePromo::ouvert($code, $maintenant);
            $codes[] = $code + [
                'ouvert' => $ouvert,
                'pour' => CodePromo::CIBLES[$code['cible']] ?? $code['cible'],
                // Terminé : à sa date, ou le jour où il a été arrêté.
                'jour' => Abonnement::dateEnClair($ouvert || $code['arrete_le'] === null ? $code['fin'] : \OffreGen\Donnees\Dates::depuisBase($code['arrete_le']), $maintenant),
            ];
        }
        // Les codes en cours d'abord, puis les terminés ; par nom dans chaque groupe.
        usort($codes, static fn (array $a, array $b): int => [$b['ouvert'], $a['code']] <=> [$a['ouvert'], $b['code']]);
        return $this->page('admin/codes.html.twig', ['titre' => 'Codes de promotion', 'codes' => $codes,
            'en_cours' => count(array_filter($codes, static fn (array $c): bool => $c['ouvert']))]);
    }

    public function nouveau(): Response
    {
        return $this->formulaire(null, ['fin' => Abonnement::jour($this->maintenant())->modify('+1 month')->format('Y-m-d')] + self::DEPART, []);
    }

    public function creer(Request $requete): Response
    {
        $saisie = self::saisie($requete, CodePromo::propre($requete->request->getString('code')));
        // Un code de promotion passe avant un code de parrainage à la saisie : il ne prend pas le nom d'un code de parrainage.
        $pris = $this->c->codesPromo()->parCode($saisie['code']) !== null || $this->c->depotParrainages()->codePris($saisie['code']);
        $erreurs = CodePromo::erreurs($saisie, $pris, $this->maintenant());
        if ($erreurs !== []) {
            return $this->formulaire(null, $saisie, $erreurs, 422);
        }
        $this->c->codesPromo()->creer(['code' => $saisie['code'], 'mois' => (int) $saisie['mois'], 'duree' => (int) $saisie['duree'], 'an' => (int) $saisie['an'],
            'cible' => $saisie['cible'], 'fin' => $saisie['fin']], $this->maintenant());
        Flash::dire($requete, 'info', 'Code ' . $saisie['code'] . ' créé.');
        return new RedirectResponse('/admin/codes', 303);
    }

    /** @param array<string, string> $p */
    public function modifier(array $p): Response
    {
        $code = $this->code($p);
        return $this->formulaire($code, ['code' => $code['code'], 'mois' => (string) $code['mois_pourcent'], 'duree' => (string) $code['duree_mois'],
            'an' => (string) $code['an_pourcent'], 'fin' => $code['fin'], 'cible' => $code['cible']], []);
    }

    /**
     * Le nom d'un code ne change pas : des clients l'ont noté. Le reste vaut pour les abonnements à venir ; ceux qui
     * portent déjà le code gardent leur prix et leur durée, écrits sur leur ligne.
     *
     * @param array<string, string> $p
     */
    public function enregistrer(Request $requete, array $p): Response
    {
        $code = $this->code($p);
        $saisie = self::saisie($requete, $code['code']);
        $erreurs = CodePromo::erreurs($saisie, false, $this->maintenant());
        if ($erreurs !== []) {
            return $this->formulaire($code, $saisie, $erreurs, 422);
        }
        $this->c->codesPromo()->modifier($code['id'], ['mois' => (int) $saisie['mois'], 'duree' => (int) $saisie['duree'], 'an' => (int) $saisie['an'],
            'cible' => $saisie['cible'], 'fin' => $saisie['fin']]);
        Flash::dire($requete, 'info', 'Code ' . $code['code'] . ' modifié.');
        return new RedirectResponse('/admin/codes', 303);
    }

    /** @param array<string, string> $p */
    public function arreter(Request $requete, array $p): Response
    {
        $code = $this->code($p);
        if ($this->c->codesPromo()->arreter($code['id'], $this->maintenant())) {
            Flash::dire($requete, 'annuler', ['action' => '/admin/codes/' . $code['id'] . '/rouvrir', 'texte' => 'Code ' . $code['code'] . ' arrêté.']);
        }
        return new RedirectResponse('/admin/codes', 303);
    }

    /**
     * « Annuler » après « Arrêter ».
     *
     * @param array<string, string> $p
     */
    public function rouvrir(Request $requete, array $p): Response
    {
        $this->c->codesPromo()->rouvrir($this->code($p)['id']);
        return new RedirectResponse('/admin/codes', 303);
    }

    /** @return array{code: string, mois: string, duree: string, an: string, fin: string, cible: string} */
    private static function saisie(Request $requete, string $code): array
    {
        $champ = static fn (string $nom): string => trim($requete->request->getString($nom));
        return ['code' => $code, 'mois' => $champ('mois'), 'duree' => $champ('duree'), 'an' => $champ('an'), 'fin' => $champ('fin'), 'cible' => $champ('cible')];
    }

    /**
     * @param array<string, string> $p
     * @return array{id: int, code: string, mois_pourcent: int, duree_mois: int, an_pourcent: int, cible: string, fin: string, arrete_le: string|null}
     */
    private function code(array $p): array
    {
        return (ctype_digit($p['id'] ?? '') ? $this->c->codesPromo()->parId((int) $p['id']) : null) ?? throw new PageIntrouvable();
    }

    /**
     * @param array{id: int, code: string}|null $code le code modifié, null pour un nouveau
     * @param array{code: string, mois: string, duree: string, an: string, fin: string, cible: string} $saisie
     * @param array<string, string> $erreurs
     */
    private function formulaire(?array $code, array $saisie, array $erreurs, int $statut = 200): Response
    {
        $normal = ['mois' => Abonnement::montant('solo', 'mois'), 'an' => Abonnement::montant('solo', 'an')];
        $entier = static fn (string $v, int $min, int $max): ?int => preg_match('/^\d{1,3}$/', $v) === 1 && (int) $v >= $min && (int) $v <= $max ? (int) $v : null;
        $mois = $entier($saisie['mois'], 1, 100);
        $duree = $entier($saisie['duree'], 1, CodePromo::DUREE_MAX);
        $an = $entier($saisie['an'], 0, 100);
        return $this->page('admin/code_formulaire.html.twig', [
            'titre' => $code === null ? 'Nouveau code' : 'Code ' . $code['code'],
            'code' => $code, 'saisie' => $saisie, 'erreurs' => $erreurs, 'cibles' => CodePromo::CIBLES, 'aujourdhui' => Abonnement::jour($this->maintenant())->format('Y-m-d'),
            'normal' => $normal, 'duree_max' => CodePromo::DUREE_MAX,
            // Ce que paiera le client, sous les champs qui le décident ; codes-promo.js le suit pendant la saisie.
            'apercu' => [
                'mois' => $mois === null || $duree === null ? null : ['prix' => Abonnement::prix(CodePromo::reduit($normal['mois'], $mois)), 'duree' => $duree, 'normal' => Abonnement::prix($normal['mois'])],
                'an' => $an === null ? null : ['prix' => Abonnement::prix(CodePromo::reduit($normal['an'], $an)), 'reduit' => $an > 0, 'normal' => Abonnement::prix($normal['an'])],
            ],
        ], $statut);
    }

    private function maintenant(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
    }

    /** @param array<string, mixed> $vars */
    private function page(string $gabarit, array $vars, int $code = 200): Response
    {
        $role = $this->c->garde()->roleCourant() ?? throw new \LogicException("Route d'administration sans rôle.");
        $acteur = $this->c->garde()->artisanCourant() ?? throw new \LogicException("Route d'administration sans compte.");
        // ecran_refait : un écran dessiné aux règles de Dicta (skill design-dicta), sur l'échelle d'espacement.
        $vars += ['role' => $role, 'actif' => 'plus', 'ecran_refait' => true,
            'appels_en_attente' => $this->c->depotAppels()->nombreARappeler(new PorteeEquipe($acteur, $role !== Role::Commercial))];
        $reponse = new Response($this->c->twig()->render($gabarit, $vars), $code);
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }
}
