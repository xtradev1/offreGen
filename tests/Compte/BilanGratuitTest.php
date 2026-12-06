<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Audio\Uuid;
use OffreGen\Compte\BilanGratuit;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotReglages;
use OffreGen\Donnees\Portee;
use OffreGen\Donnees\Statut;
use OffreGen\Http\Controleur\AccueilControleur;
use OffreGen\Offre\LigneExtraite;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use PHPUnit\Framework\TestCase;

/**
 * Ce qu'un compte gratuit a produit (parcours d'achat, SPEC C2) : les offres de la liste, leur total tel que la liste
 * le montre, les minutes dictées arrondies, 1 au moins dès qu'une dictée a une durée.
 */
final class BilanGratuitTest extends TestCase
{
    private Jeu $jeu;
    private Portee $a;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Portee($this->jeu->a);
        // Sans TVA ni arrondi : la ligne du jeu vaut 12,5 m² à CHF 18.50, soit CHF 231.25.
        BaseDeTest::pdo()->exec("UPDATE artisan SET tva_pour_dix_mille = 0, arrondi_cinq_centimes = 0 WHERE id = {$this->jeu->a}");
    }

    /** @return array{offres: int, centimes: int, minutes: int} */
    private function bilan(?Portee $portee = null): array
    {
        $p = $portee ?? $this->a;
        return BilanGratuit::calculer(new DepotOffres($this->jeu->base, $p), new DepotReglages($this->jeu->base, $p), new DepotEnregistrements($this->jeu->base, $p));
    }

    private function dictee(int $dureeMs, string $statut = Statut::PRET): int
    {
        $id = (new DepotEnregistrements($this->jeu->base, $this->a))->creer(Uuid::v4(), 'x.m4a', 'audio/mp4', 10, 'x.m4a', $this->jeu->maintenant, dureeMs: $dureeMs);
        BaseDeTest::pdo()->exec("UPDATE enregistrement SET statut = '$statut' WHERE id = $id");
        return $id;
    }

    private function offre(int $enregistrement, int $prixCentimes): int
    {
        return (new DepotOffres($this->jeu->base, $this->a))->creerDepuisEnregistrement($enregistrement, 'Offre', [
            new LigneExtraite('Travaux', 1000, 'forfait', $prixCentimes, false, null),
        ], $this->jeu->maintenant);
    }

    public function testLeTotalEstCeluiQueLaListeMontre(): void
    {
        $this->offre($this->dictee(90_000), 400_000);
        $bilan = $this->bilan();
        self::assertSame(2, $bilan['offres']);
        self::assertSame(23_125 + 400_000, $bilan['centimes']);
        // Le même calcul que la liste des offres (AccueilControleur::totauxEtARelire) : la carte ne dit pas un autre chiffre.
        $c = Monde::conteneur();
        $offres = $c->offres($this->a)->liste();
        self::assertSame(array_sum(AccueilControleur::totauxEtARelire($c, $this->a, $offres)[0]), $bilan['centimes']);
    }

    public function testLaTvaEtLeRabaisComptentCommeDansLaListe(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET tva_pour_dix_mille = 810, arrondi_cinq_centimes = 1 WHERE id = {$this->jeu->a}");
        BaseDeTest::pdo()->exec("UPDATE offre SET rabais = '" . json_encode([['libelle' => 'Rabais', 'pour_dix_mille' => 1000]]) . "' WHERE id = {$this->jeu->offre['a']}");
        $c = Monde::conteneur();
        $liste = array_sum(AccueilControleur::totauxEtARelire($c, $this->a, $c->offres($this->a)->liste())[0]);
        self::assertGreaterThan(0, $liste);
        self::assertNotSame(23_125, $liste, 'La TVA et le rabais changent le total : sinon ce test ne prouve rien.');
        self::assertSame($liste, $this->bilan()['centimes']);
    }

    public function testNiArchiveeNiSupprimee(): void
    {
        $archivee = $this->offre($this->dictee(60_000), 100_000);
        $supprimee = $this->offre($this->dictee(60_000), 200_000);
        BaseDeTest::pdo()->exec("UPDATE offre SET archivee_le = '2026-11-08 10:00:00' WHERE id = $archivee");
        BaseDeTest::pdo()->exec("UPDATE offre SET supprimee_le = '2026-11-08 10:00:00' WHERE id = $supprimee");
        self::assertSame([1, 23_125], array_slice(array_values($this->bilan()), 0, 2));
    }

    public function testLesMinutesSontArrondiesEtUnEchecNeComptePas(): void
    {
        // La dictée du jeu n'a pas de durée : aucune minute, la carte ne l'invente pas.
        self::assertSame(0, $this->bilan()['minutes']);
        $this->dictee(20_000);
        self::assertSame(1, $this->bilan()['minutes'], '20 secondes : 1 minute au moins.');
        $this->dictee(130_000);
        self::assertSame(3, $this->bilan()['minutes'], '150 secondes : 2,5 minutes, arrondies à 3.');
        $this->dictee(600_000, Statut::ECHEC);
        self::assertSame(3, $this->bilan()['minutes'], 'Un échec ne compte pas.');
    }

    public function testLeBilanDUnCompteNeLitPasLAutre(): void
    {
        $this->offre($this->dictee(300_000), 900_000);
        $b = $this->bilan(new Portee($this->jeu->b));
        self::assertSame(1, $b['offres']);
        self::assertSame(0, $b['minutes']);
        self::assertNotSame($this->bilan()['centimes'], $b['centimes']);
    }
}
