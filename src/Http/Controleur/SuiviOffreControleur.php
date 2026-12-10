<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotSuiviOffres;
use OffreGen\Donnees\DepotVersions;
use OffreGen\Donnees\Portee;
use OffreGen\Http\VersionsOffre;
use OffreGen\Http\Conflit;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\Formats;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Http\Parametres;
use OffreGen\Http\Route;
use OffreGen\Offre\EtatSuivi;
use OffreGen\Offre\SuiviOffre;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le suivi d'une offre envoyée (docs/plans/2026-11-28_relance-offres/SPEC.md) : l'onglet « Suivi », les fenêtres de la
 * relance, du résultat d'un appel, du refus et du verrou, les gestes, et « Mes chiffres ».
 *
 * @phpstan-import-type Offre from DepotOffres
 */
final class SuiviOffreControleur
{
    /** Le texte du verrou, dans sa fenêtre et dans le refus d'une écriture (409). */
    public const VERROU = "Offre acceptée, verrouillée\u{00A0}: remettez-la en attente pour la modifier.";

    /** Ce qu'un artisan peut faire d'une offre acceptée : la lire, l'envoyer, la facturer, la ranger, la suivre. */
    private const PERMISES = ['offre', 'offre_document', 'offre_pdf', 'offre_apercu', 'offre_envoyee', 'offre_sortir', 'offre_facturer', 'offre_facturer_apercu',
        'offre_facturer_creer', 'offre_archiver', 'offre_supprimer', 'offre_restaurer'];

    /** Les gestes que « Annuler » ou « Pas envoyée » défont, par leur adresse /offres/{id}/annuler/{genre}. */
    private const ANNULABLES = ['envoi' => DepotSuiviOffres::ENVOI, 'acceptee' => DepotSuiviOffres::ACCEPTEE, 'refusee' => DepotSuiviOffres::REFUSEE,
        'classee' => DepotSuiviOffres::CLASSEE];

    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * Le verrou d'une offre acceptée (SPEC, point 22), posé sur les routes plutôt que dans chaque écriture : toute route
     * d'une offre qui n'est pas dans PERMISES ni du suivi refuse d'écrire (409), et ses fenêtres montrent le verrou. Une
     * route ajoutée plus tard est donc verrouillée d'office (tests/Http/VerrouOffreTest.php les parcourt toutes).
     *
     * @param list<Route> $routes
     * @return list<Route>
     */
    public static function verrouiller(array $routes, Conteneur $c): array
    {
        return array_map(static function (Route $r) use ($c): Route {
            if ($r->droit !== Route::ARTISAN || !str_starts_with($r->chemin, '/offres/{id}') || in_array($r->nom, self::PERMISES, true) || str_starts_with($r->nom, 'suivi_')) {
                return $r;
            }
            $action = $r->action;
            $ecrit = in_array('POST', $r->verbes, true);
            return new Route($r->nom, $r->chemin, $r->verbes, static function (Request $requete, array $p) use ($action, $c, $ecrit): Response {
                $id = Parametres::id($p, 'id');
                if (!$c->suiviOffres(new Portee($requete->attributes->getInt('_artisan')))->acceptee($id)) {
                    return $action($requete, $p);
                }
                if ($ecrit) {
                    throw new Conflit(self::VERROU);
                }
                return (new self($c))->verrou($requete, $p);
            }, $r->droit, $r->visiteur);
        }, $routes);
    }

