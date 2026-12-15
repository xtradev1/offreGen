<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Adresse\Adresse;
use OffreGen\Compte\Conditions;
use OffreGen\Compte\Reglages;
use OffreGen\Donnees\Dates;
use OffreGen\Donnees\DepotClients;
use OffreGen\Donnees\DepotFactures;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\Portee;
use OffreGen\Facture\EmissionRefusee;
use OffreGen\Facture\Montants;
use OffreGen\Facture\Numerotation;
use OffreGen\Facture\PlanAcomptes;
use OffreGen\Facture\QrFacture;
use OffreGen\Facture\SectionPaiement;
use OffreGen\Http\VersionsOffre;
use OffreGen\Http\Conflit;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Etag;
use OffreGen\Facture\Periode;
use OffreGen\Http\Flash;
use OffreGen\Http\Formats;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Http\Parametres;
use OffreGen\Offre\Offerte;
use OffreGen\Offre\Options;
use OffreGen\Offre\Rabais;
use OffreGen\Offre\Saisie;
use OffreGen\Offre\Totaux;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les factures (sous-chantier 18, réponses de Xavier du 2026-11-13) : « Facturer » depuis l'offre, la facture en
 * brouillon (ses lignes passent par LigneControleur), son en-tête, sa suppression, l'onglet Factures.
 * Une facture émise ou annulée ne s'écrit plus ici : 409.
 *
 * @phpstan-import-type Facture from DepotFactures
 * @phpstan-import-type Offre from DepotOffres
 * @phpstan-import-type Genre from PlanAcomptes
 */
final class FactureControleur
{
    private const FUSEAU = 'Europe/Zurich';

    /** L'emplacement du code QR dans l'aperçu d'une facture pas encore créée : rien à scanner. */
    private const SANS_CODE = '<svg xmlns="http://www.w3.org/2000/svg" width="174" height="174" viewBox="0 0 174 174"><rect x="1" y="1" width="172" height="172" fill="#F3F4F6" stroke="#9BA3AE" stroke-dasharray="6 4"/><text x="87" y="82" font-size="13" text-anchor="middle" fill="#69717C">Code QR</text><text x="87" y="100" font-size="13" text-anchor="middle" fill="#69717C">à la création</text></svg>';

    public function __construct(private readonly Conteneur $c)
    {
    }

    /** L'onglet Factures : de la plus récente à la plus ancienne, avec le montant à payer et l'état. */
    public function liste(Request $requete): Response
    {
        $portee = $this->portee($requete);
        $depot = $this->c->factures($portee);
        $factures = $depot->liste();
        $r = $this->c->reglages($portee)->lire();
        $lignes = $depot->lignesDe(array_column($factures, 'id'));
        $aujourdhui = $this->aujourdhui()->format('Y-m-d');
        // Refonte 2026-12 (D-0142) : la tuile « Payées » compte la période choisie.
        $periode = Periode::nom($requete->query->getString('periode'));
        [$debut, $fin] = Periode::depuis($periode, $this->aujourdhui());
        $rangees = [];
        foreach ($factures as $f) {
            $montants = Montants::de($f, $lignes[$f['id']] ?? [], $r, $f['statut'] === DepotFactures::BROUILLON ? $depot->dejaFacture($f['offre_id']) : 0);
            $localite = $f['client_localite'] !== null && $f['client_localite'] !== '' ? $f['client_localite'] : self::localite($f['client_adresse']);
            $payee = $f['payee_le'] ?? null;
            $rangees[] = $f + [
                'a_payer_vue' => $montants['a_payer'],
                'localite' => $localite,
                'etat' => self::etat($f, $aujourdhui),
                'texte' => mb_strtolower($f['numero'] . ' ' . $f['client_nom'] . ' ' . $localite . ' ' . $f['titre']),
                // Le groupe et la pastille du prototype : à encaisser (envoyée, en retard), payée, annulée. Un brouillon a
                // son groupe : rangé sous « À encaisser 1 », il contredisait la tuile « 0 facture » (audit du 10.12).
                'groupe' => match (true) {
                    $f['statut'] === DepotFactures::ANNULEE => 'annulees',
                    $f['statut'] === DepotFactures::BROUILLON => 'brouillons',
                    $payee !== null => 'payees',
                    default => 'encaisser',
                },
                'pastille' => match (true) {
                    $f['statut'] === DepotFactures::ANNULEE => ['Annulée', 'annulee'],
                    $f['statut'] === DepotFactures::BROUILLON => ['Brouillon', 'prete'],
                    $payee !== null => ['Payée', 'acceptee'],
                    $f['echeance'] < $aujourdhui => ['En retard', 'refusee'],
                    $f['envoyee_le'] !== null => ['Envoyée', 'attente'],
                    default => ['À envoyer', 'prete'],
                },
                'dans_periode' => $payee !== null && $payee >= $debut->format('Y-m-d') && $payee <= $fin->format('Y-m-d'),
            ];
        }
        $encaisser = array_filter($rangees, static fn (array $x): bool => $x['groupe'] === 'encaisser' && $x['statut'] !== DepotFactures::BROUILLON);
        $retard = array_filter($encaisser, static fn (array $x): bool => $x['echeance'] < $aujourdhui);
        $payees = array_filter($rangees, static fn (array $x): bool => $x['dans_periode']);
        // Les offres acceptées qui ont encore quelque chose à facturer : sans facture finale (hors annulées). Une offre
        // dont seul un acompte est fait y reste, son solde est dû (campagne du 10.12, D-0238). La quatrième tuile et
        // « Nouvelle facture » y mènent ; à plusieurs, elles demandent laquelle.
        $portee = $this->portee($requete);
        $finales = array_flip(array_column(array_filter($factures, static fn (array $f): bool => $f['statut'] !== DepotFactures::ANNULEE && $f['genre'] === 'finale'), 'offre_id'));
        $aFacturer = array_values(array_filter($this->c->offres($portee)->liste(), static fn (array $o): bool => $o['acceptee_le'] !== null && !isset($finales[$o['id']])));
        if ($requete->query->getString('nouvelle') === '1' && count($aFacturer) > 1) {
            return new Response($this->c->twig()->render('factures_choisir.html.twig', [
                'offres' => $aFacturer,
                'totaux' => AccueilControleur::totauxEtARelire($this->c, $portee, $aFacturer)[0],
            ]));
        }
        $somme = static fn (array $l): int => array_sum(array_column($l, 'a_payer_vue'));
        return new Response($this->c->twig()->render('factures.html.twig', [
            'factures' => $rangees,
            'periode' => $periode,
            'periodes' => Periode::NOMS,
            'tuiles' => [
                'encaisser' => ['n' => count($encaisser), 'centimes' => $somme($encaisser),
                    'pas_envoyees' => count(array_filter($encaisser, static fn (array $x): bool => $x['envoyee_le'] === null))],
                'retard' => ['n' => count($retard), 'centimes' => $somme($retard)],
                'payees' => ['n' => count($payees), 'centimes' => $somme($payees)],
                'a_facturer' => ['n' => count($aFacturer), 'lien' => match (count($aFacturer)) {
                    0 => null,
                    1 => '/offres/' . $aFacturer[0]['id'] . '/facturer',
                    default => '/factures?nouvelle=1',
                }],
            ],
            'filtre' => in_array($requete->query->getString('filtre'), ['encaisser', 'retard', 'payees'], true) ? $requete->query->getString('filtre') : null,
            'aujourdhui' => $aujourdhui,
        ]));
    }

    /**
     * « Marquer payée » (refonte 2026-12, PLAN.md lot 4) : la facture émise est payée aujourd'hui ; « Annuler » la remet.
     *
     * @param array<string, string> $parametres
     */
    public function payee(Request $requete, array $parametres): Response
    {
        $f = $this->facture($requete, $parametres);
        if (!$this->c->factures($this->portee($requete))->marquerPayee($f['id'], $this->aujourdhui())) {
            throw new Conflit('Seule une facture émise se marque payée.');
        }
        Flash::dire($requete, 'annuler', ['action' => '/factures/' . $f['id'] . '/a-encaisser', 'texte' => 'Facture ' . $f['numero'] . ' payée']);
        return new RedirectResponse(self::retour($requete, $f), 303);
    }

    /**
     * « Remettre à encaisser » : payée par erreur, la facture revient à encaisser.
     *
     * @param array<string, string> $parametres
     */
    public function aEncaisser(Request $requete, array $parametres): Response
    {
        $f = $this->facture($requete, $parametres);
        if (!$this->c->factures($this->portee($requete))->remettreAEncaisser($f['id'])) {
            throw new Conflit('Cette facture n\'est pas marquée payée.');
        }
        Flash::dire($requete, 'info', 'Facture ' . $f['numero'] . ' à encaisser');
        return new RedirectResponse(self::retour($requete, $f), 303);
    }

