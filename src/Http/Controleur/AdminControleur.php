<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Catalogue\CatalogueFictif;
use OffreGen\Compte\Abonnement;
use OffreGen\Compte\Activite;
use OffreGen\Compte\AlertesSecondFacteur;
use OffreGen\Compte\ArtisansEquipe;
use OffreGen\Compte\BilanGratuit;
use OffreGen\Compte\CompteGratuit;
use OffreGen\Compte\DemandesAppel;
use OffreGen\Compte\Demos;
use OffreGen\Compte\Equipe;
use OffreGen\Compte\LiensAcces;
use OffreGen\Compte\QrLien;
use OffreGen\Compte\ResultatConnexion;
use OffreGen\Compte\Role;
use OffreGen\Donnees\Dates;
use OffreGen\Donnees\DepotAppels;
use OffreGen\Donnees\DepotEquipe;
use OffreGen\Donnees\Portee;
use OffreGen\Donnees\PorteeEquipe;
use OffreGen\Http\Conflit;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\Formats;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Http\Parametres;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La partie administration (G1, Xavier, 2026-11-17 ; rôles et menus du 2026-11-19) : sa mise en page, son menu par
 * rôle. Le noyau a déjà vérifié le rôle : ici, chaque page n'a plus qu'à le lire.
 *
 * @phpstan-import-type Membre from DepotEquipe
 * @phpstan-import-type Compte from DepotEquipe
 */
final class AdminControleur
{
    /** La session suit le guide du commercial, de la bienvenue au retour de sa démo d'entraînement (lot 8). */
    public const GUIDE_EQUIPE = 'guide_equipe';
    /** La démo d'entraînement du guide reste à créer : à usage unique (entrainementACreer). */
    public const ENTRAINEMENT_A_CREER = 'entrainement_a_creer';
    /**
     * Les écrans de bienvenue d'un commercial : trois à l'origine (O11 de Xavier), cinq depuis le lot 12 du chantier
     * onboarding (l'animation d'une démo en 2, les gains du client en 3, le prix à annoncer en 4).
     */
    public const ECRANS_BIENVENUE = 5;

    /**
     * Le calculateur du gain (bienvenue, écran 4, et aide à la vente) : les chiffres de départ, donnés comme un exemple
     * (aucun temps gagné par offre n'est mesuré ; ceux de la maquette de Xavier du 2026-12-06, plus ceux du site de
     * vente), le plafond de la formule Solo et les prix des deux formules, lus dans la table (Xavier, 2026-12-07).
     *
     * @return array{offres: int, minutes: int, tarif: int, solo_max: int, prix_solo: int, prix_equipe: int}
     */
    public static function calculette(): array
    {
        $prix = FormulesControleur::prixAnnonces();
        return ['offres' => 10, 'minutes' => 30, 'tarif' => 80, 'solo_max' => Abonnement::offres('solo'), 'prix_solo' => $prix['solo'], 'prix_equipe' => $prix['equipe']];
    }

    /**
     * Les variables des textes de l'équipe (bienvenue, aide à la vente, questions) : les prix de la table, les offres du
     * compte gratuit et son délai sans mot de passe, et les nombres des démos d'entraînement.
     *
     * @return array<string, int>
     */
    public static function variablesEquipe(): array
    {
        return FormulesControleur::prixAnnonces() + [
            'offres_gratuites' => CompteGratuit::OFFRES,
            'sans_mot_de_passe' => CompteGratuit::JOURS_SANS_MOT_DE_PASSE,
            'jours' => Demos::JOURS,
            'offres' => Demos::OFFRES,
            'par_jour' => Demos::PAR_JOUR,
            'gardee' => Demos::JOURS_GARDEE,
        ];
    }

    public function __construct(private readonly Conteneur $c)
    {
    }

    public function accueil(Request $requete): Response
    {
        // Un commercial qui arrive : la bienvenue d'abord, une seule fois (chantier onboarding, lot 8).
        if ($this->role() === Role::Commercial && $this->c->depotEquipe()->bienvenueAMontrer($this->acteur())) {
            return new RedirectResponse('/admin/bienvenue', 303);
        }
        return new RedirectResponse($this->role()->accueil(), 303);
    }

    /** Un des écrans de bienvenue, ?ecran=1 à ECRANS_BIENVENUE. Toujours rouvrable depuis l'aide à la vente. */
    public function bienvenue(Request $requete): Response
    {
        $ecran = max(1, min(self::ECRANS_BIENVENUE, $requete->query->getInt('ecran', 1)));
        $nom = trim((string) ($this->c->artisans()->parId($this->acteur())['entreprise'] ?? ''));
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        return $this->page('admin/bienvenue.html.twig', [
            'actif' => 'suivi',
            'titre' => 'Bienvenue',
            'ecran' => $ecran,
            'total' => self::ECRANS_BIENVENUE,
            'prenom' => explode(' ', $nom)[0],
            'jours' => Demos::JOURS,
            'offres' => Demos::OFFRES,
            // L'animation (écran 2) dessine le suivi du membre : son nom, le mois et le jour courants.
            'membre' => $nom,
            'mois' => self::mois($maintenant),
            'jour' => $maintenant->setTimezone(new \DateTimeZone('Europe/Zurich'))->format('d.m.Y'),
            'jour_long' => self::enMots($maintenant, 'EEEE d MMMM'),
            'calculette' => self::calculette(),
            'variables' => self::variablesEquipe(),
        ]);
    }