    /**
     * L'état de chaque offre, pour la liste et l'écran d'une offre. Les validités sont celles des conditions de chaque
     * offre, comme sur son PDF.
     *
     * @param list<Offre> $offres
     * @param array<int, int> $aRelire
     * @return array<int, EtatSuivi>
     */
    public static function etats(Conteneur $c, Portee $portee, array $offres, array $aRelire): array
    {
        $reglages = $c->reglages($portee)->lire();
        $maintenant = \DateTimeImmutable::createFromInterface($c->horloge()->now());
        // Les offres dont Dicta garde un PDF : leur contenu dit si elles ont changé depuis (chantier 2026-12-05_audit-ux).
        $sorties = array_values(array_filter($offres, static fn (array $o): bool => $o['envoyee_empreinte'] !== null && $o['envoyee_le'] !== null));
        $lignes = $sorties === [] ? [] : $c->offres($portee)->lignesDe(array_column($sorties, 'id'));
        $etats = [];
        foreach ($offres as $o) {
            $differe = isset($lignes[$o['id']]) ? VersionsOffre::differeDeLEnvoyee($c, $portee, $o, $lignes[$o['id']], $reglages) : null;
            $etats[$o['id']] = SuiviOffre::etat($o, $aRelire[$o['id']] ?? 0, $reglages->pourOffre($o['conditions'])->validiteJours, $maintenant, $differe);
        }
        return $etats;
    }

    /** @param array<string, string> $parametres */
    public function suivi(Request $requete, array $parametres): Response
    {
        // L'écran de l'offre, onglet « Suivi » ouvert : les deux panneaux sont dans la même page (Xavier, 2026-12-01).
        return (new OffreControleur($this->c))->afficher($requete, $parametres, 'suivi');
    }

    /**
     * Ce que le panneau « Suivi » montre en plus de l'offre : l'historique, « Je ne l'ai pas envoyée » tant que l'envoi
     * est le dernier geste, et si « Renvoyer l'offre » doit passer par le PDF (données de l'entreprise manquantes, R25).
     *
     * Et ce que Dicta garde de ses PDF sortis (chantier 2026-12-05_audit-ux) : la version que le client a en main, et le
     * PDF téléchargé qui attend d'être noté envoyé.
     *
     * @return array{historique: list<array{texte: string, date: string}>, pas_envoyee: bool, envoi_bloque: bool, version_envoyee: array{date: string, total: int, rang: int}|null, a_marquer: string|null, versions: list<array{rang: int, reference: string|null, nom: string, etat: string, total: int|null, ecart: int|null, compare: bool, pdf: string|null}>}
     */
    public static function panneau(Conteneur $c, Portee $portee, int $offreId): array
    {
        $suivi = $c->suiviOffres($portee);
        $versions = $c->versions($portee);
        $envoyee = $versions->derniereEnvoyee($offreId);
        $derniere = $versions->derniere($offreId);
        $offre = $c->offres($portee)->parId($offreId);
        // Téléchargé, pas noté envoyé, et inchangé depuis : il reste à le marquer.
        $lignes = $c->offres($portee)->lignes($offreId);
        $differe = $offre === null ? null : VersionsOffre::differe($c, $portee, $offre, $lignes);
        $aMarquer = $derniere !== null && $derniere['envoyee_le'] === null && $derniere['sortie'] !== DepotVersions::ACCEPTATION && $offre !== null && $offre['acceptee_le'] === null
            && $differe === false;
        return [
            'versions' => $offre === null ? [] : VersionControleur::liste($c, $portee, $offre, $lignes, $differe),
            'version_envoyee' => $envoyee === null || $envoyee['envoyee_le'] === null ? null
                : ['date' => SuiviOffre::date($envoyee['envoyee_le']), 'total' => $envoyee['total_ttc'], 'rang' => $envoyee['rang']],
            'a_marquer' => $aMarquer ? SuiviOffre::date($derniere['sortie_le']) : null,
            // Sous « Options avancées », l'historique n'a plus à tenir en cinq lignes.
            'historique' => array_map(self::ligneHistorique(...), $suivi->historique($offreId, 30)),
            'pas_envoyee' => $suivi->dernierGesteEst($offreId, DepotSuiviOffres::ENVOI),
            'envoi_bloque' => OffreControleur::envoiBloquePour($c, $portee),
        ];
    }