    /**
     * Où revenir après un geste sur l'état d'une facture : la liste si on en vient, sinon son aperçu.
     *
     * @param Facture $f
     */
    private static function retour(Request $requete, array $f): string
    {
        return $requete->request->getString('retour') === 'liste' ? '/factures' : '/factures/' . $f['id'] . '/apercu';
    }

    /**
     * La feuille Facturer (maquette 25, E1 à E4) : la facture proposée, son aperçu, « Créer la facture ».
     *
     * @param array<string, string> $parametres
     */
    public function nouvelle(Request $requete, array $parametres): Response
    {
        $offre = $this->offre($requete, $parametres);
        $possibles = $this->possibles($requete, $offre);
        return $this->formulaireNouvelle($requete, $offre, $possibles, $this->champsProposes($requete, $offre, $possibles), [], 200);
    }

    /**
     * L'aperçu de la facture que « Créer la facture » créerait avec ces choix (E1) : le document, marqué « Aperçu », et
     * le montant à payer pour le bouton. Rien n'est écrit. 422 et le message si un choix est refusé.
     *
     * @param array<string, string> $parametres
     */
    public function apercuNouvelle(Request $requete, array $parametres): Response
    {
        $offre = $this->offre($requete, $parametres);
        $possibles = $this->possibles($requete, $offre);
        $q = $requete->query;
        $champs = array_merge($this->champsProposes($requete, $offre, $possibles), array_filter([
            'genre' => $q->getString('genre'), 'pourcent' => $q->getString('pourcent'), 'montant' => $q->getString('montant'),
            'numero' => $q->getString('numero'), 'date' => $q->getString('date'), 'echeance' => $q->getString('echeance'),
            'libelle' => $q->getString('libelle'), 'montant_unite' => $q->getString('montant_unite'),
        ], static fn (string $v): bool => $v !== ''));
        if (!$q->has('montant')) {
            $champs['montant'] = '';
        }
        // Offre facturée en entier : un état, pas une saisie refusée (200, le message seul).
        if ($possibles === []) {
            return new Response($this->c->twig()->render('_apercu_facture.html.twig', ['erreurs' => ['genre' => 'Cette offre est facturée en entier.']]));
        }
        // Le client n'est exigé qu'à la création : l'aperçu montre déjà la facture.
        [$pret, $erreurs] = $this->lireFacturer($requete, $offre, $possibles, $champs);
        if ($pret === null) {
            return new Response($this->c->twig()->render('_apercu_facture.html.twig', ['erreurs' => $erreurs]), 422);
        }
        return new Response($this->c->twig()->render('_apercu_facture.html.twig', $this->vueApercu($requete, $offre, $pret)));
    }

    /**
     * « Créer la facture » (E2, E3) : créée et émise d'un coup, puis son PDF prêt à envoyer. Si l'émission est empêchée
     * (ligne sans prix, montant négatif), rien ne reste : la feuille revient avec la raison. « Corriger des lignes »
     * (suite=corriger, finale seulement, E5) : un brouillon sans numéro, qui prendra le sien à la création.
     *
     * @param array<string, string> $parametres
     */
    public function creer(Request $requete, array $parametres): Response
    {
        $portee = $this->portee($requete);
        $offre = $this->offre($requete, $parametres);
        if ($offre['client_id'] === null) {
            throw new Conflit("Choisissez le client de l'offre avant de la facturer.");
        }
        $r = $requete->request;
        // Un double toucher, ou un réseau lent qui renvoie, ne crée qu'une facture : la feuille porte un jeton à usage
        // unique ; le second envoi retrouve la facture du premier (revue du sous-chantier 25).
        $jeton = preg_match('/^[a-f0-9]{32}$/', $r->getString('jeton')) === 1 ? 'facturer.' . $r->getString('jeton') : null;
        $session = $requete->hasSession() ? $requete->getSession() : null;
        $deja = $jeton !== null && $session !== null ? $session->get($jeton) : null;
        if (is_int($deja) && ($f = $this->c->factures($portee)->parId($deja)) !== null) {
            return new RedirectResponse('/factures/' . $deja . ($f['statut'] === DepotFactures::BROUILLON ? '' : '/apercu'), 303);
        }
        $champs = ['genre' => $r->getString('genre'), 'pourcent' => $r->getString('pourcent'), 'montant' => $r->getString('montant'),
                   'numero' => $r->getString('numero'), 'date' => $r->getString('date'), 'echeance' => $r->getString('echeance'),
                   'libelle' => $r->getString('libelle'), 'montant_unite' => $r->getString('montant_unite')];
        $corriger = $r->getString('suite') === 'corriger';
        if (trim($champs['numero']) === '') {
            // Numéro laissé vide : le suivant, comme le propose la feuille.
            $champs['numero'] = $this->numeroPropose($requete);
        }
        // Tout dans une transaction, l'offre verrouillée : deux facturations de la même offre se suivent, et une
        // émission empêchée ou en panne n'écrit rien (revue du sous-chantier 25).
        $possibles = [];
        try {
            $resultat = $this->c->base()->transaction(function () use ($requete, $portee, $offre, $champs, $corriger, &$possibles): Response|int {
                $this->c->offres($portee)->verrouiller($offre['id']);
                $possibles = $this->possibles($requete, $offre);
                if ($possibles === []) {
                    throw new Conflit('Cette offre est déjà facturée en entier.');
                }
                [$pret, $erreurs] = $this->lireFacturer($requete, $offre, $possibles, $champs);
                if ($pret !== null && $corriger && $pret['choisi']['genre'] !== 'finale') {
                    $erreurs['genre'] = "Seule la facture finale se corrige ligne par ligne\u{00A0}: un acompte se crée tel quel.";
                }
                if ($pret === null || $erreurs !== []) {
                    return $this->formulaireNouvelle($requete, $offre, $possibles, $champs, $erreurs, 422);
                }
                $choisi = $pret['choisi'];
                $entete = $pret['entete'];
                // Le brouillon attend son numéro (E5), sauf si l'artisan en a tapé un autre que celui proposé.
                $numero = $corriger && $entete['numero'] === $this->numeroPropose($requete) ? null : $entete['numero'];
                try {
                    $id = $this->c->factures($portee)->creer([
                        'offre_id' => $offre['id'], 'numero' => $numero, 'genre' => $choisi['genre'],
                        'acompte_rang' => $choisi['rang'], 'acompte_nombre' => $choisi['nombre'], 'acompte_pourcent' => $choisi['pourcent'],
                        'date_facture' => $entete['date'], 'echeance' => $entete['echeance'],
                        'titre' => $offre['titre'], 'client_nom' => (string) $offre['client_nom'], 'client_adresse' => self::adresseDeFacture($offre),
                        'client_postale' => $this->adresseClient($requete, $offre), 'rabais' => $pret['rabais'], 'representant_nom' => $offre['representant_nom'],
                        'libelle' => $pret['libelle'], 'escompte_pour_dix_mille' => $pret['escompte'][0], 'escompte_jours' => $pret['escompte'][1],
                    ], $pret['lignes'], $this->c->horloge()->now());
                } catch (\PDOException $e) {
                    // Deux factures créées au même instant avec le même numéro : l'index unique tranche.
                    if (($e->errorInfo[1] ?? null) !== 1062) {
                        throw $e;
                    }
                    return $this->formulaireNouvelle($requete, $offre, $possibles, $champs, ['numero' => 'Ce numéro est déjà pris par une autre facture.'], 422);
                }
                // Facturer note l'offre acceptée, dans la même transaction (W6, Xavier, 2026-11-30) : une émission refusée
                // n'accepte rien.
                if ($offre['acceptee_le'] === null) {
                    VersionsOffre::accepter($this->c, $portee, $offre, \DateTimeImmutable::createFromInterface($this->c->horloge()->now()));
                }
                if (!$corriger) {
                    $f = $this->c->factures($portee)->parId($id) ?? throw new PageIntrouvable();
                    $raison = $this->emettreFacture($requete, $f);
                    if ($raison !== null) {
                        throw new EmissionRefusee($raison);
                    }
                }
                return $id;
            });
        } catch (EmissionRefusee $e) {
            return $this->formulaireNouvelle($requete, $offre, $possibles, $champs, ['creation' => "La facture n'est pas créée\u{00A0}: " . $e->getMessage()], 422);
        }
        if ($resultat instanceof Response) {
            return $resultat;
        }
        if ($jeton !== null && $session !== null) {
            $session->set($jeton, $resultat);
        }
        if ($corriger) {
            Flash::dire($requete, 'info', "Corrigez les lignes, puis «\u{00A0}Créer la facture\u{00A0}»");
            return new RedirectResponse('/factures/' . $resultat, 303);
        }
        $emise = $this->c->factures($portee)->parId($resultat) ?? throw new PageIntrouvable();
        Flash::dire($requete, 'info', 'Facture ' . $emise['numero'] . ' créée');
        return new RedirectResponse('/factures/' . $resultat . '/apercu', 303);
    }

