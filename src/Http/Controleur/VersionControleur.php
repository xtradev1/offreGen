<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotVersions;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Etag;
use OffreGen\Http\Flash;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Http\Parametres;
use OffreGen\Http\VersionsOffre;
use OffreGen\Offre\Ecarts;
use OffreGen\Offre\Rabais;
use OffreGen\Offre\SuiviOffre;
use OffreGen\Offre\Totaux;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les versions gardées d'une offre, sous « Options avancées » de son suivi (docs/plans/2026-12-05_audit-ux/SPEC.md,
 * points 19 à 21) : le PDF tel qu'il est sorti, son aperçu, ce qui a changé depuis la version d'avant, et la reprise
 * d'une ancienne version dans l'offre.
 *
 * @phpstan-import-type Offre from DepotOffres
 * @phpstan-import-type Ligne from DepotOffres
 * @phpstan-import-type Version from DepotVersions
 * @phpstan-type Rangee array{rang: int, reference: string|null, nom: string, etat: string, total: int|null, ecart: int|null, compare: bool, pdf: string|null}
 */
final class VersionControleur
{
    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * Les versions d'une offre, de la plus récente à la plus ancienne, comme « Options avancées » les montre. En tête, le
     * brouillon en cours quand l'offre a changé depuis son dernier PDF sorti. Une offre envoyée avant que Dicta ne garde
     * les PDF le dit : « PDF non conservé ».
     *
     * @param Offre $offre
     * @param list<Ligne> $lignes
     * @return list<Rangee>
     */
    public static function liste(Conteneur $c, Portee $portee, array $offre, array $lignes, ?bool $differe): array
    {
        $versions = $c->versions($portee)->deOffre($offre['id']);
        $base = '/offres/' . $offre['id'];
        $rangees = [];
        if ($differe === true && $versions !== []) {
            $total = self::total($c, $portee, $offre, $lignes);
            $rangees[] = ['rang' => $versions[0]['rang'] + 1, 'reference' => null, 'nom' => 'Brouillon en cours', 'etat' => 'modifications à envoyer',
                'total' => $total, 'ecart' => $total - $versions[0]['total_ttc'], 'compare' => true, 'pdf' => $base . '/apercu?depuis=suivi'];
        }
        foreach ($versions as $i => $v) {
            $precedente = $versions[$i + 1] ?? null;
            $enCours = $i === 0 && $differe !== true;
            $rangees[] = [
                'rang' => $v['rang'],
                'reference' => VersionsOffre::reference($offre['numero'], $v['rang']),
                'nom' => $i > 0 ? 'Ancienne version' : self::nom($v, $enCours && $offre['acceptee_le'] !== null),
                'etat' => self::etat($v),
                'total' => $v['total_ttc'],
                'ecart' => $precedente === null ? null : $v['total_ttc'] - $precedente['total_ttc'],
                'compare' => $precedente !== null,
                // La version que porte encore l'offre s'ouvre par son aperçu habituel, avec ses gestes d'envoi.
                'pdf' => $enCours ? $base . '/apercu?depuis=suivi' : $base . '/versions/' . $v['rang'] . '/apercu',
            ];
        }
        if ($versions === [] && $offre['envoyee_le'] !== null) {
            $rangees[] = ['rang' => 0, 'reference' => null, 'nom' => 'Version envoyée', 'etat' => 'envoyée le ' . SuiviOffre::date($offre['envoyee_le']) . ', PDF non conservé',
                'total' => null, 'ecart' => null, 'compare' => false, 'pdf' => null];
        }
        return $rangees;
    }