    /**
     * La bienvenue est vue. « Faire ma démo d'entraînement » lance le guide (suite=guide) ; « Plus tard » ramène à la
     * page du rôle.
     */
    public function bienvenueVue(Request $requete): RedirectResponse
    {
        $this->c->depotEquipe()->bienvenueVue($this->acteur(), \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
        if ($requete->request->getString('suite') === 'guide') {
            $requete->getSession()->set(self::GUIDE_EQUIPE, true);
            $requete->getSession()->set(self::ENTRAINEMENT_A_CREER, true);
            return new RedirectResponse('/admin/suivi?guide=depart', 303);
        }
        $requete->getSession()->remove(self::GUIDE_EQUIPE);
        $requete->getSession()->remove(self::ENTRAINEMENT_A_CREER);
        return new RedirectResponse($this->role()->accueil(), 303);
    }

    /** « Quitter le guide » dans l'administration : le guide du commercial s'arrête. */
    public function guideFini(Request $requete): Response
    {
        $requete->getSession()->remove(self::GUIDE_EQUIPE);
        $requete->getSession()->remove(self::ENTRAINEMENT_A_CREER);
        return new Response('', 204);
    }

    /** Le guide du commercial est-il en cours dans cette session ? */
    private function guideEquipe(): bool
    {
        return $this->c->garde()->requeteCourante()?->getSession()->get(self::GUIDE_EQUIPE) === true;
    }

    /**
     * La démo d'entraînement reste à créer (revue du 2026-11-22) : marque à usage unique, posée par « Faire ma démo
     * d'entraînement » et consommée à sa création. Sans elle, une démo suivante, pour un vrai prospect, serait devenue
     * une démo d'entraînement sans que rien ne le montre.
     */
    private function entrainementACreer(): bool
    {
        return $this->c->garde()->requeteCourante()?->getSession()->get(self::ENTRAINEMENT_A_CREER) === true;
    }

    /** Une page de l'ossature : son titre, son menu, et rien d'autre tant que son lot n'est pas livré. */
    public function ossature(string $actif, string $titre): Response
    {
        return $this->page('admin/page.html.twig', ['actif' => $actif, 'titre' => $titre]);
    }

    public function plus(): Response
    {
        return $this->page('admin/plus.html.twig', [
            'actif' => 'plus',
            'titre' => 'Plus',
            'nom_affiche' => $this->c->depotEquipe()->nomAffiche($this->acteur()) ?? '',
        ]);
    }

    public function plusNom(Request $requete): Response
    {
        // Le prénom que lisent ses clients (M3 de Xavier, 2026-11-23). Obligatoire (Xavier, 2026-12-07 : « si c'est
        // vide, ça marche pas ») : vide, rien ne change.
        $nom = mb_substr(trim($requete->request->getString('nom')), 0, 120);
        if ($nom === '') {
            Flash::dire($requete, 'erreur', 'Indiquez votre prénom : vos clients le lisent quand ils demandent un appel.');
            return new RedirectResponse('/admin/plus', 303);
        }
        $this->c->depotEquipe()->changerNomAffiche($this->acteur(), $nom);
        Flash::dire($requete, 'info', 'Enregistré.');
        return new RedirectResponse('/admin/plus', 303);
    }

    /** Le message qui accompagne le lien d'une démo ; repris par l'aide à la vente, lien en clair. */
    public static function messageDemo(string $application, string $lien, string $premiere = 'visite'): string
    {
        return "Bonjour, voici votre compte gratuit $application, " . CompteGratuit::OFFRES . " offres\u{00A0}: $lien\nLe lien est valable 24 heures et sert une seule fois. Ouvrez-le sur votre téléphone, indiquez votre courriel et dictez votre première $premiere.";
    }

    /**
     * Le suivi (chantier onboarding, lot 7 ; O10 et O19 de Xavier) : les démos encore ouvertes et leur activité, puis
     * les artisans amenés par le membre. « Pas encore dicté » : rien dicté 48 heures après l'ouverture de la démo.
     */
    public function suivi(): Response
    {
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $demos = [];
        foreach ($this->c->depotEquipe()->suivi($this->portee(), $maintenant) as $d) {
            $ouverte = $d['ouverte_le'] === null ? null : Dates::depuisBase($d['ouverte_le']);
            $demos[] = $d + [
                // Jours de calendrier, comme le ruban et la fenêtre de la démo (revue du 2026-11-22) ; 0 : le dernier jour.
                'jours' => Demos::joursAvantLaFin($d['demo_fin'], $maintenant),
                'pas_encore_dicte' => $d['dictees'] === 0 && $ouverte !== null && $maintenant->getTimestamp() - $ouverte->getTimestamp() >= 48 * 3600,
                'metier_nom' => self::metier($d),
            ];
        }
        // Le guide du commercial : son départ (?guide=depart) et sa fin, au retour de la démo d'entraînement (?guide=fin).
        $requete = $this->c->garde()->requeteCourante();
        $finGuide = $requete !== null && $requete->query->getString('guide') === 'fin' && $this->guideEquipe();
        if ($finGuide) {
            $requete->getSession()->remove(self::GUIDE_EQUIPE);
        }
        return $this->page('admin/suivi.html.twig', [
            'actif' => 'suivi',
            'titre' => $this->role() === Role::Commercial ? 'Mon suivi' : 'Suivi',
            'mois' => self::mois($maintenant),
            'appels' => $this->aRappeler($maintenant),
            'demos' => $demos,
            'gratuits' => array_map(static fn (array $g): array => $g + ['metier_nom' => self::metier($g)], $this->c->depotEquipe()->comptesGratuits($this->portee())),
            'chiffres' => $this->c->depotEquipe()->chiffres($this->acteur()),
            'guide' => $this->entrainementACreer(),
            'fin_guide' => $finGuide,
        ]);
    }

    /**
     * Le tableau de bord de l'administrateur : pour l'instant « À rappeler », pour ses clients et ceux de toute l'équipe
     * (S1 de la maquette v4). Le reste du tableau arrive avec la suite du chantier de l'administration.
     */
    public function tableau(): Response
    {
        return $this->page('admin/tableau.html.twig', [
            'actif' => 'tableau',
            'titre' => 'Tableau de bord',
            'appels' => $this->aRappeler(\DateTimeImmutable::createFromInterface($this->c->horloge()->now())),
        ]);
    }

    /**
     * « C'est fait » sur une demande d'appel : elle sort de « À rappeler ». Hors de la portée du membre, 404.
     *
     * @param array<string, string> $p
     */
    public function appelFait(Request $requete, array $p): RedirectResponse
    {
        $id = preg_match('/^[1-9]\d{0,9}$/', $p['id'] ?? '') === 1 ? (int) $p['id'] : throw new PageIntrouvable();
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $artisan = $this->c->depotAppels()->marquerFait($this->portee(), $id, $maintenant) ?? throw new PageIntrouvable();
        $this->c->journalAdmin()->noter($this->acteur(), $artisan, 'appel_fait', null, $maintenant);
        return new RedirectResponse($this->role() === Role::Administrateur ? '/admin/tableau' : '/admin/suivi', 303);
    }

    /**
     * « À rappeler » : les demandes d'appel en attente dans la portée du membre, avec le moment de la demande.
     *
     * @return list<array<string, mixed>>
     */
    private function aRappeler(\DateTimeImmutable $maintenant): array
    {
        $zone = new \DateTimeZone('Europe/Zurich');
        $aujourdhui = $maintenant->setTimezone($zone)->format('Y-m-d');
        $hier = $maintenant->setTimezone($zone)->modify('-1 day')->format('Y-m-d');
        $appels = [];
        foreach ($this->c->depotAppels()->aRappeler($this->portee()) as $a) {
            $quand = Dates::depuisBase($a['cree_le'])->setTimezone($zone);
            $jour = match ($quand->format('Y-m-d')) {
                $aujourdhui => "Demande d'aujourd'hui",
                $hier => "Demande d'hier",
                default => 'Demande du ' . $quand->format('d.m'),
            };
            $appels[] = $a + [
                'demande' => $jour . ', ' . $quand->format('H:i') . ' · rappeler ' . (DepotAppels::MOMENTS[$a['moment']] ?? ''),
                'etat' => DemandesAppel::etat($a, $maintenant),
                'tel' => (string) preg_replace('/[^0-9+]/', '', $a['telephone']),
            ];
        }
        return $appels;
    }

    /** L'aide à la vente (chantier onboarding, lot 6) : la même pour les trois rôles de l'équipe. */
    public function aideVente(): Response
    {
        return $this->page('admin/aide_vente.html.twig', [
            'actif' => 'plus',
            'titre' => $this->c->textes()->texte('k.titre'),
            'variables' => self::variablesEquipe(),
            'message' => self::messageDemo($this->c->nomApplication(), '[le lien]'),
            'calculette' => self::calculette(),
        ]);
    }

    /**
     * « Vos questions » (chantier onboarding, lot 12) : ce qu'un commercial demande en arrivant. La page montre toutes
     * les questions du fichier des textes (q.1.q, q.2.q, …) : en ajouter une n'y demande que ses deux textes.
     */
    public function questions(): Response
    {
        $textes = $this->c->textes();
        $nombre = 0;
        while (isset($textes->tous()['q.' . ($nombre + 1) . '.q'])) {
            $nombre++;
        }
        return $this->page('admin/questions.html.twig', [
            'actif' => 'plus',
            'titre' => $textes->texte('q.titre'),
            'nombre' => $nombre,
            'variables' => self::variablesEquipe(),
        ]);
    }

    public function artisans(Request $requete): Response
    {
        $type = $requete->query->getString('type');
        // Les deux filtres du parcours d'achat (SPEC E1, E3) parlent d'argent : l'administrateur seul les a.
        $filtres = ['demos', 'essais', 'comptes', ...($this->role() === Role::Administrateur ? self::FILTRES_ACHAT : [])];
        $type = in_array($type, $filtres, true) ? $type : 'tous';
        $q = mb_substr(trim($requete->query->getString('q')), 0, 80);
        // « Ses artisans », depuis la fiche d'un membre : ceux qu'il a amenés. Le commercial reste dans les siens.
        $brut = $requete->query->getString('par');
        $par = $this->portee()->toutVoir && preg_match('/^[1-9]\d{0,8}$/', $brut) === 1 ? (int) $brut : null;
        $apporteur = $par === null ? null : $this->c->depotEquipe()->nomDuCompte($par);
        if ($apporteur === null) {
            $par = null;
        }
        return $this->page('admin/artisans.html.twig', [
            'payrexx_panne' => $this->c->depotPayrexx()->panne(),
            'actif' => 'artisans',
            'titre' => $this->role() === Role::Commercial ? 'Mes clients' : 'Clients',
            'type' => $type,
            'q' => $q,
            'par' => $par,
            'apporteur' => $apporteur,
            'metiers' => CatalogueFictif::libelles(),
            'comptes' => in_array($type, self::FILTRES_ACHAT, true) ? [] : $this->c->depotEquipe()->artisans($this->portee(), $type, $q, $par),
            'gratuits' => $type === 'offres_faites' ? $this->offresGratuitesFaites() : [],
            'paiements' => $type === 'paiements' ? array_map(fn (array $a): array => $a + self::vueAbonnement($a, $this->maintenant()),
                $this->c->abonnementsEquipe()->enAttente($this->portee())) : [],
            // Le guide du commercial passe par ici (E3 de Xavier, 2026-11-23).
            'guide' => $this->entrainementACreer(),
        ]);
    }

    /** Les filtres de la liste des clients réservés à l'administrateur (parcours d'achat, SPEC E1 et E3). */
    public const FILTRES_ACHAT = ['offres_faites', 'paiements'];

    /**
     * « Offres gratuites faites » (SPEC E1) : par compte, son métier, ses offres, depuis quand il ne dicte plus et ce que
     * ses offres ont chiffré (BilanGratuit, comme la carte de « Mes offres »), son téléphone ou son courriel.
     *
     * @return list<array<string, mixed>>
     */
    private function offresGratuitesFaites(): array
    {
        $maintenant = $this->maintenant();
        $zone = new \DateTimeZone('Europe/Zurich');
        $aujourdhui = $maintenant->setTimezone($zone)->setTime(0, 0);
        $comptes = [];
        foreach ($this->c->depotEquipe()->offresGratuitesFaites($this->portee(), $aujourdhui->format('Y-m-d')) as $g) {
            $portee = new Portee($g['id']);
            // Le même calcul que la carte de « Mes offres » et le rappel des deux jours : archivées et supprimées exclues
            // (revue du 6 décembre, correction 12).
            $bilan = BilanGratuit::calculer($this->c->offres($portee), $this->c->reglages($portee), $this->c->enregistrements($portee));
            $jour = $g['derniere'] === null ? null : Dates::depuisBase($g['derniere'])->setTimezone($zone)->setTime(0, 0);
            $comptes[] = $g + [
                'metier_nom' => self::metier($g),
                'jours' => $jour === null ? null : (int) $jour->diff($aujourdhui)->days,
                'chiffre' => $bilan['centimes'],
                'tel' => $g['telephone'] === null ? '' : (string) preg_replace('/[^0-9+]/', '', $g['telephone']),
            ];
        }
        return $comptes;
    }

    /**
     * Ce que l'équipe lit d'un abonnement : son état, sa période et son échéance en clair.
     *
     * @param array{rythme: string, statut: string, debut: string, fin: string, echeance: string, montant_centimes: int, dictee_avant_paiement: int, nouvelle_le?: string|null, refuse_le?: string|null, payrexx_statut?: string|null, payrexx_jeton?: int|null, jeton_marque?: string|null, jeton_fin_carte?: string|null} $a
     * @return array{etat: string, du: string, au: string, echeance_clair: string, prix: string, nouvelle_clair: string|null, refuse_clair: string|null, pastille: array{texte: string, sorte: string}, moyen_clair: string|null}
     */
    private static function vueAbonnement(array $a, \DateTimeImmutable $maintenant): array
    {
        return ['etat' => Abonnement::etat($a, $maintenant), 'du' => Formats::dateLongue($a['debut']), 'au' => Formats::dateLongue($a['fin']),
            'echeance_clair' => Abonnement::dateEnClair($a['echeance'], $maintenant), 'prix' => Abonnement::prix($a['montant_centimes']),
            // Payrexx (docs/plans/2026-11-23_paiement-payrexx, SPEC D1) : le dernier signe et le refus, en clair.
            'nouvelle_clair' => ($a['nouvelle_le'] ?? null) === null ? null : Abonnement::dateEnClair(\OffreGen\Donnees\Dates::depuisBase($a['nouvelle_le']), $maintenant),
            'refuse_clair' => ($a['refuse_le'] ?? null) === null ? null : Abonnement::dateEnClair(\OffreGen\Donnees\Dates::depuisBase($a['refuse_le']), $maintenant),
            // Le bloc refait (maquette validée le 15 décembre, D-0405) : l'état en pastille, le moyen enregistré.
            'pastille' => self::pastille($a, $maintenant),
            'moyen_clair' => ($a['payrexx_jeton'] ?? null) === null ? null
                : \OffreGen\Http\Controleur\AbonnementControleur::nomDuMoyen($a['jeton_marque'] ?? null, $a['jeton_fin_carte'] ?? null)];
    }

    /**
     * L'état d'un abonnement en un mot et sa couleur (maquette du 15 décembre) : actif, refuse, neutre.
     *
     * @param array<string, mixed> $a
     * @return array{texte: string, sorte: string}
     */
    private static function pastille(array $a, \DateTimeImmutable $maintenant): array
    {
        $etat = Abonnement::etat($a, $maintenant);
        $arrete = in_array($a['payrexx_statut'] ?? null, \OffreGen\Paiement\AccesPayrexx::FINIS, true);
        return match (true) {
            $a['statut'] === Abonnement::ANNULE => ['texte' => 'Annulé', 'sorte' => 'neutre'],
            $etat === 'refuse', $etat === 'sursis' => ['texte' => 'Refusé', 'sorte' => 'refuse'],
            $etat === 'retard' => ['texte' => 'En retard', 'sorte' => 'refuse'],
            $etat === 'termine' => ['texte' => 'Terminé', 'sorte' => 'neutre'],
            // Une QR-facture pas encore payée dicte déjà (dictée avant paiement) : elle reste « En attente ».
            $etat === 'attente', $a['statut'] === Abonnement::ATTENTE => ['texte' => 'En attente', 'sorte' => 'neutre'],
            $etat === 'ferme' => ['texte' => 'Dictée fermée', 'sorte' => 'refuse'],
            $arrete => ['texte' => 'Arrêté', 'sorte' => 'neutre'],
            default => ['texte' => 'Actif', 'sorte' => 'actif'],
        };
    }

    /**
     * « Vu » dans « Offres gratuites faites » : le compte sort du filtre (SPEC E1).
     *
     * @param array<string, string> $p
     */
    public function artisanVu(Request $requete, array $p): RedirectResponse
    {
        $id = Parametres::id($p, 'id');
        $compte = $this->c->depotEquipe()->artisan($this->portee(), $id) ?? throw new PageIntrouvable();
        $this->c->depotEquipe()->marquerPlafondVu($this->portee(), $id, $this->maintenant());
        $this->c->journalAdmin()->noter($this->acteur(), $id, 'plafond_vu', null, $this->maintenant());
        Flash::dire($requete, 'info', "{$compte['entreprise']}{$this->nb()}: vu.");
        return new RedirectResponse('/admin/artisans?type=offres_faites', 303);
    }

    /**
     * « Marquer payé » (SPEC E3) : le paiement est arrivé sur le compte de Xavier ; l'artisan reçoit « Paiement reçu,
     * merci ». Une facture qui n'est plus en attente : 409, rien ne part.
     *
     * @param array<string, string> $p
     */
    public function abonnementPaye(Request $requete, array $p): RedirectResponse
    {
        $abonnement = $this->c->abonnementsEquipe()->parId($this->portee(), Parametres::id($p, 'id')) ?? throw new PageIntrouvable();
        if (!$this->c->abonnementsEquipe()->marquerPaye($this->portee(), $abonnement['id'], $this->acteur(), $this->maintenant())) {
            throw new Conflit("Cette facture n'est pas en attente de paiement.");
        }
        $this->c->droitDeDicter()->oublier();
        $this->c->journalAdmin()->noter($this->acteur(), $abonnement['artisan_id'], 'abonnement_paye', $abonnement['numero'], $this->maintenant());
        $courriels = $this->c->courrielsAbonnement();
        $this->c->apresReponse()->ajouter(static fn () => $courriels->envoyerPaiementRecu($abonnement, $abonnement['courriel']));
        Flash::dire($requete, 'info', "Facture {$abonnement['numero']} marquée payée.");
        return new RedirectResponse("/admin/artisans/{$abonnement['artisan_id']}", 303);
    }

    /**
     * « Annuler » (SPEC E3) : en attente ou payé (un remboursement se règle à la main). Déjà annulé : 409.
     *
     * @param array<string, string> $p
     */
    public function abonnementAnnuler(Request $requete, array $p): RedirectResponse
    {
        $abonnement = $this->c->abonnementsEquipe()->parId($this->portee(), Parametres::id($p, 'id')) ?? throw new PageIntrouvable();
        if (!$this->c->abonnementsEquipe()->annuler($this->portee(), $abonnement['id'], $this->acteur(), $this->maintenant())) {
            throw new Conflit('Cet abonnement est déjà annulé.');
        }
        $this->c->droitDeDicter()->oublier();
        $this->c->journalAdmin()->noter($this->acteur(), $abonnement['artisan_id'], 'abonnement_annule', $abonnement['numero'], $this->maintenant());
        Flash::dire($requete, 'info', "Abonnement {$abonnement['numero']} annulé.");
        return new RedirectResponse("/admin/artisans/{$abonnement['artisan_id']}", 303);
    }

    /**
     * « Ouvrir la dictée jusqu'au » (docs/plans/2026-11-23_paiement-payrexx, SPEC D2, D-0043) : passe avant un blocage pour
     * paiement, jusqu'à ce jour compris, 90 jours au plus. Vide : la dérogation est retirée.
     *
     * @param array<string, string> $p
     */
    public function dicteeOuverte(Request $requete, array $p): RedirectResponse
    {
        $id = Parametres::id($p, 'id');
        $compte = $this->c->depotEquipe()->artisan($this->portee(), $id) ?? throw new PageIntrouvable();
        $jour = trim($requete->request->getString('jusqu_au'));
        $aujourdhui = Abonnement::jour($this->maintenant());
        $date = $jour === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $jour, new \DateTimeZone('Europe/Zurich'));
        if ($jour !== '' && ($date === false || $date === null || $date < $aujourdhui || $date > $aujourdhui->modify('+90 days'))) {
            Flash::dire($requete, 'info', "Choisissez un jour entre aujourd'hui et dans 90 jours.");
            return new RedirectResponse("/admin/artisans/$id", 303);
        }
        $this->c->depotPayrexx()->ouvrirDictee($id, $date instanceof \DateTimeImmutable ? $date->format('Y-m-d') : null);
        $this->c->droitDeDicter()->oublier();
        $this->c->journalAdmin()->noter($this->acteur(), $id, 'dictee_ouverte', $date instanceof \DateTimeImmutable ? $date->format('Y-m-d') : 'retirée', $this->maintenant());
        Flash::dire($requete, 'info', $date instanceof \DateTimeImmutable ? "{$compte['entreprise']}{$this->nb()}: dictée ouverte jusqu'au " . Abonnement::dateEnClair($date, $this->maintenant()) . '.' : "{$compte['entreprise']}{$this->nb()}: dérogation retirée.");
        return new RedirectResponse("/admin/artisans/$id", 303);
    }

