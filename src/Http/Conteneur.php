<?php

declare(strict_types=1);

namespace OffreGen\Http;

use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use OffreGen\Adresse\Adresse;
use OffreGen\Adresse\RegistreAdresses;
use OffreGen\Adresse\RegistreFactice;
use OffreGen\Adresse\RegistreSwisstopo;
use OffreGen\Affiche\Affiches;
use OffreGen\Affiche\Parcours;
use OffreGen\Affiche\PdfAffiches;
use OffreGen\Audio\DureeAudio;
use OffreGen\Compte\Abonnement;
use OffreGen\Compte\AvisPlafond;
use OffreGen\Compte\CourrielsAbonnement;
use OffreGen\Donnees\DepotAbonnementsEquipe;
use OffreGen\Compte\DroitDeDicter;
use OffreGen\Compte\FactureAbonnement;
use OffreGen\Compte\PlafondEssai;
use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Compte\TraitementLogo;
use OffreGen\Audio\PreparationAudio;
use OffreGen\Audio\Purge;
use OffreGen\Audio\StockageAudio;
use OffreGen\Audio\Rejeu;
use OffreGen\Audio\Traiteur;
use OffreGen\Audio\Transcripteur;
use OffreGen\Audio\TranchesEnCours;
use OffreGen\Audio\TranscripteurApi;
use OffreGen\Audio\TranscripteurFactice;
use OffreGen\Audio\ValidateurAudio;
use OffreGen\Compte\Activite;
use OffreGen\Compte\Authentification;
use OffreGen\Compte\Collegues;
use OffreGen\Compte\AlertesSecondFacteur;
use OffreGen\Compte\Coffre;
use OffreGen\Compte\Comptes;
use OffreGen\Compte\RemiseSecondFacteur;
use OffreGen\Compte\SecondFacteur;
use OffreGen\Donnees\DepotSecondFacteur;
use OffreGen\Compte\CompteGratuit;
use OffreGen\Compte\DemandesAppel;
use OffreGen\Compte\ContactSite;
use OffreGen\Compte\EssaisSite;
use OffreGen\Donnees\DepotContactSite;
use OffreGen\Donnees\DepotEssaisSite;
use OffreGen\Compte\Demos;
use OffreGen\Compte\MoisGratuit;
use OffreGen\Compte\SuppressionDemos;
use OffreGen\Donnees\DepotAffiches;
use OffreGen\Donnees\DepotAppels;
use OffreGen\Compte\LiensAcces;
use OffreGen\Donnees\DepotLiensAcces;
use OffreGen\Donnees\Base;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotPersonnes;
use OffreGen\Donnees\DepotClients;
use OffreGen\Donnees\DepotFactures;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\DepotEnvois;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotSuiviOffres;
use OffreGen\Donnees\DepotVersions;
use OffreGen\Donnees\DepotParcours;
use OffreGen\Donnees\DepotProduits;
use OffreGen\Donnees\DepotReglages;
use OffreGen\Donnees\FabriqueConnexion;
use OffreGen\Donnees\DepotEtapes;
use OffreGen\Donnees\FileTraitement;
use OffreGen\Donnees\JournalConnexions;
use OffreGen\Donnees\Portee;
use OffreGen\Offre\DocumentPdf;
use OffreGen\Offre\PdfGarde;
use OffreGen\Offre\Extracteur;
use OffreGen\Offre\ExtracteurApi;
use OffreGen\Offre\ExtracteurFactice;
use OffreGen\Catalogue\Comparateur;
use OffreGen\Catalogue\ComparateurApi;
use OffreGen\Catalogue\ComparateurFactice;
use OffreGen\Catalogue\Lecteur;
use OffreGen\Catalogue\LecteurApi;
use OffreGen\Catalogue\LecteurFactice;
use OffreGen\Donnees\DepotImports;
use OffreGen\Systeme\Chronometre;
use OffreGen\Systeme\Messagerie;
use OffreGen\Systeme\Alertes;
use OffreGen\Systeme\GestionnaireAlertes;
use OffreGen\Systeme\MessagerieFichier;
use OffreGen\Systeme\MessagerieRedirigee;
use OffreGen\Systeme\MessagerieSmtp;
use Symfony\Component\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\NativeFileSessionHandler;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;
use Symfony\Component\HttpFoundation\Session\Storage\SessionStorageInterface;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;
use OffreGen\Compte\ArtisansEquipe;
use OffreGen\Compte\Equipe;
use OffreGen\Compte\Role;
use OffreGen\Donnees\DepotEquipe;
use OffreGen\Compte\Prospects;
use OffreGen\Donnees\DepotProspects;
use OffreGen\Donnees\JournalAdmin;

/**
 * Fabrique les services de l'application, chacun une seule fois et seulement s'il sert.
 */
final class Conteneur
{
    /** @var array<string, object> */
    private array $services = [];

    /** @param array<string, string> $env */
    public function __construct(
        private readonly string $racine,
        private readonly array $env,
        private readonly ?ClockInterface $horlogeImposee = null,
        private readonly ?\PDO $pdoImpose = null,
    ) {
    }

    public static function depuisEnvironnement(string $racine): self
    {
        return new self($racine, self::lireEnvironnement($racine));
    }

    /**
     * Les réglages : le .env, puis les variables posées par le système ou le serveur web, qui l'emportent.
     * Le PHP d'Ubuntu (variables_order = "GPCS") ne met jamais les variables du système dans $_ENV :
     * constaté le 2026-11-07, elles ne sont que dans getenv() sous php -S, dans getenv() et $_SERVER en
     * ligne de commande. Les clés HTTP_* de $_SERVER viennent du client et ne sont jamais lues.
     *
     * @return array<string, string>
     */
    public static function lireEnvironnement(string $racine): array
    {
        if (is_file($racine . '/.env')) {
            // Audit du 2026-12-15 : sans ligne APP_ENV, le fichier donnait « dev » et le repli « prod » d'environnement()
            // ne servait jamais. Un poste de développement écrit APP_ENV=dev (.env.example).
            (new Dotenv())->usePutenv(false)->bootEnv($racine . '/.env', 'prod');
        }
        $env = [];
        // getenv() en dernier : Dotenv écrit les valeurs du .env dans $_ENV et $_SERVER sans voir les variables
        // que php -S ne met que dans getenv() ; lues avant, elles perdaient contre le fichier (2026-11-12).
        foreach ([$_ENV, $_SERVER, getenv()] as $source) {
            foreach ($source as $cle => $valeur) {
                $cle = (string) $cle;
                if (is_string($valeur) && !str_starts_with($cle, 'HTTP_')) {
                    $env[$cle] = $valeur;
                }
            }
        }
        return $env;
    }

    /**
     * Réglages des migrations : ceux du site, plus .env.structure, où vit sur les serveurs le mot de passe de
     * l'utilisateur de structure. Le site web ne lit jamais ce fichier (revue du 2026-11-18, M12, docs/SECURITE.md).
     *
     * @return array<string, string>
     */
    public static function lireEnvironnementMigrations(string $racine): array
    {
        $env = self::lireEnvironnement($racine);
        $fichier = $racine . '/.env.structure';
        if (is_file($fichier)) {
            $env = (new Dotenv())->parse((string) file_get_contents($fichier), '.env.structure') + $env;
        }
        return $env;
    }

    public function environnement(): string
    {
        return $this->env['APP_ENV'] ?? 'prod';
    }

    public function parametre(string $cle, string $defaut = ''): string
    {
        return $this->env[$cle] ?? $defaut;
    }

    /**
     * « Réserver une démo » sur la page de vente : ouvert seulement là où le .env porte DEMOS_RESERVABLES=1. Coupé par
     * défaut (Xavier, 2026-12-07) tant que les créneaux ne suivent pas l'agenda (chantier 2026-12-06_calendrier-demos).
     */
    public function demosReservables(): bool
    {
        return $this->parametre('DEMOS_RESERVABLES') === '1';
    }

    public function racine(): string
    {
        return $this->racine;
    }

    /** Les textes de l'onboarding (chantier 2026-11-21_onboarding). */
    public function textes(): Textes
    {
        return $this->une(Textes::class, fn (): Textes => new Textes($this->racine . '/config/textes-onboarding.json'));
    }

    /**
     * @template T of object
     * @param class-string<T> $classe
     * @param \Closure(): T $fabrique
     * @return T
     */
    private function une(string $classe, \Closure $fabrique, string $cle = ''): object
    {
        $cle = $classe . $cle;
        if (!isset($this->services[$cle])) {
            $this->services[$cle] = $fabrique();
        }
        /** @var T */
        return $this->services[$cle];
    }

