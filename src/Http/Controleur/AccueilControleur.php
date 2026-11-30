<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Catalogue\Recherche;
use OffreGen\Compte\Demos;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\Portee;
use OffreGen\Donnees\Statut;
use OffreGen\Http\Conteneur;
use OffreGen\Offre\Arrivee;
use OffreGen\Offre\EtatSuivi;
use OffreGen\Offre\Rabais;
use OffreGen\Offre\Totaux;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La liste des offres (sous-chantier 21, réponses de Xavier du 2026-11-12) : ce qui se prépare et les
 * échecs en haut, les offres triées, les archives repliées en bas, le compte des offres du mois.
 *
 * @phpstan-import-type Offre from DepotOffres
 */
final class AccueilControleur
{
    /** Tris proposés : clé de l'adresse (?tri=) et libellé. « recent » est l'ordre par défaut. */
    /** La session a déjà montré l'écran de fin de la démo. */
    public const FIN_VUE = 'fin_demo_vue';

    public const TRIS = ['recent' => 'Récentes', 'client' => 'Client', 'montant' => 'Montant', 'relire' => 'À relire d\'abord'];

    /** Le filtre de la liste (SPEC, point 3) : clé de l'adresse (?filtre=) et libellé. « toutes » est le défaut. */
    public const FILTRES = ['toutes' => 'Toutes', 'afaire' => 'À faire', 'attente' => 'En attente', 'acceptees' => 'Acceptées'];

    public function __construct(private readonly Conteneur $c)
    {
    }

    public function liste(Request $requete): Response
    {
        $portee = new Portee($requete->attributes->getInt('_artisan'));
        // Premier lancement : l'assistant des réglages d'abord (choix de Xavier du 2026-11-12).
        if (!$this->c->reglages($portee)->assistantFait()) {
            return new RedirectResponse('/bienvenue/entreprise', 303);
        }
        $artisan = $this->c->artisans()->parId($portee->artisanId);
        // Une démo finie : l'écran de fin à la première ouverture de la session (chantier onboarding, lot 2).
        if ($artisan !== null && $artisan['demo'] === 1 && Demos::terminee($artisan['demo_fin'], $this->c->horloge()->now())
            && $requete->getSession()->get(self::FIN_VUE) !== true) {
            $requete->getSession()->set(self::FIN_VUE, true);
            return new RedirectResponse('/fin-de-demo', 303);
        }
        $depot = $this->c->offres($portee);
        $offres = $depot->liste();
        $archives = $depot->archives();
        [$totaux, $aRelire] = self::totauxEtARelire($this->c, $portee, [...$offres, ...$archives]);
        $tri = $requete->query->getString('tri');
        $tri = array_key_exists($tri, self::TRIS) ? $tri : 'recent';
        $filtre = $requete->query->getString('filtre');
        $filtre = array_key_exists($filtre, self::FILTRES) ? $filtre : 'toutes';
        // Le suivi (chantier 2026-11-28_relance-offres) : jaune puis rouge en tête (X1), le reste dans l'ordre d'avant.
        $etats = SuiviOffreControleur::etats($this->c, $portee, $offres, $aRelire);
        $offres = self::enTete($offres, $etats);
        $aFaire = count(array_filter($offres, static fn (array $o): bool => self::garde($etats[$o['id']], 'afaire')));
        $affichees = array_values(array_filter($offres, static fn (array $o): bool => self::garde($etats[$o['id']], $filtre)));
        $envoyees = array_filter([...$offres, ...$archives], static fn (array $o): bool => $o['envoyee_le'] !== null) !== [];

        $enCours = $this->c->enregistrements($portee)->enCours();
        return new Response($this->c->twig()->render('accueil.html.twig', [
            'entreprise' => $artisan['entreprise'] ?? '',
            'demo' => ($artisan['demo'] ?? 0) === 1,
            'en_preparation' => array_values(array_filter($enCours, static fn (array $e): bool => $e['statut'] !== Statut::ECHEC)),
            'echecs' => array_values(array_filter($enCours, static fn (array $e): bool => $e['statut'] === Statut::ECHEC)),
            'offres' => self::trier($affichees, $tri, $totaux, $aRelire),
            'etats' => $etats,
            'filtre' => $filtre,
            'filtres' => self::FILTRES,
            'a_faire' => $aFaire,
            'toutes' => count($offres),
            // L'aperçu des chiffres (W3) remplace « N offres ce mois » dès qu'une offre est partie.
            'apercu' => $envoyees ? SuiviOffreControleur::compter($this->c, $portee) : null,
            // Le rang de chaque offre dans l'ordre par défaut : le tri se refait dans le navigateur, sans requête (chantier sans
            // rechargement, lot 3), et revient à cet ordre pour « Récentes ».
            'rangs' => array_flip(array_column($affichees, 'id')),
            'archives' => $archives,
            'totaux' => $totaux,
            'a_relire' => $aRelire,
            // La recherche à la frappe (analyse des parcours, 2026-11-26) : chaque offre porte son texte normalisé.
            'textes' => self::textes($offres),
            'tri' => $tri,
            'tris' => self::TRIS,
            'du_mois' => $depot->creeesDepuis($this->debutDuMois()),
            'vos_prix' => $this->vosPrix($requete, $portee, ($artisan['demo'] ?? 0) === 1),
        ]));
    }

