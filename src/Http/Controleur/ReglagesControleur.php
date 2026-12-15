<?php

declare(strict_types=1);

namespace OffreGen\Http\Controleur;

use OffreGen\Adresse\SaisieAdresse;
use OffreGen\Compte\Activite;
use OffreGen\Compte\Demos;
use OffreGen\Compte\LogoRefuse;
use OffreGen\Compte\TraitementLogo;
use OffreGen\Compte\Iban;
use OffreGen\Compte\Marque;
use OffreGen\Compte\PhrasesLettre;
use OffreGen\Compte\Reglages;
use OffreGen\Donnees\Portee;
use OffreGen\Entreprise\RegistreIndisponible;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Flash;
use OffreGen\Http\Formats;
use OffreGen\Http\PageIntrouvable;
use OffreGen\Offre\Saisie;
use OffreGen\Offre\SaisieRefusee;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @phpstan-import-type Offre from \OffreGen\Donnees\DepotOffres
 * @phpstan-import-type Ligne from \OffreGen\Donnees\DepotOffres
 */
final class ReglagesControleur
{
    private const CHAMPS = ['entreprise', 'contact_nom', 'adresse_rue', 'adresse_numero', 'adresse_npa', 'adresse_localite', 'adresse_pays', 'telephone', 'courriel_contact', 'ide', 'iban', 'tva', 'validite_choix', 'validite_jours',
                            'paiement_type', 'paiement_jours_choix', 'paiement_jours', 'paiement_acomptes_choix', 'paiement_acomptes',
                            'escompte_pourcent', 'escompte_jours',
                            'modele', 'couleur_choix', 'couleur',
                            'lettre_appel', 'lettre_offre_debut', 'lettre_offre_fin', 'lettre_facture_debut', 'lettre_facture_fin', 'lettre_partout',
                            'activite'];

    /**
     * Les rubriques du sommaire, dans l'ordre de la maquette validée le 2026-11-12 ; les phrases du document, sorties de
     * Ma marque, viennent après elle (LC-3, L1 A de Xavier, 2026-11-24).
     */
    public const RUBRIQUES = ['entreprise' => 'Mon entreprise', 'marque' => 'Ma marque', 'phrases' => 'Phrases du document', 'conditions' => "Conditions de l'offre", 'tva' => 'TVA et arrondi'];

    /**
     * Les cinq étapes de la mise en route, au premier lancement, au passage d'une démo à l'essai et depuis la carte ou
     * l'envoi d'une offre (lot 15, R22 ; L-1, F-1, T-1 et P-4 de Xavier, 2026-12-01) : l'entreprise, par le registre du
     * commerce ; les coordonnées et la TVA ; le logo ; le modèle et la couleur ; le catalogue (importer ses anciennes
     * offres, ou terminer). L'IBAN, l'arrondi, l'activité et les conditions restent dans les réglages ; « Vos prix » en
     * sort (P-5) : la liste des offres y mène.
     */
    public const ETAPES = ['entreprise' => 'Votre entreprise', 'joindre' => 'Pour vous joindre', 'logo' => 'Votre logo', 'marque' => 'Modèle et couleur', 'catalogue' => 'Votre catalogue'];

    /** La page d'où l'artisan est entré dans la mise en route (?retour=) : « Terminer » y ramène. */
    private const RETOUR = 'mise_en_route_retour';
    /** L'adresse d'une entreprise du registre qui n'a pas passé le contrôle : proposée à l'étape 1, à corriger. */
    private const ADRESSE_REGISTRE = 'registre_adresse';

    public function __construct(private readonly Conteneur $c)
    {
    }

    /**
     * Refonte 2026-12 (prototype, Réglages) : la liste des rubriques et « Mon entreprise » à côté sur PC ; au téléphone,
     * la liste seule.
     */
    public function afficher(Request $requete): Response
    {
        // Un membre d'une entreprise Équipe ne règle pas l'entreprise (D-0109) : ses courriels et son mot de passe.
        if ($this->c->garde()->personneCourante() !== null) {
            return new Response($this->c->twig()->render('reglages_membre.html.twig', ['sommaire' => self::sommaire($this->c, $this->portee($requete))]));
        }
        $portee = $this->portee($requete);
        $r = $this->c->reglages($portee)->lire();
        return $this->page($portee, ['entreprise'], self::RUBRIQUES['entreprise'], $this->champsActuels($portee), $r->arrondiCinqCentimes, [], 200, '/reglages/entreprise', null, false);
    }