    public function horloge(): ClockInterface
    {
        return $this->horlogeImposee ?? $this->une(NativeClock::class, static fn (): NativeClock => new NativeClock('UTC'));
    }

    public function journal(): LoggerInterface
    {
        return $this->une(Logger::class, function (): Logger {
            $journal = new Logger('offregen');
            // Monolog appelle le dernier posé en premier. Ordre voulu : le fichier du journal, puis l'alerte ; en test,
            // l'alerte, puis le gestionnaire muet (il arrête la chaîne, il doit donc passer en dernier).
            if ($this->environnement() === 'test') {
                $journal->pushHandler(new NullHandler());
            }
            // ALERTES_A : les erreurs partent aussi par courriel à l'exploitant (Q3, 2026-11-18). Vide : rien ne part.
            $destinataire = $this->parametre('ALERTES_A');
            if ($destinataire !== '') {
                $journal->pushHandler(new GestionnaireAlertes(
                    fn (): Alertes => new Alertes(
                        $this->messagerie(),
                        $destinataire,
                        $this->parametre('ALERTES_DOSSIER', $this->racine . '/var/alertes'),
                        $this->horloge(),
                        $this->parametre('APP_URL', 'http://localhost:8000'),
                    ),
                    function (string $message): void {
                        if ($this->environnement() !== 'test') {
                            error_log($message);
                        }
                    },
                ));
            }
            if ($this->environnement() !== 'test') {
                $journal->pushHandler(new StreamHandler($this->racine . '/var/log/app.log'));
            }
            return $journal;
        });
    }

    public function base(): Base
    {
        return $this->une(Base::class, fn (): Base => new Base($this->pdoImpose ?? (new FabriqueConnexion($this->env))->pdo()));
    }

    public function hacheur(): PasswordHasherInterface
    {
        return $this->une(NativePasswordHasher::class, static fn (): NativePasswordHasher => new NativePasswordHasher(null, null, null, PASSWORD_ARGON2ID));
    }

    public function artisans(): DepotArtisans
    {
        return $this->une(DepotArtisans::class, fn (): DepotArtisans => new DepotArtisans($this->base()));
    }

    public function collegues(): Collegues
    {
        return $this->une(Collegues::class, fn (): Collegues => new Collegues(
            $this->personnes(),
            $this->artisans(),
            $this->liensAcces(),
            $this->messagerie(),
            $this->hacheur(),
            $this->horloge(),
            $this->parametre('APP_URL', 'http://localhost:8000'),
            $this->nomApplication(),
        ));
    }

    /** Les membres et les invitées des entreprises Équipe (docs/plans/2026-12-07_comptes-equipe). */
    public function personnes(): DepotPersonnes
    {
        return $this->une(DepotPersonnes::class, fn (): DepotPersonnes => new DepotPersonnes($this->base()));
    }

    public function authentification(): Authentification
    {
        return $this->une(Authentification::class, fn (): Authentification => new Authentification(
            $this->artisans(),
            new JournalConnexions($this->base()),
            $this->hacheur(),
            $this->horloge(),
            $this->secondFacteur(),
            fn (int $id, int $nombre, int $minutes) => $this->alertesSecondFacteur()->bloque($id, $nombre, $minutes),
            $this->personnes(),
        ));
    }

    public function comptes(): Comptes
    {
        return $this->une(Comptes::class, fn (): Comptes => new Comptes($this->base(), $this->artisans(), $this->hacheur(), $this->stockageAudio(), $this->horloge()));
    }

    /**
     * Une ligne au journal de sécurité, pour le compte de la session. Jamais bloquant : un journal en panne ne change
     * pas la réponse faite à la personne.
     */
    public function noterSecurite(Request $requete, int $artisanId, ?int $personneId, string $genre, ?string $detail = null): void
    {
        try {
            (new \OffreGen\Donnees\JournalSecurite($this->base()))->noter($artisanId, $personneId, $genre, $detail, $requete->getClientIp() ?? '0.0.0.0', $this->horloge()->now());
        } catch (\Throwable $e) {
            $this->journal()->warning('offreGen, journal de sécurité : ' . $e::class);
        }
    }

    public function journalAdmin(): JournalAdmin
    {
        return $this->une(JournalAdmin::class, fn (): JournalAdmin => new JournalAdmin($this->base()));
    }

    public function alertesSecondFacteur(): AlertesSecondFacteur
    {
        return $this->une(AlertesSecondFacteur::class, fn (): AlertesSecondFacteur => new AlertesSecondFacteur(
            $this->artisans(),
            $this->journalAdmin(),
            $this->messagerie(),
            $this->apresReponse(),
            $this->horloge(),
            $this->nomApplication(),
            $this->parametre('APP_URL', 'http://localhost:8000'),
            $this->parametre('CONTACT_ALERTE_SECURITE'),
            $this->parametre('CONTACT_ALERTE_COURRIEL'),
        ));
    }

    public function remiseSecondFacteur(): RemiseSecondFacteur
    {
        return $this->une(RemiseSecondFacteur::class, fn (): RemiseSecondFacteur => new RemiseSecondFacteur(
            $this->depotSecondFacteur(),
            $this->depotEquipe(),
            $this->alertesSecondFacteur(),
            $this->horloge(),
            $this->parametre('APP_URL', 'http://localhost:8000'),
        ));
    }

    public function depotSecondFacteur(): DepotSecondFacteur
    {
        return $this->une(DepotSecondFacteur::class, fn (): DepotSecondFacteur => new DepotSecondFacteur($this->base()));
    }

    /** La clé du .env n'est lue qu'au premier usage : un site sans SECOND_FACTEUR_CLE marche tant que l'interrupteur est coupé. */
    public function secondFacteur(): SecondFacteur
    {
        return $this->une(SecondFacteur::class, fn (): SecondFacteur => new SecondFacteur(
            $this->depotSecondFacteur(),
            $this->artisans(),
            fn (): Coffre => new Coffre($this->parametre('SECOND_FACTEUR_CLE')),
            $this->horloge(),
            // Comme cookie_secure de la session : Secure sauf sur un site en http:// (développement).
            !str_starts_with($this->parametre('APP_URL', 'https://'), 'http://'),
        ));
    }

    public function depotEquipe(): DepotEquipe
    {
        return $this->une(DepotEquipe::class, fn (): DepotEquipe => new DepotEquipe($this->base()));
    }

    /** Le retour direct d'un membre depuis sa démo d'entraînement (chantier onboarding, lot 8). */
    /**
     * Le guide à anneau se montre : la session est celle d'un commercial dans sa démo d'entraînement, et il ne l'a ni
     * fini ni quitté. Un artisan (démo, essai, compte gratuit) n'a plus de guide : Xavier, 2026-12-11.
     */
    public function guideSeMontre(\Symfony\Component\HttpFoundation\Request $requete, int $artisanId): bool
    {
        return $this->retourEquipe()->present($requete, $artisanId) && $this->reglages(new Portee($artisanId))->guideAMontrer();
    }

    public function retourEquipe(): \OffreGen\Compte\RetourEquipe
    {
        return new \OffreGen\Compte\RetourEquipe($this->artisans(), $this->depotEquipe(), $this->horloge());
    }

    public function equipe(): Equipe
    {
        return $this->une(Equipe::class, fn (): Equipe => new Equipe($this->base(), $this->artisans(), $this->depotEquipe(), $this->journalAdmin(), $this->comptes(), $this->horloge()));
    }

    public function depotProspects(): DepotProspects
    {
        return $this->une(DepotProspects::class, fn (): DepotProspects => new DepotProspects($this->base()));
    }

    /** Le catalogue des prospects (docs/plans/2026-11-24_prospects). */
    public function prospects(): Prospects
    {
        return $this->une(Prospects::class, fn (): Prospects => new Prospects(
            $this->base(),
            $this->depotProspects(),
            new Demos($this->base(), $this->comptes(), $this->artisans(), $this->depotEquipe(), $this->journalAdmin(), $this->horloge()),
            $this->journalAdmin(),
            $this->horloge(),
        ));
    }

    public function artisansEquipe(): ArtisansEquipe
    {
        return $this->une(ArtisansEquipe::class, fn (): ArtisansEquipe => new ArtisansEquipe($this->base(), $this->depotEquipe(), $this->journalAdmin(), $this->horloge()));
    }

    /** La création d'un compte gratuit par le client (chantier onboarding, lot 13, R4). */
    public function comptesGratuits(): CompteGratuit
    {
        return $this->une(CompteGratuit::class, fn (): CompteGratuit => new CompteGratuit($this->base(), $this->liensAcces(), $this->artisans(), $this->depotEquipe(), $this->journalAdmin(), $this->horloge()));
    }