    /**
     * Les offres jaunes d'abord, puis les rouges, puis les autres ; dans chaque groupe, l'ordre reçu (usort est stable).
     *
     * @param list<Offre> $offres
     * @param array<int, EtatSuivi> $etats
     * @return list<Offre>
     */
    private static function enTete(array $offres, array $etats): array
    {
        $rang = static fn (array $o): int => match ($etats[$o['id']]->couleur) { EtatSuivi::JAUNE => 0, EtatSuivi::ROUGE => 1, default => 2 };
        usort($offres, static fn (array $a, array $b): int => $rang($a) <=> $rang($b));
        return $offres;
    }

    /** Vrai si l'offre est dans ce filtre. « À faire » : jaune, rouge, ou des lignes à relire. */
    private static function garde(EtatSuivi $e, string $filtre): bool
    {
        return match ($filtre) {
            'afaire' => $e->aFaire() || $e->cle === 'a_relire',
            'attente' => $e->enAttente(),
            'acceptees' => $e->cle === 'acceptee',
            default => true,
        };
    }

    /**
     * Le bandeau « Vos prix » : pour un compte hors démonstration dont des produits d'exemple attendent un prix
     * (essai créé avec un métier, ou démonstration passée à l'essai). « Plus tard » le réduit à une ligne.
     *
     * @return array{nombre: int, reduit: bool}
     */
    private function vosPrix(Request $requete, Portee $portee, bool $demo): array
    {
        $nombre = $demo ? 0 : count(array_filter(
            $this->c->produits($portee)->sansPrix(),
            static fn (array $p): bool => $p['prix_exemple_centimes'] !== null,
        ));
        return ['nombre' => $nombre, 'reduit' => $requete->getSession()->get(VosPrixControleur::PLUS_TARD) === true];
    }

    /**
     * Le total TTC et le nombre de lignes à relire de chaque offre, comme la liste les montre. Sert aussi à la colonne
     * des offres de l'écran d'une offre sur PC (D12). Le compte est celui de la relecture (Offre\Arrivee) : la liste
     * annonçait « 3 à vérifier » quand le bouton de l'offre disait « Relire 5 lignes » (analyse des parcours, 2026-11-26).
     *
     * @param list<Offre> $offres
     * @return array{array<int, int>, array<int, int>}
     */
    public static function totauxEtARelire(Conteneur $c, Portee $portee, array $offres): array
    {
        $lignes = $c->offres($portee)->lignesDe(array_column($offres, 'id'));
        $r = $c->reglages($portee)->lire();
        $totaux = [];
        $aRelire = [];
        foreach ($offres as $o) {
            $lesLignes = $lignes[$o['id']] ?? [];
            $totaux[$o['id']] = Totaux::calculer($lesLignes, $r->tvaPourDixMille, $r->arrondiCinqCentimes, Rabais::liste($o['rabais']))['ttc'];
            $aRelire[$o['id']] = Arrivee::compter($lesLignes);
        }
        return [$totaux, $aRelire];
    }

    /**
     * Le texte où chercher une offre : son objet, son client et son numéro, sans accents ni majuscules, comme le filtre
     * du navigateur (app.js, brancherFiltre). Sert à la liste et à la colonne des offres sur PC.
     *
     * @param list<Offre> $offres
     * @return array<int, string>
     */
    public static function textes(array $offres): array
    {
        $textes = [];
        foreach ($offres as $o) {
            $textes[$o['id']] = Recherche::normaliser($o['titre'] . ' ' . $o['client_nom'] . ' ' . $o['numero']);
        }
        return $textes;
    }

    /**
     * @param list<Offre> $offres dans l'ordre par défaut (la dernière travaillée d'abord)
     * @param array<int, int> $totaux
     * @param array<int, int> $aRelire
     * @return list<Offre>
     */
    private static function trier(array $offres, string $tri, array $totaux, array $aRelire): array
    {
        // usort est stable : à égalité, l'ordre par défaut reste.
        $alphabet = new \Collator('fr_CH');
        $comparer = match ($tri) {
            'client' => static function (array $a, array $b) use ($alphabet): int {
                // De A à Z, sans tenir compte des accents ; les offres sans client à la fin.
                $vide = ($a['client_nom'] === null || $a['client_nom'] === '') <=> ($b['client_nom'] === null || $b['client_nom'] === '');
                if ($vide !== 0) {
                    return $vide;
                }
                $ordre = $alphabet->compare((string) $a['client_nom'], (string) $b['client_nom']);
                return $ordre === false ? strcmp((string) $a['client_nom'], (string) $b['client_nom']) : $ordre;
            },
            'montant' => static fn (array $a, array $b): int => ($totaux[$b['id']] ?? 0) <=> ($totaux[$a['id']] ?? 0),
            'relire' => static fn (array $a, array $b): int => (($aRelire[$b['id']] ?? 0) > 0) <=> (($aRelire[$a['id']] ?? 0) > 0),
            default => null,
        };
        if ($comparer !== null) {
            usort($offres, $comparer);
        }
        return $offres;
    }

    /** Le premier du mois à minuit, à Zurich, exprimé en UTC. */
    private function debutDuMois(): \DateTimeImmutable
    {
        return $this->c->horloge()->now()
            ->setTimezone(new \DateTimeZone('Europe/Zurich'))
            ->modify('first day of this month')
            ->setTime(0, 0)
            ->setTimezone(new \DateTimeZone('UTC'));
    }
}