    /**
     * Le PDF d'une version, tel qu'il est sorti de Dicta. « ?telecharger=1 » le donne en pièce à enregistrer.
     *
     * @param array<string, string> $parametres
     */
    public function pdf(Request $requete, array $parametres): Response
    {
        [$offre, $version] = $this->version($requete, $parametres);
        $pdf = $this->c->versions($this->portee($requete))->pdf($offre['id'], $version['rang']) ?? throw new PageIntrouvable();
        $etag = '"' . substr(hash('xxh3', $pdf), 0, 16) . '"';
        $entetes = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($requete->query->getString('telecharger') === '1' ? 'attachment' : 'inline') . '; filename="' . self::fichier($offre, $version['rang']) . '"',
            'Cache-Control' => 'private, no-store',
            'ETag' => $etag,
        ];
        return Etag::connu($requete, $etag) ? new Response('', 304, $entetes) : new Response($pdf, 200, $entetes);
    }

    /**
     * Une ancienne version dans l'aperçu : le PDF gardé, « Télécharger », « Reprendre cette version », et le retour.
     *
     * @param array<string, string> $parametres
     */
    public function apercu(Request $requete, array $parametres): Response
    {
        [$offre, $version] = $this->version($requete, $parametres);
        $base = '/offres/' . $offre['id'];
        $pdf = $base . '/versions/' . $version['rang'] . '/pdf';
        return new Response($this->c->twig()->render('apercu_pdf.html.twig', [
            'pdfjs' => OffreControleur::PDFJS,
            'titre' => 'Offre ' . $offre['numero'],
            'retour' => ['href' => $base . '/suivi', 'texte' => 'Suivi'],
            'pdf' => $pdf,
            'fichier' => self::fichier($offre, $version['rang']),
            'partage' => '',
            'marquer' => null,
            'modifier' => null,
            'facturer' => null,
            'envoi_bloque' => false,
            'retour_apercu' => $base . '/versions/' . $version['rang'] . '/apercu',
            'version' => [
                'nom' => 'Version ' . VersionsOffre::reference($offre['numero'], $version['rang']),
                'etat' => self::etat($version),
                'telecharger' => $pdf . '?telecharger=1',
                // Une offre acceptée ne s'écrit plus : la reprise attend qu'elle soit remise en attente.
                'reprendre' => $offre['acceptee_le'] === null ? $base . '/versions/' . $version['rang'] . '/reprendre' : null,
                'retour' => $base,
            ],
        ]));
    }

    /**
     * « Ce qui a changé » : entre cette version et celle d'avant ; le rang qui suit la dernière désigne le brouillon en
     * cours, comparé à la dernière version sortie.
     *
     * @param array<string, string> $parametres
     */
    public function ecarts(Request $requete, array $parametres): Response
    {
        $portee = $this->portee($requete);
        $offre = $this->c->offres($portee)->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
        $rang = Parametres::id($parametres, 'rang');
        $depot = $this->c->versions($portee);
        $derniere = $depot->derniere($offre['id']) ?? throw new PageIntrouvable();
        if ($rang === $derniere['rang'] + 1) {
            $lignes = $this->c->offres($portee)->lignes($offre['id']);
            if (VersionsOffre::differe($this->c, $portee, $offre, $lignes) !== true) {
                throw new PageIntrouvable();
            }
            $avant = $derniere;
            $apres = ['nom' => 'Brouillon en cours', 'etat' => 'modifications à envoyer', 'total' => self::total($this->c, $portee, $offre, $lignes),
                'contenu' => VersionsOffre::contenu($this->c, $portee, $offre, $lignes)];
        } else {
            $version = $depot->parRang($offre['id'], $rang) ?? throw new PageIntrouvable();
            $avant = $depot->parRang($offre['id'], $rang - 1) ?? throw new PageIntrouvable();
            $apres = ['nom' => 'Version ' . VersionsOffre::reference($offre['numero'], $version['rang']), 'etat' => self::etat($version),
                'total' => $version['total_ttc'], 'contenu' => $version['contenu']];
        }
        return new Response($this->c->twig()->render('suivi/ecarts.html.twig', [
            'offre' => $offre,
            'avant' => ['nom' => 'Version ' . VersionsOffre::reference($offre['numero'], $avant['rang']), 'etat' => self::etat($avant), 'total' => $avant['total_ttc']],
            'apres' => $apres,
            'groupes' => Ecarts::entre($avant['contenu'], $apres['contenu']),
        ]));
    }

    /**
     * « Reprendre cette version » : son contenu revient dans l'offre, qui se modifie et s'envoie ensuite comme d'habitude.
     * Les PDF gardés ne changent pas. Une offre acceptée refuse (verrou des routes, SuiviOffreControleur::verrouiller).
     *
     * @param array<string, string> $parametres
     */
    public function reprendre(Request $requete, array $parametres): Response
    {
        [$offre, $version] = $this->version($requete, $parametres);
        if (!$this->c->offres($this->portee($requete))->reprendre($offre['id'], $version['contenu'], \DateTimeImmutable::createFromInterface($this->c->horloge()->now()))) {
            throw new PageIntrouvable();
        }
        Flash::dire($requete, 'info', 'Version ' . VersionsOffre::reference($offre['numero'], $version['rang']) . ' reprise dans l\'offre. Les PDF déjà sortis ne changent pas.');
        return new RedirectResponse('/offres/' . $offre['id'], 303);
    }

    /** @param Offre $offre */
    public static function fichier(array $offre, int $rang): string
    {
        return 'Offre-' . VersionsOffre::reference($offre['numero'], $rang) . '.pdf';
    }

    /** @param Version $v */
    private static function nom(array $v, bool $acceptee): string
    {
        return match (true) {
            $acceptee => 'Version acceptée',
            $v['envoyee_le'] !== null => 'Version envoyée',
            $v['sortie'] === DepotVersions::TELECHARGEMENT => 'Version téléchargée',
            $v['sortie'] === DepotVersions::PARTAGE => 'Version partagée',
            default => 'Version gardée',
        };
    }

    /** @param Version $v */
    private static function etat(array $v): string
    {
        $sortie = SuiviOffre::date($v['sortie_le']);
        return match (true) {
            $v['envoyee_le'] !== null => 'envoyée le ' . SuiviOffre::date($v['envoyee_le']),
            $v['sortie'] === DepotVersions::TELECHARGEMENT => "téléchargée le $sortie, pas marquée envoyée",
            $v['sortie'] === DepotVersions::PARTAGE => "partagée le $sortie, envoi retiré",
            default => "gardée à l'acceptation le $sortie",
        };
    }

    /**
     * Le total de l'offre aujourd'hui, comme son écran le montre.
     *
     * @param Offre $offre
     * @param list<Ligne> $lignes
     */
    private static function total(Conteneur $c, Portee $portee, array $offre, array $lignes): int
    {
        $r = $c->reglages($portee)->lire()->figesPour($offre);
        return Totaux::calculer($lignes, $r->tvaPourDixMille, $r->arrondiCinqCentimes, Rabais::liste($offre['rabais']))['ttc'];
    }

    /**
     * L'offre de l'artisan et sa version de ce rang ; introuvable sinon.
     *
     * @param array<string, string> $parametres
     * @return array{Offre, Version}
     */
    private function version(Request $requete, array $parametres): array
    {
        $portee = $this->portee($requete);
        $offre = $this->c->offres($portee)->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
        $version = $this->c->versions($portee)->parRang($offre['id'], Parametres::id($parametres, 'rang')) ?? throw new PageIntrouvable();
        return [$offre, $version];
    }

    private function portee(Request $requete): Portee
    {
        return new Portee($requete->attributes->getInt('_artisan'));
    }
}