    /** L'adresse où arrivent les réponses au courriel de confirmation d'un compte gratuit : le contact de XtraDev (lot 13, R5). */
    public function adresseDeContact(): string
    {
        $adresse = $this->parametre('COURRIELS_REPONSE_A');
        return $adresse === '' ? 'info@xtradev.ch' : $adresse;
    }

    public function liensAcces(): LiensAcces
    {
        return $this->une(LiensAcces::class, fn (): LiensAcces => new LiensAcces(
            $this->base(),
            new DepotLiensAcces($this->base()),
            $this->artisans(),
            $this->messagerie(),
            $this->hacheur(),
            $this->horloge(),
            $this->journal(),
            $this->parametre('APP_URL', 'http://localhost:8000'),
            $this->nomApplication(),
            $this->personnes(),
        ));
    }

    /** Rappels de fin de démo, envoyés par bin/rappeler-demos (Xavier, 2026-11-24). */
    public function rappelsDemo(): \OffreGen\Compte\RappelsDemo
    {
        return new \OffreGen\Compte\RappelsDemo($this->depotEquipe(), $this->liensAcces(), $this->messagerie(), $this->horloge(),
            $this->journal(), $this->nomApplication(), $this->parametre('APP_URL', 'http://localhost:8000'));
    }

    /** Le suivi des offres dans le temps (chantier 2026-11-28_relance-offres) : classement et courriel groupé. */
    public function rappelsOffres(): \OffreGen\Compte\RappelsOffres
    {
        return new \OffreGen\Compte\RappelsOffres($this, new \OffreGen\Donnees\DepotRappelsOffres($this->base()));
    }

    /** Les rappels de fin d'offres gratuites (parcours d'achat, SPEC D), envoyés par bin/rappeler-gratuits. */
    public function rappelsGratuits(): \OffreGen\Compte\RappelsGratuits
    {
        return new \OffreGen\Compte\RappelsGratuits($this->base(), new \OffreGen\Donnees\DepotRappelsGratuits($this->base()), $this->messagerie(),
            $this->horloge(), $this->journal(), $this->textes()->enClair('cg.b.signature'), $this->adresseDeContact(), $this->nomApplication(),
            rtrim($this->parametre('APP_URL', 'http://localhost:8000'), '/'), $this->factureAbonnement()->venteOuverte());
    }

    /** Les courriels des comptes gratuits (onboarding, lot 13 b, R12) : à la création, puis à la première offre. */
    public function bienvenueGratuite(): \OffreGen\Compte\BienvenueGratuite
    {
        return new \OffreGen\Compte\BienvenueGratuite($this->base(), $this->depotEquipe(), $this->liensAcces(), $this->messagerie(), $this->textes(),
            $this->horloge(), $this->journal(), $this->nomApplication(), rtrim($this->parametre('APP_URL', 'http://localhost:8000'), '/'), $this->adresseDeContact());
    }

    /** Le nom affiché dans les pages et les courriels. Dicta : choix de Xavier du 2026-11-18 (docs/identite/). */
    public function nomApplication(): string
    {
        return $this->parametre('APP_NOM', 'Dicta');
    }

    public function enregistrements(Portee $p): DepotEnregistrements
    {
        return new DepotEnregistrements($this->base(), $p);
    }

    /** Plafond total d'un compte d'essai, avec ce qu'il reste ; null pour un compte sans plafond. */
    public function plafondEssai(int $artisanId): ?PlafondEssai
    {
        $compte = $this->artisans()->parId($artisanId);
        $offresMax = $compte['offres_max'] ?? null;
        if ($compte === null || $offresMax === null) {
            return null;
        }
        // Un compte gratuit refuse la dictée avec la phrase du fichier des textes (lot 13, R7).
        $refus = !CompteGratuit::est($compte) ? null
            : ($offresMax === 1 ? $this->textes()->texte('cg.d.refus.un') : $this->textes()->texte('cg.d.refus', ['offres' => $offresMax]));
        return PlafondEssai::de($offresMax, $this->enregistrements(new Portee($artisanId))->recus(), $compte['essai_fin'] !== null, $refus);
    }

    /**
     * Le ruban et la page des formules d'un compte gratuit (lot 13, R6 et R7) ; null pour tout autre compte.
     *
     * @return array{offres: int, restantes: int, epuise: bool}|null
     */
    public function etatCompteGratuit(int $artisanId): ?array
    {
        $compte = $this->artisans()->parId($artisanId);
        $plafond = $compte === null || !CompteGratuit::est($compte) ? null : $this->plafondEssai($artisanId);
        // Abonné (parcours d'achat, SPEC C9) : plus de ruban ni de micro vers les formules, le micro dicte.
        if ($plafond !== null && ($this->droitDeDicter()->pour($artisanId)['abonnement']['etat'] ?? null) === 'actif') {
            return null;
        }
        return $plafond === null ? null : ['offres' => $plafond->offresMax, 'restantes' => $plafond->restantes, 'epuise' => $plafond->epuise()];
    }

    /** Ce que consulte tout point d'entrée d'une dictée (parcours d'achat, lot 2) : plafond gratuit, abonnement, quota. */
    public function droitDeDicter(): DroitDeDicter
    {
        return $this->une(DroitDeDicter::class, fn (): DroitDeDicter => new DroitDeDicter(
            $this->base(),
            $this->artisans(),
            fn (int $id): ?PlafondEssai => $this->plafondEssai($id),
            $this->textes(),
            $this->horloge(),
            fn (): ?Request => $this->garde()->requeteCourante(),
        ));
    }

    public function abonnements(Portee $p): DepotAbonnements
    {
        return new DepotAbonnements($this->base(), $p);
    }

    /** La QR-facture d'un abonnement : le créancier vient des réglages VENTE_* du .env, vides par défaut (vente fermée). */
    public function factureAbonnement(): FactureAbonnement
    {
        return $this->une(FactureAbonnement::class, fn (): FactureAbonnement => new FactureAbonnement(
            ['iban' => $this->parametre('VENTE_IBAN'), 'creancier' => $this->parametre('VENTE_CREANCIER'), 'rue' => $this->parametre('VENTE_RUE'),
             'npa' => $this->parametre('VENTE_NPA'), 'localite' => $this->parametre('VENTE_LOCALITE'), 'ide' => $this->parametre('VENTE_IDE')],
            $this->documentPdf(),
            $this->twig(),
            $this->racine . '/public/css/document.css',
        ));
    }

    /** Les abonnements vus par l'équipe (administration, parcours d'achat lot 4), toujours sous une PorteeEquipe. */
    public function abonnementsEquipe(): DepotAbonnementsEquipe
    {
        return $this->une(DepotAbonnementsEquipe::class, fn (): DepotAbonnementsEquipe => new DepotAbonnementsEquipe($this->base()));
    }

    /** Les abonnements payés par Payrexx, vus du webhook (docs/plans/2026-11-23_paiement-payrexx, lot 3). */
    public function depotPayrexx(): \OffreGen\Donnees\DepotPayrexx
    {
        // Sur le site de test, Dicta raccourcit lui-même ses périodes (PAYREXX_INTERVALLE_TEST, registre D-0399).
        $intervalle = $this->parametre('PAYREXX_MODE') === 'test' ? $this->parametre('PAYREXX_INTERVALLE_TEST') : '';
        return $this->une(\OffreGen\Donnees\DepotPayrexx::class, fn (): \OffreGen\Donnees\DepotPayrexx => new \OffreGen\Donnees\DepotPayrexx($this->base(), $intervalle !== '' ? $intervalle : null));
    }

    /**
     * Le préfixe des références envoyées à Payrexx, propre au site (SPEC E2) : PAYREXX_PREFIXE, sinon « dicta » en
     * production et « test » ailleurs. Un webhook d'un autre préfixe est ignoré.
     */
    public function prefixePayrexx(): string
    {
        $prefixe = $this->parametre('PAYREXX_PREFIXE');
        return $prefixe !== '' ? $prefixe : ($this->parametre('APP_ENV') === 'prod' ? 'dicta' : 'test');
    }

