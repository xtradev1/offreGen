<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Catalogue\Recherche;
use OffreGen\Compte\BilanGratuit;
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
 * échecs en haut, les offres par blocs (relance des offres, 2026-12-01), les archives repliées en bas, le compte des
 * offres du mois.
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
    public const FILTRES = ['toutes' => 'Toutes', 'afaire' => 'À faire', 'a_envoyer' => 'À envoyer', 'a_relancer' => 'À relancer', 'attente' => 'En attente', 'acceptees' => 'Acceptées', 'refusees' => 'Refusées', 'sans_reponse' => 'Sans réponse'];

    /** Les tuiles de l'accueil (refonte 2026-12, D-0090) : chacune filtre la liste ; « À faire » reste pour les liens des courriels. */
    public const TUILES = ['a_envoyer', 'a_relancer', 'attente', 'acceptees'];

    /** Offres montrées par bloc avant « Voir les N autres » (refonte 2026-12, D-0129). */
    public const PLAFOND = 5;

    /**
     * Les groupes de la liste, dans l'ordre de la page : titre et ligne d'explication. Refonte 2026-12 (D-0160) : ceux du
     * prototype, un par état ; remplacent les blocs « Nouvelles » et « Les autres » (L1 et L2 du 2026-12-01). Les refusées
     * et les « sans réponse » ne paraissent qu'avec leur filtre (pastilles sous les tuiles, D-0237) ou dans une recherche.
     */
    public const BLOCS = [
        'a_envoyer' => ['À envoyer', 'Offres, pas encore envoyées'],
        'a_relancer' => ['À relancer', 'Sans réponse depuis plus d\'une semaine'],
        'attente' => ['En attente', 'Envoyées récemment'],
        'acceptees' => ['Acceptées', null],
        'refusees' => ['Refusées', null],
        'sans_reponse' => ['Sans réponse', null],
    ];

    /** « Trois au plus » (L2) : la quatrième nouvelle va dans son bloc d'après. */
    public const NOUVELLES_MAX = 3;

    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * La vue d'une entreprise Équipe qui a des membres (D-0359) ; null pour un compte seul. moi : le membre connecté, null
     * pour le titulaire ; noms : le prénom de chaque personne, 0 pour le titulaire.
     *
     * @return array{vue: string, moi: int|null, noms: array<int, string>}|null
     */
    private function vueEquipe(Portee $portee): ?array
    {
        $personnes = $this->c->personnes();
        $moi = $this->c->garde()->personneCourante();
        if ($moi === null && !$personnes->aDesMembres($portee)) {
            return null;
        }
        $prenom = static fn (string $nom): string => explode(' ', trim($nom))[0];
        $noms = [0 => $prenom($this->c->artisans()->nomDuTitulaire($portee->artisanId))];
        foreach ($personnes->noms($portee) as $id => $nom) {
            $noms[$id] = $prenom($nom);
        }
        return ['vue' => $personnes->vue($portee, $moi) ?? ($moi === null ? 'toutes' : 'miennes'), 'moi' => $moi, 'noms' => $noms];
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
        // Le filet de Payrexx (SPEC B4) : 24 heures après l'échéance sans nouvelle, une question à Payrexx, au plus une par
        // heure ; sans réponse, personne n'est bloqué et Xavier est alerté.
        $courant = $this->c->droitDeDicter()->pour($portee->artisanId)['abonnement'];
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        if ($courant !== null && ($courant['moyen'] ?? null) === 'payrexx' && \OffreGen\Paiement\AccesPayrexx::aVerifier($courant, $maintenant)) {
            $this->c->verificationPayrexx()->verifier($courant, $maintenant);
            $this->c->droitDeDicter()->oublier();
        }
        // Le premier paiement dont le webhook s'est perdu (essai B1 du 8 décembre) : Payrexx dit si la page a été payée.
        if ($courant !== null && \OffreGen\Paiement\RattrapagePayrexx::aDemander($courant, $maintenant)
            && $this->c->rattrapagePayrexx()->rattraper($courant, $maintenant) === \OffreGen\Paiement\RattrapagePayrexx::OUVERT) {
            $this->c->droitDeDicter()->oublier();
            $requete->getSession()->set('payrexx_attendu', true);
        }
        // Comptes Équipe : un passage de Solo à Équipe attend son paiement à côté du Solo, qui reste en vigueur ; son
        // webhook perdu se rattrape de la même façon (revue du 14.12).
        // Une requête de plus, seulement pour un Solo payé par Payrexx : lui seul peut avoir un passage en attente.
        $soloPaye = ($courant['formule'] ?? null) === 'solo' && ($courant['moyen'] ?? null) === 'payrexx' && ($courant['statut'] ?? null) === 'paye' && ($courant['etat'] ?? null) === 'actif';
        $tentative = $soloPaye ? $this->c->abonnements($portee)->courant() : null;
        if ($tentative !== null && $tentative['deduction_centimes'] !== null && $tentative['id'] !== ($courant['id'] ?? null)
            && \OffreGen\Paiement\RattrapagePayrexx::aDemander($tentative, $maintenant)
            && $this->c->rattrapagePayrexx()->rattraper($tentative, $maintenant) === \OffreGen\Paiement\RattrapagePayrexx::OUVERT) {
            $this->c->droitDeDicter()->oublier();
            $requete->getSession()->set('payrexx_attendu', true);
        }
        // Payrexx (maquette validée, P1 B) : revenu de la page de paiement, « Abonnement ouvert » dès que le webhook a ouvert
        // l'abonnement ; d'ici là, le ruban dit « Paiement en cours de confirmation. » (docs/plans/2026-11-23_paiement-payrexx).
        if ($requete->getSession()->get('payrexx_attendu') === true) {
            $vu = $this->c->droitDeDicter()->pour($portee->artisanId)['abonnement'] ?? null;
            $attendue = $requete->getSession()->get('payrexx_formule');
            if (($vu['etat'] ?? null) === 'actif' && ($attendue === null || ($vu['formule'] ?? null) === $attendue)) {
                $requete->getSession()->remove('payrexx_attendu');
                $requete->getSession()->remove('payrexx_formule');
                \OffreGen\Http\Flash::dire($requete, 'info', $this->c->textes()->enClair('ab.ouvert', ['offres' => \OffreGen\Compte\Abonnement::offres((string) $vu['formule'])]));
            }
        }
        $depot = $this->c->offres($portee);
        $offres = $depot->liste();
        $archives = $depot->archives();
        // Comptes Équipe (D-0359) : à plusieurs, « Mes offres » ou « Toutes » ; la vue choisie filtre toute la page.
        $equipe = $this->vueEquipe($portee);
        if ($equipe !== null && $equipe['vue'] === 'miennes') {
            $moi = $equipe['moi'];
            $offres = array_values(array_filter($offres, static fn (array $o): bool => $o['dicte_par'] === $moi));
            $archives = array_values(array_filter($archives, static fn (array $o): bool => $o['dicte_par'] === $moi));
        }
        [$totaux, $aRelire] = self::totauxEtARelire($this->c, $portee, [...$offres, ...$archives]);
        $tri = $requete->query->getString('tri');
        $tri = array_key_exists($tri, self::TRIS) ? $tri : 'recent';
        $filtre = $requete->query->getString('filtre');
        $filtre = array_key_exists($filtre, self::FILTRES) ? $filtre : 'toutes';
        $etats = SuiviOffreControleur::etats($this->c, $portee, $offres, $aRelire);
        $aFaire = count(array_filter($offres, static fn (array $o): bool => self::garde($etats[$o['id']], 'afaire')));
        $affichees = array_values(array_filter($offres, static fn (array $o): bool => self::garde($etats[$o['id']], $filtre)));
        $envoyees = array_filter([...$offres, ...$archives], static fn (array $o): bool => $o['envoyee_le'] !== null) !== [];
        $tout = $requete->query->getString('tout');
        $elements = self::elements(self::blocs($affichees, $etats), $tri === 'recent' ? [$tout] : null);
        $tuiles = [];
        $debutMois = $this->debutDuMois()->format('Y-m-d');
        foreach (self::TUILES as $cle) {
            $dans = array_filter($offres, static fn (array $o): bool => self::garde($etats[$o['id']], $cle));
            $duMois = array_filter($dans, static fn (array $o): bool => ($o['acceptee_le'] ?? '') >= $debutMois);
            $tuiles[$cle] = ['libelle' => self::FILTRES[$cle], 'n' => count($dans), 'centimes' => array_sum(array_map(static fn (array $o): int => (int) $totaux[$o['id']], $dans)),
                'ce_mois' => count($duMois), 'centimes_mois' => array_sum(array_map(static fn (array $o): int => (int) $totaux[$o['id']], $duMois))];
        }
        // Les offres facturées en entier (facture finale non annulée) : « Facture 2026-014 » à la place de « Facturer »
        // (prototype). Un acompte seul laisse « Facturer » : le solde reste à faire (campagne Haiku, 09.12).
        $facturees = [];
        foreach ($this->c->factures($portee)->liste() as $f) {
            if ($f['statut'] !== 'annulee' && $f['genre'] === 'finale' && !isset($facturees[$f['offre_id']])) {
                $facturees[$f['offre_id']] = $f['numero'] ?? 'en brouillon';
            }
        }
        // « À faire aujourd'hui » (prototype, panneau du PC) : compléter ou envoyer, relancer, facturer.
        $afaire = [];
        foreach ($offres as $o) {
            $e = $etats[$o['id']];
            $geste = match (true) {
                self::garde($e, 'a_envoyer') => ($aRelire[$o['id']] ?? 0) > 0 ? 'completer' : 'envoyer',
                $e->cle === 'a_relancer' => 'relancer',
                $e->cle === 'acceptee' && !isset($facturees[$o['id']]) => 'facturer',
                default => null,
            };
            if ($geste !== null) {
                $afaire[] = ['offre' => $o, 'geste' => $geste];
            }
        }
        if ($tri !== 'recent') {
            // Triée autrement : les titres des blocs restent dans la page, cachés (data-a-plat), pour revenir à « Récentes »
            // dans le navigateur sans requête.
            $rangs = [];
            foreach ($elements as $e) {
                if (isset($e['offre'])) {
                    $rangs[$e['offre']['id']] = $e['rang'];
                }
            }
            $titres = array_values(array_filter($elements, static fn (array $e): bool => isset($e['groupe'])));
            $cartes = array_map(static fn (array $o): array => ['offre' => $o, 'rang' => $rangs[$o['id']]], self::trier($affichees, $tri, $totaux, $aRelire));
            $elements = [...$titres, ...$cartes];
        }

        // La recherche couvre toutes les offres (campagne du 10.12, D-0236) : celles que la vue ne montre pas (refusées,
        // sans réponse, archives) sont dans la page, cachées, et ne paraissent que pour un texte tapé.
        $rangees = [];
        if ($filtre === 'toutes') {
            $rangees = array_values(array_filter($offres, static fn (array $o): bool => !self::garde($etats[$o['id']], 'toutes')));
        }

        $enCours = $this->c->enregistrements($portee)->enCours();
        // « Mes offres » (D-0359) : les dictées en cours du membre seulement, comme ses offres.
        if ($equipe !== null && $equipe['vue'] === 'miennes') {
            $moi = $equipe['moi'];
            $enCours = array_values(array_filter($enCours, static fn (array $e): bool => $e['personne_id'] === $moi));
        }
        return new Response($this->c->twig()->render('accueil.html.twig', [
            'equipe' => $equipe,
            'entreprise' => $artisan['entreprise'] ?? '',
            'demo' => ($artisan['demo'] ?? 0) === 1,
            'en_preparation' => array_values(array_filter($enCours, static fn (array $e): bool => $e['statut'] !== Statut::ECHEC)),
            'echecs' => array_values(array_filter($enCours, static fn (array $e): bool => $e['statut'] === Statut::ECHEC)),
            'offres' => $affichees,
            'elements' => $elements,
            'a_plat' => $tri !== 'recent',
            'etats' => $etats,
            'filtre' => $filtre,
            'filtres' => self::FILTRES,
            'tuiles' => $tuiles,
            'a_faire' => $aFaire,
            'toutes' => count($offres),
            // L'aperçu des chiffres (W3) remplace « N offres ce mois » dès qu'une offre est partie.
            'apercu' => $envoyees ? SuiviOffreControleur::compter($this->c, $portee) : null,
            'archives' => $archives,
            'totaux' => $totaux,
            'a_relire' => $aRelire,
            // La recherche à la frappe (analyse des parcours, 2026-11-26) : chaque offre porte son texte normalisé.
            'textes' => self::textes([...$offres, ...$archives]),
            'rangees' => $rangees,
            'tri' => $tri,
            'tris' => self::TRIS,
            'du_mois' => $depot->creeesDepuis($this->debutDuMois()),
            'vos_prix' => $this->vosPrix($requete, $portee, ($artisan['demo'] ?? 0) === 1),
            'bilan' => $this->bilan($portee),
            'facturees' => $facturees,
            'afaire' => array_slice($afaire, 0, 8),
            'refusees' => count(array_filter($offres, static fn (array $o): bool => self::garde($etats[$o['id']], 'refusees'))),
            'sans_reponse' => count(array_filter($offres, static fn (array $o): bool => self::garde($etats[$o['id']], 'sans_reponse'))),
        ]));
    }

    /**
     * La carte en haut de la liste d'un compte gratuit (parcours d'achat, SPEC C2) : ce qu'il a chiffré, dès sa première
     * offre, tant qu'il n'est pas abonné. Une facture en retard n'a plus rien à vendre : elle a son ruban.
     *
     * @return array{offres: int, centimes: int, minutes: int}|null
     */
    private function bilan(Portee $portee): ?array
    {
        if ($this->c->etatCompteGratuit($portee->artisanId) === null
            // Payrexx : un abonnement en attente, refusé ou fermé n'a plus rien à vendre non plus (son ruban le dit).
            || in_array($this->c->droitDeDicter()->pour($portee->artisanId)['abonnement']['etat'] ?? null, ['retard', 'attente', 'sursis', 'refuse', 'ferme'], true)) {
            return null;
        }
        $bilan = BilanGratuit::calculer($this->c->offres($portee), $this->c->reglages($portee), $this->c->enregistrements($portee));
        return $bilan['offres'] > 0 ? $bilan : null;
    }

    /**
     * Les offres réparties dans les blocs (Xavier, 2026-12-01, L1 et L2), chacun dans l'ordre reçu (la dernière travaillée
     * d'abord) : les nouvelles, trois au plus ; à envoyer (jaune, et les lignes à relire) ; à relancer (rouge) ; le reste.
     *
     * @param list<Offre> $offres
     * @param array<int, EtatSuivi> $etats
     * @return array<string, list<Offre>>
     */
    public static function blocs(array $offres, array $etats): array
    {
        $blocs = array_fill_keys(array_keys(self::BLOCS), []);
        foreach ($offres as $o) {
            $e = $etats[$o['id']];
            $bloc = match (true) {
                self::garde($e, 'a_envoyer') => 'a_envoyer',
                $e->cle === 'a_relancer' => 'a_relancer',
                $e->enAttente() => 'attente',
                $e->cle === 'acceptee' => 'acceptees',
                $e->cle === 'refusee' => 'refusees',
                default => 'sans_reponse',
            };
            $blocs[$bloc][] = $o;
        }
        return $blocs;
    }

    /**
     * Les titres des blocs non vides et leurs offres, dans l'ordre de la page, chacun avec son rang : le tri du navigateur
     * revient à cet ordre pour « Récentes » (chantier sans rechargement, lot 3). Sert aussi à la colonne des offres sur PC.
     *
     * @param array<string, list<Offre>> $blocs
     * Avec $ouverts (l'accueil), chaque bloc montre PLAFOND offres, les autres restent dans la page, cachées, derrière
     * « Voir les N autres » (élément « plus ») ; un bloc cité dans $ouverts montre tout. Sans $ouverts (colonne PC), tout.
     *
     * @param list<string>|null $ouverts
     * @return list<array{groupe?: string, titre?: string, sous?: string|null, n?: int, offre?: Offre, cache?: bool, plus?: string, rang: int}>
     */
    public static function elements(array $blocs, ?array $ouverts = null): array
    {
        $elements = [];
        foreach ($blocs as $cle => $offres) {
            if ($offres === []) {
                continue;
            }
            [$titre, $sous] = self::BLOCS[$cle];
            $elements[] = ['groupe' => $cle, 'titre' => $titre, 'sous' => $sous, 'n' => count($offres), 'rang' => count($elements)];
            $plafond = $ouverts === null || in_array($cle, $ouverts, true) ? PHP_INT_MAX : self::PLAFOND;
            foreach ($offres as $i => $o) {
                $elements[] = ['offre' => $o, 'cache' => $i >= $plafond, 'rang' => count($elements)];
            }
            if (count($offres) > $plafond) {
                $elements[] = ['plus' => $cle, 'n' => count($offres) - $plafond, 'rang' => count($elements)];
            }
        }
        return $elements;
    }

    /** Vrai si l'offre est dans ce filtre. « À faire » : jaune, rouge, ou des lignes à relire. */
    private static function garde(EtatSuivi $e, string $filtre): bool
    {
        return match ($filtre) {
            'afaire' => $e->aFaire() || $e->cle === 'a_relire',
            'a_envoyer' => in_array($e->cle, ['a_relire', 'prete', 'a_envoyer', 'a_renvoyer'], true),
            'a_relancer' => $e->cle === 'a_relancer',
            // Comme le groupe « En attente » de la liste : une offre à relancer est dans « À relancer », pas deux fois
            // (tuiles comptées en double, testeurs du 09 et du 10.12).
            'attente' => $e->enAttente() && $e->cle !== 'a_relancer',
            'acceptees' => $e->cle === 'acceptee',
            'refusees' => $e->cle === 'refusee',
            'sans_reponse' => $e->cle === 'classee',
            // Sans filtre, les refusées et les classées restent cachées (prototype de la refonte, D-0160).
            default => !($e->close() && $e->cle !== 'acceptee'),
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
            // Une offre déjà sortie garde sa TVA et son arrondi (Reglages::figesPour) : le total de la liste est celui de son écran.
            $ro = $r->figesPour($o);
            $totaux[$o['id']] = Totaux::calculer($lesLignes, $ro->tvaPourDixMille, $ro->arrondiCinqCentimes, Rabais::liste($o['rabais']))['ttc'];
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
