<?php

declare(strict_types=1);

namespace OffreGen\Tests\Offre;

use OffreGen\Compte\Marque;
use OffreGen\Compte\PhrasesLettre;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Formats;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\FactureDEssai;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\OffreDEssai;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Les phrases du document dans les douze modèles. D-0396 (Xavier, 15.12) : la formule d'appel, le début et la fin
 * s'écrivent dans chacun des modèles, sans choix (« l'idée, c'est qu'ils soient universels »). D-0387 : les phrases tirées
 * de l'offre ne se réécrivent plus ; celles réécrites avant ne sont plus lues.
 */
final class PhrasesModelesTest extends TestCase
{
    private const CHANTIER = ['chantier_adresse' => 'Rue du Test 9, 2900 Porrentruy', 'debut_travaux' => 'semaine 3, 2027', 'duree_travaux' => '6 jours ouvrables',
        'non_compris' => "Peinture de finition\nInstallations électriques", 'visite_le' => '2026-11-12'];

    private Jeu $jeu;
    private Conteneur $c;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->c = Monde::conteneur();
    }

    /** @return array<string, array{string}> */
    public static function modeles(): array
    {
        return array_combine(array_keys(Marque::MODELES), array_map(static fn (string $cle): array => [$cle], array_keys(Marque::MODELES)));
    }

    private function offre(string $modele): string
    {
        return OffreDEssai::html($this->c, $this->jeu->a, OffreDEssai::offre(self::CHANTIER), OffreDEssai::lignes(3), new Marque($modele, '#1D4E89'));
    }

    #[DataProvider('modeles')]
    public function testLaFormuleDAppelLeDebutEtLaFinDansChaqueModele(string $modele): void
    {
        // Même un compte qui avait choisi « Lettre seulement » les reçoit partout.
        BaseDeTest::pdo()->exec("UPDATE artisan SET lettre_partout = 0 WHERE id = {$this->jeu->a}");
        $html = $this->offre($modele);
        self::assertStringContainsString('<div class="doc-txt doc-appel">Madame, Monsieur,</div>', $html);
        self::assertStringContainsString(PhrasesLettre::ACTUELLES['offre_debut'], $html);
        // La fin finit sans mot seul : son dernier mot est lié au précédent.
        self::assertStringContainsString(Formats::sansMotSeul(PhrasesLettre::ACTUELLES['offre_fin']), $html);
        $facture = FactureDEssai::html($this->c, $this->jeu, new Marque($modele, '#1D4E89'), 1, 'essai');
        self::assertStringContainsString(PhrasesLettre::ACTUELLES['facture_debut'], $facture);
        self::assertStringContainsString(Formats::sansMotSeul(PhrasesLettre::ACTUELLES['facture_fin']), $facture);
    }

    /** Un ton choisi (D-0389) s'écrit dans chaque modèle : ici Soutenu. */
    #[DataProvider('modeles')]
    public function testLeTonChoisiSEcritDansChaqueModele(string $modele): void
    {
        $soutenu = PhrasesLettre::tons(\OffreGen\Compte\Activite::Batiment)['soutenu']['phrases'];
        $pdo = BaseDeTest::pdo();
        $pdo->exec('UPDATE artisan SET lettre_offre_debut = ' . $pdo->quote($soutenu['offre_debut']) . ', lettre_offre_fin = ' . $pdo->quote($soutenu['offre_fin'])
            . " WHERE id = {$this->jeu->a}");
        $html = $this->offre($modele);
        self::assertStringContainsString($soutenu['offre_debut'], $html);
        self::assertStringContainsString(htmlspecialchars(Formats::sansMotSeul($soutenu['offre_fin']), ENT_QUOTES), $html);
    }

    /** D-0387 : une phrase réécrite avant le 15.12 ne s'écrit plus ; le document reprend celle de l'application. */
    #[DataProvider('modeles')]
    public function testLesPhrasesReecritesDAvantNeSontPlusLues(string $modele): void
    {
        $json = BaseDeTest::pdo()->quote((string) json_encode(['validite' => 'Prix tenus jusqu\'au [date] seulement.'], JSON_UNESCAPED_UNICODE));
        BaseDeTest::pdo()->exec("UPDATE artisan SET phrases_document = $json WHERE id = {$this->jeu->a}");
        self::assertStringNotContainsString('Prix tenus', $this->offre($modele));
    }

    /** M5 A : la phrase d'une facture annulée reste fixe. */
    #[DataProvider('modeles')]
    public function testLaFactureAnnuleeGardeSaPhrase(string $modele): void
    {
        $html = FactureDEssai::html($this->c, $this->jeu, new Marque($modele, '#1D4E89'), 1, null, [], true);
        self::assertStringContainsString('Facture annulée le 08.11.2026&nbsp;: elle ne doit pas être payée.', $html);
    }

    /** D-0390 : selon le client, la civilité de sa fiche donne la formule d'appel et la fin, dans chaque modèle. */
    #[DataProvider('modeles')]
    public function testLaCiviliteDuClientDonneLaFormule(string $modele): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET lettre_appel = 'client' WHERE id = {$this->jeu->a}");
        $html = OffreDEssai::html($this->c, $this->jeu->a, OffreDEssai::offre(self::CHANTIER + ['client_nom' => 'Rossi', 'client_civilite' => 'monsieur']),
            OffreDEssai::lignes(3), new Marque($modele, '#1D4E89'));
        self::assertStringContainsString('<div class="doc-txt doc-appel">Monsieur,</div>', $html);
        self::assertStringContainsString('vous adressons, Monsieur, nos salutations', $html);
    }
}