    /**
     * Le sommaire : une ligne par rubrique, son résumé, « à compléter » si un champ attendu manque. Sert à la liste des
     * rubriques de chaque écran des réglages (refonte/_reglages_liste.html.twig).
     *
     * @return array{rubriques: array<string, array{complete: bool, resume: string, titre: string}>, completes: int, courriel: string, courriels: string, demo: bool, equipe: string|null}
     */
    public static function sommaire(Conteneur $c, Portee $portee): array
    {
        $r = $c->reglages($portee)->lire();
        $m = $c->reglages($portee)->lireMarque();
        // L'IBAN manque à la section de paiement des factures, pas aux offres (maquette 18, point réglé).
        $manque = array_merge($r->adresse->estVide() ? ['adresse'] : [], $r->tvaPourDixMille > 0 && $r->ide === '' ? ['IDE'] : [], $r->iban === '' ? ['IBAN'] : []);
        $rubriques = [
            'entreprise' => ['complete' => $manque === [],
                // D-0290 : ce qui manque tient en une ligne, « IBAN manquant », sans le nom de l'entreprise devant.
                'resume' => $manque === [] ? $r->entreprise . ' · ' . ($r->localite() !== '' ? $r->localite() : $r->telephone)
                    : mb_strtoupper(mb_substr(self::enumeration($manque), 0, 1)) . mb_substr(self::enumeration($manque), 1)
                        . (count($manque) > 1 ? ' manquants' : ($manque === ['adresse'] ? ' manquante' : ' manquant'))],
            'marque' => ['complete' => true, 'resume' => ($m->logo !== null ? 'Logo' : 'Sans logo') . ' · modèle ' . Marque::MODELES[$m->modele]],
            'phrases' => ['complete' => true, 'resume' => self::resumePhrases($r->lettre)],
            'conditions' => ['complete' => true, 'resume' => 'Valable ' . $r->validiteJours . ' jours · ' . $r->resumePaiement()],
            'tva' => ['complete' => $r->tvaDefinie,
                'resume' => (!$r->tvaDefinie ? 'TVA non définie' : ($r->tvaPourDixMille > 0 ? 'Assujetti ' . Formats::taux($r->tvaPourDixMille) : 'Non assujetti')) . ' · ' . ($r->arrondiCinqCentimes ? 'arrondi aux 5 centimes' : 'au centime')],
        ];
        foreach ($rubriques as $cle => $x) {
            $rubriques[$cle]['titre'] = self::RUBRIQUES[$cle];
        }
        $artisan = $c->artisans()->parId($portee->artisanId);
        return [
            'rubriques' => $rubriques,
            'completes' => count(array_filter($rubriques, static fn (array $x): bool => $x['complete'])),
            // L'adresse de qui est connecté : un membre lit la sienne, pas celle du titulaire (comptes Équipe).
            'courriel' => $c->garde()->personneCourante() !== null ? (string) ($c->personnes()->parId((int) $c->garde()->personneCourante())['courriel'] ?? '') : ($artisan['courriel'] ?? ''),
            // Le résumé de « Courriels » dit le réglage : un texte fixe disait « Prévenu » même case décochée (campagne Haiku, 09.12).
            'courriels' => $c->reglages($portee)->courrielOffrePrete() ? 'Prévenu quand une offre est prête' : 'Pas prévenu quand une offre est prête',
            'demo' => ($artisan['demo'] ?? 0) === 1,
            // La rubrique « Équipe » et son résumé, pour une entreprise abonnée à Équipe seulement (D-0127) ; null sinon.
            'equipe' => ColleguesControleur::equipeOuverte($c, $portee) ? self::places($c->personnes()->placesPrises($portee)) : null,
        ];
    }

    /** « 2 places prises sur 3 ». */
    private static function places(int $prises): string
    {
        return $prises . ' place' . ($prises > 1 ? 's prises' : ' prise') . ' sur ' . ColleguesControleur::PLACES;
    }

    /** Une rubrique seule à l'écran ; chaque changement s'y enregistre seul (app.js). */
    public function rubrique(Request $requete, string $nom): Response
    {
        $portee = $this->portee($requete);
        $r = $this->c->reglages($portee)->lire();
        // Ouverte depuis une offre (« Conditions par défaut ») : le retour y ramène (visite du 2026-12-11).
        $offre = $requete->query->getInt('offre');
        return $this->page($portee, [$nom], self::RUBRIQUES[$nom], $this->champsActuels($portee), $r->arrondiCinqCentimes, [], 200, '/reglages/' . $nom, null, true, $offre > 0 ? $offre : null);
    }

    /**
     * Enregistre les champs reçus, et eux seuls : les autres gardent leur valeur. Ainsi chaque rubrique,
     * et chaque champ de l'enregistrement automatique, part sans le reste du formulaire. app.js demande une
     * réponse en JSON ; sans JavaScript, retour à la rubrique d'où vient le formulaire.
     */
    public function enregistrer(Request $requete): Response
    {
        $portee = $this->portee($requete);
        [$erreurs, $champs, $arrondi] = $this->sauver($requete, $portee);
        $retour = $requete->request->getString('retour');
        $rubrique = str_starts_with($retour, '/reglages/') ? substr($retour, strlen('/reglages/')) : '';
        $json = str_contains((string) $requete->headers->get('Accept'), 'application/json');
        if ($erreurs !== []) {
            if ($json) {
                return new JsonResponse(['ok' => false, 'erreurs' => $erreurs], 422);
            }
            $sections = array_key_exists($rubrique, self::RUBRIQUES) ? [$rubrique] : array_keys(self::RUBRIQUES);
            $titre = array_key_exists($rubrique, self::RUBRIQUES) ? self::RUBRIQUES[$rubrique] : 'Réglages';
            return $this->page($portee, $sections, $titre, $champs, $arrondi, $erreurs, 422, $retour, null);
        }
        if ($json) {
            return new JsonResponse(['ok' => true]);
        }
        Flash::dire($requete, 'info', 'Réglages enregistrés');
        if ($retour === '/bienvenue/marque') {
            // Modèle choisi depuis son aperçu, pendant l'assistant : retour à l'étape.
            return new RedirectResponse($retour, 303);
        }
        return new RedirectResponse(array_key_exists($rubrique, self::RUBRIQUES) ? '/reglages/' . $rubrique : '/reglages', 303);
    }