    /**
     * L'API de Payrexx, ou null : la vente par Payrexx est fermée (SPEC A1). Elle s'ouvre avec PAYREXX_INSTANCE,
     * PAYREXX_CLE et PAYREXX_MODE à « test » (compte Payrexx en mode test) ou « live ». Sans eux, QR-facture ou appel.
     */
    public function payrexx(): ?\OffreGen\Paiement\Payrexx
    {
        $instance = $this->parametre('PAYREXX_INSTANCE');
        $cle = $this->parametre('PAYREXX_CLE');
        if ($instance === '' || $cle === '' || !in_array($this->parametre('PAYREXX_MODE'), ['test', 'live'], true)) {
            return null;
        }
        return $this->une(\OffreGen\Paiement\Payrexx::class, fn (): \OffreGen\Paiement\Payrexx => new \OffreGen\Paiement\Payrexx($this->http(), $instance, $cle));
    }

    /**
     * Le mode simulé (SPEC E4) : PAYREXX_MODE=simule, jamais en production. Une page imitée par Dicta remplace celle de
     * Payrexx et passe par le même traitement que ses webhooks.
     */
    public function payrexxSimule(): bool
    {
        // APP_ENV absent vaut production (environnement()) : le mode simulé ne s'ouvre qu'en dev ou en test (revue du 8 décembre, 5).
        return $this->parametre('PAYREXX_MODE') === 'simule' && in_array($this->environnement(), ['dev', 'test'], true);
    }

    /** Ce qu'un webhook signé de Payrexx change dans Dicta (docs/plans/2026-11-23_paiement-payrexx, lot 4). */
    public function traitementPayrexx(): \OffreGen\Paiement\TraitementPayrexx
    {
        return $this->une(\OffreGen\Paiement\TraitementPayrexx::class, fn (): \OffreGen\Paiement\TraitementPayrexx => new \OffreGen\Paiement\TraitementPayrexx(
            $this->depotPayrexx(), $this->prefixePayrexx(), function (): void {
                $this->droitDeDicter()->oublier();
            }, function (string $sorte, string $detail): void {
                $this->alertesPayrexx()->signaler($sorte, $detail, \DateTimeImmutable::createFromInterface($this->horloge()->now()));
            }, $this->parametre('PAYREXX_MODE') === 'test' ? $this->parametre('PAYREXX_INTERVALLE_TEST') : null,
            function (string $sorte, int $abonnementId, ?int $transaction): void {
                $this->avisAbonnement()->envoyer($sorte, $abonnementId, $transaction);
            },
            function (int $abonnementId, \DateTimeImmutable $quand): void {
                $this->reprisePayrexx()->apresOuverture($abonnementId, $quand);
            },
            function (int $abonnementId, \DateTimeImmutable $quand): void {
                $this->prixNormalPayrexx()->apresPaiement($abonnementId, $quand);
                // Après le retour au prix normal : le parrainage du filleul se confirme, un mois en attente se pose.
                $this->parrainages()->apresPaiement($abonnementId, $quand);
            },
            // D-0426 : l'ancien moyen enregistré est supprimé chez Payrexx, après la réponse au webhook. Un échec se note
            // au journal : l'ancien moyen ne sert plus, rien d'autre n'en dépend.
            function (int $ancien): void {
                $payrexx = $this->payrexx();
                if ($payrexx === null || $this->payrexxSimule()) {
                    return;
                }
                $journal = $this->journal();
                $this->apresReponse()->ajouter(static function () use ($payrexx, $ancien, $journal): void {
                    try {
                        $payrexx->supprimerMoyen($ancien);
                    } catch (\OffreGen\Paiement\PayrexxRefus $e) {
                        $journal->warning("Paiement : l'ancien moyen $ancien n'a pas pu être supprimé chez Payrexx : " . $e->getMessage());
                    }
                });
            }));
    }

    /** Les prélèvements lancés par Dicta sur le moyen de paiement enregistré (bin/prelever, registre D-0399). */
    public function prelevementPayrexx(): \OffreGen\Paiement\PrelevementPayrexx
    {
        return $this->une(\OffreGen\Paiement\PrelevementPayrexx::class, fn (): \OffreGen\Paiement\PrelevementPayrexx => new \OffreGen\Paiement\PrelevementPayrexx(
            $this->depotPayrexx(), $this->payrexx(), $this->traitementPayrexx(), $this->alertesPayrexx(), $this->prefixePayrexx(), $this->payrexxSimule()));
    }

    /** La fin d'une réduction : le prix normal revient chez Payrexx après le dernier prélèvement réduit (registre D-0318). */
    public function prixNormalPayrexx(): \OffreGen\Paiement\PrixNormalPayrexx
    {
        return $this->une(\OffreGen\Paiement\PrixNormalPayrexx::class, fn (): \OffreGen\Paiement\PrixNormalPayrexx => new \OffreGen\Paiement\PrixNormalPayrexx(
            $this->depotPayrexx(), $this->payrexx(), $this->alertesPayrexx(), $this->payrexxSimule()));
    }

    /** Les codes de parrainage et les parrainages (docs/plans/2026-12-19_parrainage). */
    public function depotParrainages(): \OffreGen\Donnees\DepotParrainages
    {
        return $this->une(\OffreGen\Donnees\DepotParrainages::class, fn (): \OffreGen\Donnees\DepotParrainages => new \OffreGen\Donnees\DepotParrainages($this->base()));
    }

    /** Ce qui suit un paiement pour les parrainages : confirmation du filleul, mois posé sur le prélèvement du parrain. */
    public function parrainages(): \OffreGen\Compte\Parrainages
    {
        return $this->une(\OffreGen\Compte\Parrainages::class, fn (): \OffreGen\Compte\Parrainages => new \OffreGen\Compte\Parrainages(
            $this->depotParrainages(), $this->depotPayrexx()->avanceJours(),
            // Le courriel du mois acquis : une panne de messagerie ne défait pas le paiement qui vient d'être traité.
            function (int $parrainId): void {
                try {
                    $avis = $this->depotParrainages()->avisDuMoisAcquis($parrainId, \DateTimeImmutable::createFromInterface($this->horloge()->now()));
                    if ($avis !== null) {
                        $this->courrielsAbonnement()->envoyerMoisAcquis($avis['courriel'], $avis['filleul'], $avis['code'], $avis['situation']);
                    }
                } catch (\Throwable $e) {
                    $this->journal()->error("Parrainage\u{00A0}: le courriel du mois acquis au compte $parrainId n'est pas parti\u{00A0}: " . $e->getMessage());
                }
            },
            // Le délai du « deuxième mois » ne se raccourcit que hors production : tout seul sur le site de test, dont les
            // périodes sont raccourcies, et par PARRAINAGE_DELAI_JOURS sur un poste (APP_ENV=dev ou test).
            match (true) {
                $this->depotPayrexx()->periodesRaccourcies() => 0,
                in_array($this->environnement(), ['dev', 'test'], true) && ctype_digit($this->parametre('PARRAINAGE_DELAI_JOURS')) => (int) $this->parametre('PARRAINAGE_DELAI_JOURS'),
                default => \OffreGen\Compte\Parrainage::SECOND_PAIEMENT_JOURS,
            }));
    }

    public function codesPromo(): \OffreGen\Donnees\DepotCodesPromo
    {
        return $this->une(\OffreGen\Donnees\DepotCodesPromo::class, fn (): \OffreGen\Donnees\DepotCodesPromo => new \OffreGen\Donnees\DepotCodesPromo($this->base()));
    }

    /** Un compte, un seul abonnement prélevé : à l'ouverture d'un abonnement, les autres sont résiliés (registre D-0270). */
    public function reprisePayrexx(): \OffreGen\Paiement\ReprisePayrexx
    {
        return $this->une(\OffreGen\Paiement\ReprisePayrexx::class, fn (): \OffreGen\Paiement\ReprisePayrexx => new \OffreGen\Paiement\ReprisePayrexx(
            $this->depotPayrexx(), $this->payrexx(), $this->alertesPayrexx(), $this->payrexxSimule()));
    }

    /** Les courriels au client d'un abonnement payé par Payrexx, facture jointe (registre D-0268). */
    public function avisAbonnement(): \OffreGen\Compte\AvisAbonnement
    {
        return $this->une(\OffreGen\Compte\AvisAbonnement::class, fn (): \OffreGen\Compte\AvisAbonnement => new \OffreGen\Compte\AvisAbonnement(
            $this->depotPayrexx(), $this->courrielsAbonnement(),
            fn (array $paiement, int $artisanId): string => $this->factureAbonnement()->pdfPayee($paiement, $this->reglages(new Portee($artisanId))->lire()),
            $this->journal()));
    }