    /**
     * « Fermer la dictée » (SPEC D2), pour un compte dont Payrexx ne dit rien ; « Rouvrir » la rend à ses règles.
     *
     * @param array<string, string> $p
     */
    public function dicteeFermee(Request $requete, array $p): RedirectResponse
    {
        $id = Parametres::id($p, 'id');
        $compte = $this->c->depotEquipe()->artisan($this->portee(), $id) ?? throw new PageIntrouvable();
        $fermer = $requete->request->getString('fermer') === '1';
        $this->c->depotPayrexx()->fermerDictee($id, $fermer ? $this->maintenant() : null);
        $this->c->droitDeDicter()->oublier();
        $this->c->journalAdmin()->noter($this->acteur(), $id, 'dictee_fermee', $fermer ? 'fermée' : 'rouverte', $this->maintenant());
        Flash::dire($requete, 'info', "{$compte['entreprise']}{$this->nb()}: " . ($fermer ? 'dictée fermée.' : 'dictée rendue à ses règles.'));
        return new RedirectResponse("/admin/artisans/$id", 303);
    }

    /** « Payrexx en panne » (SPEC D2) : allumé, aucun prélèvement refusé ne bloque personne, jusqu'à ce que Xavier l'éteigne. */
    public function payrexxPanne(Request $requete): RedirectResponse
    {
        $allume = $requete->request->getString('allume') === '1';
        $this->c->depotPayrexx()->allumerPanne($allume, $this->maintenant());
        $this->c->droitDeDicter()->oublier();
        $this->c->journalAdmin()->noter($this->acteur(), null, 'payrexx_panne', $allume ? 'allumé' : 'éteint', $this->maintenant());
        Flash::dire($requete, 'info', $allume ? 'Payrexx en panne : personne n\'est bloqué pour paiement.' : 'Payrexx en panne : éteint.');
        return new RedirectResponse('/admin/artisans?type=paiements', 303);
    }

