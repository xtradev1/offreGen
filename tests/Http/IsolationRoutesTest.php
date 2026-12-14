<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Adresse\Adresse;
use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotFactures;
use OffreGen\Donnees\DepotImports;
use OffreGen\Donnees\DepotVersions;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Route;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * L'artisan A n'atteint aucune donnée de B, par aucune route, en lecture comme en écriture.
 * Une nouvelle route artisan à paramètre sans cas ici fait échouer le test : on ne peut pas l'oublier.
 */
final class IsolationRoutesTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;
    /** @var array<string, int> */
    private array $ligne = [];
    /** @var array<string, int> */
    private array $facture = [];
    /** @var array<string, int> */
    private array $factureLigne = [];
    /** @var array<string, int> */
    private array $factureEmise = [];
    /** @var array<string, int> */
    private array $import = [];
    /** @var array<string, int> */
    private array $abonnement = [];
    /** @var array<string, int> le prélèvement Payrexx confirmé de chaque compte (facture en PDF, registre D-0228) */
    private array $paiement = [];

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        foreach (['a', 'b'] as $nom) {
            $this->ligne[$nom] = (int) BaseDeTest::ligne("SELECT id FROM ligne WHERE offre_id = {$this->jeu->offre[$nom]}")['id'];
            // Une pièce, pour les routes de renommage (sous-chantier 28).
            BaseDeTest::pdo()->exec("UPDATE ligne SET piece = 'Salon' WHERE id = {$this->ligne[$nom]}");
            // Envoyée, pour les routes du suivi (chantier 2026-11-28_relance-offres).
            BaseDeTest::pdo()->exec("UPDATE offre SET envoyee_le = '2026-10-20 08:00:00', premier_envoi_le = '2026-10-20 08:00:00' WHERE id = {$this->jeu->offre[$nom]}");
            // Un PDF sorti et gardé, pour les routes des versions (chantier 2026-12-05_audit-ux).
            (new DepotVersions($this->jeu->base, new Portee($nom === 'a' ? $this->jeu->a : $this->jeu->b)))->ajouter($this->jeu->offre[$nom], DepotVersions::PARTAGE,
                str_repeat($nom, 16), [], 100, 0, true, "%PDF-version-$nom", $this->jeu->maintenant);
            (new DepotVersions($this->jeu->base, new Portee($nom === 'a' ? $this->jeu->a : $this->jeu->b)))->ajouter($this->jeu->offre[$nom], DepotVersions::PARTAGE,
                str_repeat($nom === 'a' ? 'c' : 'd', 16), [], 200, 0, true, "%PDF-version-2-$nom", $this->jeu->maintenant);
            // Un rabais, pour les routes qui le désignent par sa place (chantier 2026-11-21_lignes-conditions).
            BaseDeTest::pdo()->exec("UPDATE offre SET rabais = '[{\"libelle\":\"Rabais\",\"pour_dix_mille\":500,\"centimes\":null}]' WHERE id = {$this->jeu->offre[$nom]}");
            // Un brouillon de facture par artisan, avec la ligne de son offre (sous-chantier 18).
            $this->facture[$nom] = (new DepotFactures($this->jeu->base, new Portee($nom === 'a' ? $this->jeu->a : $this->jeu->b)))->creer([
                'offre_id' => $this->jeu->offre[$nom], 'numero' => '2026-001', 'genre' => 'finale', 'acompte_rang' => null, 'acompte_nombre' => null,
                'acompte_pourcent' => null, 'date_facture' => new \DateTimeImmutable('2026-11-07'), 'echeance' => new \DateTimeImmutable('2026-12-07'),
                'titre' => "Offre $nom", 'client_nom' => "Client $nom", 'client_adresse' => null, 'client_postale' => new Adresse(),
            ], [['designation' => "Peinture murale $nom", 'quantite_milliemes' => 12500, 'unite' => 'm²', 'prix_centimes' => 1850, 'categorie' => 'Peinture', 'produit_id' => null]], $this->jeu->maintenant);
            $this->factureLigne[$nom] = (int) BaseDeTest::ligne("SELECT id FROM facture_ligne WHERE facture_id = {$this->facture[$nom]}")['id'];
            // Et une facture émise, avec son PDF : celles qui se lisent en PDF et s'annulent.
            $artisan = $nom === 'a' ? $this->jeu->a : $this->jeu->b;
            BaseDeTest::pdo()->exec("INSERT INTO facture (artisan_id, offre_id, numero, genre, statut, date_facture, echeance, titre, client_nom, tva_pour_dix_mille, arrondi_cinq, ht, tva, arrondi, ttc, deja_facture, a_payer, cree_le, emise_le)
                VALUES ($artisan, {$this->jeu->offre[$nom]}, '2026-002', 'finale', 'emise', '2026-11-07', '2026-12-07', 'Offre $nom', 'Client $nom', 810, 1, 100, 8, 2, 110, 0, 110, NOW(), NOW())");
            $this->factureEmise[$nom] = (int) BaseDeTest::pdo()->lastInsertId();
            BaseDeTest::pdo()->exec("INSERT INTO facture_pdf (facture_id, artisan_id, contenu, cree_le) VALUES ({$this->factureEmise[$nom]}, $artisan, '%PDF-$nom', NOW())");
            // Un import du catalogue prêt à relire (chantier 2026-11-20_import-catalogue).
            $imports = new DepotImports($this->jeu->base, new Portee($artisan));
            $this->import[$nom] = $imports->creer($this->jeu->maintenant);
            $imports->enregistrerPropositions($this->import[$nom], '[]');
            // Un abonnement en attente de paiement (parcours d'achat) : sa facture en PDF et son annulation.
            $this->abonnement[$nom] = (new DepotAbonnements($this->jeu->base, new Portee($artisan)))
                ->ouvrir('solo', 'mois', $this->jeu->maintenant, 'CH9300762011623852957')['id'];
            // Un prélèvement confirmé par Payrexx : sa facture en PDF.
            BaseDeTest::pdo()->exec("INSERT INTO paiement_abonnement (abonnement_id, transaction_id, numero, montant_centimes, paye_le, debut, fin, marque, fin_carte)
                VALUES ({$this->abonnement[$nom]}, " . (7000 + $artisan) . ", 'DICTA-ISO-$nom', 4400, '2026-11-07 09:00:00', '2026-11-07', '2026-12-07', 'visa', '4242')");
            $this->paiement[$nom] = (int) BaseDeTest::pdo()->lastInsertId();
        }
        $this->a = new Navigateur(Monde::conteneur());
        self::assertSame(303, $this->a->connecter('a@exemple.ch')->getStatusCode());
    }

    private function cheminFacture(string $nom, string $suite = ''): string
    {
        return '/factures/' . $this->facture[$nom] . $suite;
    }

    private function cheminLigneFacture(string $nom, string $suite = ''): string
    {
        return $this->cheminFacture($nom, '/lignes/' . $this->factureLigne[$nom] . $suite);
    }

    private function cheminLigne(string $nom, string $suite = ''): string
    {
        return '/offres/' . $this->jeu->offre[$nom] . '/lignes/' . $this->ligne[$nom] . $suite;
    }

    /**
     * Routes GET à paramètre : [chemin vers la ressource de A, chemin vers celle de B].
     *
     * @return array<string, array{string, string}>
     */
    private function cas(): array
    {
        return [
            'enregistrement' => ['/enregistrements/' . $this->jeu->uuid['a'], '/enregistrements/' . $this->jeu->uuid['b']],
            'enregistrement_etat' => ['/enregistrements/' . $this->jeu->uuid['a'] . '/etat', '/enregistrements/' . $this->jeu->uuid['b'] . '/etat'],
            'offre' => ['/offres/' . $this->jeu->offre['a'], '/offres/' . $this->jeu->offre['b']],
            'offre_entete' => ['/offres/' . $this->jeu->offre['a'] . '/modifier', '/offres/' . $this->jeu->offre['b'] . '/modifier'],
            'offre_representant' => ['/offres/' . $this->jeu->offre['a'] . '/representant', '/offres/' . $this->jeu->offre['b'] . '/representant'],
            'offre_conditions' => ['/offres/' . $this->jeu->offre['a'] . '/conditions', '/offres/' . $this->jeu->offre['b'] . '/conditions'],
            'offre_tva' => ['/offres/' . $this->jeu->offre['a'] . '/tva', '/offres/' . $this->jeu->offre['b'] . '/tva'],
            'offre_rabais' => ['/offres/' . $this->jeu->offre['a'] . '/rabais', '/offres/' . $this->jeu->offre['b'] . '/rabais'],
            'offre_rabais_voir' => ['/offres/' . $this->jeu->offre['a'] . '/rabais/1', '/offres/' . $this->jeu->offre['b'] . '/rabais/1'],
            'offre_piece' => ['/offres/' . $this->jeu->offre['a'] . '/pieces?nom=Salon', '/offres/' . $this->jeu->offre['b'] . '/pieces?nom=Salon'],
            'offre_document' => ['/offres/' . $this->jeu->offre['a'] . '/document', '/offres/' . $this->jeu->offre['b'] . '/document'],
            'offre_pdf' => ['/offres/' . $this->jeu->offre['a'] . '/pdf', '/offres/' . $this->jeu->offre['b'] . '/pdf'],
            'suivi_version_pdf' => ['/offres/' . $this->jeu->offre['a'] . '/versions/1/pdf', '/offres/' . $this->jeu->offre['b'] . '/versions/1/pdf'],
            'suivi_version_pdf_d_un_rang_sans_version' => ['/offres/' . $this->jeu->offre['a'] . '/versions/1/pdf', '/offres/' . $this->jeu->offre['a'] . '/versions/9/pdf'],
            'suivi_version_apercu' => ['/offres/' . $this->jeu->offre['a'] . '/versions/1/apercu', '/offres/' . $this->jeu->offre['b'] . '/versions/1/apercu'],
            'suivi_version_ecarts' => ['/offres/' . $this->jeu->offre['a'] . '/versions/2/ecarts', '/offres/' . $this->jeu->offre['b'] . '/versions/2/ecarts'],
            'offre_ajout' => ['/offres/' . $this->jeu->offre['a'] . '/ajouter', '/offres/' . $this->jeu->offre['b'] . '/ajouter'],
            'offre_apercu' => ['/offres/' . $this->jeu->offre['a'] . '/apercu', '/offres/' . $this->jeu->offre['b'] . '/apercu'],
            'facture_apercu' => ['/factures/' . $this->factureEmise['a'] . '/apercu', '/factures/' . $this->factureEmise['b'] . '/apercu'],
            'offre_relire' => ['/offres/' . $this->jeu->offre['a'] . '/relire', '/offres/' . $this->jeu->offre['b'] . '/relire'],
            'ligne' => [$this->cheminLigne('a'), $this->cheminLigne('b')],
            'ligne_rattacher_choix' => [$this->cheminLigne('a', '/rattacher'), $this->cheminLigne('b', '/rattacher')],
            'ligne_catalogue' => [$this->cheminLigne('a', '/catalogue'), $this->cheminLigne('b', '/catalogue')],
            'produit' => ['/catalogue/' . $this->jeu->produit['a'], '/catalogue/' . $this->jeu->produit['b']],
            'import_catalogue_voir' => ['/import-catalogue/' . $this->import['a'], '/import-catalogue/' . $this->import['b']],
            'produit_suppression' => ['/catalogue/' . $this->jeu->produit['a'] . '/supprimer', '/catalogue/' . $this->jeu->produit['b'] . '/supprimer'],
            'client' => ['/clients/' . $this->jeu->client['a'], '/clients/' . $this->jeu->client['b']],
            'client_fiche' => ['/clients/' . $this->jeu->client['a'] . '/fiche', '/clients/' . $this->jeu->client['b'] . '/fiche'],
            'offre_client' => ['/offres/' . $this->jeu->offre['a'] . '/client', '/offres/' . $this->jeu->offre['b'] . '/client'],
            'offre_facturer' => ['/offres/' . $this->jeu->offre['a'] . '/facturer', '/offres/' . $this->jeu->offre['b'] . '/facturer'],
            'offre_facturer_apercu' => ['/offres/' . $this->jeu->offre['a'] . '/facturer/apercu', '/offres/' . $this->jeu->offre['b'] . '/facturer/apercu'],
            'facture' => [$this->cheminFacture('a'), $this->cheminFacture('b')],
            'facture_document' => [$this->cheminFacture('a', '/document'), $this->cheminFacture('b', '/document')],
            'facture_pdf' => ['/factures/' . $this->factureEmise['a'] . '/pdf', '/factures/' . $this->factureEmise['b'] . '/pdf'],
            'facture_annulation' => ['/factures/' . $this->factureEmise['a'] . '/annuler', '/factures/' . $this->factureEmise['b'] . '/annuler'],
            'facture_entete' => [$this->cheminFacture('a', '/modifier'), $this->cheminFacture('b', '/modifier')],
            'facture_ajout' => [$this->cheminFacture('a', '/ajouter'), $this->cheminFacture('b', '/ajouter')],
            'facture_ligne' => [$this->cheminLigneFacture('a'), $this->cheminLigneFacture('b')],
            'suivi_offre' => ['/offres/' . $this->jeu->offre['a'] . '/suivi', '/offres/' . $this->jeu->offre['b'] . '/suivi'],
            'suivi_relancer' => ['/offres/' . $this->jeu->offre['a'] . '/relancer', '/offres/' . $this->jeu->offre['b'] . '/relancer'],
            'suivi_appel' => ['/offres/' . $this->jeu->offre['a'] . '/appel', '/offres/' . $this->jeu->offre['b'] . '/appel'],
            'suivi_refus' => ['/offres/' . $this->jeu->offre['a'] . '/refus', '/offres/' . $this->jeu->offre['b'] . '/refus'],
            'suivi_verrou' => ['/offres/' . $this->jeu->offre['a'] . '/verrou', '/offres/' . $this->jeu->offre['b'] . '/verrou'],
            'suivi_facturer_accepter' => ['/offres/' . $this->jeu->offre['a'] . '/facturer/accepter', '/offres/' . $this->jeu->offre['b'] . '/facturer/accepter'],
            'abonnement_facture' => ['/abonnement/' . $this->abonnement['a'] . '/facture.pdf', '/abonnement/' . $this->abonnement['b'] . '/facture.pdf'],
            'abonnement_paiement_facture' => ['/abonnement/paiements/' . $this->paiement['a'] . '/facture.pdf', '/abonnement/paiements/' . $this->paiement['b'] . '/facture.pdf'],
        ];
    }

    /**
     * Routes POST à paramètre : [chemin de B, champs envoyés]. Chacune doit répondre 404 et ne rien
     * changer chez B. ligne_restaurer a son propre test : la ligne doit d'abord être supprimée.
     *
     * @return array<string, array{string, array<string, string>}>
     */
    private function casEcriture(): array
    {
        $produit = ['designation' => 'Volé', 'unite' => 'pce', 'prix' => '1', 'categorie' => 'X', 'nouvelle_categorie' => '', 'synonymes' => ''];
        return [
            'offre_entete_enregistrer' => ['/offres/' . $this->jeu->offre['b'] . '/modifier', ['titre' => 'Volée']],
            'offre_representant_choisir' => ['/offres/' . $this->jeu->offre['b'] . '/representant', ['representant' => (string) $this->jeu->client['b']]],
            // L'offre de A ne prend pas la fiche de B pour représentant.
            'offre_representant_fiche_de_b' => ['/offres/' . $this->jeu->offre['a'] . '/representant', ['representant' => (string) $this->jeu->client['b']]],
            'offre_conditions_enregistrer' => ['/offres/' . $this->jeu->offre['b'] . '/conditions', ['validite_choix' => '60', 'paiement_type' => 'net', 'paiement_jours_choix' => '10']],
            'offre_texte' => ['/offres/' . $this->jeu->offre['b'] . '/textes', ['ou' => 'avant', 'texte' => 'Volé']],
            'offre_tva_enregistrer' => ['/offres/' . $this->jeu->offre['b'] . '/tva', ['tva' => '0']],
            'offre_rabais_ajouter' => ['/offres/' . $this->jeu->offre['b'] . '/rabais', ['libelle' => 'Volé', 'choix' => '10', 'valeur' => '']],
            'offre_rabais_modifier' => ['/offres/' . $this->jeu->offre['b'] . '/rabais/1', ['libelle' => 'Volé', 'choix' => '10', 'valeur' => '']],
            'offre_rabais_retirer' => ['/offres/' . $this->jeu->offre['b'] . '/rabais/1/retirer', []],
            'offre_piece_renommer' => ['/offres/' . $this->jeu->offre['b'] . '/pieces', ['ancienne' => 'Salon', 'nouvelle' => 'Volée']],
            'client_modifier' => ['/clients/' . $this->jeu->client['b'], ['nom' => 'Volé']],
            'client_supprimer' => ['/clients/' . $this->jeu->client['b'] . '/supprimer', []],
            'offre_client_choisir' => ['/offres/' . $this->jeu->offre['b'] . '/client', ['client' => (string) $this->jeu->client['a']]],
            // Une offre de A ne prend pas la fiche de B ; une fiche créée « pour » l'offre de B est refusée.
            'offre_client_choisir_fiche_de_b' => ['/offres/' . $this->jeu->offre['a'] . '/client', ['client' => (string) $this->jeu->client['b']]],
            'client_creer_pour_offre_de_b' => ['/clients', ['nom' => 'Volé', 'offre' => (string) $this->jeu->offre['b']]],
            'ligne_ajouter' => ['/offres/' . $this->jeu->offre['b'] . '/lignes', ['designation' => 'Volée', 'quantite' => '1', 'unite' => 'pce', 'prix' => '1']],
            'ligne_corriger' => [$this->cheminLigne('b'), ['quantite' => '99']],
            'ligne_juste' => [$this->cheminLigne('b', '/juste'), []],
            'ligne_creer_produit' => [$this->cheminLigne('b', '/produit'), []],
            'ligne_rattacher' => [$this->cheminLigne('b', '/rattacher'), ['produit' => (string) $this->jeu->produit['b']]],
            'ligne_rattacher_produit_de_b' => [$this->cheminLigne('a', '/rattacher'), ['produit' => (string) $this->jeu->produit['b']]],
            'ligne_prix_dicte' => [$this->cheminLigne('b', '/prix-dicte'), []],
            'ligne_prix_dicte_catalogue' => [$this->cheminLigne('b', '/prix-dicte/catalogue'), ['choix' => 'oui']],
            'ligne_nom_catalogue' => [$this->cheminLigne('b', '/nom/catalogue'), ['choix' => 'oui']],
            'ligne_prix_catalogue' => [$this->cheminLigne('b', '/prix/catalogue'), []],
            'offre_envoyee' => ['/offres/' . $this->jeu->offre['b'] . '/envoyee', []],
            'offre_sortir' => ['/offres/' . $this->jeu->offre['b'] . '/versions', []],
            'offre_version_reprendre' => ['/offres/' . $this->jeu->offre['b'] . '/versions/1/reprendre', []],
            'offre_relire_valider' => ['/offres/' . $this->jeu->offre['b'] . '/relire/' . $this->ligne['b'], ['quantite' => '99', 'prix' => '1']],
            'offre_relire_valider_ligne_de_b' => ['/offres/' . $this->jeu->offre['a'] . '/relire/' . $this->ligne['b'], ['quantite' => '99', 'prix' => '1']],
            'ligne_supprimer' => [$this->cheminLigne('b', '/supprimer'), []],
            'ligne_restaurer' => [$this->cheminLigne('b', '/restaurer'), []],
            'ligne_retenue' => [$this->cheminLigne('b', '/retenue'), ['retenue' => '1']],
            'produit_modifier' => ['/catalogue/' . $this->jeu->produit['b'], $produit],
            'produit_sur_place' => ['/catalogue/' . $this->jeu->produit['b'] . '/sur-place', ['designation' => 'Volé', 'categorie' => 'X', 'prix' => '1', 'unite' => 'pce']],
            'produit_supprimer' => ['/catalogue/' . $this->jeu->produit['b'] . '/supprimer', []],
            'vos_prix_agir' => ['/vos-prix/' . $this->jeu->produit['b'], ['action' => 'retirer', 'prix' => '1']],
            'import_catalogue_integrer' => ['/import-catalogue/' . $this->import['b'], []],
            'import_catalogue_offre' => ['/import-catalogue/' . $this->import['b'] . '/offres', ['lignes' => '["Volé | m2 | 1.00"]']],
            'import_catalogue_regrouper' => ['/import-catalogue/' . $this->import['b'] . '/regrouper', []],
            'import_catalogue_annuler' => ['/import-catalogue/' . $this->import['b'] . '/annuler', []],
            'offre_archiver' => ['/offres/' . $this->jeu->offre['b'] . '/archiver', []],
            'offre_supprimer' => ['/offres/' . $this->jeu->offre['b'] . '/supprimer', []],
            'offre_restaurer' => ['/offres/' . $this->jeu->offre['b'] . '/restaurer', []],
            'enregistrement_reessayer' => ['/enregistrements/' . $this->jeu->uuid['b'] . '/reessayer', []],
            'enregistrement_retirer' => ['/enregistrements/' . $this->jeu->uuid['b'] . '/retirer', []],
            // Sous-chantier 31 : A n'écrit pas la durée d'envoi d'une dictée de B.
            'enregistrement_envoi' => ['/enregistrements/' . $this->jeu->uuid['b'] . '/envoi', ['envoi_ms' => '3800']],
            'offre_facturer_creer' => ['/offres/' . $this->jeu->offre['b'] . '/facturer', ['genre' => 'finale', 'numero' => '2026-009', 'date' => '2026-11-07', 'echeance' => '2026-12-07']],
            'facture_entete_enregistrer' => [$this->cheminFacture('b', '/modifier'), ['numero' => 'VOL-1', 'date' => '2026-11-07', 'echeance' => '2026-12-07']],
            'facture_supprimer' => [$this->cheminFacture('b', '/supprimer'), []],
            'facture_emettre' => [$this->cheminFacture('b', '/emettre'), []],
            'facture_annuler' => ['/factures/' . $this->factureEmise['b'] . '/annuler', ['refaire' => '1']],
            'facture_envoyee' => ['/factures/' . $this->factureEmise['b'] . '/envoyee', []],
            'facture_payee' => ['/factures/' . $this->factureEmise['b'] . '/payee', []],
            'facture_a_encaisser' => ['/factures/' . $this->factureEmise['b'] . '/a-encaisser', []],
            'facture_pas_envoyee' => ['/factures/' . $this->factureEmise['b'] . '/pas-envoyee', []],
            'facture_ligne_ajouter' => [$this->cheminFacture('b', '/lignes'), ['designation' => 'Volée', 'quantite' => '1', 'unite' => 'pce', 'prix' => '1']],
            'facture_ligne_corriger' => [$this->cheminLigneFacture('b'), ['quantite' => '99']],
            'facture_ligne_juste' => [$this->cheminLigneFacture('b', '/juste'), []],
            'facture_ligne_supprimer' => [$this->cheminLigneFacture('b', '/supprimer'), []],
            'facture_ligne_restaurer' => [$this->cheminLigneFacture('b', '/restaurer'), []],
            'suivi_relances' => ['/offres/' . $this->jeu->offre['b'] . '/relances', ['canal' => 'message']],
            'suivi_rappel' => ['/offres/' . $this->jeu->offre['b'] . '/rappel', ['appel' => '1']],
            'suivi_reponse' => ['/offres/' . $this->jeu->offre['b'] . '/reponse', ['reponse' => 'acceptee']],
            'suivi_annuler' => ['/offres/' . $this->jeu->offre['b'] . '/annuler/envoi', []],
            'abonnement_annuler' => ['/abonnement/' . $this->abonnement['b'] . '/annuler', []],
        ];
    }

    /** Tout ce que B possède, pour prouver qu'une requête de A n'y a rien changé. */
    private function donneesDeB(): string
    {
        $b = $this->jeu->b;
        $tout = [];
        foreach (['artisan' => "id = $b", 'offre' => "artisan_id = $b", 'ligne' => "artisan_id = $b", 'produit' => "artisan_id = $b",
                  'enregistrement' => "artisan_id = $b", 'client' => "artisan_id = $b", 'facture' => "artisan_id = $b",
                  'facture_ligne' => "artisan_id = $b", 'facture_pdf' => "artisan_id = $b", 'offre_evenement' => "artisan_id = $b",
                  'offre_version' => "artisan_id = $b", 'offre_version_pdf' => "artisan_id = $b",
                  'abonnement' => "artisan_id = $b"] as $table => $condition) {
            $requete = BaseDeTest::pdo()->query("SELECT * FROM $table WHERE $condition ORDER BY 1");
            self::assertNotFalse($requete);
            $tout[$table] = $requete->fetchAll(\PDO::FETCH_ASSOC);
        }
        return (string) json_encode($tout);
    }

    /**
     * Routes dont le paramètre ne désigne aucune donnée d'un artisan : un « 404 chez B » n'y a pas de sens. Chacune
     * nomme le test qui prouve son isolation.
     */
    private const PARAMETRE_SANS_RESSOURCE = [
        // {cle} est choisie par le téléphone ; les tranches se rangent sous l'artisan connecté, jamais sous un autre.
        'dictee_tranches' => ImportProgressifTest::class . '::testLesTranchesDUnArtisanNeServentPasAUnAutre',
        // Page du mode simulé de Payrexx : 404 pour tous hors PAYREXX_MODE=simule (ce test-ci), d'où un cas ici sans effet ;
        // en mode simulé, la page d'un autre compte répond 404 :
        'payrexx_simule' => PayrexxSimuleTest::class . '::testLaPageDUnAutreCompteEstIntrouvable',
        // Les personnes d'une entreprise Équipe (comptes Équipe, lot 4) : il faut deux entreprises abonnées à Équipe, ce que
        // ce jeu n'a pas ; le titulaire A ne touche à aucune personne de B :
        'equipe_renvoyer' => ColleguesTest::class . '::testUnTitulaireNeTouchePasAuxPersonnesDUneAutreEntreprise',
        'equipe_annuler' => ColleguesTest::class . '::testUnTitulaireNeTouchePasAuxPersonnesDUneAutreEntreprise',
        'equipe_retrait' => ColleguesTest::class . '::testUnTitulaireNeTouchePasAuxPersonnesDUneAutreEntreprise',
        'equipe_retirer' => ColleguesTest::class . '::testUnTitulaireNeTouchePasAuxPersonnesDUneAutreEntreprise',
    ];

    public function testChaqueRouteAParametreAUnCas(): void
    {
        $sansCas = [];
        foreach ($this->a->c->noyau()->routes() as $route) {
            if ($route->droit === Route::ARTISAN && str_contains($route->chemin, '{') && !isset(self::PARAMETRE_SANS_RESSOURCE[$route->nom])
                && !isset($this->cas()[$route->nom]) && !isset($this->casEcriture()[$route->nom])) {
                $sansCas[] = $route->nom;
            }
        }
        self::assertSame([], $sansCas, "Routes artisan à paramètre sans cas d'isolation");
    }

    public function testLaRessourceDeBRepond404EtCelleDeA200(): void
    {
        foreach ($this->cas() as $nom => [$cheminA, $cheminB]) {
            self::assertSame(200, $this->a->get($cheminA)->getStatusCode(), "$nom : A doit voir sa ressource");
            $reponse = $this->a->get($cheminB);
            self::assertSame(404, $reponse->getStatusCode(), "$nom : A voit la ressource de B");
            self::assertStringNotContainsString('Offre b', (string) $reponse->getContent());
            self::assertStringNotContainsString('Peinture murale b', (string) $reponse->getContent());
        }
    }

    public function testAucuneEcritureDeANeToucheB(): void
    {
        $avant = $this->donneesDeB();
        foreach ($this->casEcriture() as $nom => [$cheminB, $champs]) {
            $this->a->get('/reglages');
            self::assertSame(404, $this->a->post($cheminB, $champs)->getStatusCode(), "$nom : A écrit chez B");
            self::assertSame($avant, $this->donneesDeB(), "$nom : les données de B ont changé");
        }
    }

    public function testLaLigneDeBSupprimeeNePeutPasEtreRemiseParA(): void
    {
        BaseDeTest::pdo()->exec("UPDATE ligne SET supprimee_le = '2026-11-07 10:00:00' WHERE id = {$this->ligne['b']}");
        $avant = $this->donneesDeB();
        $this->a->get('/reglages');
        self::assertSame(404, $this->a->post($this->cheminLigne('b', '/restaurer'), [])->getStatusCode());
        self::assertSame($avant, $this->donneesDeB());
    }

    public function testMelangerLOffreDeAEtUneDonneeDeBRepond404(): void
    {
        $offreA = '/offres/' . $this->jeu->offre['a'];
        $avant = $this->donneesDeB();
        self::assertSame(404, $this->a->get("$offreA/lignes/{$this->ligne['b']}")->getStatusCode(), 'ligne de B sous l\'offre de A');
        $this->a->get('/reglages');
        self::assertSame(404, $this->a->post("$offreA/lignes/{$this->ligne['b']}", ['quantite' => '99'])->getStatusCode());
        $this->a->get('/reglages');
        self::assertSame(404, $this->a->post("$offreA/lignes", ['produit' => (string) $this->jeu->produit['b']])->getStatusCode(), 'produit de B ajouté à l\'offre de A');
        self::assertSame($avant, $this->donneesDeB());
        self::assertSame(1, BaseDeTest::compter('ligne', "offre_id = {$this->jeu->offre['a']}"), 'une ligne a été ajoutée chez A');
    }

    public function testLeCatalogueEtLesReglagesDeANeMontrentRienDeB(): void
    {
        $catalogue = (string) $this->a->get('/catalogue')->getContent();
        self::assertStringContainsString('Peinture murale a', $catalogue);
        self::assertStringNotContainsString('Peinture murale b', $catalogue);
        $ajout = (string) $this->a->get('/offres/' . $this->jeu->offre['a'] . '/ajouter')->getContent();
        self::assertStringNotContainsString('Peinture murale b', $ajout);
        $reglages = (string) $this->a->get('/reglages')->getContent();
        self::assertStringContainsString('Entreprise A', $reglages);
        self::assertStringNotContainsString('Entreprise B', $reglages);
    }

    public function testUnIdentifiantInventeRepond404CommeCeluiDeB(): void
    {
        self::assertSame(404, $this->a->get('/offres/999999999')->getStatusCode());
        self::assertSame(404, $this->a->get('/offres/abc')->getStatusCode());
        self::assertSame(404, $this->a->get('/enregistrements/pas-un-uuid')->getStatusCode());
        self::assertSame(404, $this->a->get('/enregistrements/99999999-9999-4999-8999-999999999999')->getStatusCode());
        self::assertSame(404, $this->a->get('/catalogue/99999999999')->getStatusCode());
        self::assertSame(404, $this->a->get('/offres/' . $this->jeu->offre['a'] . '/lignes/0')->getStatusCode());
    }

    public function testLaListeDeANeMontreRienDeB(): void
    {
        $page = (string) $this->a->get('/')->getContent();
        self::assertStringContainsString('Offre a', $page);
        self::assertStringNotContainsString('Offre b', $page);
        self::assertStringNotContainsString('visite-b', $page);
        self::assertStringNotContainsString('Entreprise B', $page);
    }

    /** Ce qui, dans une page de A, trahirait une donnée de B. */
    private const TRACES_DE_B = ['Offre b', 'Peinture murale b', 'Client b', 'Rue b', 'Entreprise B', 'visite-b', '%PDF-b'];

    /**
     * Revue du 2026-11-18 (M15) : aucune page sans paramètre (listes, réglages, assistant, import, catalogue) n'était
     * contrôlée. Chaque page GET de A, sans paramètre, est relue : rien de B, quel que soit le code rendu.
     */
    public function testAucunePageSansParametreDeANeMontreB(): void
    {
        $vues = 0;
        foreach ($this->a->c->noyau()->routes() as $route) {
            if ($route->droit !== Route::ARTISAN || str_contains($route->chemin, '{') || !in_array('GET', $route->verbes, true)) {
                continue;
            }
            $page = (string) $this->a->get($route->chemin)->getContent();
            foreach (self::TRACES_DE_B as $trace) {
                self::assertStringNotContainsString($trace, $page, "{$route->nom} ({$route->chemin}) montre « $trace »");
            }
            $vues++;
        }
        // Sans cette borne, un changement du relevé des routes rendrait le test vert sans rien lire.
        self::assertGreaterThan(20, $vues);
    }

    /** Revue du 2026-11-18 (M15) : les pages de A elles-mêmes, pas seulement leur code de réponse. */
    public function testLesPagesDesRessourcesDeANeMontrentRienDeB(): void
    {
        foreach ($this->cas() as $nom => [$cheminA]) {
            $page = (string) $this->a->get($cheminA)->getContent();
            foreach (self::TRACES_DE_B as $trace) {
                self::assertStringNotContainsString($trace, $page, "$nom ($cheminA) montre « $trace »");
            }
        }
    }

    /** Revue du 2026-11-18 (M15) : identifiants passés hors du chemin (?offre=, ?ajoutee=, produit d'une facture). */
    public function testUnIdentifiantDeBHorsDuCheminNeDonneRien(): void
    {
        $avant = $this->donneesDeB();
        $nouveau = (string) $this->a->get('/clients/nouveau?offre=' . $this->jeu->offre['b'])->getContent();
        $ajout = (string) $this->a->get('/offres/' . $this->jeu->offre['a'] . '/ajouter?ajoutee=' . $this->ligne['b'])->getContent();
        $ajoutFacture = (string) $this->a->get($this->cheminFacture('a', '/ajouter') . '?ajoutee=' . $this->factureLigne['b'])->getContent();
        foreach (['client_nouveau' => $nouveau, 'offre_ajout' => $ajout, 'facture_ajout' => $ajoutFacture] as $nom => $page) {
            foreach (self::TRACES_DE_B as $trace) {
                self::assertStringNotContainsString($trace, $page, "$nom montre « $trace »");
            }
        }
        $this->a->get($this->cheminFacture('a'));
        $this->a->post($this->cheminFacture('a', '/lignes'), ['produit' => (string) $this->jeu->produit['b']]);
        self::assertSame(0, BaseDeTest::compter('facture_ligne', "facture_id = {$this->facture['a']} AND designation = 'Peinture murale b'"), 'produit de B dans la facture de A');
        self::assertSame($avant, $this->donneesDeB());
    }
}