    /**
     * La fenêtre « Relancer » : le message prêt, l'envoyer, appeler, ou plus tard.
     *
     * @param array<string, string> $parametres
     */
    public function relancer(Request $requete, array $parametres): Response
    {
        $portee = $this->portee($requete);
        $offre = $this->offreEnvoyee($requete, $parametres);
        [, $aRelire] = AccueilControleur::totauxEtARelire($this->c, $portee, [$offre]);
        $etat = self::etats($this->c, $portee, [$offre], $aRelire)[$offre['id']];
        $r = $this->c->reglages($portee)->lire();
        $genre = $etat->message ?? ($offre['relances_depuis_envoi'] > 0 ? 'deuxieme' : 'premiere');
        return new Response($this->c->twig()->render('suivi/relancer.html.twig', [
            'offre' => $offre,
            'message' => SuiviOffre::message($genre, $offre, $r->contactNom !== '' ? $r->contactNom : $r->entreprise),
            // La relance joint ce que le client a reçu : la dernière version envoyée, jamais des modifications en cours.
            'pdf' => ($envoyee = $this->c->versions($portee)->derniereEnvoyee($offre['id'])) === null
                ? '/offres/' . $offre['id'] . '/pdf' : '/offres/' . $offre['id'] . '/versions/' . $envoyee['rang'] . '/pdf',
            'telephone' => $this->telephone($portee, $offre),
        ]));
    }

    /**
     * La fenêtre « Résultat de l'appel », au retour d'un appel.
     *
     * @param array<string, string> $parametres
     */
    public function appel(Request $requete, array $parametres): Response
    {
        return new Response($this->c->twig()->render('suivi/appel.html.twig', ['offre' => $this->offreEnvoyee($requete, $parametres)]));
    }

    /**
     * La fenêtre « Offre refusée » et ses trois motifs facultatifs (R6).
     *
     * @param array<string, string> $parametres
     */
    public function refus(Request $requete, array $parametres): Response
    {
        return new Response($this->c->twig()->render('suivi/refus.html.twig', ['offre' => $this->offreEnvoyee($requete, $parametres), 'motifs' => array_intersect_key(SuiviOffre::MOTIFS, array_flip(SuiviOffre::MOTIFS_PROPOSES))]));
    }

    /**
     * La fenêtre « Offre acceptée, verrouillée » (W5 et son commentaire).
     *
     * @param array<string, string> $parametres
     */
    public function verrou(Request $requete, array $parametres): Response
    {
        return new Response($this->c->twig()->render('suivi/verrou.html.twig', ['offre' => $this->offre($requete, $parametres)]));
    }

    /**
     * « Facturer » sur une offre pas encore acceptée (W6 et son commentaire) : la fenêtre le dit, « Accepter et facturer »
     * ouvre la facture, qui note l'acceptation (FactureControleur::creer). Acceptée, la facture s'ouvre tout de suite.
     *
     * @param array<string, string> $parametres
     */
    public function facturerAccepter(Request $requete, array $parametres): Response
    {
        $offre = $this->offre($requete, $parametres);
        if ($offre['acceptee_le'] !== null) {
            return new RedirectResponse('/offres/' . $offre['id'] . '/facturer', 303);
        }
        return new Response($this->c->twig()->render('suivi/facturer_accepter.html.twig', ['offre' => $offre]));
    }

    /**
     * Une relance faite : par message (partage abouti) ou par téléphone (« Décision plus tard »).
     *
     * @param array<string, string> $parametres
     */
    public function relances(Request $requete, array $parametres): Response
    {
        $offre = $this->offreEnvoyee($requete, $parametres);
        $canal = $requete->request->getString('canal') === 'telephone' ? 'telephone' : 'message';
        $this->suiviDe($requete)->noterRelance($offre['id'], $canal, $this->maintenant());
        $offre = $this->offre($requete, $parametres);
        Flash::dire($requete, 'info', $offre['relances_depuis_envoi'] >= SuiviOffre::RELANCES_MAX
            ? 'Relance notée. Sans réponse, l\'offre sera classée le ' . SuiviOffre::jourEnTexte(SuiviOffre::classement($offre, $this->validite($requete, $offre))) . '.'
            : 'Relance notée. Dicta vous la rappelle dans ' . SuiviOffre::RELANCE_JOURS . ' jours.');
        return $this->versSuivi($offre);
    }