    /**
     * La facture d'un abonnement en PDF, comme l'artisan la reçoit.
     *
     * @param array<string, string> $p
     */
    public function abonnementFacture(array $p): Response
    {
        $abonnement = $this->c->abonnementsEquipe()->parId($this->portee(), Parametres::id($p, 'id')) ?? throw new PageIntrouvable();
        $reglages = $this->c->reglages(new Portee($abonnement['artisan_id']))->lire();
        $reponse = AbonnementControleur::reponsePdf($abonnement['numero'], $this->c->factureAbonnement()->pdf($abonnement, $reglages));
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }

    /**
     * « Rembourser » (registre D-0401) : le prélèvement entier, par l'API de Payrexx (POST Transaction/{id}/refund).
     * L'abonnement ne change pas : l'arrêter, c'est « Annuler » ou l'artisan lui-même.
     *
     * @param array<string, string> $p
     */
    public function paiementRembourser(Request $requete, array $p): RedirectResponse
    {
        $paiement = $this->c->depotPayrexx()->paiementARembourser(Parametres::id($p, 'id')) ?? throw new PageIntrouvable();
        if ($this->c->depotEquipe()->artisan($this->portee(), $paiement['artisan_id']) === null) {
            throw new PageIntrouvable();
        }
        // La route est déjà à l'administrateur seul (Route::ADMIN) ; l'argent se vérifie une seconde fois ici (D-0407).
        if ($this->role() !== Role::Administrateur) {
            throw new PageIntrouvable();
        }
        if ($paiement['rembourse_le'] !== null) {
            throw new Conflit('Ce paiement est déjà remboursé.');
        }
        $retour = new RedirectResponse("/admin/artisans/{$paiement['artisan_id']}", 303);
        $payrexx = $this->c->payrexxSimule() ? null : $this->c->payrexx();
        if (!$this->c->payrexxSimule() && $payrexx === null) {
            Flash::dire($requete, 'info', "Payrexx n'est pas réglé ici.");
            return $retour;
        }
        // Un seul remboursement par paiement, le montant payé et rien de plus : la réservation passe avant l'appel.
        if (!$this->c->depotPayrexx()->reserverRemboursement($paiement['id'], $this->maintenant())) {
            throw new Conflit('Un remboursement de ce paiement est déjà demandé.');
        }
        if ($payrexx !== null) {
            try {
                $payrexx->rembourser($paiement['transaction_id']);
            } catch (\OffreGen\Paiement\PayrexxRefus $e) {
                $this->c->journal()->error("Payrexx : remboursement de {$paiement['numero']} sans succès : " . $e->getMessage());
                if ($e->getCode() === 0) {
                    // Payrexx n'a pas répondu : le remboursement est peut-être parti. La réservation reste, pas de second essai.
                    $this->c->journalAdmin()->noter($this->acteur(), $paiement['artisan_id'], 'paiement_rembourse_incertain', $paiement['numero'], $this->maintenant());
                    Flash::dire($requete, 'info', "Payrexx n'a pas répondu. Vérifiez {$paiement['numero']} dans la console de Payrexx avant tout autre geste.");
                    return $retour;
                }
                $this->c->depotPayrexx()->libererRemboursement($paiement['id']);
                Flash::dire($requete, 'info', "Remboursement refusé par Payrexx\u{00A0}: " . $e->getMessage());
                return $retour;
            }
        }
        if ($this->c->depotPayrexx()->noterRemboursement($paiement['id'], $paiement['montant_centimes'], $this->maintenant())) {
            // Le filleul remboursé ne donne rien à son parrain tant que le mois n'est pas pris (parrainage, SPEC cas 3).
            $this->c->parrainages()->apresRemboursement($paiement['abonnement_id'], $this->maintenant());
            $avis = $this->c->avisAbonnement();
            $this->c->apresReponse()->ajouter(static fn () => $avis->rembourse($paiement['abonnement_id'], $paiement['numero'], $paiement['montant_centimes']));
        }
        $this->c->journalAdmin()->noter($this->acteur(), $paiement['artisan_id'], 'paiement_rembourse', $paiement['numero'], $this->maintenant());
        Flash::dire($requete, 'info', "{$paiement['numero']} remboursé\u{00A0}: " . Abonnement::prix($paiement['montant_centimes']) . '.');
        return $retour;
    }

