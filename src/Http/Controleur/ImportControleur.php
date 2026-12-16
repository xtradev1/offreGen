<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Audio\AudioRefuse;
use OffreGen\Audio\AudioValide;
use OffreGen\Audio\DureeAudio;
use OffreGen\Audio\TrancheRefusee;
use OffreGen\Audio\TranchesEnCours;
use OffreGen\Audio\Uuid;
use OffreGen\Audio\ValidateurAudio;
use OffreGen\Compte\Demos;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Systeme\Chronometre;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ImportControleur
{
    /** Temps laissé à une autre dictée du même compte pour finir de s'écrire, avant de rendre « Réessayez ». */
    private const PATIENCE_TOUR_SECONDES = 3;

    /** Le refus d'une démo finie, repris par la feuille de dictée (_nouvelle_offre.html.twig, data-epuise). */
    public const DEMO_TERMINEE = "Votre démo est terminée. Pour dicter ou importer de nouveau, passez à l'essai.";

    /** Le navigateur s'arrête pile à la limite ; le fichier qu'il produit peut la dépasser d'une fraction de seconde. */

    /** Suites d'une dictée continuée, en plus du début : quatre coupures rattrapées, c'est déjà beaucoup. */
    public const SUITES_MAX = 4;

    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * L'écran « Nouvelle offre » est retiré (D-0290) : la dictée et l'import s'ouvrent sur place, dans la fenêtre du
     * menu. L'adresse mène aux offres.
     */
    public function afficher(Request $requete): Response
    {
        return new RedirectResponse('/', 303);
    }

    public function envoyer(Request $requete): Response
    {
        $portee = new Portee($requete->attributes->getInt('_artisan'));
        $enregistrements = $this->c->enregistrements($portee);

        // Une dictée déjà reçue (réponse du premier envoi perdue en route) : renvoyée à son enregistrement, avant
        // les plafonds, qui la compteraient deux fois (revue du 2026-11-18, dictée à l'abri).
        $cle = $requete->request->getString('cle');
        $cle = preg_match(TranchesEnCours::FORMAT_CLE, $cle) === 1 ? $cle : null;
        $deja = $cle === null ? null : $enregistrements->uuidParCle($cle);
        if ($deja !== null) {
            return new RedirectResponse('/enregistrements/' . $deja, 303);
        }
        $refus = $this->refusDuCompte($portee);
        if ($refus !== null) {
            return $this->page(...$refus);
        }

        // Envoi pendant la dictée (PLAN-C du chantier envoi-reseau-faible) : les tranches sont déjà sur le serveur, la
        // dictée naît ici, après « Terminer » et la réception de toutes ses tranches (règle C7 de Xavier).
        $progressif = $requete->request->getString('progressif') === '1';
        if ($progressif) {
            $total = self::entier($requete->request->getString('tranches'), 1, TranchesEnCours::PAR_DICTEE);
            $debuts = self::entiers($requete->request->getString('parties'), self::SUITES_MAX + 1);
            if ($cle === null || $total === null || $debuts === null) {
                return $this->page("L'envoi a été interrompu. Réessayez.", 422);
            }
            $tranches = $this->c->tranchesEnCours();
            try {
                $parties = array_map(static fn (string $chemin): File => new File($chemin), $tranches->assembler($portee->artisanId, $cle, $total, $debuts));
            } catch (TrancheRefusee $e) {
                // Le téléphone envoie alors le fichier entier ; les tranches restent jusqu'à la purge.
                return $this->page($e->getMessage(), $e->getCode());
            }
            $nom = $requete->request->getString('nom');
            $nomOrigine = preg_match('/^[\w .()-]{1,100}$/u', $nom) === 1 ? $nom : 'dictee';
            $debit = self::entier($requete->request->getString('debit_ko_s'), 1, 65535);
            $oublier = static fn () => $tranches->oublier($portee->artisanId, $cle);
        } else {
            $fichier = $requete->files->get('audio');
            if (!$fichier instanceof UploadedFile) {
                return $this->page('Choisissez un fichier audio.', 422);
            }
            // Une dictée continuée « à la suite » (recette AB-1, Xavier, 2026-11-24) : la suite arrive en fichiers à part,
            // dans le même envoi. Toutes les parties sont contrôlées avant d'en ranger une seule.
            $suites = $requete->files->has('suite') ? $requete->files->get('suite') : [];
            if (!is_array($suites) || !array_is_list($suites) || array_filter($suites, static fn (mixed $f): bool => !$f instanceof UploadedFile) !== []) {
                return $this->page("L'envoi a été interrompu. Réessayez.", 422);
            }
            if (count($suites) > self::SUITES_MAX) {
                return $this->page('Une dictée compte ' . (self::SUITES_MAX + 1) . ' parties au plus.', 422);
            }
            /** @var list<UploadedFile> $parties */
            $parties = [$fichier, ...$suites];
            $nomOrigine = $fichier->getClientOriginalName();
            $debit = null;
            // Le fichier entier après un repli (revue C, I4) : les tranches déjà reçues sous cette clé ne servent plus.
            $oublier = function () use ($portee, $cle): void {
                if ($cle !== null) {
                    $this->c->tranchesEnCours()->oublier($portee->artisanId, $cle);
                }
            };
        }
        $validateur = $this->c->validateurAudio();
        try {
            $audios = array_map(static fn (File $f): AudioValide => $f instanceof UploadedFile ? $validateur->valider($f) : $validateur->validerFichier($f), $parties);
        } catch (AudioRefuse $e) {
            $oublier();
            return $this->page($e->getMessage(), 422);
        }
        // Règle de Xavier (2026-11-12) : moins de 5 secondes, rien n'est gardé. Durée illisible : accepté.
        // Une dictée en parties se compte entière.
        $minimum = (int) $this->c->parametre('DUREE_MIN_SECONDES', '5');
        $duree = 0.0;
        foreach ($parties as $partie) {
            $s = $this->c->dureeAudio()->secondes($partie->getPathname());
            $duree = $s === null || $duree === null ? null : $duree + $s;
        }
        if ($duree === null) {
            $this->c->journal()->warning('offreGen, import : durée illisible par ffprobe, minimum non vérifié.');
        } elseif ($duree < $minimum) {
            $oublier();
            return $this->page("Enregistrement non pris en compte : $minimum secondes au minimum.", 422);
        } elseif ($duree > $this->c->dureeMaxSecondes() + DureeAudio::TOLERANCE_SECONDES) {
            $oublier();
            return $this->page('Enregistrement trop long : ' . self::enClair($this->c->dureeMaxSecondes()) . ' au maximum.', 422);
        }

        $uuid = Uuid::v4();
        $stockage = $this->c->stockageAudio();
        $ranges = [];
        try {
            foreach ($audios as $i => $audio) {
                $ranges[] = $stockage->ranger($portee->artisanId, $uuid, $audio, $i + 1);
            }
            $taille = array_sum(array_map(static fn (AudioValide $a): int => $a->taille, $audios));
            // Sous-chantier 31 : navigateur, origine et durée (mesurée ici quand ffprobe tourne, sinon celle du téléphone).
            $dureeMs = $duree !== null ? (int) round($duree * 1000) : self::entier($requete->request->getString('duree_ms'), 1, 2 * 3600 * 1000);
            $origine = in_array($requete->request->getString('origine'), ['micro', 'fichier'], true) ? $requete->request->getString('origine') : null;
            // Audit du 2026-12-15 : le plafond se lisait en tête d'envoi et la dictée s'écrivait ici, sans verrou entre les
            // deux. Plusieurs sessions du même compte passaient ensemble sous le plafond. Le droit se relit ici, la ligne
            // tour du compte tenu : une dictée à la fois se compte et s'écrit.
            $id = null;
            if ($this->c->artisans()->prendreTour($portee->artisanId, self::PATIENCE_TOUR_SECONDES)) {
                try {
                    $this->c->droitDeDicter()->oublier();
                    if ($this->refusDuCompte($portee) === null) {
                        $id = $enregistrements->creer($uuid, $nomOrigine, $audios[0]->mime, $taille, $ranges[0], $this->c->horloge()->now(), $cle,
                            array_slice($ranges, 1), $requete->headers->get('User-Agent'), $origine, $dureeMs, $debit, $this->c->garde()->personneCourante());
                    }
                } finally {
                    $this->c->artisans()->rendreTour($portee->artisanId);
                }
            }
        } catch (\Throwable $e) {
            // Sans ligne en base, les fichiers ne seraient jamais traités ni purgés.
            foreach ($ranges as $relatif) {
                $stockage->supprimer($relatif);
            }
            throw $e;
        }
        if ($id === null) {
            // Une autre dictée du compte a pris la dernière place entre-temps, ou tient encore son tour : rien n'est gardé.
            foreach ($ranges as $relatif) {
                $stockage->supprimer($relatif);
            }
            $oublier();
            return $this->page(...($this->refusDuCompte($portee) ?? ["L'envoi a été interrompu. Réessayez.", 422]));
        }
        $oublier();

        $this->c->programmerTraitement($uuid);
        $this->noterReception($requete, $id);
        self::avertirAuPlafond($this->c, $portee->artisanId);
        return new RedirectResponse('/enregistrements/' . $uuid, 303);
    }

    /**
     * Un paquet de tranches envoyé pendant qu'on parle (PLAN-C du chantier envoi-reseau-faible). Rien n'est créé ni
     * transcrit : la dictée n'existe qu'au « Terminer » (envoyer() avec progressif=1). Réponse en JSON : le nombre de
     * tranches reçues d'affilée, que le téléphone compare à ce qu'il a enregistré.
     *
     * @param array<string, string> $p
     */
    public function recevoirTranches(Request $requete, array $p): Response
    {
        $portee = new Portee($requete->attributes->getInt('_artisan'));
        $refus = $this->refusDuCompte($portee);
        if ($refus !== null) {
            return new JsonResponse(['erreur' => $refus[0]], $refus[1]);
        }
        $debut = self::entier($requete->request->getString('debut'), 0, TranchesEnCours::PAR_DICTEE);
        // Une valeur de plus que le plafond : TranchesEnCours répond alors 413, pas 422.
        $tailles = self::entiers($requete->request->getString('tailles'), TranchesEnCours::PAR_PAQUET + 1);
        $paquet = $requete->files->get('paquet');
        if ($debut === null || $tailles === null || !$paquet instanceof UploadedFile || !$paquet->isValid()) {
            return new JsonResponse(['erreur' => 'Paquet mal formé.'], 422);
        }
        try {
            return new JsonResponse(['recues' => $this->c->tranchesEnCours()->recevoir($portee->artisanId, $p['cle'] ?? '', $debut, $tailles, $paquet->getPathname())]);
        } catch (TrancheRefusee $e) {
            return new JsonResponse(['erreur' => $e->getMessage()], $e->getCode());
        }
    }

    /**
     * Ce qui empêche le compte de dicter, avant tout fichier : démo finie (chantier onboarding, lot 2 : 410, le message
     * que la feuille de dictée affiche), plafond du jour d'une démo, puis le droit de dicter (essai épuisé, compte
     * gratuit sans abonnement actif, quota du mois).
     *
     * @return array{string, int}|null le message et le code HTTP
     */
    private function refusDuCompte(Portee $portee): ?array
    {
        $artisan = $this->c->artisans()->parId($portee->artisanId);
        if ($artisan !== null && $artisan['demo'] === 1 && Demos::terminee($artisan['demo_fin'], $this->c->horloge()->now())) {
            return [self::DEMO_TERMINEE, 410];
        }
        if ($artisan !== null && $artisan['demo'] === 1 && $artisan['plafond_jour'] !== null
            && $this->c->enregistrements($portee)->recusDepuis($this->debutDuJour()) >= $artisan['plafond_jour']) {
            return ["Ce compte de démonstration a atteint ses {$artisan['plafond_jour']} imports du jour. Réessayez demain.", 429];
        }
        // Plafond gratuit, abonnement en retard ou terminé, quota du mois (parcours d'achat, Compte\DroitDeDicter).
        $droit = $this->c->droitDeDicter()->pour($portee->artisanId);
        return $droit['ouvert'] ? null : [(string) $droit['refus'], 429];
    }

    /**
     * La dictée qui épuise les offres d'un compte gratuit non abonné, reçue ou relancée après un échec
     * (RangementControleur::reessayer, revue du 6 décembre, correction 11) : un avis part à Xavier, une seule fois, après
     * la réponse (parcours d'achat, SPEC E2). Jamais bloquant pour la dictée, déjà rangée.
     */
    public static function avertirAuPlafond(Conteneur $c, int $artisanId): void
    {
        // La dictée vient de compter : le droit lu avant elle ne vaut plus.
        $c->droitDeDicter()->oublier();
        try {
            $compte = $c->avisPlafond()->noter($artisanId);
        } catch (\Throwable $e) {
            $c->journal()->warning('offreGen, avis du plafond gratuit : ' . $e::class);
            return;
        }
        if ($compte === null) {
            return;
        }
        $metier = AdminControleur::metier($compte);
        $courriels = $c->courrielsAbonnement();
        $offres = (int) $compte['offres_max'];
        $c->apresReponse()->ajouter(static fn () => $courriels->avertirPlafond($compte['id'], $compte['entreprise'], $compte['courriel'], $metier, $offres));
    }

    /**
     * « 0,412,980 » : une liste d'entiers séparés par des virgules, $max valeurs au plus, ou null.
     *
     * @return list<int>|null
     */
    public static function entiers(string $texte, int $max): ?array
    {
        if (preg_match('/^\d{1,9}(,\d{1,9})*$/', $texte) !== 1 || substr_count($texte, ',') >= $max) {
            return null;
        }
        return array_map('intval', explode(',', $texte));
    }

    /**
     * Les étapes « transfert » et « réception » du chronomètre. Transfert : de l'arrivée de la requête (REQUEST_TIME_FLOAT)
     * au début du script (OFFREGEN_DEBUT_SCRIPT, public/index.php), le temps que le fichier arrive. Réception : du début
     * du script à la réponse. Sans heure de début du script, une seule réception, de l'arrivée à la réponse, comme avant
     * le chantier envoi-reseau-faible. Durées de l'horloge du processus, heures de l'horloge de l'application. Jamais
     * bloquant pour l'import.
     */
    private function noterReception(Request $requete, int $enregistrementId): void
    {
        try {
            $maintenant = microtime(true);
            $arrivee = $requete->server->get('REQUEST_TIME_FLOAT');
            $debutScript = $requete->server->get('OFFREGEN_DEBUT_SCRIPT');
            $fin = $this->c->horloge()->now();
            $etapes = $this->c->etapes();
            if (is_float($arrivee) && is_float($debutScript) && $debutScript >= $arrivee && $debutScript <= $maintenant) {
                $transfert = (int) round(($debutScript - $arrivee) * 1000);
                $reception = (int) round(($maintenant - $debutScript) * 1000);
                $debutReception = $fin->modify("-$reception milliseconds");
                $etapes->ajouter($enregistrementId, null, 1, 'transfert', Chronometre::WEB, $debutReception->modify("-$transfert milliseconds"), $debutReception);
                $etapes->ajouter($enregistrementId, null, 1, 'reception', Chronometre::WEB, $debutReception, $fin);
                return;
            }
            $ms = is_float($arrivee) ? max(0, (int) round(($maintenant - $arrivee) * 1000)) : 0;
            $etapes->ajouter($enregistrementId, null, 1, 'reception', Chronometre::WEB, $fin->modify("-$ms milliseconds"), $fin);
        } catch (\Throwable $e) {
            $this->c->journal()->warning('offreGen, chronomètre de la réception : ' . $e::class);
        }
    }

    /** Un entier de texte entre deux bornes, ou null. */
    public static function entier(string $texte, int $min, int $max): ?int
    {
        if (preg_match('/^\d{1,10}$/', $texte) !== 1) {
            return null;
        }
        $n = (int) $texte;
        return $n >= $min && $n <= $max ? $n : null;
    }

    /** 3600 : « 1 heure » ; 1800 : « 30 minutes » ; 5 : « 5 secondes ». */
    public static function enClair(int $secondes): string
    {
        [$n, $unite] = match (true) {
            $secondes % 3600 === 0 => [intdiv($secondes, 3600), 'heure'],
            $secondes % 60 === 0 => [intdiv($secondes, 60), 'minute'],
            default => [$secondes, 'seconde'],
        };
        return $n . ' ' . $unite . ($n > 1 ? 's' : '');
    }

    /** Minuit à Zurich, exprimé en UTC : le plafond démo se compte par jour suisse. */
    private function debutDuJour(): \DateTimeImmutable
    {
        return $this->c->horloge()->now()
            ->setTimezone(new \DateTimeZone('Europe/Zurich'))
            ->setTime(0, 0)
            ->setTimezone(new \DateTimeZone('UTC'));
    }

    /** Un envoi refusé : son message, lu par app.js (.alerte) ; sans JavaScript, il s'affiche seul. */
    private function page(string $erreur, int $code): Response
    {
        return new Response($this->c->twig()->render('import.html.twig', [
            'erreur' => $erreur,
        ]), $code);
    }
}