    /**
     * « Pas maintenant » (3 jours) ou « Pas eu au téléphone » (le lendemain, sans relance comptée).
     *
     * @param array<string, string> $parametres
     */
    public function rappel(Request $requete, array $parametres): Response
    {
        $offre = $this->offreEnvoyee($requete, $parametres);
        $appel = $requete->request->getString('appel') === '1';
        $jours = $appel ? 1 : 3;
        $this->suiviDe($requete)->reporter($offre['id'], $jours, $appel, $this->maintenant());
        Flash::dire($requete, 'info', $jours === 1 ? 'Dicta vous la rappelle demain.' : 'Dicta vous la rappelle dans 3 jours.');
        return $this->versSuivi($offre);
    }

    /**
     * La réponse du client : acceptée, refusée (motif facultatif), classée sans réponse, ou remise en attente. « Annuler »
     * dans le message, sauf pour la remise en attente.
     *
     * @param array<string, string> $parametres
     */
    public function reponse(Request $requete, array $parametres): Response
    {
        $offre = $this->offre($requete, $parametres);
        $suivi = $this->suiviDe($requete);
        $quand = $this->maintenant();
        $reponse = $requete->request->getString('reponse');
        $fait = match ($reponse) {
            'acceptee' => VersionsOffre::accepter($this->c, $this->portee($requete), $offre, $quand),
            // Un motif inconnu ne s'enregistre pas (la colonne garde 20 caractères) : le refus est noté sans motif.
            'refusee' => $suivi->refuser($offre['id'], array_key_exists($requete->request->getString('motif'), SuiviOffre::MOTIFS) ? $requete->request->getString('motif') : null, $quand),
            'classee' => $suivi->classer($offre['id'], $quand),
            'attente' => $suivi->remettreEnAttente($offre['id'], $quand),
            default => throw new Conflit('Réponse inconnue.'),
        };
        if (!$fait) {
            throw new Conflit('Cette offre n\'a pas encore été envoyée.');
        }
        $textes = ['acceptee' => 'Offre acceptée.', 'refusee' => 'Offre refusée.', 'classee' => 'Offre classée sans réponse.'];
        if (isset($textes[$reponse])) {
            Flash::dire($requete, 'annuler', ['action' => '/offres/' . $offre['id'] . '/annuler/' . $reponse, 'texte' => $textes[$reponse]]);
        } else {
            // Envoyée il y a plus d'une semaine, elle revient dans « À relancer » : le message le dit, « remise en attente »
            // seul contredisait le classement (campagne Haiku, 09.12).
            $relue = $this->offre($requete, $parametres);
            $cle = (self::etats($this->c, $this->portee($requete), [$relue], [])[$relue['id']] ?? null)?->cle;
            Flash::dire($requete, 'info', match (true) {
                // D-0190 : « Annuler la réponse » (anciennement « Remettre en attente »).
                $offre['acceptee_le'] !== null => "Réponse annulée\u{00A0}: vous pouvez modifier l'offre.",
                $cle === 'a_relancer' => "Réponse annulée. Envoyée il y a plus d'une semaine, l'offre est à relancer.",
                default => "Réponse annulée\u{00A0}: l'offre attend la réponse du client.",
            });
        }
        return $offre['acceptee_le'] !== null && $reponse === 'attente' && $requete->request->getString('suite') === 'modifier'
            ? new RedirectResponse('/offres/' . $offre['id'], 303)
            : $this->versSuivi($offre);
    }