    /** Le site de test, et lui seul : Payrexx en mode test ou simulé, jamais le préfixe de la production. */
    private function prelevementDeTest(): bool
    {
        return in_array($this->c->parametre('PAYREXX_MODE'), ['test', 'simule'], true) && $this->c->prefixePayrexx() !== 'dicta';
    }

    /**
     * « Prélever maintenant », site de test seulement (registre D-0399) : l'échéance passe à aujourd'hui et le
     * prélèvement part tout de suite, comme la tâche de la nuit. Une échéance ne se prélève qu'une fois.
     *
     * @param array<string, string> $p
     */
    public function abonnementPrelever(Request $requete, array $p): RedirectResponse
    {
        if (!$this->prelevementDeTest()) {
            throw new PageIntrouvable();
        }
        $abonnement = $this->c->abonnementsEquipe()->parId($this->portee(), Parametres::id($p, 'id')) ?? throw new PageIntrouvable();
        $retour = new RedirectResponse("/admin/artisans/{$abonnement['artisan_id']}", 303);
        if (!$this->c->depotPayrexx()->echeanceAujourdhui($abonnement['id'], $this->maintenant())) {
            Flash::dire($requete, 'info', "Rien à prélever\u{00A0}: abonnement sans moyen enregistré, ou pas encore commencé.");
            return $retour;
        }
        $this->c->droitDeDicter()->oublier();
        $bilan = $this->c->prelevementPayrexx()->preleverTout($this->maintenant(), $abonnement['id']);
        $this->c->journalAdmin()->noter($this->acteur(), $abonnement['artisan_id'], 'prelevement_test', $abonnement['numero'], $this->maintenant());
        Flash::dire($requete, 'info', match (true) {
            $bilan['demandes'] > 0 => 'Prélèvement demandé à Payrexx. Rechargez la page dans une minute.',
            $bilan['erreurs'] > 0 => "Prélèvement en erreur\u{00A0}: voir l'alerte reçue.",
            default => "Rien à prélever\u{00A0}: l'échéance d'aujourd'hui l'a déjà été.",
        });
        return $retour;
    }

    private function maintenant(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
    }

    /** @param array<string, string> $p */
    public function artisan(array $p, ?string $erreur = null, int $code = 200): Response
    {
        $compte = $this->c->depotEquipe()->artisan($this->portee(), (int) $p['id']) ?? throw new PageIntrouvable();
        return $this->page('admin/artisan.html.twig', [
            'actif' => 'artisans',
            'titre' => $compte['entreprise'],
            'compte' => $compte,
            'evenements' => $this->c->depotEquipe()->evenements($compte['id']),
            // Le bloc « Abonnement » (parcours d'achat, SPEC E3) : ses gestes et sa facture, à l'administrateur seul.
            'abonnements' => array_map(fn (array $a): array => $a + self::vueAbonnement($a, $this->maintenant())
                + ['suivi' => $a['moyen'] === 'payrexx' ? $this->c->depotPayrexx()->suivi($a['id']) : [],
                   // Les prélèvements confirmés, à rembourser au besoin (registre D-0401).
                   'paiements' => $a['moyen'] === 'payrexx' && $this->role() === Role::Administrateur ? array_map(static fn (array $p): array => $p
                       + ['moyen_clair' => \OffreGen\Http\Controleur\AbonnementControleur::nomDuMoyen($p['marque'], $p['fin_carte'])], $this->c->depotPayrexx()->paiements($a['id'])) : [],
                   // Les essais de prélèvement de l'échéance en cours (D-0415).
                   'essais' => $a['moyen'] === 'payrexx' && $this->role() === Role::Administrateur
                       ? \OffreGen\Paiement\PrelevementPayrexx::essaisEnClair($this->c->depotPayrexx()->essaisDeLEcheance($a['id']), $this->maintenant()) : null],
                $this->c->abonnementsEquipe()->duCompte($this->portee(), $compte['id'])),
            'ajouts' => ArtisansEquipe::ajoutsPossibles($this->role(), $compte),
            'metier' => self::metier($compte),
            'erreur' => $erreur,
            // Comptes Équipe (lot 10) : le titulaire et les personnes de l'entreprise ; la fermeture et sa date d'effacement.
            'personnes' => $this->c->personnes()->deLEntreprise(new \OffreGen\Donnees\Portee($compte['id'])),
            'titulaire_nom' => $this->c->artisans()->nomDuTitulaire($compte['id']),
            'ferme' => $this->fermeture($compte['id']),
            'prelever_test' => $this->prelevementDeTest(),
        ], $code);
    }

    /** @return array{le: string, efface_le: string}|null la fermeture du compte, ou null s'il est ouvert */
    private function fermeture(int $id): ?array
    {
        $fermeLe = $this->c->artisans()->parId($id)['ferme_le'] ?? null;
        if ($fermeLe === null) {
            return null;
        }
        $le = \OffreGen\Donnees\Dates::depuisBase($fermeLe);
        return ['le' => Formats::dateLongue($fermeLe), 'efface_le' => Formats::dateLongue(\OffreGen\Compte\FermetureCompte::effacementLe($le)->format('Y-m-d H:i:s'))];
    }

    /**
     * Fermer un compte à la demande de son titulaire (D-0111) : administrateur seulement.
     *
     * @param array<string, string> $p
     */
    public function fermerCompte(Request $requete, array $p): Response
    {
        $id = $this->compteDeLaPortee($p);
        Flash::dire($requete, 'info', $this->c->fermetureCompte()->fermer($id) ? 'Compte fermé.' : 'Ce compte ne se ferme pas ici.');
        return new RedirectResponse("/admin/artisans/$id", 303);
    }

    /** @param array<string, string> $p */
    public function rouvrirCompte(Request $requete, array $p): Response
    {
        $id = $this->compteDeLaPortee($p);
        Flash::dire($requete, 'info', $this->c->fermetureCompte()->rouvrir($id) ? 'Compte rouvert.' : 'Ce compte était déjà ouvert.');
        return new RedirectResponse("/admin/artisans/$id", 303);
    }