    /**
     * Les choix proposés à l'ouverture de la feuille : la première facture possible, le pourcentage du plan, le numéro
     * suivant, la date du jour et l'échéance des conditions.
     *
     * @param Offre $offre
     * @param list<Genre> $possibles
     * @return array{genre: string, pourcent: string, montant: string, numero: string, date: string, echeance: string}
     */
    private function champsProposes(Request $requete, array $offre, array $possibles): array
    {
        $date = $this->aujourdhui();
        $genre = $possibles[0]['genre'] ?? 'finale';
        $acompte = array_values(array_filter($possibles, static fn (array $p): bool => $p['genre'] === 'acompte'))[0] ?? null;
        return [
            'genre' => $genre,
            'pourcent' => $acompte === null ? '' : (string) $acompte['pourcent'],
            'montant' => '',
            'numero' => $this->numeroPropose($requete),
            'date' => $date->format('Y-m-d'),
            'echeance' => PlanAcomptes::echeance($this->c->reglages($this->portee($requete))->lire()->pourOffre($offre['conditions']), $genre, $date)->format('Y-m-d'),
        ];
    }

    /**
     * Lit les choix de la feuille et calcule les lignes de la facture, sans rien écrire : la même lecture sert l'aperçu
     * et la création, l'aperçu montre donc exactement ce qui sera créé.
     *
     * @param Offre $offre
     * @param list<Genre> $possibles
     * @param array<string, string> $champs genre, pourcent (nombre ou « chf »), montant (CHF TTC), numero, date, echeance
     * @return array{array{choisi: Genre, entete: array{numero: string, date: \DateTimeImmutable, echeance: \DateTimeImmutable}, lignes: list<array{designation: string, quantite_milliemes: int, unite: string, prix_centimes: int, tva_pour_dix_mille: int|null, categorie: string|null, produit_id: int|null, piece?: string|null}>, rabais: string|null, libelle: string|null, escompte: array{int, int}}|null, array<string, string>}
     */
    private function lireFacturer(Request $requete, array $offre, array $possibles, array $champs): array
    {
        $portee = $this->portee($requete);
        [$entete, $erreurs] = $this->lireEntete($requete, $champs, null);
        $choisi = null;
        foreach ($possibles as $p) {
            if ($p['genre'] === ($champs['genre'] ?? '')) {
                $choisi = $p;
            }
        }
        if ($choisi === null) {
            $erreurs['genre'] = 'Choisissez la facture à faire.';
            return [null, $erreurs];
        }
        // La facture suit la TVA et l'arrondi du compte au jour où elle se fait, de bout en bout (reste à facturer, brouillon,
        // émission) : l'offre déjà sortie garde les siens pour son total et son PDF (Reglages::figesPour), pas pour la facture.
        $r = $this->c->reglages($portee)->lire();
        // L'escompte des conditions de l'offre, sur chaque facture, acomptes compris (D14 A) ; copié, il ne bouge plus.
        $escompte = $r->pourOffre($offre['conditions'])->conditions();
        $escompte = $escompte->aEscompte() ? $escompte : new Conditions();
        $lignesOffre = $this->c->offres($portee)->lignes($offre['id']);
        // Les acomptes se comptent sur l'offre après ses rabais (D15 A) ; la finale les copie.
        $rabais = Rabais::liste($offre['rabais']);
        $parTaux = Totaux::parTaux($lignesOffre, $r->tvaPourDixMille, $rabais);
        $reste = Totaux::calculer($lignesOffre, $r->tvaPourDixMille, $r->arrondiCinqCentimes, $rabais)['ttc'] - $this->c->factures($portee)->dejaFacture($offre['id']);
        $lignes = [];
        $libelle = null;
        if ($choisi['genre'] === 'acompte') {
            $pourcent = trim($champs['pourcent'] ?? '');
            // « Autre » (campagne du 10.12, D-0248) : la part tapée, en pour cent ou en francs. Sans unité (anciens liens,
            // tests), des francs comme avant.
            $autre = $pourcent === 'chf';
            if ($autre && ($champs['montant_unite'] ?? '') === 'pourcent') {
                $pourcent = trim($champs['montant'] ?? '');
                if (preg_match('/^\d{1,3}$/', $pourcent) !== 1 || (int) $pourcent < 1 || (int) $pourcent > 100) {
                    $erreurs['montant'] = 'Un pourcentage entier, de 1 à 100.';
                    return [null, $erreurs];
                }
            }
            if ($pourcent === 'chf') {
                // E4 : ce que le client paie, TVA comprise.
                $montant = Saisie::centimes($champs['montant'] ?? '');
                if ($montant === null || $montant <= 0) {
                    $erreurs['montant'] = "Indiquez le montant à facturer, TVA comprise, par exemple 1500.";
                    return [null, $erreurs];
                }
                $parts = PlanAcomptes::partsPourMontant($parTaux, $montant, $r->tvaPourDixMille, $r->arrondiCinqCentimes);
                // Certains TTC ne s'atteignent par aucun HT (TVA arrondie au centime) : le plus proche peut dépasser d'un
                // centime. Un montant tapé dans le reste à facturer n'est pas refusé pour ça (revue du 25) : on vise
                // un centime plus bas, deux au plus.
                /** @param list<array{taux: int|null, ht: int}> $ps */
                $ttcDe = static fn (array $ps): int => Totaux::calculer(array_values(array_map(static fn (array $p): array => ['quantite_milliemes' => 1000,
                    'prix_centimes' => $p['ht'], 'tva_pour_dix_mille' => $p['taux']], $ps)), $r->tvaPourDixMille, $r->arrondiCinqCentimes)['ttc'];
                for ($k = 1; $k <= 2 && $montant <= $reste && $ttcDe($parts) > $reste; $k++) {
                    $parts = PlanAcomptes::partsPourMontant($parTaux, $montant - $k, $r->tvaPourDixMille, $r->arrondiCinqCentimes);
                }
                $choisi['pourcent'] = null;
                $choisi['nombre'] = null;
            } else {
                if ($pourcent !== '' && (preg_match('/^\d{1,3}$/', $pourcent) !== 1 || (int) $pourcent < 1 || (int) $pourcent > 100)) {
                    $erreurs['pourcent'] = 'Pourcentage entier, de 1 à 100.';
                    return [null, $erreurs];
                }
                if ($pourcent !== '' && (int) $pourcent !== $choisi['pourcent']) {
                    // Hors du plan des conditions : plus de « sur N » dans la désignation.
                    $choisi['pourcent'] = (int) $pourcent;
                    $choisi['nombre'] = null;
                }
                $parts = PlanAcomptes::parts($parTaux, (int) $choisi['pourcent'], $r->tvaPourDixMille);
            }
            // Une ligne par taux de TVA de l'offre (D11) ; une seule quand l'offre n'en a qu'un. Le libellé tapé, ou une
            // puce, remplace celui des conditions (D11 A, 2026-11-21).
            $designation = PlanAcomptes::designation((int) $choisi['rang'], $choisi['nombre'], $choisi['pourcent'], $offre['numero']);
            // Les espaces réduites, les insécables gardées (« n° 1 » d'une puce).
            $tape = (string) preg_replace(['/[^\S\x{00A0}\x{202F}]+/u', '/^\s+|\s+$/u'], [' ', ''], $champs['libelle'] ?? '');
            if (mb_strlen($tape) > 200) {
                $erreurs['libelle'] = 'Libellé de 200 caractères au plus.';
                return [null, $erreurs];
            }
            $libelle = $tape === '' ? $designation : $tape;
            $designation = $libelle;
            foreach ($parts as $p) {
                $lignes[] = ['designation' => $designation . (count($parts) > 1 ? ', prestations à ' . Formats::taux((int) $p['taux']) : ''),
                    'quantite_milliemes' => 1000, 'unite' => 'forfait', 'prix_centimes' => $p['ht'], 'tva_pour_dix_mille' => $p['taux'],
                    'categorie' => null, 'produit_id' => null];
            }
            $ttc = Totaux::calculer($lignes, $r->tvaPourDixMille, $r->arrondiCinqCentimes)['ttc'];
            if ($ttc > $reste) {
                $erreurs[$autre ? 'montant' : 'pourcent'] = 'Plus que le reste à facturer sur cette offre (' . Formats::chf(max(0, $reste)) . ').';
            }
        } else {
            // La finale copie le taux de chaque ligne, celui du produit compris : changer le catalogue ensuite ne la change pas.
            // Options et variantes (O5, point 2) : seulement ce qui est dans le total, la variante retenue au rang de sa ligne.
            foreach (Options::lignesDuTotal($lignesOffre) as $l) {
                $lignes[] = ['designation' => $l['designation'], 'quantite_milliemes' => $l['quantite_milliemes'], 'unite' => $l['unite'],
                    'prix_centimes' => $l['prix_centimes'], 'tva_pour_dix_mille' => $l['tva_pour_dix_mille'],
                    'categorie' => $l['categorie'], 'piece' => $l['piece'] ?? null, 'produit_id' => $l['produit_id'], 'offerte' => $l['offerte']];
            }
        }
        if ($entete === null || $erreurs !== []) {
            return [null, $erreurs];
        }
        return [['choisi' => $choisi, 'entete' => $entete, 'lignes' => $lignes, 'rabais' => $choisi['genre'] === 'finale' ? Rabais::versJson($rabais) : null,
            'libelle' => $libelle ?? null, 'escompte' => [$escompte->escomptePourDixMille, $escompte->escompteJours]], []];
    }