    /**
     * « Annuler » et « Pas envoyée » : le dernier geste défait, s'il est encore le dernier.
     *
     * @param array<string, string> $parametres
     */
    public function annuler(Request $requete, array $parametres): Response
    {
        $offre = $this->offre($requete, $parametres);
        $genre = self::ANNULABLES[$parametres['genre'] ?? ''] ?? throw new PageIntrouvable();
        // La version que l'envoi à retirer avait envoyée, lue avant qu'il ne soit défait.
        $version = $genre === DepotSuiviOffres::ENVOI ? $this->suiviDe($requete)->versionDuDernierEnvoi($offre['id']) : null;
        if (!$this->suiviDe($requete)->annuler($offre['id'], $genre, $this->maintenant())) {
            throw new Conflit("Trop tard pour annuler\u{00A0}: un autre geste a suivi.");
        }
        Flash::dire($requete, 'info', $genre === DepotSuiviOffres::ENVOI ? 'Envoi retiré.' : 'Annulé.');
        $offre = $this->offre($requete, $parametres);
        if ($version !== null) {
            // Le PDF est sorti : sa version reste, son envoi revient à ce qu'il était avant.
            $this->c->versions($this->portee($requete))->remettreEnvoi($offre['id'], $version['rang'], $version['avant']);
        }
        // Depuis le panneau « Suivi » (retour=suivi), on y reste ; « Pas envoyée » du message mène à l'offre.
        return $offre['envoyee_le'] === null && $requete->request->getString('retour') !== 'suivi'
            ? new RedirectResponse('/offres/' . $offre['id'], 303) : $this->versSuivi($offre);
    }

    /**
     * « Mes chiffres » (SPEC, point 24 ; W3, W8) : depuis le 1er janvier pour ce qui est fini (acceptées, refusées,
     * classées) ; tout ce qui est ouvert pour le reste (risque 2 de la SPEC, l'année civile par défaut).
     */
    public function chiffres(Request $requete): Response
    {
        return new Response($this->c->twig()->render('suivi/chiffres.html.twig', self::compter($this->c, $this->portee($requete))));
    }

