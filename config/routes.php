<?php

declare(strict_types=1);

use OffreGen\Compte\Marque;
use OffreGen\Donnees\EtatBase;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Controleur\AbonnementControleur;
use OffreGen\Http\Controleur\DicteesControleur;
use OffreGen\Http\Controleur\AccueilControleur;
use OffreGen\Http\Controleur\AdminControleur;
use OffreGen\Http\Controleur\AppelControleur;
use OffreGen\Http\Controleur\ProspectControleur;
use OffreGen\Http\Controleur\AdresseControleur;
use OffreGen\Http\Controleur\CatalogueControleur;
use OffreGen\Http\Controleur\ColleguesControleur;
use OffreGen\Http\Controleur\ClientControleur;
use OffreGen\Http\Controleur\ConditionsControleur;
use OffreGen\Http\Controleur\LigneCatalogueControleur;
use OffreGen\Http\Controleur\LigneControleur;
use OffreGen\Http\Controleur\ReglagesControleur;
use OffreGen\Http\Controleur\SecondFacteurControleur;
use OffreGen\Http\Controleur\SecuriteControleur;
use OffreGen\Http\Controleur\RegistreControleur;
use OffreGen\Http\Controleur\ReglagesCourrielsControleur;
use OffreGen\Http\Arrivee;
use OffreGen\Http\Controleur\ConnexionControleur;
use OffreGen\Http\Controleur\CompteDirectControleur;
use OffreGen\Http\Controleur\ContactControleur;
use OffreGen\Http\Controleur\DemoControleur;
use OffreGen\Http\Controleur\EnregistrementControleur;
use OffreGen\Http\Controleur\AffichesControleur;
use OffreGen\Http\Controleur\EssaiControleur;
use OffreGen\Http\Controleur\PresentationControleur;
use OffreGen\Http\Controleur\FactureControleur;
use OffreGen\Http\Controleur\FormulesControleur;
use OffreGen\Http\Controleur\GuideControleur;
use OffreGen\Http\Controleur\ImportCatalogueControleur;
use OffreGen\Http\Controleur\ImportControleur;
use OffreGen\Http\Controleur\MotDePasseControleur;
use OffreGen\Http\Controleur\OffreControleur;
use OffreGen\Http\Controleur\PieceControleur;
use OffreGen\Http\Controleur\PayrexxControleur;
use OffreGen\Http\Controleur\RabaisControleur;
use OffreGen\Http\Controleur\RangementControleur;
use OffreGen\Http\Controleur\ReferencementControleur;
use OffreGen\Http\Controleur\RelectureControleur;
use OffreGen\Http\Controleur\VersionControleur;
use OffreGen\Http\Controleur\RepresentantControleur;
use OffreGen\Http\Controleur\SanteControleur;
use OffreGen\Http\Controleur\SuiviOffreControleur;
use OffreGen\Http\Controleur\VosPrixControleur;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Route;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