    /**
     * L'adresse du client en champs, pour la section de paiement ; vide pour une fiche d'avant les champs séparés.
     *
     * @param Offre $offre
     */
    private function adresseClient(Request $requete, array $offre): Adresse
    {
        $client = $offre['client_id'] === null ? null : $this->c->clients($this->portee($requete))->parId($offre['client_id']);
        return $client === null ? new Adresse() : DepotClients::adresse($client);
    }

    /**
     * Le document de la facture qui serait créée : une facture et des lignes en mémoire, jamais écrites.
     *
     * @param Offre $offre
     * @param array{choisi: Genre, entete: array{numero: string, date: \DateTimeImmutable, echeance: \DateTimeImmutable}, lignes: list<array{designation: string, quantite_milliemes: int, unite: string, prix_centimes: int, tva_pour_dix_mille: int|null, categorie: string|null, produit_id: int|null, piece?: string|null}>, rabais: string|null, libelle: string|null, escompte: array{int, int}} $pret
     * @return array<string, mixed>
     */
    private function vueApercu(Request $requete, array $offre, array $pret): array
    {
        $maintenant = $this->c->horloge()->now()->format('Y-m-d H:i:s');
        $f = [
            'id' => 0, 'offre_id' => $offre['id'], 'offre_numero' => $offre['numero'], 'offre_cree_le' => $offre['cree_le'],
            'numero' => $pret['entete']['numero'], 'genre' => $pret['choisi']['genre'], 'acompte_rang' => $pret['choisi']['rang'],
            'acompte_nombre' => $pret['choisi']['nombre'], 'acompte_pourcent' => $pret['choisi']['pourcent'], 'statut' => DepotFactures::BROUILLON,
            'date_facture' => $pret['entete']['date']->format('Y-m-d'), 'echeance' => $pret['entete']['echeance']->format('Y-m-d'),
            'titre' => $offre['titre'], 'client_nom' => (string) $offre['client_nom'], 'client_adresse' => self::adresseDeFacture($offre),
            'tva_pour_dix_mille' => null, 'arrondi_cinq' => null, 'iban' => null, 'reference' => null, 'ht' => null, 'tva' => null,
            'arrondi' => null, 'ttc' => null, 'deja_facture' => null, 'a_payer' => null, 'cree_le' => $maintenant, 'modifiee_le' => null,
            'emise_le' => null, 'annulee_le' => null, 'refaite_depuis' => null, 'envoyee_le' => null, 'rabais' => $pret['rabais'],
            'representant_nom' => $offre['representant_nom'], 'libelle' => $pret['libelle'],
            'escompte_pour_dix_mille' => $pret['escompte'][0], 'escompte_jours' => $pret['escompte'][1]] + $this->adresseClient($requete, $offre)->versBase('client_');
        $lignes = [];
        foreach ($pret['lignes'] as $i => $l) {
            $lignes[] = $l + ['id' => -1 - $i, 'facture_id' => 0, 'rang' => $i + 1, 'a_verifier' => 0, 'entendu' => null, 'tva_ligne' => $l['tva_pour_dix_mille']];
        }
        /** @var Facture $f */
        $m = $this->c->reglages($this->portee($requete))->lireMarque();
        return $this->donneesDe($requete, $f, $lignes) + ['m' => $m, 'logo_src' => $m->logo === null ? null : '/reglages/logo?v=' . $m->logo, 'erreurs' => []];
    }

    /**
     * La facture. Émise ou annulée, elle se voit toujours en PDF (E5, 2026-11-15) : redirection vers l'aperçu. Brouillon
     * (une finale à corriger) : ses lignes, son aperçu, « Créer la facture ».
     *
     * @param array<string, string> $parametres
     */
    public function afficher(Request $requete, array $parametres): Response
    {
        $f = $this->facture($requete, $parametres);
        if ($f['statut'] !== DepotFactures::BROUILLON) {
            return new RedirectResponse('/factures/' . $f['id'] . '/apercu', 303);
        }
        $d = $this->donnees($requete, $f);
        // D-0276 : le brouillon crée la facture lui aussi ; sans IBAN, la même fenêtre prévient (Xavier, 15.12 : « à aucun
        // moment ça m'a fait la remarque », après « Corriger des lignes »).
        return new Response($this->c->twig()->render('facture.html.twig', $d + ['raisons' => self::raisonsDeNePasEmettre($d),
            'catalogue' => LigneControleur::catalogue($this->c, $this->portee($requete)), 'sans_iban' => $this->sansIban($requete),
            'unites' => \OffreGen\Offre\Saisie::UNITES]));
    }

    /**
     * Le document d'un brouillon, marqué « Aperçu », dans la marque de l'artisan : seul ou à côté des lignes sur PC.
     * Une facture émise ou annulée : son PDF (E5).
     *
     * @param array<string, string> $parametres
     */
    public function document(Request $requete, array $parametres): Response
    {
        $f = $this->facture($requete, $parametres);
        if ($f['statut'] !== DepotFactures::BROUILLON) {
            return new RedirectResponse('/factures/' . $f['id'] . '/apercu', 303);
        }
        return new Response($this->c->twig()->render('facture_document.html.twig', $this->vueDocument($requete, $f) + ['sans_iban' => $this->sansIban($requete)]));
    }

    /** Pas d'IBAN dans les réglages : la facture se créerait sans QR-facture (D-0276). */
    private function sansIban(Request $requete): bool
    {
        return $this->c->reglages($this->portee($requete))->lire()->iban === '';
    }

    /**
     * « Créer la facture » depuis un brouillon (E2, E3 : sans page de confirmation) : il prend son numéro, se fige
     * (taux, arrondi, IBAN, montants), son PDF est rendu et gardé ; puis ce PDF, prêt à envoyer. Si quelque chose
     * l'empêche, le brouillon reste et dit pourquoi.
     *
     * @param array<string, string> $parametres
     */
    public function emettre(Request $requete, array $parametres): Response
    {
        $f = $this->brouillon($requete, $parametres);
        $raison = $this->emettreFacture($requete, $f);
        if ($raison !== null) {
            Flash::dire($requete, 'erreur', 'La facture n\'est pas créée : ' . $raison);
            return new RedirectResponse('/factures/' . $f['id'], 303);
        }
        $emise = $this->c->factures($this->portee($requete))->parId($f['id']) ?? throw new PageIntrouvable();
        Flash::dire($requete, 'info', 'Facture ' . $emise['numero'] . ' créée');
        return new RedirectResponse('/factures/' . $f['id'] . '/apercu', 303);
    }

    /**
     * Une facture émise ou annulée : son PDF dans l'application (D7 A, E5), avec « Envoyer » ; sur PC, un panneau à
     * côté (montant, échéance, client, actions, E8). Un brouillon n'a pas de PDF : retour à la facture.
     *
     * @param array<string, string> $parametres
     */
    public function apercu(Request $requete, array $parametres): Response
    {
        $f = $this->facture($requete, $parametres);
        $base = '/factures/' . $f['id'];
        if ($f['statut'] === DepotFactures::BROUILLON) {
            return new RedirectResponse($base, 303);
        }
        // Un acompte déduit par la finale garde son lien : la page d'annulation dit pourquoi elle attend la finale (6b).
        $annulable = $f['statut'] === DepotFactures::EMISE;
        $emise = $f['statut'] === DepotFactures::EMISE;
        return new Response($this->c->twig()->render('apercu_pdf.html.twig', [
            'pdfjs' => OffreControleur::PDFJS,
            'titre' => 'Facture ' . $f['numero'],
            'retour' => ['href' => '/factures', 'texte' => 'Factures'],
            'pdf' => $base . '/pdf',
            'fichier' => self::fichier($f),
            'partage' => 'Facture n° ' . $f['numero'] . ' · ' . $f['titre'],
            // Une facture émise note son envoi quand le partage aboutit (1 C).
            'marquer' => $emise ? $base . '/envoyee' : null,
            'modifier' => null,
            'facturer' => null,
            'envoi_bloque' => OffreControleur::envoiBloque($this->c, $requete),
            'retour_apercu' => $base . '/apercu',
            'facture' => [
                'f' => $f,
                'etat' => self::etat($f, $this->aujourdhui()->format('Y-m-d')),
                'annuler' => $annulable ? $base . '/annuler' : null,
            ],
        ]));
    }