    /**
     * « Voir en grand » : le vrai document dans le modèle demandé, avec le logo et la couleur de l'artisan
     * et sa dernière offre (un exemple s'il n'en a pas). Rien n'est enregistré.
     */
    public function apercuModele(Request $requete, string $modele): Response
    {
        $portee = $this->portee($requete);
        [$offre, $lignes] = $this->offreDApercu($portee);
        $m = $this->c->reglages($portee)->lireMarque();
        $apercu = new Marque($modele, $m->couleurChoisie, $m->logo, $m->couleurDuLogo);
        $assistant = $requete->query->getString('depuis') === 'bienvenue';
        return new Response($this->c->twig()->render('modele_apercu.html.twig', (new OffreControleur($this->c))->vueDocument($portee, $offre, $lignes, $apercu) + [
            'modele' => $modele,
            'modeles' => Marque::MODELES,
            'choisi' => $m->modele,
            'retour' => $assistant ? '/bienvenue/marque' : '/reglages/marque',
            'depuis' => $assistant ? '?depuis=bienvenue' : '',
        ]));
    }

    /**
     * L'offre montrée dans les aperçus de modèle : la dernière de l'artisan, ou l'exemple s'il n'a rien dicté.
     *
     * @return array{Offre, list<Ligne>}
     */
    private function offreDApercu(Portee $portee): array
    {
        $offres = $this->c->offres($portee);
        $offre = $offres->liste(1)[0] ?? null;
        $lignes = $offre === null ? [] : $offres->lignes($offre['id']);
        return $offre === null || $lignes === [] ? self::exemple($this->c->horloge()->now()) : [$offre, $lignes];
    }

    /**
     * Les vignettes de « Ma marque » (2a, 2026-11-19) : le vrai document de chaque modèle, dans la couleur de l'artisan.
     * app.js les réduit à la largeur de leur case et change leur couleur au toucher d'une pastille.
     *
     * @return array<string, string> le HTML de chaque modèle, par clé
     */
    private function vignettes(Portee $portee, Marque $m): array
    {
        [$offre, $lignes] = $this->offreDApercu($portee);
        $vue = new OffreControleur($this->c);
        $html = [];
        foreach (array_keys(Marque::MODELES) as $cle) {
            $html[$cle] = $this->c->twig()->render('_vignette_modele.html.twig',
                $vue->vueDocument($portee, $offre, $lignes, new Marque($cle, $m->couleurChoisie, $m->logo, $m->couleurDuLogo)));
        }
        return $html;
    }

    /**
     * Une petite offre de peintre, pour l'aperçu d'un compte qui n'a encore rien dicté.
     *
     * @return array{array{id: int, numero: int, enregistrement_id: null, titre: string, client_id: null, client_nom: string, client_adresse: string, client_dicte: null, lieu_dicte: null, cree_le: string, modifiee_le: null, envoyee_le: null, postes_coupes: int, chantier_adresse: null, chantier_contact: null, chantier_acces: null, debut_travaux: null, duree_travaux: null, non_compris: null, visite_le: null, rabais: null, conditions: null, texte_avant: null, texte_apres: null, representant_id: null, representant_nom: null, representant_adresse: null, offre_adressee: string, factures_adressees: string, premier_envoi_le: null, acceptee_le: null, acceptee_apres_relance: int, refusee_le: null, refus_motif: null, classee_le: null, rouverte_le: null, archivee_le: null, rappel_reporte_au: null, relances_depuis_envoi: int, derniere_relance_le: null, version_empreinte: null, envoyee_empreinte: null, tva_figee: null, arrondi_fige: null, dicte_par: null}, list<array{id: int, offre_id: int, rang: int, designation: string, quantite_milliemes: int, unite: string, prix_centimes: int, offerte: int, a_verifier: int, entendu: null, produit_id: null, categorie: string, tva_pour_dix_mille: null, tva_ligne: null, prix_dicte_centimes: null, prix_catalogue: null, piece: null, nature: string, remplace_id: null, retenue: int}>}
     */
    private static function exemple(\DateTimeImmutable $maintenant): array
    {
        $offre = ['id' => 0, 'numero' => 1, 'enregistrement_id' => null, 'titre' => 'Rafraîchissement du séjour', 'client_id' => null,
                  'client_nom' => 'Madame Exemple', 'client_adresse' => "Rue de l'Exemple 1\n2800 Delémont", 'client_dicte' => null, 'lieu_dicte' => null,
                  'cree_le' => $maintenant->format('Y-m-d H:i:s'), 'modifiee_le' => null, 'envoyee_le' => null, 'postes_coupes' => 0,
                  'chantier_adresse' => null, 'chantier_contact' => null, 'chantier_acces' => null, 'debut_travaux' => null, 'duree_travaux' => null, 'non_compris' => null, 'visite_le' => null, 'rabais' => null, 'conditions' => null, 'texte_avant' => null, 'texte_apres' => null,
            'representant_id' => null, 'representant_nom' => null, 'representant_adresse' => null, 'offre_adressee' => 'representant', 'factures_adressees' => 'pa',
            'premier_envoi_le' => null, 'acceptee_le' => null, 'acceptee_apres_relance' => 0, 'refusee_le' => null, 'refus_motif' => null,
            'classee_le' => null, 'rouverte_le' => null, 'archivee_le' => null, 'rappel_reporte_au' => null, 'relances_depuis_envoi' => 0, 'derniere_relance_le' => null,
            'version_empreinte' => null, 'envoyee_empreinte' => null, 'tva_figee' => null, 'arrondi_fige' => null, 'dicte_par' => null];
        $lignes = [];
        foreach ([['Préparation', 'Protection des sols et des meubles', 1000, 'forfait', 18000],
                  ['Préparation', 'Ponçage et rebouchage des murs', 42000, 'm²', 900],
                  ['Peinture', 'Peinture murale, deux couches', 42000, 'm²', 1850],
                  ['Peinture', 'Peinture du plafond', 18000, 'm²', 2100]] as $i => [$categorie, $designation, $quantite, $unite, $prix]) {
            $lignes[] = ['id' => $i + 1, 'offre_id' => 0, 'rang' => $i + 1, 'designation' => $designation, 'quantite_milliemes' => $quantite,
                         'unite' => $unite, 'prix_centimes' => $prix, 'offerte' => 0, 'a_verifier' => 0, 'entendu' => null, 'produit_id' => null, 'categorie' => $categorie, 'tva_pour_dix_mille' => null, 'tva_ligne' => null, 'prix_dicte_centimes' => null, 'prix_catalogue' => null, 'piece' => null, 'nature' => 'ligne', 'remplace_id' => null, 'retenue' => 0];
        }
        return [$offre, $lignes];
    }