    /** Les alertes du paiement à Xavier (SPEC F) : un courriel par sorte et par heure. */
    public function alertesPayrexx(): \OffreGen\Paiement\AlertesPayrexx
    {
        return $this->une(\OffreGen\Paiement\AlertesPayrexx::class, fn (): \OffreGen\Paiement\AlertesPayrexx => new \OffreGen\Paiement\AlertesPayrexx(
            $this->depotPayrexx(), function (string $sorte, string $texte, int $cas): void {
                $this->courrielsAbonnement()->alerterPaiement($sorte, $texte, $cas);
            }, $this->journal()));
    }

    /** Le filet des 24 heures (SPEC B4). */
    public function verificationPayrexx(): \OffreGen\Paiement\VerificationPayrexx
    {
        return $this->une(\OffreGen\Paiement\VerificationPayrexx::class, fn (): \OffreGen\Paiement\VerificationPayrexx => new \OffreGen\Paiement\VerificationPayrexx(
            $this->depotPayrexx(), $this->payrexx(), $this->alertesPayrexx(),
            function (string $sorte, int $abonnementId, ?int $transaction): void {
                $this->avisAbonnement()->envoyer($sorte, $abonnementId, $transaction);
            }));
    }

    /** Le premier paiement dont le webhook s'est perdu (essai B1 du 8 décembre). */
    public function rattrapagePayrexx(): \OffreGen\Paiement\RattrapagePayrexx
    {
        return $this->une(\OffreGen\Paiement\RattrapagePayrexx::class, fn (): \OffreGen\Paiement\RattrapagePayrexx => new \OffreGen\Paiement\RattrapagePayrexx(
            $this->depotPayrexx(), $this->payrexx(), $this->traitementPayrexx(), $this->alertesPayrexx()));
    }

    /** L'avis à Xavier le jour de la dernière offre gratuite d'un compte (parcours d'achat, SPEC E2). */
    public function avisPlafond(): AvisPlafond
    {
        return $this->une(AvisPlafond::class, fn (): AvisPlafond => new AvisPlafond($this->artisans(), $this->depotEquipe(), $this->droitDeDicter(), $this->horloge()));
    }

    /** Les courriels de l'abonnement : la facture à l'artisan, l'avis à l'adresse de contact, « Paiement reçu ». */
    /** Le récapitulatif de Xavier (bin/recapituler, registre D-0084). */
    public function recapitulatifAdmin(): \OffreGen\Compte\RecapitulatifAdmin
    {
        return new \OffreGen\Compte\RecapitulatifAdmin(new \OffreGen\Donnees\DepotRecapitulatif($this->base()), $this->courrielsAbonnement(),
            $this->horloge(), $this->parametre('RECAPITULATIF', 'jour'));
    }

    public function courrielsAbonnement(): CourrielsAbonnement
    {
        return $this->une(CourrielsAbonnement::class, fn (): CourrielsAbonnement => new CourrielsAbonnement(
            $this->messagerie(),
            $this->horloge(),
            $this->textes()->enClair('cg.b.signature'),
            $this->adresseDeContact(),
            $this->nomApplication(),
            rtrim($this->parametre('APP_URL', 'http://localhost:8000'), '/'),
        ));
    }

    public function offres(Portee $p): DepotOffres
    {
        return new DepotOffres($this->base(), $p);
    }

    /** Les PDF sortis de Dicta, gardés avec le contenu de leur offre (chantier 2026-12-05_audit-ux). */
    public function versions(Portee $p): DepotVersions
    {
        return new DepotVersions($this->base(), $p);
    }

    public function suiviOffres(Portee $p): DepotSuiviOffres
    {
        return new DepotSuiviOffres($this->base(), $p);
    }

    public function produits(Portee $p): DepotProduits
    {
        return new DepotProduits($this->base(), $p);
    }

    public function documentPdf(): DocumentPdf
    {
        return $this->une(DocumentPdf::class, fn (): DocumentPdf => new DocumentPdf($this->racine . '/templates', $this->racine . '/var/cache/pdf', $this->racine . '/public/fonts'));
    }

    public function factures(Portee $p): DepotFactures
    {
        return new DepotFactures($this->base(), $p);
    }

    public function clients(Portee $p): DepotClients
    {
        return new DepotClients($this->base(), $p);
    }

    public function reglages(Portee $p): DepotReglages
    {
        return new DepotReglages($this->base(), $p);
    }

    /** Le PDF d'une offre gardé tant qu'il ne change pas ; la version du code qui le rend entre dans son empreinte. */
    public function pdfGarde(): PdfGarde
    {
        return $this->une(PdfGarde::class, function (): PdfGarde {
            $code = '';
            foreach (['/composer.lock', '/src/Http/Controleur/OffreControleur.php', '/src/Offre/DocumentPdf.php'] as $f) {
                $code .= is_file($this->racine . $f) ? (string) hash_file('xxh3', $this->racine . $f) : '';
            }
            // Pas var/cache/pdf : dompdf y range ses polices.
            return new PdfGarde($this->racine . '/var/cache/offres-pdf', $code);
        });
    }

    public function fichiers(): Fichiers
    {
        return $this->une(Fichiers::class, fn (): Fichiers => new Fichiers($this->racine . '/public'));
    }

    public function garde(): Garde
    {
        return $this->une(Garde::class, function (): Garde {
            $pile = new RequestStack();
            return new Garde(
                $this->authentification(),
                new CsrfTokenManager(null, new SessionTokenStorage($pile)),
                $pile,
                fn (): SessionStorageInterface => $this->stockageSession(),
            );
        });
    }

    private function stockageSession(): SessionStorageInterface
    {
        if ($this->environnement() === 'test') {
            return new MockArraySessionStorage();
        }
        $dossier = $this->racine . '/var/sessions';
        if (!is_dir($dossier)) {
            mkdir($dossier, 0700, true);
        }
        return new NativeSessionStorage($this->optionsSession(), new NativeFileSessionHandler($dossier));
    }

    /**
     * 14 jours sans revenir : l'artisan sur le chantier ne retape pas son mot de passe chaque matin.
     * Secure dès que l'adresse de l'application est en https, et par défaut (revue du 2026-11-18, H3 : la valeur
     * « auto » est ignorée par Symfony hors framework, le cookie partait sans Secure sur le site de test).
     *
     * @return array{name: string, cookie_lifetime: int, gc_maxlifetime: int, gc_probability: int, gc_divisor: int, cookie_httponly: bool, cookie_secure: bool, cookie_samesite: string, use_strict_mode: bool}
     */
    public function optionsSession(): array
    {
        return [
            'name' => 'offregen',
            'cookie_lifetime' => 14 * 86400,
            'gc_maxlifetime' => 14 * 86400,
            'gc_probability' => 1,
            'gc_divisor' => 100,
            'cookie_httponly' => true,
            'cookie_secure' => !str_starts_with($this->parametre('APP_URL', 'https://'), 'http://'),
            'cookie_samesite' => 'lax',
            'use_strict_mode' => true,
        ];
    }