    /**
     * Fige et émet un brouillon : rend null, ou la raison qui l'en empêche (rien n'est alors écrit).
     *
     * @param Facture $f
     */
    private function emettreFacture(Request $requete, array $f): ?string
    {
        $portee = $this->portee($requete);
        // Une facture émise garde son numéro et son taux : sans nom, adresse et TVA, elle ne s'émet pas (lot 15, R25).
        if (OffreControleur::envoiBloque($this->c, $requete)) {
            return "ajoutez d'abord le nom, l'adresse et la TVA de votre entreprise.";
        }
        // Un brouillon sans numéro prend le suivant au moment où il devient une facture (E5, 2026-11-15).
        $numero = $f['numero'] ?? $this->numeroPropose($requete);
        $f['numero'] = $numero;
        $d = $this->donnees($requete, $f);
        $raisons = self::raisonsDeNePasEmettre($d);
        if ($raisons !== []) {
            return $raisons[0];
        }
        // Un acompte refait qui attend en brouillon ne serait pas déduit par la finale ; un acompte émis après la finale
        // ne le serait jamais (revue du sous-chantier 25).
        $depot = $this->c->factures($portee);
        if ($f['genre'] === 'finale' && $depot->acompteEnBrouillon($f['offre_id'])) {
            return "un acompte de cette offre attend en brouillon\u{00A0}: créez-le ou supprimez-le d'abord, la finale le déduira.";
        }
        if ($f['genre'] === 'acompte' && $depot->finaleEmise($f['offre_id'])) {
            return "la facture finale de cette offre est émise\u{00A0}: cet acompte ne se crée plus. Supprimez ce brouillon, ou annulez d'abord la finale.";
        }
        // Campagne du 10.12, C10 : la ligne d'un acompte refait (« Annuler et refaire ») se réécrit dans le brouillon. La
        // finale déduit sous le libellé de l'acompte émis, donc sous celui de sa ligne, pas sous celui de l'acompte annulé.
        if ($f['genre'] === 'acompte') {
            $libelle = self::libelleDesLignes($depot->lignes($f['id']));
            if ($libelle !== null && $libelle !== $f['libelle']) {
                $depot->changerLibelle($f['id'], $libelle);
            }
        }
        /** @var array{ht: int, tva: int, arrondi: int, ttc: int, taux: int, deja: int, a_payer: int} $montants */
        $montants = $d['montants'];
        $r = $this->c->reglages($portee)->lire();
        $fige = [
            'numero' => $numero, 'tva_pour_dix_mille' => $montants['taux'], 'arrondi_cinq' => $r->arrondiCinqCentimes ? 1 : 0,
            'iban' => $r->iban === '' ? null : $r->iban,
            'reference' => $r->iban === '' ? null : QrFacture::reference($r->iban, $f['id'], $numero),
            'ht' => $montants['ht'], 'tva' => $montants['tva'], 'arrondi' => $montants['arrondi'], 'ttc' => $montants['ttc'],
            'deja_facture' => $montants['deja'], 'a_payer' => $montants['a_payer'],
        ];
        $quand = $this->c->horloge()->now();
        // Le PDF se rend avec les valeurs figées, exactement comme on le relira.
        $emise = array_merge($f, $fige, ['statut' => DepotFactures::EMISE, 'emise_le' => $quand->format('Y-m-d H:i:s')]);
        $pdf = $this->rendrePdf($this->vueDocument($requete, $emise));
        try {
            if (!$this->c->factures($portee)->emettre($f['id'], $fige, $pdf, $quand)) {
                return 'Cette facture est déjà émise.';
            }
        } catch (\PDOException $e) {
            // Une autre facture a pris ce numéro entre-temps : l'index unique tranche, rien n'est écrit.
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            return 'Le numéro ' . $numero . ' vient d\'être pris par une autre facture : réessayez.';
        }
        return null;
    }