    /** Une étape de la mise en route. ?retour= : la page où « Terminer » ramène. */
    public function etape(Request $requete, string $nom): Response
    {
        $portee = $this->portee($requete);
        $retour = $requete->query->getString('retour');
        if (self::retourPermis($retour)) {
            $requete->getSession()->set(self::RETOUR, $retour);
        }
        if ($nom === 'entreprise') {
            return $this->etapeEntreprise($requete, $portee);
        }
        $r = $this->c->reglages($portee)->lire();
        return $this->page($portee, [$nom], self::ETAPES[$nom], $this->champsActuels($portee), $r->arrondiCinqCentimes, [], 200, '', $nom);
    }

    /** Un chemin de l'application, sans hôte ni paramètre : rien d'autre ne sert de retour. */
    private static function retourPermis(string $retour): bool
    {
        return preg_match('#^/(?!/)[A-Za-z0-9/_-]*$#', $retour) === 1;
    }

    /**
     * L'étape 1 : la recherche au registre, l'entreprise reprise, ou la saisie à la main (bienvenue_entreprise.html.twig).
     *
     * @param array<string, string> $erreurs
     * @param array<string, string>|null $champs les champs reçus, quand un envoi est refusé
     * @param string|null $mode imposé après un envoi refusé ; sinon, il se déduit de la demande et du compte
     */
    private function etapeEntreprise(Request $requete, Portee $portee, array $erreurs = [], int $code = 200, ?array $champs = null, ?string $mode = null): Response
    {
        $q = $requete->query;
        $actuels = $this->champsActuels($portee);
        $artisan = $this->c->artisans()->parId($portee->artisanId);
        $provisoire = $artisan !== null && Demos::estNomProvisoire($artisan['entreprise'], $artisan['metier'], $artisan['metier_saisi']);
        $panne = $q->getBoolean('panne');
        $mode ??= match (true) {
            $q->has('q') || $q->getBoolean('chercher') => 'cherche',
            $q->getString('saisie') === 'main' => 'main',
            $this->c->reglages($portee)->repriseDuRegistre() => 'repris',
            // Une entreprise déjà tapée (avant ce lot, ou à la main) : ses champs, pas la recherche.
            !$provisoire && $actuels['adresse_npa'] !== '' => 'main',
            default => 'cherche',
        };
        $resultats = null;
        if ($mode === 'cherche' && $q->has('q')) {
            try {
                $resultats = array_map(static fn ($e): array => $e->versJson(), RegistreControleur::chercher($this->c, $requete, $q->getString('q')));
            } catch (RegistreIndisponible) {
                [$mode, $panne] = ['main', true];
            }
        }
        if ($mode === 'repris' && $champs === null) {
            $proposee = $requete->getSession()->remove(self::ADRESSE_REGISTRE);
            if (is_array($proposee)) {
                $actuels = array_merge($actuels, array_map('strval', array_intersect_key($proposee, array_flip(['adresse_rue', 'adresse_numero', 'adresse_npa', 'adresse_localite']))));
            }
        }
        return new Response($this->c->twig()->render('bienvenue_entreprise.html.twig', [
            'mode' => $mode,
            'champs' => $champs ?? $actuels,
            'erreurs' => $erreurs,
            // Le nom tapé au rendez-vous ; le nom provisoire d'un compte préparé (« Peintre ») ne se cherche pas.
            'q' => $q->has('q') ? $q->getString('q') : ($provisoire ? '' : $actuels['entreprise']),
            'resultats' => $resultats,
            'panne' => $panne,
            'numero' => 1,
            'total' => count(self::ETAPES),
            'suivante' => self::suivante('entreprise'),
        ]), $code);
    }

    /**
     * Une entreprise touchée dans les résultats du registre (R19, R20) : son nom et son IDE, tels quels et figés ; son
     * adresse aussi si elle passe le contrôle, sinon proposée à l'étape 1. Les valeurs viennent de l'écran : le registre
     * n'est pas rappelé (B-1 : ce que l'artisan y met est son affaire ; le figé protège d'une faute de frappe).
     */
    public function reprendre(Request $requete): RedirectResponse
    {
        $portee = $this->portee($requete);
        $p = $requete->request;
        $nom = Saisie::texte($p->getString('nom'), 190);
        if ($nom === null) {
            return new RedirectResponse('/bienvenue/entreprise?chercher=1', 303);
        }
        $champsAdresse = ['adresse_rue' => $p->getString('rue'), 'adresse_numero' => $p->getString('numero'), 'adresse_npa' => $p->getString('npa'),
                          'adresse_localite' => $p->getString('localite'), 'adresse_pays' => 'CH'];
        [$adresse, $erreurs] = SaisieAdresse::lire($champsAdresse, 'adresse_');
        $valable = $adresse !== null && $erreurs === [] && !$adresse->estVide();
        $this->c->reglages($portee)->reprendreDuRegistre($nom, Reglages::ide($p->getString('ide')) ?? '', $valable ? $adresse : null, $this->c->horloge()->now());
        if (!$valable) {
            $requete->getSession()->set(self::ADRESSE_REGISTRE, $champsAdresse);
        }
        return new RedirectResponse('/bienvenue/entreprise', 303);
    }