    /**
     * Un membre devient titulaire (D-0362, H1) : administrateur seulement.
     *
     * @param array<string, string> $p
     */
    public function changerDeTitulaire(Request $requete, array $p): Response
    {
        $id = $this->compteDeLaPortee($p);
        $fait = (new \OffreGen\Donnees\DepotFermetures($this->c->base()))->changerDeTitulaire($id, $requete->request->getInt('personne'));
        Flash::dire($requete, 'info', $fait ? 'Nouveau titulaire enregistré. Leurs sessions sont fermées.' : 'Ce changement de titulaire est impossible.');
        return new RedirectResponse("/admin/artisans/$id", 303);
    }

    /** @param array<string, string> $p */
    private function compteDeLaPortee(array $p): int
    {
        $id = (int) $p['id'];
        if ($this->c->depotEquipe()->artisan($this->portee(), $id) === null) {
            throw new PageIntrouvable();
        }
        return $id;
    }

    /** @param array<string, string> $p */
    public function artisanOffres(Request $requete, array $p): Response
    {
        $id = (int) $p['id'];
        // Hors de la portée, le compte n'existe pas : 404 avant tout autre contrôle.
        if ($this->c->depotEquipe()->artisan($this->portee(), $id) === null) {
            throw new PageIntrouvable();
        }
        $ajout = $requete->request->getInt('ajout');
        try {
            $this->c->artisansEquipe()->offrir($this->portee(), $this->role(), $id, $ajout);
        } catch (\InvalidArgumentException $e) {
            return $this->artisan($p, $e->getMessage(), 422);
        }
        Flash::dire($requete, 'info', "$ajout offres ajoutées.");
        return new RedirectResponse("/admin/artisans/$id", 303);
    }

    /** @param array{metier: string, metier_saisi: string, entreprise: string, courriel: string}|null $saisie */
    public function demoNouvelle(?array $saisie = null, ?string $erreur = null, int $code = 200): Response
    {
        // Hors démo d'entraînement, le commercial prépare un compte gratuit (lot 13, R2).
        return $this->page('admin/demo_nouvelle.html.twig', [
            'actif' => 'artisans',
            'titre' => $this->entrainementACreer() ? "Compte d'entraînement" : $this->c->textes()->texte('cg.e.titre'),
            // Les métiers sous leur activité : Bâtiment, Extérieur, Prestations (Compte\Activite, 2026-11-22).
            'groupes' => Activite::grouper(CatalogueFictif::libelles()),
            'saisie' => $saisie ?? ['metier' => '', 'metier_saisi' => '', 'entreprise' => '', 'courriel' => ''],
            'erreur' => $erreur,
            // Le guide du commercial en cours : la démo créée sera sa démo d'entraînement (lot 8).
            'guide' => $this->entrainementACreer(),
        ], $code);
    }

    public function demoCreer(Request $requete): Response
    {
        $saisie = [
            'metier' => $requete->request->getString('metier'),
            'metier_saisi' => trim($requete->request->getString('metier_saisi')),
            'entreprise' => trim($requete->request->getString('entreprise')),
            'courriel' => trim($requete->request->getString('courriel')),
        ];
        // Une démo d'entraînement seulement quand le guide l'attend : le champ posté seul ne suffit pas (revue du 2026-11-22).
        $entrainement = $requete->request->getString('entrainement') === '1' && $this->entrainementACreer();
        try {
            $id = $this->demos()->creer($this->portee(), $this->role(), $saisie['metier'], $saisie['metier_saisi'], $saisie['entreprise'], $saisie['courriel'], $entrainement);
            if ($entrainement) {
                $requete->getSession()->remove(self::ENTRAINEMENT_A_CREER);
            }
        } catch (\OverflowException $e) {
            return $this->demoNouvelle($saisie, $e->getMessage(), 429);
        } catch (\InvalidArgumentException $e) {
            return $this->demoNouvelle($saisie, $e->getMessage(), 422);
        }
        return new RedirectResponse("/admin/artisans/$id/qr", 303);
    }

    /**
     * Le code QR d'une démo : chaque affichage émet un lien neuf, bon une heure et une seule fois.
     *
     * @param array<string, string> $p
     */
    public function demoQr(array $p): Response
    {
        $demo = $this->demo((int) $p['id']);
        $lien = $this->c->liensAcces()->emettreDemo($demo['id'], LiensAcces::DEMO_QR);
        // Un lien d'entrée ouvre une session sur le compte : qui l'a émis se lit au journal (audit du 2026-12-15).
        $this->c->journalAdmin()->noter($this->acteur(), $demo['id'], 'lien_demo', LiensAcces::DEMO_QR, $this->maintenant());
        // Sa démo d'entraînement : « Ouvrir la démo sur cet appareil » est un formulaire POST (le lien en GET n'écrit
        // rien ; revue du 2026-11-22), et le guide y montre son étape 4. Un compte gratuit préparé n'a pas ce bouton : le
        // client le crée sur son téléphone (lot 13, R3 ; G-2).
        $entrainement = ($this->c->depotEquipe()->demo($demo['id'])['entrainement'] ?? 0) === 1;
        return $this->page('admin/demo_prete.html.twig', ['actif' => 'artisans', 'titre' => $demo['entreprise'], 'compte' => $demo, 'metier' => self::metier($demo), 'qr' => QrLien::svg($lien),
            'entrainement' => $entrainement, 'lien_chemin' => (string) parse_url($lien, PHP_URL_PATH), 'guide' => $entrainement && $this->guideEquipe()]);
    }

    /**
     * Le message à envoyer au prospect, avec un lien bon 24 heures et une seule fois.
     *
     * @param array<string, string> $p
     */
    public function demoMessage(array $p): Response
    {
        $demo = $this->demo((int) $p['id']);
        $lien = $this->c->liensAcces()->emettreDemo($demo['id'], LiensAcces::DEMO_MSG);
        $this->c->journalAdmin()->noter($this->acteur(), $demo['id'], 'lien_demo', LiensAcces::DEMO_MSG, $this->maintenant());
        // « première visite » ou « première offre » : le prospect lit ce message, dans les mots de l'activité de son métier.
        $message = self::messageDemo($this->c->nomApplication(), $lien, Activite::duMetier($demo['metier'])->mots()['premiere']);
        return $this->page('admin/demo_message.html.twig', ['actif' => 'artisans', 'titre' => $demo['entreprise'], 'compte' => $demo, 'metier' => self::metier($demo), 'message' => $message]);
    }

    public function equipe(): Response
    {
        return $this->pageEquipe(null);
    }

    public function membreNouveau(): Response
    {
        return $this->formulaireMembre(['nom' => '', 'courriel' => '', 'role' => Role::Commercial->value, 'offres' => Equipe::OFFRES_PAR_DEFAUT], null);
    }

    public function membreCreer(Request $requete): Response
    {
        $saisie = [
            'nom' => trim($requete->request->getString('nom')),
            'courriel' => trim($requete->request->getString('courriel')),
            'role' => $requete->request->getString('role'),
            'offres' => $requete->request->getInt('offres'),
        ];
        try {
            $role = Role::tryFrom($saisie['role']) ?? throw new \InvalidArgumentException('Choisissez un rôle.');
            $resultat = $this->c->equipe()->inviter($this->acteur(), $saisie['nom'], $saisie['courriel'], $role, $saisie['offres']);
        } catch (\InvalidArgumentException $e) {
            return $this->formulaireMembre($saisie, $e->getMessage(), 422);
        }
        $membre = $this->c->depotEquipe()->membre($resultat['id']) ?? throw new \LogicException('Membre créé introuvable.');
        $lien = null;
        if ($resultat['nouveau']) {
            if ($this->c->messagerieReelle()) {
                $courriel = $membre['courriel'];
                $this->c->apresReponse()->ajouter(fn () => $this->c->liensAcces()->envoyerAcces($courriel));
            } else {
                // Ce site n'envoie pas de courriels : le lien se montre ici, une fois, pour être transmis (D6, 2026-11-19).
                $lien = $this->c->liensAcces()->lienDAcces($membre['id']);
            }
        }
        return $this->page('admin/membre_cree.html.twig', ['actif' => 'equipe', 'titre' => $membre['entreprise'], 'membre' => $membre, 'nouveau' => $resultat['nouveau'], 'lien' => $lien]);
    }