// Chaque route déclare son droit : Route::PUBLIC, Route::ARTISAN, ou pour l'administration Route::EQUIPE,
// Route::MODERATION, Route::ADMIN ; Route::SERVICE pour un service tiers qui signe ce qu'il envoie. Sans droit, 403.
// Tout POST passe par le contrôle CSRF du noyau, sauf Route::SERVICE (signature vérifiée par le contrôleur). Une
// route artisan exige une session.
// Les tests parcourent cette liste (tests/Http/NoyauTest.php, tests/Http/IsolationRoutesTest.php).
return static function (Conteneur $c): array {
    $connexion = static fn (): ConnexionControleur => new ConnexionControleur($c->authentification(), $c->twig(), static fn (int $id): string => Arrivee::page($c, $id));
    $accueil = static fn (): AccueilControleur => new AccueilControleur($c);
    // La page de vente de Dicta (chantier 2026-11-27_site-vente) : aucune donnée lue ni écrite. L'essai sans compte
    // qu'elle ouvre passe par les routes « /essai/… ».
    $presentation = static fn (Request $r, bool $connecte, ?string $metier = null): Response => (new PresentationControleur($c))->page($connecte, $metier);
    $import = static fn (): ImportControleur => new ImportControleur($c);
    $ligne = static fn (): LigneControleur => new LigneControleur($c);
    $catalogue = static fn (): CatalogueControleur => new CatalogueControleur($c);
    $reglages = static fn (): ReglagesControleur => new ReglagesControleur($c);
    $client = static fn (): ClientControleur => new ClientControleur($c);
    $facture = static fn (): FactureControleur => new FactureControleur($c);
    $ligneFacture = static fn (): LigneControleur => new LigneControleur($c, LigneControleur::FACTURE);
    $motDePasse = static fn (): MotDePasseControleur => new MotDePasseControleur($c);
    $admin = static fn (): AdminControleur => new AdminControleur($c);
    $demo = static fn (): DemoControleur => new DemoControleur($c);
    $secondFacteur = static fn (): SecondFacteurControleur => new SecondFacteurControleur($c);
    $securite = static fn (): SecuriteControleur => new SecuriteControleur($c);

    $routes = [
        // État pour la sonde d'exposition, après chaque déploiement (docs/DEPLOIEMENT.md). Lecture seule.
        new Route('sante', '/sante', ['GET'], static fn (): Response => (new SanteControleur(
            static fn (): EtatBase => new EtatBase($c->base()),
            $c->racine() . '/REVISION',
            $c->racine() . '/migrations',
        ))->etat(), Route::PUBLIC),
        new Route('connexion', '/connexion', ['GET'], static fn (Request $r): Response => $connexion()->afficher($r), Route::PUBLIC),
        new Route('connexion_envoi', '/connexion', ['POST'], static fn (Request $r): Response => $connexion()->soumettre($r), Route::PUBLIC),
        new Route('deconnexion', '/deconnexion', ['POST'], static fn (Request $r): Response => $connexion()->deconnecter($r), Route::ARTISAN),
        // Second facteur des comptes d'équipe (docs/plans/2026-12-02_second-facteur) : entre le mot de passe et la première
        // page. Publiques, la session n'est pas encore ouverte ; chaque action exige l'attente posée par ouvrirSession.
        new Route('connexion_code', '/connexion/code', ['GET'], static fn (Request $r): Response => $secondFacteur()->code($r), Route::PUBLIC),
        new Route('connexion_code_verifier', '/connexion/code', ['POST'], static fn (Request $r): Response => $secondFacteur()->verifier($r), Route::PUBLIC),
        new Route('connexion_secours', '/connexion/secours', ['GET'], static fn (Request $r): Response => $secondFacteur()->secours($r), Route::PUBLIC),
        new Route('connexion_secours_verifier', '/connexion/secours', ['POST'], static fn (Request $r): Response => $secondFacteur()->verifierSecours($r), Route::PUBLIC),
        new Route('connexion_installer', '/connexion/installer', ['GET'], static fn (Request $r): Response => $secondFacteur()->installer($r), Route::PUBLIC),
        new Route('connexion_installer_confirmer', '/connexion/installer', ['POST'], static fn (Request $r): Response => $secondFacteur()->confirmerInstallation($r), Route::PUBLIC),
        new Route('connexion_abandon', '/connexion/abandon', ['POST'], static fn (Request $r): Response => $secondFacteur()->abandonner($r), Route::PUBLIC),
        // Remise à zéro demandée par un administrateur, confirmée par la personne depuis son courriel (Xavier, 2026-12-02).
        new Route('second_facteur_remise', '/second-facteur/remise/{jeton}', ['GET'], static fn (Request $r, array $p): Response => $secondFacteur()->remise($p), Route::PUBLIC),
        new Route('second_facteur_remise_confirmer', '/second-facteur/remise/{jeton}', ['POST'], static fn (Request $r, array $p): Response => $secondFacteur()->confirmerRemise($p), Route::PUBLIC),
        // Mot de passe oublié et lien d'accès d'un nouveau compte (P1, P3, A3, 2026-11-18). « oubli » avant {jeton}.
        new Route('mot_de_passe_oubli', '/mot-de-passe/oubli', ['GET'], static fn (Request $r): Response => $motDePasse()->oubli($r), Route::PUBLIC),
        new Route('mot_de_passe_demander', '/mot-de-passe/oubli', ['POST'], static fn (Request $r): Response => $motDePasse()->demander($r), Route::PUBLIC),
        new Route('mot_de_passe_lien', '/mot-de-passe/{jeton}', ['GET'], static fn (Request $r, array $p): Response => $motDePasse()->lien($r, $p), Route::PUBLIC),
        new Route('mot_de_passe_choisir', '/mot-de-passe/{jeton}', ['POST'], static fn (Request $r, array $p): Response => $motDePasse()->choisir($r, $p), Route::PUBLIC),
        // Changer son mot de passe (P4) : les autres appareils sont déconnectés.
        new Route('reglages_mot_de_passe', '/reglages/mot-de-passe', ['GET'], static fn (Request $r): Response => $motDePasse()->reglages($r), Route::ARTISAN),
        new Route('reglages_mot_de_passe_changer', '/reglages/mot-de-passe', ['POST'], static fn (Request $r): Response => $motDePasse()->changer($r), Route::ARTISAN),
        // « / » : la liste des offres pour l'artisan connecté. Le visiteur sans session y voit la page de présentation de Dicta
        // (Xavier, 2026-11-20 : « mets la page à / maintenant »).
        new Route('accueil', '/', ['GET'], static fn (Request $r): Response => $accueil()->liste($r), Route::ARTISAN,
            static fn (Request $r): Response => $presentation($r, false)),
        // La même page pour tous, connecté ou non : le logo de l'application y mène (Xavier, 2026-11-20). Connecté, l'artisan
        // y trouve « Mes offres » à la place de « Se connecter » et plus de bouton d'essai.
        new Route('decouvrir', '/decouvrir', ['GET'], static fn (Request $r): Response => $presentation($r, true), Route::ARTISAN,
            static fn (Request $r): Response => $presentation($r, false)),
        // Pages juridiques du pied de page (tâche Origin 463, 2026-11-20) : statiques, aucune donnée lue ni écrite.
        // Xavier, 2026-12-04 : tant qu'elles ne sont pas finies, chacune ne montre que son titre et « En cours de
        // rédaction. ». Les textes en projet ne se lisent que là où le .env porte PAGES_JURIDIQUES=publiees.
        ...array_map(static fn (string $nom, string $chemin, string $titre): Route => new Route($nom, $chemin, ['GET'],
            static fn (): Response => new Response($c->parametre('PAGES_JURIDIQUES') === 'publiees'
                ? $c->twig()->render("juridique/$nom.html.twig", ['page' => $chemin])
                : $c->twig()->render('juridique/en_cours.html.twig', ['page' => $chemin, 'titre' => $titre])), Route::PUBLIC),
            ['mentions_legales', 'protection_donnees', 'conditions'],
            ['/mentions-legales', '/protection-des-donnees', '/conditions'],
            ['Mentions légales', 'Protection des données', 'Conditions générales']),
        // « Plus » n'existe plus (Xavier, 2026-12-11) : l'onglet « Réglages » du téléphone ouvre /reglages. L'ancienne
        // adresse y renvoie, pour un écran resté ouvert ou un favori.
        new Route('plus', '/plus', ['GET'], static fn (): Response => new RedirectResponse('/reglages', 301), Route::ARTISAN),
        new Route('import', '/import', ['GET'], static fn (Request $r): Response => $import()->afficher($r), Route::ARTISAN),
        new Route('import_envoi', '/import', ['POST'], static fn (Request $r): Response => $import()->envoyer($r), Route::ARTISAN),
        // Envoi pendant la dictée (chantier envoi-reseau-faible, PLAN-C) : des tranches, jamais une dictée.
        new Route('dictee_tranches', '/dictees/{cle}/tranches', ['POST'], static fn (Request $r, array $p): Response => $import()->recevoirTranches($r, $p), Route::ARTISAN),
        new Route('enregistrement', '/enregistrements/{uuid}', ['GET'], static fn (Request $r, array $p): Response => (new EnregistrementControleur($c))->afficher($r, $p), Route::ARTISAN),
        new Route('reglages_marque_css', '/reglages/marque.css', ['GET'], static fn (Request $r): Response => (new ReglagesControleur($c))->css($r), Route::ARTISAN),
        new Route('reglages_logo', '/reglages/logo', ['GET'], static fn (Request $r): Response => (new ReglagesControleur($c))->logo($r), Route::ARTISAN),
        new Route('reglages_logo_envoyer', '/reglages/logo', ['POST'], static fn (Request $r): Response => (new ReglagesControleur($c))->envoyerLogo($r), Route::ARTISAN),
        new Route('reglages_logo_retirer', '/reglages/logo/retirer', ['POST'], static fn (Request $r): Response => (new ReglagesControleur($c))->retirerLogo($r), Route::ARTISAN),
        // Aide à la saisie d'une adresse (sous-chantier 18) : rien n'est écrit.
        new Route('adresses_localites', '/adresses/localites', ['GET'], static fn (Request $r): Response => (new AdresseControleur($c))->localites($r), Route::ARTISAN),
        new Route('adresses_suggestions', '/adresses/suggestions', ['GET'], static fn (Request $r): Response => (new AdresseControleur($c))->suggestions($r), Route::ARTISAN),
        new Route('adresses_verification', '/adresses/verification', ['GET'], static fn (Request $r): Response => (new AdresseControleur($c))->verification($r), Route::ARTISAN),
        new Route('enregistrement_etat', '/enregistrements/{uuid}/etat', ['GET'], static fn (Request $r, array $p): Response => (new EnregistrementControleur($c))->etat($r, $p), Route::ARTISAN),
        // Sous-chantier 31 : durée de l'envoi mesurée par le téléphone, envoyée après coup (sendBeacon).
        new Route('enregistrement_envoi', '/enregistrements/{uuid}/envoi', ['POST'], static fn (Request $r, array $p): Response => (new EnregistrementControleur($c))->envoi($r, $p), Route::ARTISAN),
        new Route('enregistrement_reessayer', '/enregistrements/{uuid}/reessayer', ['POST'], static fn (Request $r, array $p): Response => (new RangementControleur($c))->reessayer($r, $p), Route::ARTISAN),
        new Route('enregistrement_retirer', '/enregistrements/{uuid}/retirer', ['POST'], static fn (Request $r, array $p): Response => (new RangementControleur($c))->retirer($r, $p), Route::ARTISAN),
        new Route('offre_archiver', '/offres/{id}/archiver', ['POST'], static fn (Request $r, array $p): Response => (new RangementControleur($c))->archiver($r, $p), Route::ARTISAN),
        new Route('offre_supprimer', '/offres/{id}/supprimer', ['POST'], static fn (Request $r, array $p): Response => (new RangementControleur($c))->supprimer($r, $p), Route::ARTISAN),
        new Route('offre_restaurer', '/offres/{id}/restaurer', ['POST'], static fn (Request $r, array $p): Response => (new RangementControleur($c))->restaurer($r, $p), Route::ARTISAN),
        new Route('offre', '/offres/{id}', ['GET'], static fn (Request $r, array $p): Response => (new OffreControleur($c))->afficher($r, $p), Route::ARTISAN),
        new Route('offre_entete', '/offres/{id}/modifier', ['GET'], static fn (Request $r, array $p): Response => (new OffreControleur($c))->entete($r, $p), Route::ARTISAN),
        new Route('offre_entete_enregistrer', '/offres/{id}/modifier', ['POST'], static fn (Request $r, array $p): Response => (new OffreControleur($c))->modifierEntete($r, $p), Route::ARTISAN),
        // Rabais sous le sous-total (chantier 2026-11-21_lignes-conditions, D4 B) : un nouveau, puis chacun par sa place.
        // La TVA de l'entreprise, choisie depuis une offre (lot 15, R24).
        new Route('offre_tva', '/offres/{id}/tva', ['GET'], static fn (Request $r, array $p): Response => (new OffreControleur($c))->tva($r, $p), Route::ARTISAN),
        new Route('offre_tva_enregistrer', '/offres/{id}/tva', ['POST'], static fn (Request $r, array $p): Response => (new OffreControleur($c))->enregistrerTva($r, $p), Route::ARTISAN),
        new Route('offre_rabais', '/offres/{id}/rabais', ['GET'], static fn (Request $r, array $p): Response => (new RabaisControleur($c))->fenetre($r, $p), Route::ARTISAN),
        new Route('offre_rabais_ajouter', '/offres/{id}/rabais', ['POST'], static fn (Request $r, array $p): Response => (new RabaisControleur($c))->enregistrer($r, $p), Route::ARTISAN),
        new Route('offre_rabais_voir', '/offres/{id}/rabais/{rang}', ['GET'], static fn (Request $r, array $p): Response => (new RabaisControleur($c))->fenetre($r, $p), Route::ARTISAN),
        new Route('offre_rabais_modifier', '/offres/{id}/rabais/{rang}', ['POST'], static fn (Request $r, array $p): Response => (new RabaisControleur($c))->enregistrer($r, $p), Route::ARTISAN),
        new Route('offre_rabais_retirer', '/offres/{id}/rabais/{rang}/retirer', ['POST'], static fn (Request $r, array $p): Response => (new RabaisControleur($c))->retirer($r, $p), Route::ARTISAN),
        // Représenté par (D8 A, D9 C, D10 C, 2026-11-21).
        new Route('offre_representant', '/offres/{id}/representant', ['GET'], static fn (Request $r, array $p): Response => (new RepresentantControleur($c))->fenetre($r, $p), Route::ARTISAN),
        new Route('offre_representant_choisir', '/offres/{id}/representant', ['POST'], static fn (Request $r, array $p): Response => (new RepresentantControleur($c))->choisir($r, $p), Route::ARTISAN),
        // Conditions et textes propres à l'offre (D5 A, D6 A, D16 A, 2026-11-21).
        new Route('offre_conditions', '/offres/{id}/conditions', ['GET'], static fn (Request $r, array $p): Response => (new ConditionsControleur($c))->fenetre($r, $p), Route::ARTISAN),
        new Route('offre_conditions_enregistrer', '/offres/{id}/conditions', ['POST'], static fn (Request $r, array $p): Response => (new ConditionsControleur($c))->enregistrer($r, $p), Route::ARTISAN),
        new Route('offre_texte', '/offres/{id}/textes', ['POST'], static fn (Request $r, array $p): Response => (new ConditionsControleur($c))->texte($r, $p), Route::ARTISAN),
        // Renommer une pièce de l'offre (sous-chantier 28, P5).
        new Route('offre_piece', '/offres/{id}/pieces', ['GET'], static fn (Request $r, array $p): Response => (new PieceControleur($c))->page($r, $p), Route::ARTISAN),
        new Route('offre_piece_renommer', '/offres/{id}/pieces', ['POST'], static fn (Request $r, array $p): Response => (new PieceControleur($c))->renommer($r, $p), Route::ARTISAN),
        new Route('offre_document', '/offres/{id}/document', ['GET'], static fn (Request $r, array $p): Response => (new OffreControleur($c))->document($r, $p), Route::ARTISAN),
        new Route('offre_pdf', '/offres/{id}/pdf', ['GET'], static fn (Request $r, array $p): Response => (new OffreControleur($c))->pdf($r, $p), Route::ARTISAN),
        // Ligne et catalogue : créer le produit, rattacher à un produit (décision D6, 2026-11-15).
        new Route('ligne_creer_produit', '/offres/{id}/lignes/{ligne}/produit', ['POST'], static fn (Request $r, array $p): Response => (new LigneCatalogueControleur($c))->creerProduit($r, $p), Route::ARTISAN),
        new Route('ligne_catalogue', '/offres/{id}/lignes/{ligne}/catalogue', ['GET'], static fn (Request $r, array $p): Response => (new LigneCatalogueControleur($c))->fiche($r, $p), Route::ARTISAN),
        new Route('ligne_rattacher_choix', '/offres/{id}/lignes/{ligne}/rattacher', ['GET'], static fn (Request $r, array $p): Response => (new LigneCatalogueControleur($c))->choix($r, $p), Route::ARTISAN),
        new Route('ligne_rattacher', '/offres/{id}/lignes/{ligne}/rattacher', ['POST'], static fn (Request $r, array $p): Response => (new LigneCatalogueControleur($c))->rattacher($r, $p), Route::ARTISAN),
        // Prix dicté à côté du catalogue (Xavier, 2026-11-17) : « Prendre », puis « Mettre aussi au catalogue ? ».
        new Route('ligne_prix_dicte', '/offres/{id}/lignes/{ligne}/prix-dicte', ['POST'], static fn (Request $r, array $p): Response => (new LigneCatalogueControleur($c))->prendrePrixDicte($r, $p), Route::ARTISAN),
        new Route('ligne_prix_dicte_catalogue', '/offres/{id}/lignes/{ligne}/prix-dicte/catalogue', ['POST'], static fn (Request $r, array $p): Response => (new LigneCatalogueControleur($c))->prixDicteAuCatalogue($r, $p), Route::ARTISAN),
        // Nom d'une ligne rangée changé à la main (Xavier, 2026-12-04) : « Mettre aussi ce nom au catalogue ? ».
        // « Mes prix : … · Mettre à jour » sous une ligne (refonte 2026-12, D-0121) : le produit prend le prix et l'unité de la ligne.
        new Route('ligne_prix_catalogue', '/offres/{id}/lignes/{ligne}/prix/catalogue', ['POST'], static fn (Request $r, array $p): Response => (new LigneCatalogueControleur($c))->prixAuCatalogue($r, $p), Route::ARTISAN),
        new Route('ligne_nom_catalogue', '/offres/{id}/lignes/{ligne}/nom/catalogue', ['POST'], static fn (Request $r, array $p): Response => (new LigneCatalogueControleur($c))->nomAuCatalogue($r, $p), Route::ARTISAN),
        // « Générer l'offre » : le PDF dans l'application (décision D7 A, 2026-11-15). Lecture seule.
        new Route('offre_apercu', '/offres/{id}/apercu', ['GET'], static fn (Request $r, array $p): Response => (new OffreControleur($c))->apercu($r, $p), Route::ARTISAN),
        // Le partage du téléphone a réussi : l'offre est notée envoyée (décision D8, 2026-11-15).
        // Le PDF sorti sans partage (un PC) : gardé comme version, pas encore noté envoyé (chantier 2026-12-05_audit-ux).
        new Route('offre_sortir', '/offres/{id}/versions', ['POST'], static fn (Request $r, array $p): Response => (new OffreControleur($c))->sortir($r, $p), Route::ARTISAN),
        // Les versions gardées, sous « Options avancées » du suivi : en lecture, ouvertes sur une offre acceptée (préfixe
        // « suivi_ ») ; « Reprendre » écrit dans l'offre et se verrouille avec elle.
        new Route('suivi_version_pdf', '/offres/{id}/versions/{rang}/pdf', ['GET'], static fn (Request $r, array $p): Response => (new VersionControleur($c))->pdf($r, $p), Route::ARTISAN),
        new Route('suivi_version_apercu', '/offres/{id}/versions/{rang}/apercu', ['GET'], static fn (Request $r, array $p): Response => (new VersionControleur($c))->apercu($r, $p), Route::ARTISAN),
        new Route('suivi_version_ecarts', '/offres/{id}/versions/{rang}/ecarts', ['GET'], static fn (Request $r, array $p): Response => (new VersionControleur($c))->ecarts($r, $p), Route::ARTISAN),
        new Route('offre_version_reprendre', '/offres/{id}/versions/{rang}/reprendre', ['POST'], static fn (Request $r, array $p): Response => (new VersionControleur($c))->reprendre($r, $p), Route::ARTISAN),
        new Route('offre_envoyee', '/offres/{id}/envoyee', ['POST'], static fn (Request $r, array $p): Response => (new OffreControleur($c))->envoyee($r, $p), Route::ARTISAN),
        // Une facture émise : son PDF dans l'application, et « Envoyer » (D7 A, D8).
        new Route('facture_apercu', '/factures/{id}/apercu', ['GET'], static fn (Request $r, array $p): Response => $facture()->apercu($r, $p), Route::ARTISAN),
        // Relecture au pouce, une ligne à la fois (décision D5, 2026-11-15).
        new Route('offre_relire', '/offres/{id}/relire', ['GET'], static fn (Request $r, array $p): Response => (new RelectureControleur($c))->afficher($r, $p), Route::ARTISAN),
        new Route('offre_ajout', '/offres/{id}/ajouter', ['GET'], static fn (Request $r, array $p): Response => $ligne()->pageAjout($r, $p), Route::ARTISAN),
        new Route('ligne_ajouter', '/offres/{id}/lignes', ['POST'], static fn (Request $r, array $p): Response => $ligne()->ajouter($r, $p), Route::ARTISAN),
        new Route('ligne', '/offres/{id}/lignes/{ligne}', ['GET'], static fn (Request $r, array $p): Response => $ligne()->page($r, $p), Route::ARTISAN),
        new Route('ligne_corriger', '/offres/{id}/lignes/{ligne}', ['POST'], static fn (Request $r, array $p): Response => $ligne()->corriger($r, $p), Route::ARTISAN),
        new Route('ligne_juste', '/offres/{id}/lignes/{ligne}/juste', ['POST'], static fn (Request $r, array $p): Response => $ligne()->confirmer($r, $p), Route::ARTISAN),
        new Route('ligne_supprimer', '/offres/{id}/lignes/{ligne}/supprimer', ['POST'], static fn (Request $r, array $p): Response => $ligne()->supprimer($r, $p), Route::ARTISAN),
        new Route('ligne_restaurer', '/offres/{id}/lignes/{ligne}/restaurer', ['POST'], static fn (Request $r, array $p): Response => $ligne()->restaurer($r, $p), Route::ARTISAN),
        // Le choix du client sur une option ou une variante (chantier 2026-11-22_options-variantes, O5, E1 A).
        new Route('ligne_retenue', '/offres/{id}/lignes/{ligne}/retenue', ['POST'], static fn (Request $r, array $p): Response => $ligne()->retenir($r, $p), Route::ARTISAN),
        new Route('catalogue', '/catalogue', ['GET'], static fn (Request $r): Response => $catalogue()->liste($r), Route::ARTISAN),
        new Route('produit_creer', '/catalogue', ['POST'], static fn (Request $r): Response => $catalogue()->creer($r), Route::ARTISAN),
        new Route('produit_nouveau', '/catalogue/nouveau', ['GET'], static fn (Request $r): Response => $catalogue()->nouveau($r), Route::ARTISAN),
        new Route('produit', '/catalogue/{id}', ['GET'], static fn (Request $r, array $p): Response => $catalogue()->fiche($r, $p), Route::ARTISAN),
        new Route('produit_modifier', '/catalogue/{id}', ['POST'], static fn (Request $r, array $p): Response => $catalogue()->modifier($r, $p), Route::ARTISAN),
        // Refonte 2026-12 : nom, catégorie, prix et unité corrigés sur place dans « Mes prix ».
        new Route('produit_sur_place', '/catalogue/{id}/sur-place', ['POST'], static fn (Request $r, array $p): Response => $catalogue()->surPlace($r, $p), Route::ARTISAN),
        new Route('produit_suppression', '/catalogue/{id}/supprimer', ['GET'], static fn (Request $r, array $p): Response => $catalogue()->confirmerSuppression($r, $p), Route::ARTISAN),
        new Route('produit_supprimer', '/catalogue/{id}/supprimer', ['POST'], static fn (Request $r, array $p): Response => $catalogue()->supprimer($r, $p), Route::ARTISAN),
        // Le guide à anneau de l'artisan (chantier 2026-11-21_onboarding) : fini ou quitté.
        new Route('guide_fini', '/guide/fini', ['POST'], static fn (Request $r): Response => (new GuideControleur($c))->fini($r), Route::ARTISAN),
        // « Vos prix » : les produits sans prix, un à la fois (chantier des métiers, 2026-11-19). Chemins fixes d'abord.
        new Route('vos_prix', '/vos-prix', ['GET'], static fn (Request $r): Response => (new VosPrixControleur($c))->afficher($r), Route::ARTISAN),
        new Route('vos_prix_annuler', '/vos-prix/annuler', ['POST'], static fn (Request $r): Response => (new VosPrixControleur($c))->annuler($r), Route::ARTISAN),
        new Route('vos_prix_plus_tard', '/vos-prix/plus-tard', ['POST'], static fn (Request $r): Response => (new VosPrixControleur($c))->plusTard($r), Route::ARTISAN),
        new Route('vos_prix_agir', '/vos-prix/{id}', ['POST'], static fn (Request $r, array $p): Response => (new VosPrixControleur($c))->agir($r, $p), Route::ARTISAN),
        // Import du catalogue depuis d'anciennes offres en PDF (chantier 2026-11-20_import-catalogue). Préfixe à part :
        // /catalogue/{id} prendrait /catalogue/import pour un produit.
        new Route('import_catalogue', '/import-catalogue', ['GET'], static fn (Request $r): Response => (new ImportCatalogueControleur($c))->page($r), Route::ARTISAN),
        new Route('import_catalogue_creer', '/import-catalogue', ['POST'], static fn (Request $r): Response => (new ImportCatalogueControleur($c))->creer($r), Route::ARTISAN),
        new Route('import_catalogue_voir', '/import-catalogue/{id}', ['GET'], static fn (Request $r, array $p): Response => (new ImportCatalogueControleur($c))->voir($r, $p), Route::ARTISAN),
        new Route('import_catalogue_integrer', '/import-catalogue/{id}', ['POST'], static fn (Request $r, array $p): Response => (new ImportCatalogueControleur($c))->integrer($r, $p), Route::ARTISAN),
        new Route('import_catalogue_offre', '/import-catalogue/{id}/offres', ['POST'], static fn (Request $r, array $p): Response => (new ImportCatalogueControleur($c))->offre($r, $p), Route::ARTISAN),
        new Route('import_catalogue_regrouper', '/import-catalogue/{id}/regrouper', ['POST'], static fn (Request $r, array $p): Response => (new ImportCatalogueControleur($c))->regrouper($r, $p), Route::ARTISAN),
        new Route('import_catalogue_annuler', '/import-catalogue/{id}/annuler', ['POST'], static fn (Request $r, array $p): Response => (new ImportCatalogueControleur($c))->annuler($r, $p), Route::ARTISAN),
        new Route('clients', '/clients', ['GET'], static fn (Request $r): Response => $client()->liste($r), Route::ARTISAN),
        new Route('client_creer', '/clients', ['POST'], static fn (Request $r): Response => $client()->creer($r), Route::ARTISAN),
        new Route('client_nouveau', '/clients/nouveau', ['GET'], static fn (Request $r): Response => $client()->nouveau($r), Route::ARTISAN),
        new Route('client_fiche', '/clients/{id}/fiche', ['GET'], static fn (Request $r, array $p): Response => $client()->ficheEnFenetre($r, $p), Route::ARTISAN),
        new Route('client', '/clients/{id}', ['GET'], static fn (Request $r, array $p): Response => $client()->afficher($r, $p), Route::ARTISAN),
        new Route('client_modifier', '/clients/{id}', ['POST'], static fn (Request $r, array $p): Response => $client()->modifier($r, $p), Route::ARTISAN),
        new Route('client_supprimer', '/clients/{id}/supprimer', ['POST'], static fn (Request $r, array $p): Response => $client()->supprimer($r, $p), Route::ARTISAN),
        new Route('offre_client', '/offres/{id}/client', ['GET'], static fn (Request $r, array $p): Response => $client()->choixPourOffre($r, $p), Route::ARTISAN),
        new Route('offre_client_choisir', '/offres/{id}/client', ['POST'], static fn (Request $r, array $p): Response => $client()->choisirPourOffre($r, $p), Route::ARTISAN),
        // Factures (sous-chantier 18). Les lignes d'un brouillon passent par LigneControleur, comme celles de l'offre.
        new Route('factures', '/factures', ['GET'], static fn (Request $r): Response => $facture()->liste($r), Route::ARTISAN),
        new Route('offre_facturer', '/offres/{id}/facturer', ['GET'], static fn (Request $r, array $p): Response => $facture()->nouvelle($r, $p), Route::ARTISAN),
        // L'aperçu de la facture que « Créer la facture » créerait (maquette 25, E1) : rien n'est écrit.
        new Route('offre_facturer_apercu', '/offres/{id}/facturer/apercu', ['GET'], static fn (Request $r, array $p): Response => $facture()->apercuNouvelle($r, $p), Route::ARTISAN),
        new Route('offre_facturer_creer', '/offres/{id}/facturer', ['POST'], static fn (Request $r, array $p): Response => $facture()->creer($r, $p), Route::ARTISAN),
        new Route('facture', '/factures/{id}', ['GET'], static fn (Request $r, array $p): Response => $facture()->afficher($r, $p), Route::ARTISAN),
        new Route('facture_document', '/factures/{id}/document', ['GET'], static fn (Request $r, array $p): Response => $facture()->document($r, $p), Route::ARTISAN),
        new Route('facture_emettre', '/factures/{id}/emettre', ['POST'], static fn (Request $r, array $p): Response => $facture()->emettre($r, $p), Route::ARTISAN),
        new Route('facture_pdf', '/factures/{id}/pdf', ['GET'], static fn (Request $r, array $p): Response => $facture()->pdf($r, $p), Route::ARTISAN),
        new Route('facture_envoyee', '/factures/{id}/envoyee', ['POST'], static fn (Request $r, array $p): Response => $facture()->envoyee($r, $p), Route::ARTISAN),
        new Route('facture_pas_envoyee', '/factures/{id}/pas-envoyee', ['POST'], static fn (Request $r, array $p): Response => $facture()->pasEnvoyee($r, $p), Route::ARTISAN),
        // Refonte 2026-12 (PLAN.md, lot 4) : payée à la main, ou remise à encaisser.
        new Route('facture_payee', '/factures/{id}/payee', ['POST'], static fn (Request $r, array $p): Response => $facture()->payee($r, $p), Route::ARTISAN),
        new Route('facture_a_encaisser', '/factures/{id}/a-encaisser', ['POST'], static fn (Request $r, array $p): Response => $facture()->aEncaisser($r, $p), Route::ARTISAN),
        new Route('facture_annulation', '/factures/{id}/annuler', ['GET'], static fn (Request $r, array $p): Response => $facture()->confirmationAnnulation($r, $p), Route::ARTISAN),
        new Route('facture_annuler', '/factures/{id}/annuler', ['POST'], static fn (Request $r, array $p): Response => $facture()->annuler($r, $p), Route::ARTISAN),
        new Route('facture_entete', '/factures/{id}/modifier', ['GET'], static fn (Request $r, array $p): Response => $facture()->entete($r, $p), Route::ARTISAN),
        new Route('facture_entete_enregistrer', '/factures/{id}/modifier', ['POST'], static fn (Request $r, array $p): Response => $facture()->modifierEntete($r, $p), Route::ARTISAN),
        new Route('facture_supprimer', '/factures/{id}/supprimer', ['POST'], static fn (Request $r, array $p): Response => $facture()->supprimer($r, $p), Route::ARTISAN),
        new Route('facture_ajout', '/factures/{id}/ajouter', ['GET'], static fn (Request $r, array $p): Response => $ligneFacture()->pageAjout($r, $p), Route::ARTISAN),
        new Route('facture_ligne_ajouter', '/factures/{id}/lignes', ['POST'], static fn (Request $r, array $p): Response => $ligneFacture()->ajouter($r, $p), Route::ARTISAN),
        new Route('facture_ligne', '/factures/{id}/lignes/{ligne}', ['GET'], static fn (Request $r, array $p): Response => $ligneFacture()->page($r, $p), Route::ARTISAN),
        new Route('facture_ligne_corriger', '/factures/{id}/lignes/{ligne}', ['POST'], static fn (Request $r, array $p): Response => $ligneFacture()->corriger($r, $p), Route::ARTISAN),
        new Route('facture_ligne_juste', '/factures/{id}/lignes/{ligne}/juste', ['POST'], static fn (Request $r, array $p): Response => $ligneFacture()->confirmer($r, $p), Route::ARTISAN),
        new Route('facture_ligne_supprimer', '/factures/{id}/lignes/{ligne}/supprimer', ['POST'], static fn (Request $r, array $p): Response => $ligneFacture()->supprimer($r, $p), Route::ARTISAN),
        new Route('facture_ligne_restaurer', '/factures/{id}/lignes/{ligne}/restaurer', ['POST'], static fn (Request $r, array $p): Response => $ligneFacture()->restaurer($r, $p), Route::ARTISAN),
        new Route('reglages', '/reglages', ['GET'], static fn (Request $r): Response => $reglages()->afficher($r), Route::ARTISAN),
        new Route('reglages_enregistrer', '/reglages', ['POST'], static fn (Request $r): Response => $reglages()->enregistrer($r), Route::ARTISAN),
        // L'étape 1 de la mise en route par le registre du commerce (lot 15, R19 et R20).
        new Route('bienvenue_registre', '/bienvenue/entreprise/registre', ['POST'], static fn (Request $r): Response => $reglages()->reprendre($r), Route::ARTISAN),
        new Route('registre_recherche', '/registre/recherche', ['GET'], static fn (Request $r): Response => (new RegistreControleur($c))->recherche($r), Route::ARTISAN),
    ];
    // Administration (docs/plans/2026-11-19_admin-comptes/PLAN-lot-A.md) : 404 pour qui n'a pas le rôle.
    $routes[] = new Route('admin', '/admin', ['GET'], static fn (Request $r): Response => $admin()->accueil($r), Route::EQUIPE);
    $routes[] = new Route('admin_tableau', '/admin/tableau', ['GET'], static fn (): Response => $admin()->tableau(), Route::ADMIN);
    // Chronomètre des dictées (sous-chantier 31, D7 : dans « Plus » et depuis le Tableau), administrateur seulement.
    $routes[] = new Route('admin_dictees', '/admin/dictees', ['GET'], static fn (Request $r): Response => (new DicteesControleur($c))->liste($r), Route::ADMIN);
    $routes[] = new Route('admin_dictees_csv', '/admin/dictees.csv', ['GET'], static fn (Request $r): Response => (new DicteesControleur($c))->csv($r), Route::ADMIN);
    $routes[] = new Route('admin_dictee', '/admin/dictees/{id}', ['GET'], static fn (Request $r, array $p): Response => (new DicteesControleur($c))->rapport($p), Route::ADMIN);
    $routes[] = new Route('admin_dictee_rejouer', '/admin/dictees/{id}/rejouer', ['POST'], static fn (Request $r, array $p): Response => (new DicteesControleur($c))->rejouer($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_aider', '/admin/a-aider', ['GET'], static fn (): Response => $admin()->ossature('aider', 'À aider'), Route::MODERATION);
    $routes[] = new Route('admin_suivi', '/admin/suivi', ['GET'], static fn (): Response => $admin()->suivi(), Route::EQUIPE);
    $routes[] = new Route('admin_artisans', '/admin/artisans', ['GET'], static fn (Request $r): Response => $admin()->artisans($r), Route::EQUIPE);
    $routes[] = new Route('admin_artisan', '/admin/artisans/{id}', ['GET'], static fn (Request $r, array $p): Response => $admin()->artisan($p), Route::EQUIPE);
    $routes[] = new Route('admin_artisan_offres', '/admin/artisans/{id}/offres', ['POST'], static fn (Request $r, array $p): Response => $admin()->artisanOffres($r, $p), Route::EQUIPE);
    // Parcours d'achat (docs/plans/2026-12-06_parcours-achat, SPEC E) : l'argent, à l'administrateur seul.
    $routes[] = new Route('admin_artisan_vu', '/admin/artisans/{id}/vu', ['POST'], static fn (Request $r, array $p): Response => $admin()->artisanVu($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_abonnement_paye', '/admin/abonnements/{id}/paye', ['POST'], static fn (Request $r, array $p): Response => $admin()->abonnementPaye($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_abonnement_annuler', '/admin/abonnements/{id}/annuler', ['POST'], static fn (Request $r, array $p): Response => $admin()->abonnementAnnuler($r, $p), Route::ADMIN);
    // Prélèvements par Dicta (registre D-0399, D-0401) : rembourser un prélèvement ; sur le site de test, prélever tout de suite.
    $routes[] = new Route('admin_paiement_rembourser', '/admin/paiements/{id}/rembourser', ['POST'], static fn (Request $r, array $p): Response => $admin()->paiementRembourser($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_abonnement_prelever', '/admin/abonnements/{id}/prelever', ['POST'], static fn (Request $r, array $p): Response => $admin()->abonnementPrelever($r, $p), Route::ADMIN);
    // Payrexx (docs/plans/2026-11-23_paiement-payrexx, SPEC D2) : reprendre la main sur un compte, ou sur tous.
    $routes[] = new Route('admin_dictee_ouverte', '/admin/artisans/{id}/dictee-ouverte', ['POST'], static fn (Request $r, array $p): Response => $admin()->dicteeOuverte($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_dictee_fermee', '/admin/artisans/{id}/dictee-fermee', ['POST'], static fn (Request $r, array $p): Response => $admin()->dicteeFermee($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_payrexx_panne', '/admin/payrexx/panne', ['POST'], static fn (Request $r): Response => $admin()->payrexxPanne($r), Route::ADMIN);
    $routes[] = new Route('admin_abonnement_facture', '/admin/abonnements/{id}/facture.pdf', ['GET'], static fn (Request $r, array $p): Response => $admin()->abonnementFacture($p), Route::ADMIN);
    // L'équipe : « nouveau » avant {id}.
    $routes[] = new Route('admin_equipe', '/admin/equipe', ['GET'], static fn (): Response => $admin()->equipe(), Route::ADMIN);
    $routes[] = new Route('admin_membre_creer', '/admin/equipe', ['POST'], static fn (Request $r): Response => $admin()->membreCreer($r), Route::ADMIN);
    $routes[] = new Route('admin_membre_nouveau', '/admin/equipe/nouveau', ['GET'], static fn (): Response => $admin()->membreNouveau(), Route::ADMIN);
    $routes[] = new Route('admin_membre', '/admin/equipe/{id}', ['GET'], static fn (Request $r, array $p): Response => $admin()->membre($p), Route::ADMIN);
    $routes[] = new Route('admin_membre_enregistrer', '/admin/equipe/{id}', ['POST'], static fn (Request $r, array $p): Response => $admin()->membreEnregistrer($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_membre_acces', '/admin/equipe/{id}/acces', ['POST'], static fn (Request $r, array $p): Response => $admin()->membreAcces($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_membre_role', '/admin/equipe/{id}/role', ['POST'], static fn (Request $r, array $p): Response => $admin()->membreRole($r, $p), Route::ADMIN);
    // Second facteur d'un membre et droit administrateur (docs/plans/2026-12-02_second-facteur, SPEC 7, 8 et 14).
    $routes[] = new Route('admin_membre_second_facteur', '/admin/equipe/{id}/second-facteur', ['POST'], static fn (Request $r, array $p): Response => $admin()->membreSecondFacteur($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_membre_appareils', '/admin/equipe/{id}/appareils', ['POST'], static fn (Request $r, array $p): Response => $admin()->membreAppareils($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_membre_administrateur', '/admin/equipe/{id}/administrateur', ['POST'], static fn (Request $r, array $p): Response => $admin()->membreAdministrateur($r, $p), Route::ADMIN);
    // Démos (lot 5) : créées par l'équipe ; le prospect y entre par un lien, sans compte ni mot de passe.
    $routes[] = new Route('admin_demo_nouvelle', '/admin/demos/nouvelle', ['GET'], static fn (): Response => $admin()->demoNouvelle(), Route::EQUIPE);
    $routes[] = new Route('admin_demo_creer', '/admin/demos', ['POST'], static fn (Request $r): Response => $admin()->demoCreer($r), Route::EQUIPE);
    $routes[] = new Route('admin_demo_qr', '/admin/artisans/{id}/qr', ['GET'], static fn (Request $r, array $p): Response => $admin()->demoQr($p), Route::EQUIPE);
    // Comptes Équipe (lot 10 ; D-0111, D-0362) : fermer, rouvrir, changer de titulaire. Administrateur seulement.
    $routes[] = new Route('admin_compte_fermer', '/admin/artisans/{id}/fermer', ['POST'], static fn (Request $r, array $p): Response => $admin()->fermerCompte($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_compte_rouvrir', '/admin/artisans/{id}/rouvrir', ['POST'], static fn (Request $r, array $p): Response => $admin()->rouvrirCompte($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_compte_titulaire', '/admin/artisans/{id}/titulaire', ['POST'], static fn (Request $r, array $p): Response => $admin()->changerDeTitulaire($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_demo_message', '/admin/artisans/{id}/message', ['POST'], static fn (Request $r, array $p): Response => $admin()->demoMessage($p), Route::EQUIPE);
    $routes[] = new Route('demo_entrer', '/d/{jeton}', ['GET'], static fn (Request $r, array $p): Response => $demo()->entrer($r, $p), Route::PUBLIC);
    $routes[] = new Route('essai_passage', '/passer-a-l-essai', ['GET'], static fn (Request $r): Response => $demo()->passage($r), Route::ARTISAN);
    $routes[] = new Route('essai_passer', '/passer-a-l-essai', ['POST'], static fn (Request $r): Response => $demo()->passer($r), Route::ARTISAN);
    $routes[] = new Route('admin_aide_vente', '/admin/aide-vente', ['GET'], static fn (): Response => $admin()->aideVente(), Route::EQUIPE);
    $routes[] = new Route('admin_questions', '/admin/questions', ['GET'], static fn (): Response => $admin()->questions(), Route::EQUIPE);
    $routes[] = new Route('demo_fin', '/fin-de-demo', ['GET'], static fn (Request $r): Response => $demo()->fin($r), Route::ARTISAN);
    $routes[] = new Route('demo_ouvrir', '/d/{jeton}', ['POST'], static fn (Request $r, array $p): Response => $demo()->ouvrir($r, $p), Route::PUBLIC);
    // Rubrique « Courriels » des réglages de l'artisan (2026-11-23).
    // Le lien d'un parrain : public, il pose un témoin et renvoie à l'accueil.
    $routes[] = new Route('parrain_lien', '/p/{code}', ['GET'], static fn (Request $r, array $p): Response => (new \OffreGen\Http\Controleur\ParrainageControleur($c))->lien($r, $p), Route::PUBLIC);
    // La rubrique « Parrainage » (docs/plans/2026-12-19_parrainage) : réservée au titulaire (ReserveAuTitulaire).
    $routes[] = new Route('reglages_parrainage', '/reglages/parrainage', ['GET'], static fn (Request $r): Response => (new \OffreGen\Http\Controleur\ParrainageControleur($c))->rubrique($r), Route::ARTISAN);
    $routes[] = new Route('reglages_courriels', '/reglages/courriels', ['GET'], static fn (Request $r): Response => (new ReglagesCourrielsControleur($c))->afficher($r), Route::ARTISAN);
    $routes[] = new Route('reglages_courriels_enregistrer', '/reglages/courriels', ['POST'], static fn (Request $r): Response => (new ReglagesCourrielsControleur($c))->enregistrer($r), Route::ARTISAN);
    // Rubrique « Équipe » : les personnes d'une entreprise abonnée à Équipe (chantier 2026-12-07_comptes-equipe).
    $collegues = static fn (): ColleguesControleur => new ColleguesControleur($c);
    $routes[] = new Route('reglages_equipe', '/reglages/equipe', ['GET'], static fn (Request $r): Response => $collegues()->afficher($r), Route::ARTISAN);
    $routes[] = new Route('equipe_inviter', '/equipe/inviter', ['GET'], static fn (Request $r): Response => $collegues()->formulaire($r), Route::ARTISAN);
    $routes[] = new Route('equipe_inviter_envoyer', '/equipe/inviter', ['POST'], static fn (Request $r): Response => $collegues()->inviter($r), Route::ARTISAN);
    $routes[] = new Route('equipe_renvoyer', '/equipe/{id}/renvoyer', ['POST'], static fn (Request $r, array $p): Response => $collegues()->renvoyer($r, $p), Route::ARTISAN);
    $routes[] = new Route('equipe_annuler', '/equipe/{id}/annuler', ['POST'], static fn (Request $r, array $p): Response => $collegues()->annuler($r, $p), Route::ARTISAN);
    $routes[] = new Route('equipe_retrait', '/equipe/{id}/retirer', ['GET'], static fn (Request $r, array $p): Response => $collegues()->confirmerRetrait($r, $p), Route::ARTISAN);
    $routes[] = new Route('equipe_retirer', '/equipe/{id}/retirer', ['POST'], static fn (Request $r, array $p): Response => $collegues()->retirer($r, $p), Route::ARTISAN);
    // « Mes offres » / « Toutes » (D-0359) : pour chaque personne connectée, titulaire ou membre.
    $routes[] = new Route('offres_vue', '/offres/vue', ['POST'], static fn (Request $r): Response => $collegues()->vue($r), Route::ARTISAN);
    // L'arrivée d'une invitée, par le lien de son courriel : publique, le jeton vaut 7 jours et sert une fois.
    $routes[] = new Route('rejoindre', '/rejoindre/{jeton}', ['GET'], static fn (Request $r, array $p): Response => $collegues()->arrivee($r, $p), Route::PUBLIC);
    $routes[] = new Route('rejoindre_envoyer', '/rejoindre/{jeton}', ['POST'], static fn (Request $r, array $p): Response => $collegues()->rejoindre($r, $p), Route::PUBLIC);
    // Le temps d'ouverture d'une fenêtre des réglages, mesuré par le téléphone (D-0379, piste D).
    $routes[] = new Route('mesure_ouverture', '/mesures/ouverture', ['POST'], static fn (Request $r): Response => (new \OffreGen\Http\Controleur\MesuresControleur($c))->ouverture($r), Route::ARTISAN);
    $routes[] = new Route('admin_plus_nom', '/admin/plus/nom', ['POST'], static fn (Request $r): Response => $admin()->plusNom($r), Route::EQUIPE);
    $routes[] = new Route('admin_plus', '/admin/plus', ['GET'], static fn (): Response => $admin()->plus(), Route::EQUIPE);
    // Rubrique « Sécurité » de chaque membre (second facteur, S1 A de Xavier, 2026-12-02).
    $routes[] = new Route('admin_securite', '/admin/securite', ['GET'], static fn (Request $r): Response => $securite()->page($r), Route::EQUIPE);
    $routes[] = new Route('admin_securite_codes', '/admin/securite/codes', ['GET'], static fn (Request $r): Response => $securite()->codes($r), Route::EQUIPE);
    $routes[] = new Route('admin_securite_codes_regenerer', '/admin/securite/codes', ['POST'], static fn (Request $r): Response => $securite()->regenerer($r), Route::EQUIPE);
    $routes[] = new Route('admin_securite_telephone', '/admin/securite/telephone', ['GET'], static fn (Request $r): Response => $securite()->telephone($r), Route::EQUIPE);
    $routes[] = new Route('admin_securite_telephone_verifier', '/admin/securite/telephone', ['POST'], static fn (Request $r): Response => $securite()->verifierTelephone($r), Route::EQUIPE);
    $routes[] = new Route('admin_securite_telephone_confirmer', '/admin/securite/telephone/nouveau', ['POST'], static fn (Request $r): Response => $securite()->confirmerTelephone($r), Route::EQUIPE);
    $routes[] = new Route('admin_securite_appareils', '/admin/securite/appareils', ['POST'], static fn (Request $r): Response => $securite()->oublierAppareils($r), Route::EQUIPE);
    // L'arrivée d'un commercial (chantier onboarding, lot 8) : la bienvenue, le guide jusqu'à sa démo d'entraînement,
    // et le retour direct dans son espace (RetourEquipe ; 404 sans marque valable).
    $routes[] = new Route('admin_bienvenue', '/admin/bienvenue', ['GET'], static fn (Request $r): Response => $admin()->bienvenue($r), Route::EQUIPE);
    $routes[] = new Route('admin_bienvenue_vue', '/admin/bienvenue/vue', ['POST'], static fn (Request $r): Response => $admin()->bienvenueVue($r), Route::EQUIPE);
    $routes[] = new Route('admin_guide_fini', '/admin/guide/fini', ['POST'], static fn (Request $r): Response => $admin()->guideFini($r), Route::EQUIPE);
    $routes[] = new Route('retour_espace', '/retour-espace', ['POST'], static fn (Request $r): Response => $demo()->retourEspace($r), Route::ARTISAN);
    // « Demander un appel » (K1 et S1 de l'administration ; chantier onboarding, E1 du 2026-11-23) : le client laisse
    // son numéro ; le membre qui le suit le voit dans « À rappeler » et le marque « C'est fait ».
    $routes[] = new Route('appel', '/demander-un-appel', ['GET'], static fn (Request $r): Response => (new AppelControleur($c))->formulaire($r), Route::ARTISAN);
    $routes[] = new Route('appel_envoyer', '/demander-un-appel', ['POST'], static fn (Request $r): Response => (new AppelControleur($c))->envoyer($r), Route::ARTISAN);
    $routes[] = new Route('appel_note', '/demander-un-appel/note', ['GET'], static fn (Request $r): Response => (new AppelControleur($c))->note($r), Route::ARTISAN);
    $routes[] = new Route('admin_appel_fait', '/admin/appels/{id}/fait', ['POST'], static fn (Request $r, array $p): Response => $admin()->appelFait($r, $p), Route::EQUIPE);
    // Les formules (chantier onboarding, lot 13, R7) : depuis le ruban d'un compte gratuit, et son micro au plafond.
    $routes[] = new Route('formules', '/formules', ['GET'], static fn (Request $r): Response => (new FormulesControleur($c))->afficher($r), Route::ARTISAN);
    // L'abonnement d'un compte gratuit (docs/plans/2026-12-06_parcours-achat) : la fenêtre, la demande, l'écran de la
    // facture. « nouveau » avant tout chemin à paramètre.
    $abonnement = static fn (): AbonnementControleur => new AbonnementControleur($c);
    $routes[] = new Route('abonnement_nouveau', '/abonnement/nouveau', ['GET'], static fn (Request $r): Response => $abonnement()->nouveau($r), Route::ARTISAN);
    $routes[] = new Route('abonnement_creer', '/abonnement', ['POST'], static fn (Request $r): Response => $abonnement()->creer($r), Route::ARTISAN);
    // Le passage de Solo à Équipe (comptes Équipe, lot 6 ; D-0357, D-0364).
    $routes[] = new Route('abonnement_passage', '/abonnement/passage', ['GET'], static fn (Request $r): Response => $abonnement()->passage($r), Route::ARTISAN);
    $routes[] = new Route('abonnement_passer', '/abonnement/passage', ['POST'], static fn (Request $r): Response => $abonnement()->passer($r), Route::ARTISAN);
    // Le passage d'Équipe à Solo (D-0432, D-0435) : programmé au terme de la période payée ; « Garder Équipe » l'annule.
    $routes[] = new Route('abonnement_solo', '/abonnement/solo', ['GET'], static fn (Request $r): Response => $abonnement()->solo($r), Route::ARTISAN);
    $routes[] = new Route('abonnement_solo_programmer', '/abonnement/solo', ['POST'], static fn (Request $r): Response => $abonnement()->programmerSolo($r), Route::ARTISAN);
    $routes[] = new Route('abonnement_garder', '/abonnement/garder', ['GET'], static fn (Request $r): Response => $abonnement()->garder($r), Route::ARTISAN);
    $routes[] = new Route('abonnement_garder_equipe', '/abonnement/garder', ['POST'], static fn (Request $r): Response => $abonnement()->garderEquipe($r), Route::ARTISAN);
    $routes[] = new Route('abonnement', '/abonnement', ['GET'], static fn (Request $r): Response => $abonnement()->afficher($r), Route::ARTISAN);
    // Le retour de la page de paiement de Payrexx (docs/plans/2026-11-23_paiement-payrexx, lot 5).
    $routes[] = new Route('abonnement_retour', '/abonnement/retour', ['GET'], static fn (Request $r): Response => $abonnement()->retour($r), Route::ARTISAN);
    // Payrexx (lot 7) : arrêter le renouvellement, changer de carte, la demande « Sur mesure ».
    $routes[] = new Route('abonnement_arreter', '/abonnement/arreter', ['POST'], static fn (Request $r): Response => $abonnement()->arreter($r), Route::ARTISAN);
    // Changer de moyen de paiement (registre D-0399) : une page de Payrexx à CHF 0 enregistre la nouvelle carte ou le TWINT.
    $routes[] = new Route('abonnement_moyen', '/abonnement/moyen', ['POST'], static fn (Request $r): Response => $abonnement()->moyen($r), Route::ARTISAN);
    // « Payer » après un prélèvement refusé (registre D-0270) : une nouvelle page de paiement, l'ancien abonnement résilié au paiement confirmé.
    $routes[] = new Route('abonnement_payer', '/abonnement/payer', ['POST'], static fn (Request $r): Response => $abonnement()->payer($r), Route::ARTISAN);
    // Un abonné en cours prend un code de promotion (registre D-0338).
    $routes[] = new Route('abonnement_code', '/abonnement/code', ['POST'], static fn (Request $r): Response => $abonnement()->code($r), Route::ARTISAN);
    $routes[] = new Route('abonnement_refus', '/abonnement/refus', ['GET'], static fn (Request $r): Response => $abonnement()->refus($r), Route::ARTISAN);
    $routes[] = new Route('sur_mesure', '/sur-mesure', ['GET', 'POST'], static fn (Request $r): Response => $abonnement()->surMesure($r), Route::ARTISAN);
    // La page de paiement imitée du mode simulé (SPEC E4) : 404 hors PAYREXX_MODE=simule et en production.
    $routes[] = new Route('payrexx_simule', '/payrexx/simule/{numero}', ['GET', 'POST'], static fn (Request $r, array $p): Response => $abonnement()->simule($r, $p), Route::ARTISAN);
    // Son PDF et son annulation : l'abonnement d'un autre compte n'existe pas (404).
    $routes[] = new Route('abonnement_facture', '/abonnement/{id}/facture.pdf', ['GET'], static fn (Request $r, array $p): Response => $abonnement()->pdf($r, $p), Route::ARTISAN);
    // La facture d'un prélèvement confirmé par Payrexx (registre D-0228) : celle d'un autre compte n'existe pas (404).
    $routes[] = new Route('abonnement_paiement_facture', '/abonnement/paiements/{id}/facture.pdf', ['GET'], static fn (Request $r, array $p): Response => $abonnement()->facturePayee($r, $p), Route::ARTISAN);
    $routes[] = new Route('abonnement_annuler', '/abonnement/{id}/annuler', ['POST'], static fn (Request $r, array $p): Response => $abonnement()->annuler($r, $p), Route::ARTISAN);
    // Prospects (docs/plans/2026-11-24_prospects) : le catalogue que l'équipe se partage. Qui lit quoi et qui écrit
    // se décide dans Compte\Prospects ; seule la fusion est réservée à l'administrateur par sa route.
    $prospect = static fn (): ProspectControleur => new ProspectControleur($c);
    $routes[] = new Route('admin_prospects', '/admin/prospects', ['GET'], static fn (Request $r): Response => $prospect()->liste($r), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_creer', '/admin/prospects', ['POST'], static fn (Request $r): Response => $prospect()->creer($r), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_chercher', '/admin/prospects/chercher', ['GET'], static fn (Request $r): Response => $prospect()->chercher($r), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_nouveau', '/admin/prospects/nouveau', ['GET'], static fn (Request $r): Response => $prospect()->nouveau($r), Route::EQUIPE);
    $routes[] = new Route('admin_prospect', '/admin/prospects/{id}', ['GET'], static fn (Request $r, array $p): Response => $prospect()->fiche($p), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_modifier', '/admin/prospects/{id}', ['POST'], static fn (Request $r, array $p): Response => $prospect()->modifier($r, $p), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_formulaire', '/admin/prospects/{id}/modifier', ['GET'], static fn (Request $r, array $p): Response => $prospect()->modifierFormulaire($p), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_prendre', '/admin/prospects/{id}/prendre', ['POST'], static fn (Request $r, array $p): Response => $prospect()->prendre($r, $p), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_lacher', '/admin/prospects/{id}/lacher', ['POST'], static fn (Request $r, array $p): Response => $prospect()->lacher($r, $p), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_etat', '/admin/prospects/{id}/etat', ['POST'], static fn (Request $r, array $p): Response => $prospect()->etat($r, $p), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_pas', '/admin/prospects/{id}/pas', ['POST'], static fn (Request $r, array $p): Response => $prospect()->pas($r, $p), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_pas_fait', '/admin/prospects/{id}/pas-fait', ['POST'], static fn (Request $r, array $p): Response => $prospect()->pasFait($r, $p), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_note', '/admin/prospects/{id}/note', ['POST'], static fn (Request $r, array $p): Response => $prospect()->note($r, $p), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_demo', '/admin/prospects/{id}/demo', ['POST'], static fn (Request $r, array $p): Response => $prospect()->demo($r, $p), Route::EQUIPE);
    $routes[] = new Route('admin_prospect_fusion', '/admin/prospects/{id}/fusion', ['GET'], static fn (Request $r, array $p): Response => $prospect()->fusionFormulaire($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_prospect_fusionner', '/admin/prospects/{id}/fusion', ['POST'], static fn (Request $r, array $p): Response => $prospect()->fusion($r, $p), Route::ADMIN);
    // Une adresse fixe par rubrique et par étape de l'assistant : aucun paramètre à vérifier.
    foreach (array_keys(ReglagesControleur::RUBRIQUES) as $nom) {
        $routes[] = new Route("reglages_$nom", "/reglages/$nom", ['GET'], static fn (Request $r): Response => $reglages()->rubrique($r, $nom), Route::ARTISAN);
    }
    foreach (array_keys(Marque::MODELES) as $nom) {
        $routes[] = new Route("reglages_modele_$nom", "/reglages/modeles/$nom", ['GET'], static fn (Request $r): Response => $reglages()->apercuModele($r, $nom), Route::ARTISAN);
    }
    foreach (array_keys(ReglagesControleur::ETAPES) as $nom) {
        $routes[] = new Route("bienvenue_$nom", "/bienvenue/$nom", ['GET'], static fn (Request $r): Response => $reglages()->etape($r, $nom), Route::ARTISAN);
        $routes[] = new Route("bienvenue_{$nom}_enregistrer", "/bienvenue/$nom", ['POST'], static fn (Request $r): Response => $reglages()->enregistrerEtape($r, $nom), Route::ARTISAN);
    }
    // Le suivi des offres (docs/plans/2026-11-28_relance-offres) : l'onglet « Suivi », ses fenêtres et ses gestes. Les
    // routes « suivi_ » restent ouvertes sur une offre acceptée (SuiviOffreControleur::verrouiller).
    $suivi = static fn (): SuiviOffreControleur => new SuiviOffreControleur($c);
    $routes[] = new Route('suivi_offre', '/offres/{id}/suivi', ['GET'], static fn (Request $r, array $p): Response => $suivi()->suivi($r, $p), Route::ARTISAN);
    $routes[] = new Route('suivi_relancer', '/offres/{id}/relancer', ['GET'], static fn (Request $r, array $p): Response => $suivi()->relancer($r, $p), Route::ARTISAN);
    $routes[] = new Route('suivi_relances', '/offres/{id}/relances', ['POST'], static fn (Request $r, array $p): Response => $suivi()->relances($r, $p), Route::ARTISAN);
    $routes[] = new Route('suivi_appel', '/offres/{id}/appel', ['GET'], static fn (Request $r, array $p): Response => $suivi()->appel($r, $p), Route::ARTISAN);
    $routes[] = new Route('suivi_rappel', '/offres/{id}/rappel', ['POST'], static fn (Request $r, array $p): Response => $suivi()->rappel($r, $p), Route::ARTISAN);
    $routes[] = new Route('suivi_refus', '/offres/{id}/refus', ['GET'], static fn (Request $r, array $p): Response => $suivi()->refus($r, $p), Route::ARTISAN);
    $routes[] = new Route('suivi_reponse', '/offres/{id}/reponse', ['POST'], static fn (Request $r, array $p): Response => $suivi()->reponse($r, $p), Route::ARTISAN);
    $routes[] = new Route('suivi_annuler', '/offres/{id}/annuler/{genre}', ['POST'], static fn (Request $r, array $p): Response => $suivi()->annuler($r, $p), Route::ARTISAN);
    $routes[] = new Route('suivi_facturer_accepter', '/offres/{id}/facturer/accepter', ['GET'], static fn (Request $r, array $p): Response => $suivi()->facturerAccepter($r, $p), Route::ARTISAN);
    $routes[] = new Route('suivi_verrou', '/offres/{id}/verrou', ['GET'], static fn (Request $r, array $p): Response => $suivi()->verrou($r, $p), Route::ARTISAN);
    $routes[] = new Route('suivi_chiffres', '/chiffres', ['GET'], static fn (Request $r): Response => $suivi()->chiffres($r), Route::ARTISAN);
    // Une adresse par métier (Xavier, 2026-12-02, E6 ; forme tranchée le 2026-12-03) : « /metiers/peintre »,
    // « /metiers/jardinier »… rendent la page de vente réglée sur ce métier. Sous « /metiers/ », un nom de métier ne
    // prendra jamais la place d'une route de l'application. Publiques : l'artisan connecté y voit la même page,
    // avec « Mes offres ».
    foreach (array_keys(PresentationControleur::metiers($c->racine())) as $adresse) {
        $routes[] = new Route('metier_' . str_replace('-', '_', $adresse), '/metiers/' . $adresse, ['GET'],
            static fn (Request $r): Response => $presentation($r, $c->authentification()->artisanConnecte($r) !== null, $adresse), Route::PUBLIC);
    }
    // L'essai sans compte de la page de vente (chantier 2026-11-27_site-vente) : la fenêtre de la page parle à ces
    // routes, en JSON. L'essai visé est toujours celui du navigateur, désigné par son témoin : aucun identifiant
    // dans l'adresse, donc rien à deviner.
    $essai = static fn (): EssaiControleur => new EssaiControleur($c);
    $routes[] = new Route('essai_dictee', '/essai/dictee', ['POST'], static fn (Request $r): Response => $essai()->dictee($r), Route::PUBLIC);
    $routes[] = new Route('essai_etat', '/essai/etat', ['GET'], static fn (Request $r): Response => $essai()->etat($r), Route::PUBLIC);
    $routes[] = new Route('essai_metier', '/essai/metier', ['POST'], static fn (Request $r): Response => $essai()->metier($r), Route::PUBLIC);
    $routes[] = new Route('essai_offre', '/essai/offre', ['POST'], static fn (Request $r): Response => $essai()->offre($r), Route::PUBLIC);
    $routes[] = new Route('essai_apercu', '/essai/apercu.pdf', ['GET'], static fn (Request $r): Response => $essai()->apercu($r), Route::PUBLIC);
    $routes[] = new Route('essai_courriel', '/essai/courriel', ['POST'], static fn (Request $r): Response => $essai()->courriel($r), Route::PUBLIC);
    // Le suivi des affiches (chantier 2026-12-11_affiches-qr) : le code de chaque affiche mène à /a/{code} ; la page de vente
    // signale les étapes d'une visite à /affiches/etape ; le suivi se lit dans l'administration.
    $affiches = static fn (): AffichesControleur => new AffichesControleur($c);
    $routes[] = new Route('affiche_scan', '/a/{code}', ['GET'], static fn (Request $r, array $p): Response => $affiches()->ouvrir($r, $p), Route::PUBLIC);
    // Le code QR porte l'adresse en capitales (« HTTPS://DICTA.CH/A/K7F3Q », 25 modules au lieu de 29) : le routage
    // distingue les casses, d'où une seconde route.
    $routes[] = new Route('affiche_scan_capitales', '/A/{code}', ['GET'], static fn (Request $r, array $p): Response => $affiches()->ouvrir($r, $p), Route::PUBLIC);
    $routes[] = new Route('affiche_remettre', '/a/{code}/remise', ['POST'], static fn (Request $r, array $p): Response => $affiches()->remettre($r, $p), Route::EQUIPE);
    $routes[] = new Route('affiche_annuler', '/a/{code}/remise/{remise}/annuler', ['POST'], static fn (Request $r, array $p): Response => $affiches()->annuler($r, $p), Route::EQUIPE);
    $routes[] = new Route('affiche_etape', '/affiches/etape', ['POST'], static fn (Request $r): Response => $affiches()->etape($r), Route::PUBLIC);
    // Les codes de promotion (registre D-0318, D-0338) : créés, modifiés et arrêtés par l'administrateur.
    $codes = static fn (): \OffreGen\Http\Controleur\CodesPromoControleur => new \OffreGen\Http\Controleur\CodesPromoControleur($c);
    $routes[] = new Route('admin_codes', '/admin/codes', ['GET'], static fn (): Response => $codes()->liste(), Route::ADMIN);
    $routes[] = new Route('admin_codes_nouveau', '/admin/codes/nouveau', ['GET'], static fn (): Response => $codes()->nouveau(), Route::ADMIN);
    $routes[] = new Route('admin_codes_creer', '/admin/codes', ['POST'], static fn (Request $r): Response => $codes()->creer($r), Route::ADMIN);
    $routes[] = new Route('admin_codes_modifier', '/admin/codes/{id}', ['GET'], static fn (Request $r, array $p): Response => $codes()->modifier($p), Route::ADMIN);
    $routes[] = new Route('admin_codes_enregistrer', '/admin/codes/{id}', ['POST'], static fn (Request $r, array $p): Response => $codes()->enregistrer($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_codes_arreter', '/admin/codes/{id}/arreter', ['POST'], static fn (Request $r, array $p): Response => $codes()->arreter($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_codes_rouvrir', '/admin/codes/{id}/rouvrir', ['POST'], static fn (Request $r, array $p): Response => $codes()->rouvrir($r, $p), Route::ADMIN);
    // Les parrains (docs/plans/2026-12-19_parrainage, D-0529) : la liste, l'arrêt d'un code et son annulation, à l'administrateur.
    $parrains = static fn (): \OffreGen\Http\Controleur\ParrainsControleur => new \OffreGen\Http\Controleur\ParrainsControleur($c);
    $routes[] = new Route('admin_parrains', '/admin/parrains', ['GET'], static fn (Request $r): Response => $parrains()->liste($r), Route::ADMIN);
    $routes[] = new Route('admin_parrains_arreter', '/admin/parrains/{id}/arreter', ['POST'], static fn (Request $r, array $p): Response => $parrains()->arreter($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_parrains_rouvrir', '/admin/parrains/{id}/rouvrir', ['POST'], static fn (Request $r, array $p): Response => $parrains()->rouvrir($r, $p), Route::ADMIN);
    $routes[] = new Route('admin_affiches', '/admin/affiches', ['GET'], static fn (): Response => $affiches()->tableau(), Route::ADMIN);
    $routes[] = new Route('admin_affiches_lieu', '/admin/affiches/lieux/{id}', ['GET'], static fn (Request $r, array $p): Response => $affiches()->lieu($p), Route::ADMIN);
    $routes[] = new Route('admin_affiches_parcours', '/admin/affiches/parcours/{id}', ['GET'], static fn (Request $r, array $p): Response => $affiches()->parcours($p), Route::ADMIN);
    $routes[] = new Route('admin_affiches_lots', '/admin/affiches/lots', ['GET'], static fn (): Response => $affiches()->lots(), Route::ADMIN);
    $routes[] = new Route('admin_affiches_preparer', '/admin/affiches/lots', ['POST'], static fn (Request $r): Response => $affiches()->preparer($r), Route::ADMIN);
    $routes[] = new Route('admin_affiches_lot', '/admin/affiches/lots/{id}', ['GET'], static fn (Request $r, array $p): Response => $affiches()->lot($p), Route::ADMIN);
    $routes[] = new Route('admin_affiches_pdf', '/admin/affiches/lots/{id}/affiches.pdf', ['GET'], static fn (Request $r, array $p): Response => $affiches()->pdf($p), Route::ADMIN);
    // Le compte gratuit sans passer par l'essai (Xavier, 2026-12-05) : le courriel et le métier, puis un lien par courriel.
    $compteDirect = static fn (): CompteDirectControleur => new CompteDirectControleur($c);
    $routes[] = new Route('compte_direct', '/compte-gratuit', ['GET'], static fn (Request $r): Response => $compteDirect()->formulaire($r), Route::PUBLIC);
    $routes[] = new Route('compte_direct_envoi', '/compte-gratuit', ['POST'], static fn (Request $r): Response => $compteDirect()->envoyer($r), Route::PUBLIC);
    // Le contact de la page de vente : une question par écrit, une démonstration sur un créneau libre.
    $contact = static fn (): ContactControleur => new ContactControleur($c);
    $routes[] = new Route('site_question', '/question', ['POST'], static fn (Request $r): Response => $contact()->question($r), Route::PUBLIC);
    $routes[] = new Route('site_demo_creneaux', '/demo-creneaux', ['GET'], static fn (): Response => $contact()->creneaux(), Route::PUBLIC);
    $routes[] = new Route('site_demo_reserver', '/demo-reserver', ['POST'], static fn (Request $r): Response => $contact()->reserver($r), Route::PUBLIC);
    $routes[] = new Route('site_jeton', '/jeton', ['GET'], static fn (): Response => $contact()->jeton(), Route::PUBLIC);
    // Référencement (Xavier, 2026-12-04) : ouvert seulement là où le .env porte INDEXABLE=1, la production. Ailleurs,
    // robots.txt ferme tout et le plan du site répond 404.
    $routes[] = new Route('robots', '/robots.txt', ['GET'], static fn (): Response => (new ReferencementControleur($c))->robots(), Route::PUBLIC);
    $routes[] = new Route('plan_du_site', '/sitemap.xml', ['GET'], static fn (): Response => (new ReferencementControleur($c))->plan(), Route::PUBLIC);
    // Les webhooks de Payrexx pendant l'essai en mode test : 404 sans PAYREXX_CLE, signature exigée sinon.
    $routes[] = new Route('payrexx_webhook', '/payrexx/webhook', ['POST'], static fn (Request $r): Response => (new PayrexxControleur($c))->webhook($r), Route::SERVICE);
    return SuiviOffreControleur::verrouiller($routes, $c);
};