    /** « Continuer » ou « Suivant » : enregistre l'étape, passe à la suivante. La cinquième termine la mise en route. */
    public function enregistrerEtape(Request $requete, string $nom): Response
    {
        $portee = $this->portee($requete);
        if ($nom === 'catalogue') {
            return $this->terminer($requete, $portee, $requete->request->getString('suite') === 'importer' ? '/import-catalogue' : null);
        }
        // À l'étape 1, l'entreprise tapée à la main (R21) quitte le registre ; le nom et l'adresse y sont exigés.
        $main = $nom === 'entreprise' && $requete->request->getString('saisie') === 'main';
        [$erreurs, $champs, $arrondi] = $this->sauver($requete, $portee, $main, $nom === 'entreprise');
        if ($erreurs !== []) {
            return $nom === 'entreprise'
                ? $this->etapeEntreprise($requete, $portee, $erreurs, 422, $champs, $main ? 'main' : 'repris')
                : $this->page($portee, [$nom], self::ETAPES[$nom], $champs, $arrondi, $erreurs, 422, '', $nom);
        }
        if ($main) {
            $this->c->reglages($portee)->oublierRegistre();
        }
        $suivante = self::suivante($nom);
        return $suivante === null ? $this->terminer($requete, $portee, null) : new RedirectResponse('/bienvenue/' . $suivante, 303);
    }

    /**
     * L'étape qui suit, où mènent « Continuer », « Suivant » et « Passer » ; null après la dernière. « Passer » est un
     * lien vers elle : il n'enregistre rien et ne quitte jamais la mise en route d'un coup (Xavier, 2026-12-04 : « il
     * faut que ce soit passer »). Seul « Terminer », à la cinquième étape, la termine.
     */
    private static function suivante(string $nom): ?string
    {
        $etapes = array_keys(self::ETAPES);
        return $etapes[(int) array_search($nom, $etapes, true) + 1] ?? null;
    }