    /**
     * La fiche d'un membre. Celle d'un autre administrateur s'ouvre aussi, avec ses seuls gestes de sécurité (second
     * facteur, docs/plans/2026-12-02_second-facteur/PLAN.md, lot 6) ; la sienne, jamais.
     *
     * @param array<string, string> $p
     */
    public function membre(array $p, ?string $erreur = null, int $code = 200): Response
    {
        return $this->pageEquipe($this->membreSecurite((int) $p['id']), $erreur, $code);
    }

    /**
     * « Réinitialiser son second facteur » (SPEC 8 ; Xavier, 2026-12-02, remplace M2 A) : l'administrateur tape son
     * code, une demande part par courriel à la personne ; la remise à zéro se fait quand elle confirme
     * (RemiseSecondFacteur). Membre ou administrateur, même chemin.
     *
     * @param array<string, string> $p
     */
    public function membreSecondFacteur(Request $requete, array $p): Response
    {
        $membre = $this->membreSecurite((int) $p['id']);
        $refus = $this->codeRefuse($requete, $membre, 'remise', 'aucune demande n\'est partie.');
        if ($refus !== null) {
            return $refus;
        }
        $this->c->remiseSecondFacteur()->demander($membre['id'], $this->acteur());
        Flash::dire($requete, 'info', "Demande envoyée à {$membre['courriel']}{$this->nb()}: la remise à zéro se fera quand {$membre['entreprise']} confirmera depuis le courriel, dans l'heure.");
        return new RedirectResponse("/admin/equipe/{$membre['id']}", 303);
    }

    /** @param array<string, string> $p */
    public function membreAppareils(Request $requete, array $p): Response
    {
        $membre = $this->membreSecurite((int) $p['id']);
        $this->c->secondFacteur()->oublierAppareils($membre['id']);
        $this->c->alertesSecondFacteur()->prevenir(AlertesSecondFacteur::APPAREILS, $membre['id'], $this->acteur());
        Flash::dire($requete, 'info', "Appareils de {$membre['entreprise']} oubliés{$this->nb()}: le code sera redemandé partout.");
        return new RedirectResponse("/admin/equipe/{$membre['id']}", 303);
    }

    /**
     * Donner ou retirer le droit administrateur (SPEC 14, demande de Xavier du 19.11) : le geste le plus puissant de
     * l'application, confirmé par un code de l'application retapé, même sur un appareil retenu. Pas de code quand
     * l'interrupteur est coupé ou que l'administrateur est dispensé : le mot de passe seul vaut alors partout.
     *
     * @param array<string, string> $p
     */
    public function membreAdministrateur(Request $requete, array $p): Response
    {
        $membre = $this->membreSecurite((int) $p['id']);
        $droit = match ($requete->request->getString('droit')) {
            'oui' => true,
            'non' => false,
            default => throw new PageIntrouvable(),
        };
        if (($membre['role'] === Role::Administrateur->value) === $droit) {
            // Formulaire périmé ou envoyé deux fois : rien ne change, aucun courriel.
            return new RedirectResponse("/admin/equipe/{$membre['id']}", 303);
        }
        $refus = $this->codeRefuse($requete, $membre, 'droit', "le droit administrateur n'a pas changé.");
        if ($refus !== null) {
            return $refus;
        }
        $this->c->artisans()->changerAdministrateur($membre['id'], $droit);
        $this->c->alertesSecondFacteur()->prevenir($droit ? AlertesSecondFacteur::ADMIN_DONNE : AlertesSecondFacteur::ADMIN_RETIRE, $membre['id'], $this->acteur());
        Flash::dire($requete, 'info', $droit ? "{$membre['entreprise']} est administrateur." : "{$membre['entreprise']} n'est plus administrateur.");
        // Sans rôle d'équipe, le compte retiré n'est plus dans l'équipe : sa fiche n'existe plus.
        $encore = $this->c->depotEquipe()->membre($membre['id']) !== null;
        return new RedirectResponse($encore ? "/admin/equipe/{$membre['id']}" : '/admin/equipe', 303);
    }

    /** « Enregistrer » sur la fiche d'un membre : son rôle et les offres de son espace artisan.
     *
     * @param array<string, string> $p
     */
    public function membreEnregistrer(Request $requete, array $p): Response
    {
        $membre = $this->membreModifiable((int) $p['id']);
        $role = Role::tryFrom($requete->request->getString('role'));
        if ($role === null || $role === Role::Administrateur) {
            throw new PageIntrouvable();
        }
        $brut = trim($requete->request->getString('offres'));
        // Un nombre illisible vaut zéro : il sort des bornes et se refuse comme les autres.
        $offres = $brut === '' ? null : (preg_match('/^\d{1,4}$/', $brut) === 1 ? (int) $brut : 0);
        try {
            $this->c->equipe()->modifier($this->acteur(), $membre['id'], $role, $offres);
        } catch (\InvalidArgumentException $e) {
            return $this->membre($p, $e->getMessage(), 422);
        } catch (\DomainException) {
            throw new PageIntrouvable();
        }
        Flash::dire($requete, 'info', 'Enregistré.');
        return new RedirectResponse("/admin/equipe/{$membre['id']}", 303);
    }

    /**
     * « Renvoyer un lien d'accès » : par courriel si le site en envoie, sinon affiché une fois pour être transmis (D6).
     *
     * @param array<string, string> $p
     */
    public function membreAcces(Request $requete, array $p): Response
    {
        $membre = $this->membreModifiable((int) $p['id']);
        $this->c->equipe()->noterAccesRenvoye($this->acteur(), $membre['id']);
        if ($this->c->messagerieReelle()) {
            $courriel = $membre['courriel'];
            $this->c->apresReponse()->ajouter(fn () => $this->c->liensAcces()->envoyerAcces($courriel));
            Flash::dire($requete, 'info', "Lien d'accès envoyé à $courriel.");
            return new RedirectResponse("/admin/equipe/{$membre['id']}", 303);
        }
        return $this->page('admin/membre_cree.html.twig', ['actif' => 'equipe', 'titre' => $membre['entreprise'], 'membre' => $membre, 'nouveau' => true, 'lien' => $this->c->liensAcces()->lienDAcces($membre['id'])]);
    }

    /** @param array<string, string> $p */
    public function membreRole(Request $requete, array $p): Response
    {
        $membre = $this->membreModifiable((int) $p['id']);
        $voulu = $requete->request->getString('role');
        $role = $voulu === '' ? null : (Role::tryFrom($voulu) ?? throw new PageIntrouvable());
        try {
            $this->c->equipe()->changerRole($this->acteur(), $membre['id'], $role);
        } catch (\InvalidArgumentException) {
            throw new PageIntrouvable();
        }
        Flash::dire($requete, 'info', $role === null
            ? "{$membre['entreprise']} ne fait plus partie de l'équipe."
            : "{$membre['entreprise']} : {$role->libelle()}.");
        return new RedirectResponse('/admin/equipe', 303);
    }

    /**
     * Un membre dont l'administrateur voit la fiche de sécurité : tout autre membre, administrateur compris ; jamais
     * lui-même (il resterait peut-être sans administrateur, ou bloqué hors de son compte).
     *
     * @return Membre
     */
    private function membreSecurite(int $id): array
    {
        $membre = $this->c->depotEquipe()->membre($id);
        if ($membre === null || $id === $this->acteur()) {
            throw new PageIntrouvable();
        }
        return $membre;
    }