    /**
     * Le PDF gardé à l'émission, tel quel. Un brouillon n'en a pas : 409.
     *
     * @param array<string, string> $parametres
     */
    public function pdf(Request $requete, array $parametres): Response
    {
        $f = $this->facture($requete, $parametres);
        $pdf = $this->c->factures($this->portee($requete))->pdf($f['id']);
        if ($pdf === null) {
            throw new Conflit("Émettez la facture pour obtenir son PDF : un brouillon n'en a pas.");
        }
        // Le PDF d'une facture émise ne change plus : le navigateur qui l'a déjà reçoit un 304 (chantier sans rechargement).
        $etag = '"' . substr(hash('xxh3', $pdf), 0, 16) . '"';
        $entetes = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . self::fichier($f) . '"',
            'Cache-Control' => 'private, no-store',
            'ETag' => $etag,
        ];
        return Etag::connu($requete, $etag) ? new Response('', 304, $entetes) : new Response($pdf, 200, $entetes);
    }

    /**
     * Le partage du PDF d'une facture émise a abouti (1 C, 2026-11-19) : noté, pour qu'une annulation propose
     * d'envoyer la facture annulée. Sans partage possible (PC), le PDF se télécharge et rien n'est noté.
     *
     * @param array<string, string> $parametres
     */
    public function envoyee(Request $requete, array $parametres): Response
    {
        $f = $this->facture($requete, $parametres);
        if (OffreControleur::envoiBloque($this->c, $requete)) {
            throw new Conflit(OffreControleur::ENVOI_BLOQUE);
        }
        $this->c->factures($this->portee($requete))->marquerEnvoyee($f['id'], $this->c->horloge()->now());
        // Premier envoi : « Annuler l'envoi » dans le message (S6 ; un testeur avait envoyé une facture par erreur, 09.12).
        if ($f['envoyee_le'] === null) {
            Flash::dire($requete, 'annuler', ['action' => '/factures/' . $f['id'] . '/pas-envoyee', 'bouton' => "Annuler l'envoi", 'texte' => 'Facture ' . $f['numero'] . ' envoyée']);
        } else {
            Flash::dire($requete, 'info', 'Facture ' . $f['numero'] . ' envoyée');
        }
        return new RedirectResponse('/factures/' . $f['id'] . '/apercu', 303);
    }

    /** @param array<string, string> $parametres */
    public function pasEnvoyee(Request $requete, array $parametres): Response
    {
        $f = $this->facture($requete, $parametres);
        if (!$this->c->factures($this->portee($requete))->retirerEnvoi($f['id'])) {
            throw new Conflit("L'envoi de cette facture ne se retire plus.");
        }
        Flash::dire($requete, 'info', 'Envoi de la facture ' . $f['numero'] . ' annulé');
        return new RedirectResponse('/factures/' . $f['id'] . '/apercu', 303);
    }

    /** @param array<string, string> $parametres */
    public function confirmationAnnulation(Request $requete, array $parametres): Response
    {
        $f = $this->emiseSeule($requete, $parametres);
        $finale = $this->finaleQuiDeduit($requete, $f);
        // Un acompte déduit par la finale : la page le dit et mène à la finale, au lieu de l'erreur 409 nue (6b).
        return new Response(
            $this->c->twig()->render('facture_annuler.html.twig', $this->donnees($requete, $f) + ($finale === null ? [] : ['finale' => $finale])),
            $finale === null ? 200 : 409,
        );
    }

    /**
     * Annule une facture émise ; « refaire » crée aussitôt un brouillon copié, au numéro suivant.
     *
     * @param array<string, string> $parametres
     */
    public function annuler(Request $requete, array $parametres): Response
    {
        $portee = $this->portee($requete);
        $depot = $this->c->factures($portee);
        $f = $this->emise($requete, $parametres);
        $quand = $this->c->horloge()->now();
        if (!$depot->annuler($f['id'], $quand)) {
            throw new Conflit('Cette facture est déjà annulée.');
        }
        // 1 C : son PDF devient « Annulée », sans section de paiement ; celui de l'émission reste gardé.
        $annulee = ['statut' => DepotFactures::ANNULEE, 'annulee_le' => Dates::versBase($quand)] + $f;
        $depot->garderPdfAnnule($f['id'], OffreControleur::rendrePdf($this->c, ['annulee' => true, 'qr' => null] + $this->vueDocument($requete, $annulee)));
        if ($requete->request->getString('refaire') !== '1') {
            Flash::dire($requete, 'info', 'Facture ' . $f['numero'] . ' annulée');
            return new RedirectResponse('/factures/' . $f['id'] . '/apercu', 303);
        }
        $date = $this->aujourdhui();
        $delai = (int) (new \DateTimeImmutable($f['date_facture']))->diff(new \DateTimeImmutable($f['echeance']))->days;
        $lignes = array_map(static fn (array $l): array => [
            'designation' => $l['designation'], 'quantite_milliemes' => $l['quantite_milliemes'], 'unite' => $l['unite'],
            'prix_centimes' => $l['prix_centimes'], 'tva_pour_dix_mille' => $l['tva_pour_dix_mille'],
            'categorie' => $l['categorie'], 'piece' => $l['piece'], 'produit_id' => $l['produit_id'], 'offerte' => $l['offerte'],
        ], $depot->lignes($f['id']));
        $id = $depot->creer([
            'offre_id' => $f['offre_id'], 'numero' => null, 'genre' => $f['genre'],
            'acompte_rang' => $f['acompte_rang'], 'acompte_nombre' => $f['acompte_nombre'], 'acompte_pourcent' => $f['acompte_pourcent'],
            'date_facture' => $date, 'echeance' => $date->modify("+$delai days"),
            'titre' => $f['titre'], 'client_nom' => $f['client_nom'], 'client_adresse' => $f['client_adresse'],
            'client_postale' => Adresse::depuisBase($f, 'client_'), 'refaite_depuis' => $f['id'], 'rabais' => $f['rabais'], 'representant_nom' => $f['representant_nom'], 'libelle' => $f['libelle'],
            'escompte_pour_dix_mille' => $f['escompte_pour_dix_mille'], 'escompte_jours' => $f['escompte_jours'],
        ], $lignes, $quand);
        Flash::dire($requete, 'info', 'Facture ' . $f['numero'] . ' annulée ; corrigez la nouvelle, puis « Créer la facture »');
        return new RedirectResponse('/factures/' . $id, 303);
    }

    /**
     * Le libellé d'un acompte d'après ses lignes : la désignation de la première, sans la précision du taux qu'un
     * acompte à plusieurs taux de TVA ajoute à chacune (« , prestations à 8,1 % »).
     *
     * @param list<array{designation: string}> $lignes
     */
    private static function libelleDesLignes(array $lignes): ?string
    {
        if ($lignes === []) {
            return null;
        }
        $premiere = $lignes[0]['designation'];
        return count($lignes) > 1 ? (string) preg_replace('/, prestations à [^,]+$/u', '', $premiere) : $premiere;
    }

    /**
     * Le PDF en deux rendus (décision de Xavier du 2026-11-12) : le premier garde 110 mm en bas de page (la section et
     * la consigne « À détacher ») ; s'il tient sur une page, la section va au bas de la page 1, sinon sur une page à part.
     *
     * @param array<string, mixed> $vue
     */
    private function rendrePdf(array $vue): string
    {
        if ($vue['qr'] === null) {
            return OffreControleur::rendrePdf($this->c, $vue);
        }
        $pdf = $this->c->documentPdf();
        // Resserrée (OffreControleur::rendrePdf), une facture qui tient sur une page garde sa section au bas de la page 1.
        foreach ([false, true] as $serre) {
            if ($pdf->pages(OffreControleur::htmlPdf($this->c, ['qr_place' => 'essai', 'serre' => $serre] + $vue)) === 1) {
                return OffreControleur::rendrePdf($this->c, ['qr_place' => 'bas', 'serre' => $serre] + $vue);
            }
        }
        return OffreControleur::rendrePdf($this->c, ['qr_place' => 'apart'] + $vue);
    }

    /**
     * La section de paiement, ou la raison de son absence. Brouillon : IBAN des réglages, référence calculée comme elle
     * le sera à l'émission ; facture émise ou annulée : IBAN et référence figés à l'émission.
     *
     * Un brouillon sans numéro montre celui qu'il prendra ($numero).
     *
     * @param Facture $f
     */
    private static function section(array $f, string $numero, Reglages $r, int $aPayer): SectionPaiement|string
    {
        $brouillon = $f['statut'] === DepotFactures::BROUILLON;
        $iban = $brouillon ? $r->iban : (string) $f['iban'];
        // L'aperçu d'une facture pas encore créée (id 0) n'a pas d'identifiant, dont la référence QR a besoin : il en
        // prend un provisoire. Sa référence n'est qu'indicative, dans un aperçu ; la vraie se fige à la création.
        $reference = $brouillon ? ($iban === '' ? null : QrFacture::reference($iban, max(1, $f['id']), $numero)) : $f['reference'];
        return QrFacture::section($r->entreprise, $r->adresse, $iban, $reference, $numero, $aPayer, $f['client_nom'], Adresse::depuisBase($f, 'client_'));
    }

    /**
     * Ce qui empêche d'émettre : aucune ligne, une ligne sans prix, un montant à payer négatif.
     *
     * @param array<string, mixed> $d
     * @return list<string>
     */
    private static function raisonsDeNePasEmettre(array $d): array
    {
        /** @var array{a_payer: int} $montants */
        $montants = $d['montants'];
        /** @var int $manque */
        $manque = $d['manque'];
        $raisons = [];
        if ($d['groupes'] === []) {
            $raisons[] = "La facture n'a aucune ligne.";
        }
        if ($manque > 0) {
            $raisons[] = $manque . ($manque > 1 ? ' lignes sans prix' : ' ligne sans prix') . ' : complétez-les avant d\'émettre.';
        }
        if ($montants['a_payer'] < 0) {
            $raisons[] = 'Le montant à payer est négatif : les acomptes émis dépassent le total.';
        }
        return $raisons;
    }

    /**
     * Les données du document : celles de l'écran, plus la marque et le logo (par son adresse : la CSP refuse les
     * images en data: à l'écran ; le PDF le remplace).
     *
     * @param Facture $f
     * @return array<string, mixed>
     */
    private function vueDocument(Request $requete, array $f): array
    {
        $m = $this->c->reglages($this->portee($requete))->lireMarque();
        return $this->donnees($requete, $f) + ['m' => $m, 'logo_src' => $m->logo === null ? null : '/reglages/logo?v=' . $m->logo];
    }

    /** @param array<string, string> $parametres */
    public function entete(Request $requete, array $parametres): Response
    {
        $f = $this->brouillon($requete, $parametres);
        $champs = ['numero' => $f['numero'] ?? '', 'date' => $f['date_facture'], 'echeance' => $f['echeance']];
        return $this->formulaireEntete($f, $champs, [], 200);
    }

    /** @param array<string, string> $parametres */
    public function modifierEntete(Request $requete, array $parametres): Response
    {
        $f = $this->brouillon($requete, $parametres);
        $r = $requete->request;
        $champs = ['numero' => $r->getString('numero'), 'date' => $r->getString('date'), 'echeance' => $r->getString('echeance')];
        // Numéro laissé vide : le brouillon prendra le suivant à la création (E5). Le proposé ne sert qu'à valider le reste.
        $sansNumero = trim($champs['numero']) === '';
        [$entete, $erreurs] = $this->lireEntete($requete, $sansNumero ? ['numero' => $this->numeroPropose($requete)] + $champs : $champs, $f['id']);
        if ($entete === null || $erreurs !== []) {
            return $this->formulaireEntete($f, $champs, $erreurs, 422);
        }
        try {
            $this->c->factures($this->portee($requete))->modifierEntete($f['id'], $sansNumero ? null : $entete['numero'], $entete['date'], $entete['echeance'], $this->c->horloge()->now());
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            return $this->formulaireEntete($f, $champs, ['numero' => 'Ce numéro est déjà pris par une autre facture.'], 422);
        }
        Flash::dire($requete, 'info', 'Facture enregistrée');
        return new RedirectResponse('/factures/' . $f['id'], 303);
    }

    /**
     * Efface le brouillon : son numéro se libère. Une facture émise ne s'efface jamais.
     *
     * @param array<string, string> $parametres
     */
    public function supprimer(Request $requete, array $parametres): Response
    {
        $f = $this->brouillon($requete, $parametres);
        $this->c->factures($this->portee($requete))->supprimerBrouillon($f['id']);
        Flash::dire($requete, 'info', 'Brouillon de facture supprimé');
        return new RedirectResponse('/factures', 303);
    }

    /**
     * Tout ce que montrent l'écran de la facture et son document.
     *
     * @param Facture $f
     * @return array<string, mixed>
     */
    public function donnees(Request $requete, array $f): array
    {
        return $this->donneesDe($requete, $f, $this->c->factures($this->portee($requete))->lignes($f['id']));
    }

    /**
     * Les mêmes données pour des lignes données : celles de la base, ou celles d'une facture pas encore créée (aperçu).
     *
     * @param Facture $f
     * @param list<array{designation: string, quantite_milliemes: int, unite: string, prix_centimes: int, tva_pour_dix_mille: int|null, categorie: string|null, produit_id: int|null, id: int, rang: int, a_verifier: int, entendu: null, tva_ligne: int|null}> $lignes
     * @return array<string, mixed>
     */
    private function donneesDe(Request $requete, array $f, array $lignes): array
    {
        $portee = $this->portee($requete);
        $depot = $this->c->factures($portee);
        $r = $this->c->reglages($portee)->lire();
        $montants = Montants::de($f, $lignes, $r, $depot->dejaFacture($f['offre_id']));
        $groupes = OffreControleur::grouper($lignes, $montants['lignes']);
        // D12 A (2026-11-21) : la finale liste chaque acompte déduit ; une liste qui ne fait pas la déduction figée (un
        // acompte d'avant ce chantier, une base corrigée à la main) laisse la seule ligne du total.
        $acomptes = [];
        if ($f['genre'] === 'finale' && $montants['deja'] > 0) {
            $acomptes = $depot->acomptesEmis($f['offre_id'], $f['statut'] === DepotFactures::BROUILLON ? null : $f['emise_le']);
            if (array_sum(array_column($acomptes, 'ttc')) !== $montants['deja']) {
                $acomptes = [];
            }
        }
        if ($f['genre'] === 'acompte') {
            foreach ($groupes as $i => $g) {
                // La ligne d'un acompte n'a pas de catégorie : son groupe, sans titre ailleurs, s'appelle « Acompte ».
                $groupes[$i]['nom'] = $g['nom'] === '' ? 'Acompte' : $g['nom'];
            }
        }
        $numero = $f['numero'] ?? $this->numeroPropose($requete);
        $qr = self::section($f, $numero, $r, $montants['a_payer']);
        if ($qr instanceof SectionPaiement && ($f['id'] === 0 || $f['numero'] === null)) {
            // Aperçu d'une facture pas encore créée, ou brouillon sans numéro (revue du 25) : un code scannable porterait
            // une référence provisoire, et un paiement fait sur une capture se rattacherait à une autre facture. Le cadre
            // seul, sans code ; le PDF créé a le sien (l'émission pose le numéro avant le rendu).
            $qr = new SectionPaiement(texte: '', svg: self::SANS_CODE, compte: $qr->compte, creancier: $qr->creancier,
                reference: "attribuée à la création", informations: $qr->informations, debiteur: $qr->debiteur,
                monnaie: $qr->monnaie, montant: $qr->montant);
        }
        return [
            'f' => $f,
            // Le numéro qu'un brouillon sans numéro prendra à la création, s'il était créé maintenant.
            'numero_prevu' => $numero,
            'groupes' => $groupes,
            'montants' => $montants,
            'acomptes' => $acomptes,
            'escompte_total' => self::escompteTotal($f, $montants['a_payer'], $r->arrondiCinqCentimes),
            'r' => $r,
            'qr' => $qr instanceof SectionPaiement ? $qr : null,
            'qr_raison' => is_string($qr) ? $qr : null,
            'qr_lien' => $qr !== QrFacture::RIEN_A_PAYER,
            'qr_place' => null,
            'pdf' => false,
            'modifiable' => $f['statut'] === DepotFactures::BROUILLON,
            'etat' => self::etat($f, $this->aujourdhui()->format('Y-m-d')),
            'manque' => count(array_filter($lignes, static fn (array $l): bool => Offerte::prixManquant($l))),
        ];
    }

    /**
     * La ligne sous le total de la facture (Xavier, 2026-11-23) : « Payé jusqu'au 17.11.2026, escompte de 2 % » et
     * CHF 245.00, ce que le client paie s'il prend l'escompte ; null sans escompte, sans rien à payer, facture annulée.
     * La date court dès celle de la facture. Le total et le code QR gardent le montant plein (D13 A).
     *
     * @param Facture $f
     * @return array{libelle: string, montant: int}|null
     */
    private static function escompteTotal(array $f, int $aPayer, bool $arrondiCinq): ?array
    {
        if ($f['escompte_pour_dix_mille'] <= 0 || $f['escompte_jours'] <= 0 || $aPayer <= 0 || $f['statut'] === DepotFactures::ANNULEE) {
            return null;
        }
        $arrondi = $f['statut'] === DepotFactures::BROUILLON ? $arrondiCinq : $f['arrondi_cinq'] === 1;
        $jusquau = (new \DateTimeImmutable($f['date_facture']))->modify('+' . $f['escompte_jours'] . ' days')->format('d.m.Y');
        return ['libelle' => "Payé jusqu'au $jusquau, escompte de " . Conditions::pourcent($f['escompte_pour_dix_mille']) . "\u{00A0}%",
            'montant' => Totaux::escompte($aPayer, $f['escompte_pour_dix_mille'], $arrondi)];
    }

    /**
     * L'état montré dans la liste et sur la facture.
     *
     * @param Facture $f
     * @return array{texte: string, classe: string}
     */
    public static function etat(array $f, string $aujourdhui): array
    {
        return match (true) {
            $f['statut'] === DepotFactures::BROUILLON => ['texte' => 'Brouillon', 'classe' => 'pret'],
            $f['statut'] === DepotFactures::ANNULEE => ['texte' => 'Annulée', 'classe' => 'annulee'],
            // Payée (refonte 2026-12) : « Émise » restait affiché après « Marquer payée » (campagne Haiku, 09.12).
            ($f['payee_le'] ?? null) !== null => ['texte' => 'Payée le ' . self::jour((string) $f['payee_le']), 'classe' => 'relue'],
            $f['echeance'] < $aujourdhui => ['texte' => 'Échue le ' . self::jour($f['echeance']), 'classe' => 'echec'],
            default => ['texte' => 'Émise, payable jusqu\'au ' . self::jour($f['echeance']), 'classe' => 'relue'],
        };
    }

    private static function jour(string $date): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $d === false ? $date : $d->format('d.m.Y');
    }

    /** Dernière ligne de l'adresse sans le numéro postal. */
    /**
     * L'adresse de la facture, sous le nom du client : la sienne, ou « p.a. » son représentant (D10 C, 2026-11-21).
     *
     * @param Offre $offre
     */
    private static function adresseDeFacture(array $offre): ?string
    {
        if ($offre['representant_nom'] === null || $offre['factures_adressees'] !== 'pa') {
            return $offre['client_adresse'];
        }
        return trim('p.a. ' . $offre['representant_nom'] . "\n" . ($offre['representant_adresse'] ?? ''));
    }

    private static function localite(?string $adresse): string
    {
        $lignes = $adresse === null || $adresse === '' ? [] : explode("\n", $adresse);
        return trim((string) preg_replace('/^(CH-)?\d{4}\s+/', '', trim((string) end($lignes))));
    }

    /**
     * Le nom du PDF d'une facture émise (« Facture-2026-001.pdf »).
     *
     * @param Facture $f
     */
    private static function fichier(array $f): string
    {
        return 'Facture-' . preg_replace('/[^A-Za-z0-9._-]/', '-', $f['numero'] ?? 'brouillon') . '.pdf';
    }

    private function portee(Request $requete): Portee
    {
        return new Portee($requete->attributes->getInt('_artisan'));
    }

    private function aujourdhui(): \DateTimeImmutable
    {
        return $this->c->horloge()->now()->setTimezone(new \DateTimeZone(self::FUSEAU))->setTime(0, 0);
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
     * @return Facture
     */
    private function facture(Request $requete, array $parametres): array
    {
        return $this->c->factures($this->portee($requete))->parId(Parametres::id($parametres, 'id')) ?? throw new PageIntrouvable();
    }

    /**
     * @param array<string, string> $parametres
     * @return Facture
     */
    private function brouillon(Request $requete, array $parametres): array
    {
        $f = $this->facture($requete, $parametres);
        if ($f['statut'] !== DepotFactures::BROUILLON) {
            throw new Conflit('Cette facture est émise : elle ne se modifie plus.');
        }
        return $f;
    }

    /**
     * Une facture émise, qui s'annule. Un acompte déjà déduit par une finale émise attend l'annulation de celle-ci.
     *
     * @param array<string, string> $parametres
     * @return Facture
     */
    private function emise(Request $requete, array $parametres): array
    {
        $f = $this->emiseSeule($requete, $parametres);
        if ($this->finaleQuiDeduit($requete, $f) !== null) {
            throw new Conflit("La facture finale de l'offre déduit cet acompte : annulez-la d'abord.");
        }
        return $f;
    }

    /**
     * Une facture émise, sans regarder si une finale la déduit.
     *
     * @param array<string, string> $parametres
     * @return Facture
     */
    private function emiseSeule(Request $requete, array $parametres): array
    {
        $f = $this->facture($requete, $parametres);
        if ($f['statut'] !== DepotFactures::EMISE) {
            throw new Conflit($f['statut'] === DepotFactures::BROUILLON ? "Un brouillon ne s'annule pas : il se corrige ou se supprime." : 'Cette facture est déjà annulée.');
        }
        return $f;
    }

    /**
     * La finale émise qui déduit cet acompte ; null pour une finale, ou un acompte qu'aucune finale émise ne déduit.
     *
     * @param Facture $f
     * @return Facture|null
     */
    private function finaleQuiDeduit(Request $requete, array $f): ?array
    {
        if ($f['genre'] !== 'acompte') {
            return null;
        }
        foreach ($this->c->factures($this->portee($requete))->deOffre($f['offre_id']) as $x) {
            if ($x['genre'] === 'finale' && $x['statut'] === DepotFactures::EMISE) {
                return $x;
            }
        }
        return null;
    }

    /**
     * @param Offre $offre
     * @return list<Genre>
     */
    private function possibles(Request $requete, array $offre): array
    {
        $portee = $this->portee($requete);
        $r = $this->c->reglages($portee)->lire()->pourOffre($offre['conditions']);
        $depot = $this->c->factures($portee);
        $tranches = $r->paiementType === 'acomptes' ? $r->paiementAcomptes : [];
        return PlanAcomptes::possibles($tranches, $depot->acomptesFaits($offre['id']), $depot->finaleFaite($offre['id']));
    }

    private function numeroPropose(Request $requete): string
    {
        $depot = $this->c->factures($this->portee($requete));
        return Numerotation::suivant($depot->dernierNumero(), (int) $this->aujourdhui()->format('Y'), static fn (string $n): bool => $depot->numeroPris($n));
    }

    /**
     * Numéro, date et échéance tapés ; erreurs par champ.
     *
     * @param array<string, string> $champs
     * @return array{array{numero: string, date: \DateTimeImmutable, echeance: \DateTimeImmutable}|null, array<string, string>}
     */
    private function lireEntete(Request $requete, array $champs, ?int $sauf): array
    {
        $erreurs = [];
        $numero = Numerotation::lire($champs['numero']);
        if ($numero === null) {
            $erreurs['numero'] = 'Lettres, chiffres et - / . _ seulement, 20 caractères au plus, par exemple 2026-001.';
        } elseif ($this->c->factures($this->portee($requete))->numeroPris($numero, $sauf)) {
            $erreurs['numero'] = 'Ce numéro est déjà pris par une autre facture.';
        }
        $date = self::date($champs['date']);
        if ($date === null) {
            $erreurs['date'] = 'Une date, par exemple 13.11.2026.';
        }
        $echeance = self::date($champs['echeance']);
        if ($echeance === null) {
            $erreurs['echeance'] = 'Une date, par exemple 13.12.2026.';
        } elseif ($date !== null && $echeance < $date) {
            $erreurs['echeance'] = "L'échéance ne peut pas être avant la date de la facture.";
        }
        if ($numero === null || $date === null || $echeance === null || $erreurs !== []) {
            return [null, $erreurs];
        }
        return [['numero' => $numero, 'date' => $date, 'echeance' => $echeance], []];
    }

    /** « 2026-11-13 » (champ date du navigateur) ou « 13.11.2026 » (navigateur sans champ date). */
    private static function date(string $saisie): ?\DateTimeImmutable
    {
        $t = trim($saisie);
        foreach (['!Y-m-d', '!d.m.Y'] as $forme) {
            $d = \DateTimeImmutable::createFromFormat($forme, $t);
            if ($d !== false && $d->format(substr($forme, 1)) === $t && (int) $d->format('Y') >= 2000 && (int) $d->format('Y') <= 2100) {
                return $d;
            }
        }
        return null;
    }

    /**
     * @param Offre $offre
     * @param list<Genre> $possibles
     * @param array<string, string> $champs
     * @param array<string, string> $erreurs
     */
    private function formulaireNouvelle(Request $requete, array $offre, array $possibles, array $champs, array $erreurs, int $code): Response
    {
        $portee = $this->portee($requete);
        $choix = [];
        foreach ($possibles as $p) {
            $choix[] = $p + ['titre' => $p['genre'] === 'acompte' ? 'Acompte ' . $p['rang'] . ($p['nombre'] === null ? '' : ' sur ' . $p['nombre']) : 'Facture finale'];
        }
        $plan = array_values(array_filter($possibles, static fn (array $p): bool => $p['genre'] === 'acompte'))[0]['pourcent'] ?? null;
        // Ce qui est déjà facturé, en pour cent de l'offre : les parts qui dépassent le reste sont barrées (D-0248).
        $r0 = $this->c->reglages($portee)->lire();
        $total = Totaux::calculer($this->c->offres($portee)->lignes($offre['id']), $r0->tvaPourDixMille, $r0->arrondiCinqCentimes, Rabais::liste($offre['rabais']))['ttc'];
        $deja = $this->c->factures($portee)->dejaFacture($offre['id']);
        $dejaPourcent = $total > 0 ? (int) round($deja * 100 / $total) : 0;
        $restePourcent = max(0, 100 - $dejaPourcent);
        $pourcentages = PlanAcomptes::pourcentages($plan);
        // La part proposée dépasse le reste : la plus grande qui tient, sinon « Autre ».
        if ($deja > 0 && ctype_digit($champs['pourcent'] ?? '') && (int) $champs['pourcent'] > $restePourcent) {
            $tiennent = array_filter($pourcentages, static fn (int $p): bool => $p <= $restePourcent);
            $champs['pourcent'] = $tiennent === [] ? 'chf' : (string) max($tiennent);
        }
        // L'aperçu des choix tels qu'ils sont, s'ils se lisent ; sinon la feuille montre les erreurs sans aperçu.
        $apercu = null;
        if ($offre['client_id'] !== null && $possibles !== []) {
            [$pret] = $this->lireFacturer($requete, $offre, $possibles, $champs);
            $apercu = $pret === null ? null : $this->vueApercu($requete, $offre, $pret);
        }
        return new Response($this->c->twig()->render('facturer.html.twig', [
            // D-0276 : sans IBAN, une fenêtre prévient que la facture n'aura pas de QR-facture.
            'sans_iban' => $this->c->reglages($portee)->lire()->iban === '',
            'offre' => $offre,
            'choix' => $choix,
            'pourcentages' => $pourcentages,
            'factures' => $this->c->factures($portee)->deOffre($offre['id']),
            'deja' => $deja,
            'deja_pourcent' => $dejaPourcent,
            'reste_pourcent' => $restePourcent,
            'champs' => $champs + ['montant' => '', 'libelle' => '', 'montant_unite' => 'pourcent'],
            'erreurs' => $erreurs,
            'offre_numero' => $offre['numero'],
            'apercu' => $apercu,
            'choix_client' => $this->choixDuClient($portee, $offre['id']),
            'm' => $this->c->reglages($portee)->lireMarque(),
            'jeton' => bin2hex(random_bytes(16)),
            // L'échéance proposée suit le genre choisi (revue du 25) : un acompte à 30 jours, la finale selon les conditions.
            'echeances' => [
                'acompte' => PlanAcomptes::echeance($r = $this->c->reglages($portee)->lire()->pourOffre($offre['conditions']), 'acompte', $this->aujourdhui())->format('Y-m-d'),
                'finale' => PlanAcomptes::echeance($r, 'finale', $this->aujourdhui())->format('Y-m-d'),
            ],
        ]), $code);
    }

    /**
     * Les options et variantes de l'offre, pour les cases « Choix du client » de la feuille (E1 A) : les mêmes que sur
     * l'offre, envoyées à la même route (ligne_retenue, retour=facturer).
     *
     * @return list<array{id: int, designation: string, montant: int, retenue: bool, libelle: string}>
     */
    private function choixDuClient(Portee $portee, int $offreId): array
    {
        $lignes = $this->c->offres($portee)->lignes($offreId);
        $noms = array_column($lignes, 'designation', 'id');
        $choix = [];
        foreach ($lignes as $l) {
            $nature = Options::natureEffective($l, $lignes);
            if ($nature === Options::LIGNE) {
                continue;
            }
            $choix[] = ['id' => $l['id'], 'designation' => $l['designation'], 'montant' => Offerte::est($l) ? 0 : Totaux::brut($l), 'retenue' => $l['retenue'] === 1,
                'libelle' => $nature === Options::OPTION ? 'Option' : "Variante de «\u{00A0}" . ($noms[$l['remplace_id'] ?? 0] ?? '') . "\u{00A0}»"];
        }
        return $choix;
    }

    /**
     * @param Facture $f
     * @param array<string, string> $champs
     * @param array<string, string> $erreurs
     */
    private function formulaireEntete(array $f, array $champs, array $erreurs, int $code): Response
    {
        return new Response($this->c->twig()->render('facture_entete.html.twig', ['f' => $f, 'champs' => $champs, 'erreurs' => $erreurs]), $code);
    }
}