    public function twig(): Environment
    {
        return $this->une(Environment::class, function (): Environment {
            $dev = $this->environnement() !== 'prod';
            $twig = new Environment(new FilesystemLoader($this->racine . '/templates'), [
                'cache' => $dev ? false : $this->racine . '/var/cache/twig',
                'strict_variables' => true,
                'autoescape' => 'html',
            ]);
            $twig->addFunction(new TwigFunction('csrf', fn (): string => $this->garde()->jeton()));
            // Le bandeau rouge de l'administration tant que l'interrupteur du second facteur est coupé (SPEC 12, K1).
            $twig->addFunction(new TwigFunction('second_facteur_coupe', fn (): bool => !$this->secondFacteur()->interrupteurAllume()));
            // Une date en français, au calendrier de Zurich, selon un motif ICU : « 2 décembre 2026 », « 31 janvier », « HH:mm ».
            $twig->addFilter(new TwigFilter('date_fr', static fn (\DateTimeInterface $d, string $motif = 'd MMMM yyyy'): string => (string) (new \IntlDateFormatter('fr_CH', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'Europe/Zurich', null, $motif))->format($d)));
            $twig->addFunction(new TwigFunction('fichier', fn (string $chemin): string => $this->fichiers()->adresse($chemin)));
            $twig->addFunction(new TwigFunction('messages', fn (): array => $this->garde()->messages()));
            $twig->addFunction(new TwigFunction('compte', fn (): ?int => $this->garde()->artisanCourant()));
            // Le rôle d'équipe du compte connecté : l'entrée « Administration » de « Plus » et du menu n'existe que pour lui.
            $twig->addFunction(new TwigFunction('role_equipe', function (): ?Role {
                $id = $this->garde()->artisanCourant();
                return $id === null ? null : $this->garde()->role($id);
            }));
            // Le ruban d'une démo créée par l'équipe : jours restants. Null pour tout autre compte, démonstration
            // partagée comprise (sans date de fin) : elle ne se passe pas à l'essai depuis l'écran.
            $twig->addFunction(new TwigFunction('demo', function (): ?array {
                $id = $this->garde()->artisanCourant();
                $demo = $id === null ? null : $this->depotEquipe()->demo($id);
                if ($demo === null || $demo['demo_fin'] === null) {
                    return null;
                }
                $maintenant = $this->horloge()->now();
                $reste = \OffreGen\Donnees\Dates::depuisBase($demo['demo_fin'])->getTimestamp() - $maintenant->getTimestamp();
                // terminee : dictée et import refusés ; avant_fin : jours de calendrier, pour la fenêtre des deux derniers jours.
                return ['jours' => max(0, (int) ceil($reste / 86400)), 'terminee' => Demos::terminee($demo['demo_fin'], $maintenant),
                    'avant_fin' => Demos::joursAvantLaFin($demo['demo_fin'], $maintenant)];
            }));
            // Le ruban du mois gratuit (maquette v5 de l'administration : « Mois gratuit · 7 jours restants »). Null pour
            // tout compte sans date de fin d'essai.
            $twig->addFunction(new TwigFunction('mois_gratuit', function (): ?array {
                $id = $this->garde()->artisanCourant();
                $fin = $id === null ? null : ($this->artisans()->parId($id)['essai_fin'] ?? null);
                if ($fin === null) {
                    return null;
                }
                $maintenant = $this->horloge()->now();
                return ['termine' => MoisGratuit::termine($fin, $maintenant), 'avant_fin' => Demos::joursAvantLaFin($fin, $maintenant)];
            }));
            // Un texte de l'onboarding, gras compris (src/Http/Textes.php) : il vient du dépôt, ses variables sont échappées.
            $twig->addFunction(new TwigFunction('texte', fn (string $id, array $variables = []): string => $this->textes()->texte($id, $variables), ['is_safe' => ['html']]));
            // La démo d'entraînement d'un membre, ouverte par lui : « Revenir à mon espace » et le guide du commercial (lot 8).
            $twig->addFunction(new TwigFunction('retour_equipe', function (): bool {
                $id = $this->garde()->artisanCourant();
                $requete = $this->garde()->requeteCourante();
                return $id !== null && $requete !== null && $this->retourEquipe()->present($requete, $id);
            }));
            // Le guide à anneau : seulement pour le commercial dans sa démo d'entraînement (lot 8). Celui de l'artisan
            // (démo, essai) est retiré : Xavier, 2026-12-11.
            $twig->addFunction(new TwigFunction('guide_artisan', function (): bool {
                $id = $this->garde()->artisanCourant();
                $requete = $this->garde()->requeteCourante();
                return $id !== null && $requete !== null && $this->guideSeMontre($requete, $id);
            }));
            $twig->addExtension(new Formats());
            // « 16 décembre », « 6 décembre 2027 » : l'année se dit quand elle n'est pas celle d'aujourd'hui (parcours d'achat).
            $twig->addFilter(new TwigFilter('jour_en_clair', fn (string|\DateTimeInterface $jour): string => Abonnement::dateEnClair($jour, $this->horloge()->now())));
            $twig->addGlobal('pays_adresse', Adresse::PAYS);
            $twig->addGlobal('nom_application', $this->nomApplication());
            $twig->addGlobal('duree_max_secondes', $this->dureeMaxSecondes());
            $twig->addFunction(new TwigFunction('essai', function (): ?PlafondEssai {
                $id = $this->garde()->artisanCourant();
                return $id === null ? null : $this->plafondEssai($id);
            }));
            // Le ruban du compte gratuit et le micro qui mène aux formules (lot 13, R6 et R7). Null pour tout autre compte.
            $twig->addFunction(new TwigFunction('compte_gratuit', function (): ?array {
                $id = $this->garde()->artisanCourant();
                return $id === null ? null : $this->etatCompteGratuit($id);
            }));
            // Comptes Équipe (lot 8) : vrai quand c'est un membre qui est connecté, et le nom de qui gère l'entreprise.
            $twig->addFunction(new TwigFunction('membre', fn (): bool => $this->garde()->personneCourante() !== null));
            $twig->addFunction(new TwigFunction('titulaire_nom', function (): string {
                $id = $this->garde()->artisanCourant();
                return $id === null ? '' : $this->artisans()->nomDuTitulaire($id);
            }));
            // Le droit de dicter du compte connecté (parcours d'achat, lot 2) : la feuille de dictée montre son refus.
            $twig->addFunction(new TwigFunction('droit_de_dicter', function (): ?array {
                $id = $this->garde()->artisanCourant();
                return $id === null ? null : $this->droitDeDicter()->pour($id);
            }));
            // Les offres d'un mois de la formule (Solo 25, Équipe 100) : l'alerte du membre au plafond (D-0446).
            $twig->addFunction(new TwigFunction('offres_formule', fn (string $formule): int => Abonnement::offres($formule)));
            // L'abonnement du compte connecté, avec son « etat » (Compte\Abonnement::etat) ; null sans abonnement non annulé
            // et pour tout compte qui n'est pas un compte gratuit.
            $twig->addFunction(new TwigFunction('abonnement', function (): ?array {
                $id = $this->garde()->artisanCourant();
                return $id === null ? null : $this->droitDeDicter()->pour($id)['abonnement'];
            }));
            // Les réglages VENTE_* sont posés : « S'abonner » crée un abonnement (sinon, la fenêtre propose un appel).
            $twig->addFunction(new TwigFunction('vente_ouverte', fn (): bool => $this->factureAbonnement()->venteOuverte()));
            // Les mots des écrans selon l'activité du compte connecté (Compte\Activite) ; sans session, le Bâtiment.
            $twig->addFunction(new TwigFunction('activite', fn (): Activite => $this->activiteCourante()));
            $twig->addFunction(new TwigFunction('mots', fn (): array => $this->activiteCourante()->mots()));
            return $twig;
        });
    }

    /** L'activité du compte de la session ; le Bâtiment sans session (pages publiques). Relue à chaque appel : elle change dans les réglages. */
    public function activiteCourante(): Activite
    {
        $id = $this->garde()->artisanCourant();
        return $id === null ? Activite::Batiment : Activite::lire($this->artisans()->parId($id)['activite'] ?? null);
    }

    public function traitementLogo(): TraitementLogo
    {
        return $this->une(TraitementLogo::class, fn (): TraitementLogo => new TraitementLogo($this->parametre('FFMPEG', 'ffmpeg')));
    }

    /** Les logos des artisans, hors du dossier public : servis par /reglages/logo au seul artisan connecté. */
    public function dossierLogos(): string
    {
        return $this->parametre('LOGOS_DOSSIER', $this->racine . '/var/logos');
    }

    /** Règle de Xavier (2026-11-17) : une dictée dure 30 minutes au plus (banc : au-delà, des postes sont oubliés). Le navigateur s'arrête là, le serveur refuse au-delà. */
    public function dureeMaxSecondes(): int
    {
        return max(1, (int) $this->parametre('DUREE_MAX_SECONDES', '1800'));
    }

    public function dureeAudio(): DureeAudio
    {
        return $this->une(DureeAudio::class, fn (): DureeAudio => new DureeAudio($this->parametre('FFPROBE', 'ffprobe')));
    }

    public function validateurAudio(): ValidateurAudio
    {
        return $this->une(ValidateurAudio::class, static fn (): ValidateurAudio => new ValidateurAudio());
    }

    public function stockageAudio(): StockageAudio
    {
        return $this->une(StockageAudio::class, fn (): StockageAudio => new StockageAudio($this->parametre('AUDIO_DOSSIER', $this->racine . '/var/audio')));
    }

    /** Les tranches des dictées envoyées pendant qu'on parle, à côté des audios rangés (PLAN-C, chantier envoi-reseau-faible). */
    public function tranchesEnCours(): TranchesEnCours
    {
        return $this->une(TranchesEnCours::class, fn (): TranchesEnCours => new TranchesEnCours($this->parametre('AUDIO_DOSSIER', $this->racine . '/var/audio') . '/en-cours'));
    }

    public function fileTraitement(): FileTraitement
    {
        return $this->une(FileTraitement::class, fn (): FileTraitement => new FileTraitement($this->base()));
    }

    /** Le chronomètre des dictées (sous-chantier 31), partagé par le traitement, la transcription et l'extraction. */
    public function chronometre(): Chronometre
    {
        return $this->une(Chronometre::class, fn (): Chronometre => new Chronometre(fn (): DepotEtapes => $this->etapes(),
            fn (): FileTraitement => $this->fileTraitement(), $this->horloge(), $this->journal()));
    }