    /**
     * Les chiffres de l'artisan, archives comprises.
     *
     * @return array{depuis: string, apres_relance: array{n: int, centimes: int}, acceptees: array{n: int, centimes: int}, attente: array{n: int, centimes: int}, pretes: array{n: int, centimes: int}, perdues: array{n: int, centimes: int}, part: int|null}
     */
    public static function compter(Conteneur $c, Portee $portee): array
    {
        $depot = $c->offres($portee);
        $offres = [...$depot->liste(), ...$depot->archives()];
        [$totaux, $aRelire] = AccueilControleur::totauxEtARelire($c, $portee, $offres);
        $etats = self::etats($c, $portee, $offres, $aRelire);
        $maintenant = \DateTimeImmutable::createFromInterface($c->horloge()->now());
        $debut = SuiviOffre::jourDe($maintenant)->setDate((int) SuiviOffre::jourDe($maintenant)->format('Y'), 1, 1);
        // Le 1er janvier à minuit à Zurich, en UTC, comme les dates de la base.
        $depuis = (new \DateTimeImmutable($debut->format('Y-m-d'), new \DateTimeZone('Europe/Zurich')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $vide = ['n' => 0, 'centimes' => 0];
        $n = ['apres_relance' => $vide, 'acceptees' => $vide, 'attente' => $vide, 'pretes' => $vide, 'perdues' => $vide];
        foreach ($offres as $o) {
            $e = $etats[$o['id']];
            $cle = match (true) {
                $o['acceptee_le'] !== null => $o['acceptee_le'] >= $depuis ? 'acceptees' : null,
                $o['refusee_le'] !== null => $o['refusee_le'] >= $depuis ? 'perdues' : null,
                $e->cle === 'classee' => ($o['classee_le'] ?? $maintenant->format('Y-m-d H:i:s')) >= $depuis ? 'perdues' : null,
                $o['envoyee_le'] !== null => 'attente',
                $e->cle === 'prete' || $e->cle === 'a_envoyer' => 'pretes',
                default => null,
            };
            if ($cle === null) {
                continue;
            }
            $n[$cle]['n']++;
            $n[$cle]['centimes'] += $totaux[$o['id']] ?? 0;
            if ($cle === 'acceptees' && $o['acceptee_apres_relance'] === 1) {
                $n['apres_relance']['n']++;
                $n['apres_relance']['centimes'] += $totaux[$o['id']] ?? 0;
            }
        }
        $finies = $n['acceptees']['n'] + $n['perdues']['n'];
        return $n + ['depuis' => $debut->format('Y'), 'part' => $finies === 0 ? null : (int) round(100 * $n['acceptees']['n'] / $finies)];
    }

    /**
     * Une ligne de l'historique, comme l'onglet la montre.
     *
     * @param array{quand: string, genre: string, detail: array<string, mixed>} $e
     * @return array{date: string, texte: string}
     */
    private static function ligneHistorique(array $e): array
    {
        $avant = is_array($e['detail']['avant'] ?? null) ? $e['detail']['avant'] : [];
        $motif = SuiviOffre::MOTIFS[(string) ($e['detail']['motif'] ?? '')] ?? null;
        $texte = match ($e['genre']) {
            DepotSuiviOffres::ENVOI => ($avant['envoyee_le'] ?? null) === null ? 'Envoyée' : 'Renvoyée',
            DepotSuiviOffres::RELANCE_MESSAGE => 'Relancée par message',
            DepotSuiviOffres::RELANCE_TELEPHONE => 'Relancée par téléphone',
            DepotSuiviOffres::APPEL_SANS_REPONSE => 'Appel sans réponse',
            DepotSuiviOffres::RAPPEL_REPORTE => 'Rappel reporté',
            DepotSuiviOffres::ACCEPTEE => 'Acceptée' . (is_array($e['detail']['version'] ?? null)
                ? ', réf. ' . $e['detail']['version']['reference'] . ', ' . Formats::chf((int) $e['detail']['version']['total']) : ''),
            DepotSuiviOffres::REFUSEE => 'Refusée' . ($motif === null ? '' : ', ' . mb_strtolower($motif)),
            DepotSuiviOffres::CLASSEE => 'Classée sans réponse',
            DepotSuiviOffres::CLASSEE_SEULE => 'Classée sans réponse, 14 jours après la fin de validité',
            DepotSuiviOffres::ATTENTE => 'Remise en attente',
            // Geste retiré le 2026-12-01 ; ceux déjà faits restent dans l'historique.
            DepotSuiviOffres::REACTUALISEE => 'Datée du jour',
            default => $e['genre'],
        };
        return ['date' => SuiviOffre::date($e['quand']), 'texte' => $texte];
    }

    /**
     * Le numéro à appeler : celui du client, sinon celui du représentant.
     *
     * @param Offre $offre
     */
    private function telephone(Portee $portee, array $offre): ?string
    {
        $clients = $this->c->clients($portee);
        foreach ([$offre['client_id'], $offre['representant_id']] as $id) {
            $fiche = $id === null ? null : $clients->parId($id);
            if ($fiche !== null && ($fiche['telephone'] ?? '') !== '') {
                return (string) $fiche['telephone'];
            }
        }
        return null;
    }

    /** @param Offre $offre */
    private function validite(Request $requete, array $offre): int
    {
        return $this->c->reglages($this->portee($requete))->lire()->pourOffre($offre['conditions'])->validiteJours;
    }

    /** @param Offre $offre */
    private function versSuivi(array $offre): RedirectResponse
    {
        return new RedirectResponse('/offres/' . $offre['id'] . '/suivi', 303);
    }

    private function maintenant(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
    }

    private function portee(Request $requete): Portee
    {
        return new Portee($requete->attributes->getInt('_artisan'));
    }

    private function suiviDe(Request $requete): DepotSuiviOffres
    {
        return $this->c->suiviOffres($this->portee($requete));
    }

    /**
     * @param array<string, string> $parametres
     * @return Offre
     */
    private function offre(Request $requete, array $parametres): array
    {
        return $this->c->offres($this->portee($requete))->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
    }

    /**
     * @param array<string, string> $parametres
     * @return Offre
     */
    private function offreEnvoyee(Request $requete, array $parametres): array
    {
        $offre = $this->offre($requete, $parametres);
        return $offre['envoyee_le'] !== null ? $offre : throw new Conflit('Cette offre n\'a pas encore été envoyée.');
    }
}