    /**
     * Le code est-il redemandé pour un geste fort (codeRefuse()) ? Non si l'interrupteur est coupé ou l'administrateur
     * dispensé. Sans clé installée, il l'est quand même, et rien ne passe (revue du 2026-12-02).
     */
    private function codeExige(): bool
    {
        $sf = $this->c->secondFacteur();
        return $sf->interrupteurAllume() && !$sf->dispense($this->acteur());
    }

    /**
     * Le code de l'application retapé pour un geste fort sur le compte d'un autre (droit administrateur, remise à zéro),
     * même sur un appareil retenu. Null : le code est bon, ou n'est pas exigé (codeExige()) ; sinon la fiche, panneau
     * ouvert, avec l'erreur.
     *
     * @param Membre $membre
     * @param 'droit'|'remise' $panneau
     */
    private function codeRefuse(Request $requete, array $membre, string $panneau, string $rienNAChange): ?Response
    {
        if (!$this->codeExige()) {
            return null;
        }
        $moi = $this->acteur();
        $sf = $this->c->secondFacteur();
        $code = $requete->request->getString('code');
        $resultat = $this->c->authentification()->essayerCode($requete, $moi, static fn (): bool => $sf->verifierCode($moi, $code));
        if ($resultat === ResultatConnexion::TropDEssais) {
            return $this->pageEquipe($membre, $this->c->authentification()->messageBlocage($moi), 429, $panneau);
        }
        if ($resultat !== ResultatConnexion::Reussie) {
            return $this->pageEquipe($membre, "Code incorrect{$this->nb()}: $rienNAChange", 422, $panneau);
        }
        return null;
    }

    private function nb(): string
    {
        return "\u{00A0}";
    }

    /**
     * Un membre que l'administrateur peut modifier : ni lui-même, ni un autre administrateur.
     *
     * @return Membre
     */
    private function membreModifiable(int $id): array
    {
        $membre = $this->c->depotEquipe()->membre($id);
        if ($membre === null || $membre['role'] === Role::Administrateur->value || $id === $this->acteur()) {
            throw new PageIntrouvable();
        }
        return $membre;
    }

    /** @param array{nom: string, courriel: string, role: string, offres: int} $saisie */
    private function formulaireMembre(array $saisie, ?string $erreur, int $code = 200): Response
    {
        return $this->page('admin/membre_nouveau.html.twig', ['actif' => 'equipe', 'titre' => 'Nouveau membre', 'saisie' => $saisie, 'erreur' => $erreur], $code);
    }

    /**
     * La liste de l'équipe, avec la fiche d'un membre quand il y en a un (à côté sur PC, sur son écran au téléphone).
     *
     * @param Membre|null $membre
     * @param 'droit'|'remise'|null $panneau le panneau à ouvrir après un code refusé
     */
    private function pageEquipe(?array $membre, ?string $erreur = null, int $code = 200, ?string $panneau = null): Response
    {
        return $this->page('admin/equipe.html.twig', [
            'actif' => 'equipe',
            'titre' => $membre['entreprise'] ?? 'Équipe',
            'membres' => $this->c->depotEquipe()->membres(),
            'membre' => $membre,
            'moi' => $this->acteur(),
            'erreur' => $erreur,
            'securite' => $membre === null ? null : [
                'resume' => $this->c->secondFacteur()->resume($membre['id']),
                'appareils' => count($this->c->secondFacteur()->appareils($membre['id'])),
                'code_exige' => $this->codeExige(),
                'panneau_droit' => $panneau === 'droit',
                'panneau_remise' => $panneau === 'remise',
                'remise_jusqua' => $this->c->remiseSecondFacteur()->enAttente($membre['id']),
            ],
        ], $code);
    }

    /** Le mois en toutes lettres, au calendrier de Zurich : « Novembre ». */
    private static function mois(\DateTimeInterface $date): string
    {
        return mb_convert_case(self::enMots($date, 'LLLL'), MB_CASE_TITLE);
    }

    /** Une date en français, au calendrier de Zurich, selon un motif ICU (« LLLL », « EEEE d MMMM »). */
    private static function enMots(\DateTimeInterface $date, string $motif): string
    {
        return (string) (new \IntlDateFormatter('fr_CH', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'Europe/Zurich', null, $motif))->format($date);
    }

    /** @param array<string, mixed> $vars */
    private function page(string $gabarit, array $vars, int $code = 200): Response
    {
        // Le nombre de demandes d'appel en attente, sur l'onglet du suivi ou du tableau (S1).
        $vars += ['role' => $this->role(), 'appels_en_attente' => $this->c->depotAppels()->nombreARappeler($this->portee())];
        // « Les prix ont évolué » (Xavier, 2026-12-07) : une fois, à la première page après un changement de prix, aux
        // commerciaux seulement (D-0064, 2026-12-07 : ceux qui annoncent les prix aux clients).
        $prix = FormulesControleur::prixAnnonces();
        $avant = $vars['role'] === Role::Commercial ? $this->c->depotEquipe()->prixChanges($this->acteur(), $prix) : null;
        $vars += ['prix_changes' => $avant === null ? null : ['avant' => $avant, 'apres' => $prix]];
        $reponse = new Response($this->c->twig()->render($gabarit, $vars), $code);
        // Des comptes, des liens d'accès, des numéros de téléphone : rien ne reste dans le cache du navigateur.
        $reponse->headers->set('Cache-Control', 'no-store');
        return $reponse;
    }

    /**
     * Une démo de la portée ; tout autre compte n'a ni code ni lien de démo.
     *
     * @return Compte
     */
    private function demo(int $id): array
    {
        $compte = $this->c->depotEquipe()->artisan($this->portee(), $id);
        // Une démonstration partagée (sans date de fin) ne s'ouvre pas par un lien : son mot de passe circule déjà.
        if ($compte === null || $compte['demo'] !== 1 || $compte['demo_fin'] === null) {
            throw new PageIntrouvable();
        }
        // Audit du 2026-12-15 : le compte d'un visiteur de la page de vente porte une date de fin de démo, et un membre
        // pouvait s'émettre un lien pour y entrer, lire l'offre dictée et prendre le compte. Son seul lien part par
        // courriel, à l'adresse que le visiteur a donnée (EssaisSite::lienDuCompte).
        if ($compte['visiteur'] === 1) {
            throw new PageIntrouvable();
        }
        return $compte;
    }

    /**
     * Le métier d'un compte, tel qu'on le lit : le texte tapé pour « Autre métier », sinon le libellé de la liste.
     *
     * @param array{metier: string|null, metier_saisi: string|null} $compte
     */
    public static function metier(array $compte): ?string
    {
        if ($compte['metier_saisi'] !== null) {
            return $compte['metier_saisi'];
        }
        return $compte['metier'] === null || $compte['metier'] === 'autre' ? null : (CatalogueFictif::libelles()[$compte['metier']] ?? $compte['metier']);
    }

    /** Sans passer par le conteneur, qu'une autre session modifie en ce moment (2026-11-20). */
    private function demos(): Demos
    {
        return new Demos($this->c->base(), $this->c->comptes(), $this->c->artisans(), $this->c->depotEquipe(), $this->c->journalAdmin(), $this->c->horloge());
    }

    /** Le commercial n'atteint que les artisans qu'il a créés ; le modérateur et l'administrateur, tous. */
    private function portee(): PorteeEquipe
    {
        return new PorteeEquipe($this->acteur(), $this->role() !== Role::Commercial);
    }

    private function role(): Role
    {
        return $this->c->garde()->roleCourant() ?? throw new \LogicException("Route d'administration sans rôle.");
    }

    private function acteur(): int
    {
        return $this->c->garde()->artisanCourant() ?? throw new \LogicException("Route d'administration sans compte.");
    }
}