    public function etapes(): DepotEtapes
    {
        return $this->une(DepotEtapes::class, fn (): DepotEtapes => new DepotEtapes($this->base()));
    }

    /**
     * TRANSCRIPTION=api : protocole d'Infomaniak, vers TRANSCRIPTION_URL (le Whisper local ou Infomaniak).
     * Autre valeur ou absente : transcripteur factice.
     */
    public function transcripteur(): Transcripteur
    {
        return $this->une(Transcripteur::class, function (): Transcripteur {
            if ($this->parametre('TRANSCRIPTION') !== 'api') {
                return new TranscripteurFactice();
            }
            return new TranscripteurApi(
                $this->http(),
                new PreparationAudio($this->parametre('FFMPEG', 'ffmpeg'), PreparationAudio::TAILLE_MAX, null, $this->dureeMaxSecondes() + DureeAudio::TOLERANCE_SECONDES),
                $this->adresseService('TRANSCRIPTION_URL'),
                $this->parametre('TRANSCRIPTION_PRODUIT', '0'),
                $this->parametre('TRANSCRIPTION_CLE'),
                $this->parametre('TRANSCRIPTION_MODELE', 'whisper'),
                $this->chronometre(),
            );
        });
    }

    /**
     * EXTRACTION=api : route chat/completions au format OpenAI, vers EXTRACTION_URL (Ollama ou Infomaniak).
     * Autre valeur ou absente : extracteur factice.
     */
    public function extracteur(): Extracteur
    {
        return $this->une(Extracteur::class, function (): Extracteur {
            if ($this->parametre('EXTRACTION') !== 'api') {
                return new ExtracteurFactice();
            }
            return new ExtracteurApi(
                $this->http(),
                $this->adresseService('EXTRACTION_URL'),
                $this->parametre('EXTRACTION_CLE'),
                $this->parametreRequis('EXTRACTION_MODELE'),
                $this->journal(),
                $this->parametre('EXTRACTION_SANS_RAISONNEMENT', '1') === '1',
                $this->parametre('EXTRACTION_MODELE_PIECES') === '' ? null : $this->parametre('EXTRACTION_MODELE_PIECES'),
                chrono: $this->chronometre(),
            );
        });
    }

    /**
     * Import du catalogue (chantier 2026-11-20_import-catalogue) : même service et même modèle que l'extraction.
     * EXTRACTION=api : lecture des offres par le modèle ; autre valeur ou absente : lecteur factice.
     */
    public function lecteur(): Lecteur
    {
        return $this->une(Lecteur::class, function (): Lecteur {
            if ($this->parametre('EXTRACTION') !== 'api') {
                return new LecteurFactice();
            }
            return new LecteurApi($this->http(), $this->adresseService('EXTRACTION_URL'), $this->parametre('EXTRACTION_CLE'),
                $this->parametreRequis('EXTRACTION_MODELE'), $this->journal(), $this->parametre('EXTRACTION_SANS_RAISONNEMENT', '1') === '1');
        });
    }

    /** Comparaison des libellés lus dans les offres : par le modèle avec EXTRACTION=api, sinon par le code seul. */
    public function comparateur(): Comparateur
    {
        return $this->une(Comparateur::class, function (): Comparateur {
            if ($this->parametre('EXTRACTION') !== 'api') {
                return new ComparateurFactice();
            }
            return new ComparateurApi($this->http(), $this->adresseService('EXTRACTION_URL'), $this->parametre('EXTRACTION_CLE'),
                $this->parametreRequis('EXTRACTION_MODELE'), $this->journal(), $this->parametre('EXTRACTION_SANS_RAISONNEMENT', '1') === '1');
        });
    }

    public function imports(Portee $p): DepotImports
    {
        return new DepotImports($this->base(), $p);
    }

    /**
     * ADRESSES=swisstopo : suggestions et vérification par le registre officiel de swisstopo (gratuit, sans clé).
     * Autre valeur ou absente : registre factice, rien ne sort de la machine.
     */
    public function registreAdresses(): RegistreAdresses
    {
        return $this->une(RegistreAdresses::class, fn (): RegistreAdresses => $this->parametre('ADRESSES') === 'swisstopo'
            ? new RegistreSwisstopo($this->http())
            : new RegistreFactice());
    }

    /**
     * REGISTRE_COMMERCE=lindas : la recherche d'entreprise au registre du commerce, par LINDAS (lot 15, R19). Autre valeur
     * ou absente : registre factice, rien ne sort de la machine.
     */
    public function registreEntreprises(): \OffreGen\Entreprise\RegistreEntreprises
    {
        return $this->une(\OffreGen\Entreprise\RegistreEntreprises::class, fn (): \OffreGen\Entreprise\RegistreEntreprises => $this->parametre('REGISTRE_COMMERCE') === 'lindas'
            ? new \OffreGen\Entreprise\RegistreCommerce($this->http())
            : new \OffreGen\Entreprise\RegistreCommerceFactice());
    }

    public function http(): HttpClientInterface
    {
        return $this->une(HttpClientInterface::class, static fn (): HttpClientInterface => HttpClient::create());
    }

    /** Adresse d'un service qui reçoit le jeton : https exigé hors développement (revue du 2026-11-18, B4). */
    private function adresseService(string $cle): string
    {
        $adresse = $this->parametreRequis($cle);
        if ($this->environnement() === 'prod' && !str_starts_with($adresse, 'https://')) {
            throw new \RuntimeException("Réglage $cle : https exigé en production, le jeton partirait en clair.");
        }
        return $adresse;
    }

    private function parametreRequis(string $cle): string
    {
        $valeur = $this->parametre($cle);
        if ($valeur === '') {
            throw new \RuntimeException("Réglage manquant dans .env : $cle");
        }
        return $valeur;
    }

    /**
     * MESSAGERIE=smtp : envoi réel par MAILER_DSN, au nom de COURRIELS_EXPEDITEUR. « fichier » ou absente : chaque
     * courriel devient un fichier .eml, rien ne part. Toute autre valeur est refusée (« SMTP » passait en fichiers sans
     * bruit, revue du 2026-11-18). COURRIELS_REDIRIGER_VERS envoie tout à une seule adresse (site de test).
     */
    public function messagerie(): Messagerie
    {
        return $this->une(Messagerie::class, function (): Messagerie {
            $messagerie = match ($this->parametre('MESSAGERIE')) {
                'smtp' => new MessagerieSmtp($this->parametreRequis('MAILER_DSN'), $this->parametreRequis('COURRIELS_EXPEDITEUR')),
                '', 'fichier' => new MessagerieFichier($this->parametre('COURRIELS_DOSSIER', $this->racine . '/var/courriels'), $this->horloge()),
                default => throw new \RuntimeException('Réglage MESSAGERIE inconnu : « smtp » ou « fichier ».'),
            };
            $redirection = $this->parametre('COURRIELS_REDIRIGER_VERS');
            return $redirection === '' ? $messagerie
                : new MessagerieRedirigee($messagerie, $redirection, $this->finEnvoiReel(), $this->horloge(), $this->journal());
        });
    }

    /**
     * Fin de la fenêtre d'envoi réel du site de test (COURRIELS_ENVOI_REEL_JUSQU_A, écrite par
     * outils/courriels-reels-test.sh) ; null si absente ou illisible : tout reste redirigé.
     */
    private function finEnvoiReel(): ?\DateTimeImmutable
    {
        $valeur = $this->parametre('COURRIELS_ENVOI_REEL_JUSQU_A');
        if ($valeur === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($valeur);
        } catch (\Exception) {
            $this->journal()->warning("offreGen, COURRIELS_ENVOI_REEL_JUSQU_A illisible : les courriels restent redirigés.");
            return null;
        }
    }

    /**
     * La clé des empreintes d'adresse IP de la page de vente (EssaisSite::empreinteIp) : EMPREINTES_CLE si le site en
     * a une, sinon la clé du second facteur, sinon le mot de passe de la base. Toutes trois sont des secrets propres
     * à chaque site ; aucune ne sort d'ici, et l'empreinte ne sert qu'à compter sur une journée.
     */
    public function cleEmpreintes(): string
    {
        foreach (['EMPREINTES_CLE', 'SECOND_FACTEUR_CLE', 'DB_MOT_DE_PASSE'] as $nom) {
            if ($this->parametre($nom) !== '') {
                return hash('sha256', 'empreintes|' . $this->parametre($nom));
            }
        }
        throw new \RuntimeException('Aucun secret pour les empreintes : renseigner EMPREINTES_CLE.');
    }