    /**
     * La mise en route est faite : retour à la page d'où l'artisan est venu, sinon aux offres, où « Terminer » dit que
     * le compte est prêt (le message renvoie au micro : relecture du 2026-11-22).
     *
     * @param string|null $vers une page imposée (l'import des anciennes offres)
     */
    private function terminer(Request $requete, Portee $portee, ?string $vers): RedirectResponse
    {
        $this->c->reglages($portee)->marquerAssistantFait($this->c->horloge()->now());
        $retour = $requete->getSession()->remove(self::RETOUR);
        if ($vers !== null) {
            return new RedirectResponse($vers, 303);
        }
        if (is_string($retour) && self::retourPermis($retour)) {
            return new RedirectResponse($retour, 303);
        }
        $textes = $this->c->textes();
        Flash::dire($requete, 'info', html_entity_decode(strip_tags($textes->texte('e.fin.titre') . '. ' . $textes->texte('e.fin.texte')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return new RedirectResponse('/', 303);
    }

    /**
     * Les champs reçus par-dessus les valeurs actuelles, validés ensemble ; enregistrés s'ils sont justes. Une entreprise
     * reprise du registre garde son nom et son IDE (R20), sauf saisie à la main (R21).
     *
     * @param bool $adresseExigee l'étape 1 de la mise en route : le NPA et la localité sont exigés
     * @return array{array<string, string>, array<string, string>, bool} erreurs, champs, arrondi
     */
    private function sauver(Request $requete, Portee $portee, bool $saisieMain = false, bool $adresseExigee = false): array
    {
        $champs = $this->champsActuels($portee);
        $avant = $champs;
        // L'activité d'avant cet envoi : les phrases de Lettre de l'écran, reçues ou reprises, sont dans ses mots. Les
        // comparer à celles d'une activité qui change ici les ferait enregistrer comme tapées (revue du 2026-11-22).
        $activiteAvant = Activite::lire($champs['activite']);
        $recus = $requete->request;
        // Les phrases du document : un champ phrase_<clé> par phrase de PhrasesLettre::DOCUMENT.
        $phrases = array_map(static fn (string $cle): string => 'phrase_' . $cle, array_keys(PhrasesLettre::DOCUMENT));
        foreach ([...self::CHAMPS, ...$phrases] as $nom) {
            if ($recus->has($nom)) {
                $champs[$nom] = $recus->getString($nom);
            }
        }
        if (!$saisieMain && $this->c->reglages($portee)->repriseDuRegistre()) {
            $champs['entreprise'] = $avant['entreprise'];
            $champs['ide'] = $avant['ide'];
        }
        // 2b : une version plus foncée prise d'un toucher dans l'encadré sous la couleur. Sans JavaScript, son bouton envoie
        // le formulaire ; une valeur invalide tombe dans le contrôle de la couleur, plus bas.
        if ($recus->has('couleur_prise')) {
            $champs['couleur_choix'] = 'autre';
            $champs['couleur'] = $recus->getString('couleur_prise');
        }
        // Un nombre tapé sans son choix (formulaire ancien) vaut « Autre » : sinon le choix actuel l'emporterait.
        foreach (['validite_jours' => 'validite_choix', 'paiement_jours' => 'paiement_jours_choix', 'paiement_acomptes' => 'paiement_acomptes_choix'] as $tape => $choix) {
            if ($recus->has($tape) && !$recus->has($choix)) {
                $champs[$choix] = 'autre';
            }
        }
        $r = $this->c->reglages($portee)->lire();
        $arrondi = $recus->has('arrondi') ? $recus->getString('arrondi') === '1' : $r->arrondiCinqCentimes;
        $erreurs = [];
        $reglages = null;
        // L'activité du compte (Compte\Activite) : une des trois, rien d'autre. Elle vit sur le compte, pas dans Reglages.
        $activite = Activite::tryFrom($champs['activite']);
        try {
            $reglages = Reglages::depuisSaisie($champs, $arrondi, $activiteAvant);
        } catch (SaisieRefusee $e) {
            $erreurs = $e->erreurs;
        }
        if ($activite === null) {
            $erreurs['activite'] = 'Choisissez votre activité.';
        }
        if ($adresseExigee && $reglages !== null) {
            $erreurs += array_filter(['adresse_npa' => $reglages->adresse->npa === '' ? 'Indiquez le NPA.' : null,
                                      'adresse_localite' => $reglages->adresse->localite === '' ? 'Indiquez la localité.' : null]);
        }
        $couleur = Marque::couleurValide($champs['couleur_choix'] === 'autre' ? $champs['couleur'] : $champs['couleur_choix']);
        if ($couleur === null) {
            $erreurs['couleur'] = 'Une couleur de la forme #1D4E89.';
        }
        if ($reglages !== null && $erreurs === []) {
            $this->c->reglages($portee)->enregistrer($reglages);
            $this->c->reglages($portee)->enregistrerMarque(Marque::modeleValide($champs['modele']), $couleur);
            // Le compte de la session, et lui seul. Ni le métier, ni le catalogue, ni les offres ne changent.
            if ($activite !== null && $recus->has('activite')) {
                $this->c->artisans()->changerActivite($portee->artisanId, $activite);
            }
        }
        return [$erreurs, $champs, $arrondi];
    }

    /**
     * Les phrases du document à l'écran de « Ma marque », par document : nom, moment, pastilles et phrase d'origine dans
     * les mots de l'activité (MAQUETTE-lettre-phrases-auto.html, M3 A : repliées).
     *
     * @return array{offre: list<array{cle: string, nom: string, quand: string, pastilles: list<string>, origine: string}>, facture: list<array{cle: string, nom: string, quand: string, pastilles: list<string>, origine: string}>}
     */
    private static function phrasesDocument(Activite $activite): array
    {
        $phrases = ['offre' => [], 'facture' => []];
        foreach (PhrasesLettre::DOCUMENT as $cle => $p) {
            $phrases[$p['doc']][] = ['cle' => $cle, 'nom' => PhrasesLettre::nomPhrase($cle, $activite), 'quand' => $p['quand'],
                'pastilles' => $p['pastilles'], 'origine' => PhrasesLettre::origine($cle, $activite)];
        }
        return $phrases;
    }

    /** « Dans Lettre seulement », ou « Dans les douze modèles · 2 phrases réécrites ». */
    private static function resumePhrases(PhrasesLettre $p): string
    {
        $reecrites = count(array_intersect_key($p->reecrites, PhrasesLettre::DOCUMENT));
        return ($p->partout ? 'Dans les douze modèles' : 'Dans Lettre seulement')
            . ($reecrites > 0 ? ' · ' . $reecrites . ' phrase' . ($reecrites > 1 ? 's réécrites' : ' réécrite') : '');
    }

    /**
     * « adresse », « adresse et IDE », « adresse, IDE et IBAN ».
     *
     * @param non-empty-list<string> $mots
     */
    private static function enumeration(array $mots): string
    {
        $dernier = array_pop($mots);
        return $mots === [] ? $dernier : implode(', ', $mots) . ' et ' . $dernier;
    }

    /** @return array<string, string> les réglages actuels, sous la forme des champs de l'écran */
    private function champsActuels(Portee $portee): array
    {
        $r = $this->c->reglages($portee)->lire();
        $m = $this->c->reglages($portee)->lireMarque();
        $activite = Activite::lire($this->c->artisans()->parId($portee->artisanId)['activite'] ?? null);
        return ['entreprise' => $r->entreprise, 'contact_nom' => $r->contactNom, 'activite' => $activite->value,
                'adresse_rue' => $r->adresse->rue, 'adresse_numero' => $r->adresse->numero, 'adresse_npa' => $r->adresse->npa,
                'adresse_localite' => $r->adresse->localite, 'adresse_pays' => $r->adresse->pays,
                // Montrée seulement (elle n'est pas dans CHAMPS) : l'adresse d'avant, à reporter dans les champs.
                'adresse_ancienne' => $this->c->reglages($portee)->adresseAReprendre(),
                'telephone' => $r->telephone, 'courriel_contact' => $r->courrielContact,
                'ide' => $r->ide, 'iban' => Iban::lisible($r->iban),
                // Vide tant que la TVA n'est pas définie (R24) : enregistrer une autre rubrique ne la fixe pas à 0.
                'tva' => $r->tvaDefinie ? (string) $r->tvaPourDixMille : '',
                'modele' => $m->modele,
                'couleur_choix' => in_array($m->couleur(), self::teintes($m), true) ? $m->couleur() : 'autre',
                'couleur' => $m->couleur()] + $r->conditions()->versChamps() + $r->lettre->versChamps($activite);
    }

    private function portee(Request $requete): Portee
    {
        return new Portee($requete->attributes->getInt('_artisan'));
    }

    /** Le logo de l'artisan connecté, et de lui seul : l'adresse ne prend aucun paramètre. */
    public function logo(Request $requete): Response
    {
        $m = $this->c->reglages(new Portee($requete->attributes->getInt('_artisan')))->lireMarque();
        $chemin = $m->logo === null ? null : $this->c->dossierLogos() . '/' . basename($m->logo);
        if ($chemin === null || !is_file($chemin)) {
            throw new PageIntrouvable();
        }
        $reponse = new BinaryFileResponse($chemin, 200, ['Content-Type' => 'image/jpeg']);
        // L'adresse change avec le fichier (?v=…) : le navigateur peut le garder.
        $reponse->headers->set('Cache-Control', 'private, max-age=86400');
        return $reponse;
    }

    /** La couleur des documents de l'artisan connecté, en CSS (voir Marque::css). */
    public function css(Request $requete): Response
    {
        $m = $this->c->reglages(new Portee($requete->attributes->getInt('_artisan')))->lireMarque();
        // ?apercu=#B23A2E : la couleur touchée, avant que l'enregistrement revienne (2a). Rien n'est écrit.
        $apercu = Marque::couleurValide($requete->query->getString('apercu'));
        if ($apercu !== null) {
            $m = new Marque($m->modele, $apercu, $m->logo, $m->couleurDuLogo);
        }
        return new Response($m->css(), 200, ['Content-Type' => 'text/css; charset=utf-8', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** Nouveau logo : contrôlé, réencodé, rangé hors du site public ; sa couleur devient celle des documents. */
    public function envoyerLogo(Request $requete): RedirectResponse
    {
        $portee = new Portee($requete->attributes->getInt('_artisan'));
        $fichier = $requete->files->get('logo');
        // Un fichier plus lourd que la limite d'envoi de PHP n'arrive pas jusqu'ici : il se dit trop lourd, comme un
        // fichier de plus de 5 Mo (Xavier, 2026-12-05). Si cette limite est sous 5 Mo, c'est le site qui est mal réglé :
        // le journal le dit (docs/DEPLOIEMENT.md, réglages du site).
        if ($fichier instanceof UploadedFile && in_array($fichier->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $this->c->journal()->error('Logo refusé par la limite d\'envoi de PHP (upload_max_filesize = ' . ini_get('upload_max_filesize') . ') : elle doit dépasser 5 Mo.');
            Flash::dire($requete, 'erreur', TraitementLogo::TROP_LOURD);
            return new RedirectResponse(self::retourDuLogo($requete), 303);
        }
        if (!$fichier instanceof UploadedFile || !$fichier->isValid()) {
            Flash::dire($requete, 'erreur', 'Choisissez une image PNG ou JPEG.');
            return new RedirectResponse(self::retourDuLogo($requete), 303);
        }
        $dossier = $this->c->dossierLogos();
        if (!is_dir($dossier)) {
            mkdir($dossier, 0700, true);
        }
        $nom = $portee->artisanId . '-' . bin2hex(random_bytes(6)) . '.jpg';
        $logos = $this->c->traitementLogo();
        try {
            $logos->preparer($fichier->getPathname(), "$dossier/$nom");
        } catch (LogoRefuse $e) {
            // Le serveur web ne peut pas lancer ffmpeg : aucun logo ne passera tant que le site n'est pas réglé. Au
            // journal, donc en alerte (logos refusés en production sans trace, 2026-12-05).
            if ($e->getMessage() === TraitementLogo::SERVEUR) {
                $this->c->journal()->error('Logo : le site web ne peut pas lancer ffmpeg (proc_open fermée ?). Aucun logo ne peut être enregistré.');
            }
            Flash::dire($requete, 'erreur', $e->getMessage());
            return new RedirectResponse(self::retourDuLogo($requete), 303);
        }
        chmod("$dossier/$nom", 0600);
        $ancien = $this->c->reglages($portee)->lireMarque()->logo;
        $this->c->reglages($portee)->changerLogo($nom, $logos->couleurDominante("$dossier/$nom"));
        $this->effacer($ancien);
        Flash::dire($requete, 'info', 'Logo enregistré');
        return new RedirectResponse(self::retourDuLogo($requete), 303);
    }

    public function retirerLogo(Request $requete): RedirectResponse
    {
        $portee = new Portee($requete->attributes->getInt('_artisan'));
        $ancien = $this->c->reglages($portee)->lireMarque()->logo;
        $this->c->reglages($portee)->changerLogo(null, null);
        $this->effacer($ancien);
        Flash::dire($requete, 'info', 'Logo retiré');
        return new RedirectResponse(self::retourDuLogo($requete), 303);
    }

    /** Seules trois adresses : la rubrique Marque, ou les étapes Logo et Marque de l'assistant. */
    private static function retourDuLogo(Request $requete): string
    {
        $retour = $requete->request->getString('retour');
        return in_array($retour, ['/bienvenue/logo', '/bienvenue/marque'], true) ? $retour : '/reglages/marque';
    }

    private function effacer(?string $logo): void
    {
        $chemin = $logo === null ? null : $this->c->dossierLogos() . '/' . basename($logo);
        if ($chemin !== null && is_file($chemin)) {
            unlink($chemin);
        }
    }

    /** Le modèle marqué « Proposé pour votre métier » ; aucun pour un compte sans métier, ou d'un métier « autre ». */
    private function modelePropose(Portee $portee): ?string
    {
        $metier = $this->c->artisans()->parId($portee->artisanId)['metier'] ?? null;
        return $metier === null || $metier === 'autre' ? null : Marque::pourMetier($metier);
    }

    /**
     * L'encadré sous la couleur (2b) : pour une couleur tapée, ou celle du logo, sous 7:1 ; jamais pour les six couleurs
     * proposées (maquette du 5e tour du chantier responsive). Contrastes déjà écrits pour l'écran.
     *
     * @param array<string, string> $champs
     * @return array{contraste: float, rapport: string, bien: string, bien_rapport: string, visible: string, visible_rapport: string}|null
     */
    private static function avisCouleur(array $champs): ?array
    {
        $choix = $champs['couleur_choix'] ?? '';
        $couleur = Marque::couleurValide($choix === 'autre' ? ($champs['couleur'] ?? '') : $choix);
        $p = $couleur === null || in_array($couleur, Marque::TEINTES, true) ? null : Marque::propositions($couleur);
        return $p === null ? null : $p + [
            'rapport' => Marque::rapport($p['contraste']),
            'bien_rapport' => Marque::rapport(Marque::contraste($p['bien'], '#FFFFFF')),
            'visible_rapport' => Marque::rapport(Marque::contraste($p['visible'], '#FFFFFF')),
        ];
    }

    /** @return list<string> la couleur du logo d'abord, puis les couleurs proposées */
    private static function teintes(Marque $m): array
    {
        return array_values(array_unique(array_filter([$m->couleurDuLogo, ...Marque::TEINTES])));
    }

    /**
     * La rubrique (ou l'étape de l'assistant) avec ses champs.
     *
     * @param list<string> $sections rubriques montrées (_reglages_<rubrique>.html.twig)
     * @param array<string, string> $champs
     * @param array<string, string> $erreurs
     * @param string|null $etape l'étape de l'assistant, null dans les réglages
     */
    private function page(Portee $portee, array $sections, string $titre, array $champs, bool $arrondi, array $erreurs, int $code, string $retour, ?string $etape, bool $choisi = true, ?int $offreRetour = null): Response
    {
        $marque = $this->c->reglages($portee)->lireMarque();
        $assistant = null;
        if ($etape !== null) {
            $etapes = array_keys(self::ETAPES);
            $assistant = ['etapes' => $etapes, 'numero' => (int) array_search($etape, $etapes, true) + 1, 'total' => count($etapes), 'suivante' => self::suivante($etape), 'precedente' => $etapes[(int) array_search($etape, $etapes, true) - 1] ?? null];
        }
        return new Response($this->c->twig()->render('reglages_rubrique.html.twig', [
            'sections' => $sections,
            'titre' => $titre,
            'retour' => $retour,
            'assistant' => $assistant,
            'champs' => $champs,
            'arrondi' => $arrondi,
            'erreurs' => $erreurs,
            'validites' => Reglages::VALIDITES_PROPOSEES,
            'types' => Reglages::TYPES_PAIEMENT,
            'delais' => Reglages::DELAIS_PROPOSES,
            'acomptes' => array_map(static fn (array $a): string => implode(',', $a), Reglages::ACOMPTES_PROPOSES),
            'phrase' => $this->c->activiteCourante()->dire($this->c->reglages($portee)->lire()->conditionsPaiement()),
            'marque' => $marque,
            'teintes' => self::teintes($marque),
            'modeles' => Marque::MODELES,
            'familles' => Marque::FAMILLES,
            'propose' => $this->modelePropose($portee),
            'vignettes' => in_array('marque', $sections, true) ? $this->vignettes($portee, $marque) : [],
            'proposees' => Marque::TEINTES,
            'tournures' => PhrasesLettre::tournures($this->c->activiteCourante()),
            'phrases' => self::phrasesDocument($this->c->activiteCourante()),
            'activites' => Activite::cases(),
            'avis' => self::avisCouleur($champs),
            // Nom et IDE figés, repris du registre du commerce (R20).
            'registre' => $this->c->reglages($portee)->repriseDuRegistre(),
            // La liste des rubriques à côté (refonte 2026-12) ; pas dans l'assistant du premier lancement.
            'sommaire' => $etape === null ? self::sommaire($this->c, $portee) : null,
            'choisi' => $choisi,
            'offre_retour' => $offreRetour,
            // La grille du téléphone (refonte/_reglages_cases.html.twig) : le point jaune de « Mes prix ».
            'sans_prix' => $choisi ? 0 : count(array_filter($this->c->produits($portee)->tous(), static fn (array $p): bool => $p['prix_centimes'] === 0)),
            // Les rubriques préparées d'avance au téléphone (D-0379) : leur version, sur la grille seulement.
            'version_reglages' => $choisi || $etape !== null ? '' : $this->versionReglages($portee),
        ]), $code);
    }

    /**
     * La version de ce que montrent les rubriques de la grille (D-0379, piste A de MAQUETTE-chargement) : le téléphone
     * garde les rubriques préparées d'avance et ne les redemande que si elle change. Elle change avec un réglage, le logo
     * ou le modèle, l'abonnement ou l'essai, les offres (le bilan de l'essai), et chaque jour (Xavier : « que si un changement a eu lieu ou une fois par jour »). Les colonnes secrètes du compte n'y
     * entrent pas, même hachées. La session n'y entre pas : le jeton des formulaires change de masque à chaque page,
     * et le service worker efface les copies à chaque connexion et déconnexion (sw.js, ENTREES).
     */
    private function versionReglages(Portee $portee): string
    {
        $id = $portee->artisanId;
        $compte = array_filter($this->c->artisans()->parId($id) ?? [], static fn (string $cle): bool => preg_match('/passe|jeton|secret|cle|code|totp/i', $cle) !== 1, ARRAY_FILTER_USE_KEY);
        $offres = $this->c->offres($portee)->liste();
        return substr(sha1((string) json_encode([
            $compte,
            serialize($this->c->reglages($portee)->lire()),
            serialize($this->c->reglages($portee)->lireMarque()),
            $this->c->reglages($portee)->courrielOffrePrete(),
            $this->c->etatCompteGratuit($id),
            $this->c->droitDeDicter()->pour($id)['abonnement']['etat'] ?? null,
            count($offres),
            max(array_merge([''], array_map(static fn (array $o): string => $o['modifiee_le'] ?? '', $offres))),
            $this->c->horloge()->now()->format('Y-m-d'),
        ])), 0, 16);
    }
}