    /** Le contact de la page de vente : questions et démonstrations réservées partent à l'adresse de contact. */
    public function contactSite(): ContactSite
    {
        return $this->une(ContactSite::class, fn (): ContactSite => new ContactSite(
            new DepotContactSite($this->base()),
            $this->messagerie(),
            $this->horloge(),
            $this->adresseDeContact(),
            $this->nomApplication(),
            $this->parametre('APP_URL', 'http://localhost:8000'),
        ));
    }

    /**
     * L'essai sans compte de la page de vente (chantier 2026-11-27_site-vente). Son validateur plafonne l'audio à
     * EssaisSite::OCTETS_MAX : une minute de dictée, pas un enregistrement de visite.
     */
    public function essaisSite(): EssaisSite
    {
        return $this->une(EssaisSite::class, fn (): EssaisSite => new EssaisSite(
            $this->base(),
            new DepotEssaisSite($this->base()),
            $this->comptes(),
            $this->artisans(),
            new ValidateurAudio(EssaisSite::OCTETS_MAX),
            $this->stockageAudio(),
            $this->fileTraitement(),
            $this->liensAcces(),
            $this->depotEquipe(),
            $this->horloge(),
            $this->parcours(),
            $this->essaisParJour(),
        ));
    }

    /** Le plafond du jour des offres d'essai de la page de vente : ESSAIS_PAR_JOUR du .env, 300 sans réglage lisible. */
    public function essaisParJour(): int
    {
        $regle = $this->parametre('ESSAIS_PAR_JOUR');
        return ctype_digit($regle) && (int) $regle > 0 ? (int) $regle : EssaisSite::PAR_JOUR;
    }

    /** La surveillance de sécurité, lancée chaque heure par bin/surveiller (registres D-0420 et D-0421). */
    public function surveillanceSecurite(): \OffreGen\Compte\SurveillanceSecurite
    {
        return new \OffreGen\Compte\SurveillanceSecurite(new \OffreGen\Donnees\DepotSurveillance($this->base()), $this->messagerie(), $this->horloge(),
            $this->parametre('ALERTES_A'), $this->parametre('APP_URL', 'http://localhost:8000'), $this->essaisParJour());
    }

    /** Le compte gratuit demandé sans passer par l'essai (page « /compte-gratuit »). */
    public function compteDirect(): \OffreGen\Compte\CompteDirect
    {
        return $this->une(\OffreGen\Compte\CompteDirect::class, fn (): \OffreGen\Compte\CompteDirect => new \OffreGen\Compte\CompteDirect(
            $this->base(),
            new DepotEssaisSite($this->base()),
            $this->comptes(),
            $this->artisans(),
            $this->liensAcces(),
            $this->messagerie(),
            $this->textes(),
            $this->horloge(),
            $this->nomApplication(),
            rtrim($this->parametre('APP_URL', 'http://localhost:8000'), '/'),
            $this->adresseDeContact(),
        ));
    }

    public function depotAffiches(): DepotAffiches
    {
        return $this->une(DepotAffiches::class, fn (): DepotAffiches => new DepotAffiches($this->base()));
    }

    public function depotParcours(): DepotParcours
    {
        return $this->une(DepotParcours::class, fn (): DepotParcours => new DepotParcours($this->base()));
    }

    /** Les parcours des visites venues d'une affiche (D-0259). */
    public function parcours(): Parcours
    {
        return $this->une(Parcours::class, fn (): Parcours => new Parcours($this->depotParcours(), $this->depotAffiches(), $this->horloge()));
    }

    /** Le PDF d'un lot d'affiches : les fonds de l'affiche validée sont des gabarits, hors de la racine web. */
    public function pdfAffiches(): PdfAffiches
    {
        return $this->une(PdfAffiches::class, fn (): PdfAffiches => new PdfAffiches($this->racine . '/templates/affiche'));
    }

    /** Le suivi des affiches (docs/plans/2026-12-11_affiches-qr) : lots de codes, remises. */
    public function affiches(): Affiches
    {
        return $this->une(Affiches::class, fn (): Affiches => new Affiches($this->depotAffiches(), $this->horloge()));
    }

    public function depotAppels(): DepotAppels
    {
        return $this->une(DepotAppels::class, fn (): DepotAppels => new DepotAppels($this->base()));
    }

    public function demandesAppel(): DemandesAppel
    {
        return $this->une(DemandesAppel::class, fn (): DemandesAppel => new DemandesAppel(
            $this->depotAppels(),
            $this->depotEquipe(),
            $this->journalAdmin(),
            $this->messagerie(),
            $this->horloge(),
            $this->nomApplication(),
            $this->parametre('APP_URL', 'http://localhost:8000'),
        ));
    }

    /** Les démos finies depuis 30 jours, supprimées chaque nuit (bin/supprimer-demos). */
    public function fermetureCompte(): \OffreGen\Compte\FermetureCompte
    {
        return $this->une(\OffreGen\Compte\FermetureCompte::class, fn (): \OffreGen\Compte\FermetureCompte => new \OffreGen\Compte\FermetureCompte(
            new \OffreGen\Donnees\DepotFermetures($this->base()),
            $this->depotPayrexx(),
            $this->payrexx(),
            $this->alertesPayrexx(),
            $this->horloge(),
            $this->payrexxSimule(),
        ));
    }

    public function suppressionDemos(): SuppressionDemos
    {
        return $this->une(SuppressionDemos::class, fn (): SuppressionDemos => new SuppressionDemos(
            $this->base(),
            $this->stockageAudio(),
            $this->dossierLogos(),
            $this->horloge(),
            $this->journal(),
        ));
    }

    /** Les courriels partent vraiment (MESSAGERIE=smtp) ; sinon ils restent en fichiers dans var/courriels. */
    public function messagerieReelle(): bool
    {
        return $this->parametre('MESSAGERIE') === 'smtp';
    }

    public function traiteur(): Traiteur
    {
        return $this->une(Traiteur::class, fn (): Traiteur => new Traiteur(
            $this->base(),
            $this->fileTraitement(),
            $this->transcripteur(),
            $this->extracteur(),
            $this->messagerie(),
            $this->artisans(),
            $this->stockageAudio(),
            $this->horloge(),
            $this->journal(),
            $this->parametre('APP_URL', 'http://localhost:8000'),
            $this->dureeAudio(),
            $this->dureeMaxSecondes(),
            $this->nomApplication(),
            $this->chronometre(),
        ));
    }

    /** Rejouer une dictée depuis son rapport (sous-chantier 31) : mêmes transcripteur, extracteur et chronomètre. */
    public function rejeu(): Rejeu
    {
        return $this->une(Rejeu::class, fn (): Rejeu => new Rejeu($this->base(), $this->etapes(), $this->transcripteur(), $this->extracteur(),
            $this->artisans(), $this->stockageAudio(), $this->chronometre(), $this->journal()));
    }

    public function purge(): Purge
    {
        return $this->une(Purge::class, fn (): Purge => new Purge($this->fileTraitement(), $this->stockageAudio(), $this->horloge(), $this->journal(),
            $this->parametre('PURGE_AUDIO') === '1'));
    }

    /** Démarre le traitement juste après la réponse, sauf si TRAITEMENT_IMMEDIAT=0 : cron s'en charge alors. */
    public function programmerTraitement(string $uuid): void
    {
        if ($this->parametre('TRAITEMENT_IMMEDIAT', '1') === '0') {
            return;
        }
        $this->apresReponse()->ajouter(function () use ($uuid): void {
            $this->traiteur()->avancer($uuid, Traiteur::ATTENTE_IMMEDIATE_SECONDES, Chronometre::APRES_REPONSE);
        });
    }

    public function apresReponse(): ApresReponse
    {
        return $this->une(ApresReponse::class, fn (): ApresReponse => new ApresReponse($this->journal()));
    }

    public function noyau(): Noyau
    {
        return $this->une(Noyau::class, function (): Noyau {
            /** @var callable(self): list<Route> $declarer */
            $declarer = require $this->racine . '/config/routes.php';
            return new Noyau($declarer($this), $this->twig(), $this->garde(), fn (string $m) => $this->journal()->error($m),
                fn (int $artisan): DepotEnvois => new DepotEnvois($this->base(), new Portee($artisan)),
                fn (): \DateTimeImmutable => $this->horloge()->now(),
                fn (Request $r, int $artisan, string $genre, string $detail) => $this->noterSecurite($r, $artisan, $this->garde()->personne($r), $genre, $detail));
        });
    }
}
