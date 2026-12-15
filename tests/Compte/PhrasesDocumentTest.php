<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\Activite;
use OffreGen\Compte\PhrasesLettre;
use PHPUnit\Framework\TestCase;

/**
 * Les phrases que le document tire de l'offre (visite, chantier, conditions, échéance…), réécrites par l'artisan autour
 * de pastilles qui portent la donnée (MAQUETTE-lettre-phrases-auto.html, réponses de Xavier du 2026-11-23 : M1 A phrase
 * entière avec pastilles, M2 A une phrase vidée reprend l'originale, M4 B dans les douze modèles, M5 A facture annulée fixe).
 */
final class PhrasesDocumentTest extends TestCase
{
    public function testSansReglageLesPhrasesSontCellesDAujourdHui(): void
    {
        $p = new PhrasesLettre();
        self::assertSame('Visite du 12 novembre 2026.', $p->ecrire('visite', ['date' => '12 novembre 2026']));
        self::assertSame("Chantier\u{00A0}: Rue du Test 9.", $p->ecrire('chantier', ['adresse' => 'Rue du Test 9']));
        self::assertSame("Début des travaux\u{00A0}: semaine 3, 2027.", $p->ecrire('debut', ['début' => 'semaine 3, 2027']));
        self::assertSame("Paiement\u{00A0}: à 30 jours dès la fin des travaux.", $p->ecrire('paiement', ['paiement' => 'à 30 jours dès la fin des travaux']));
        self::assertSame("Offre valable jusqu'au 06.01.2027.", $p->ecrire('validite', ['date' => '06.01.2027']));
        self::assertSame("Selon notre offre n°\u{00A0}12 du 07.11.2026.", $p->ecrire('reference', ["n° de l'offre" => '12', "date de l'offre" => '07.11.2026']));
        self::assertSame("Payable jusqu'au 30.11.2026 avec la section de paiement ci-dessous.",
            $p->ecrire('payable', ['échéance' => '30.11.2026', 'section de paiement' => 'avec la section de paiement ci-dessous']));
        self::assertSame("Payable jusqu'au 30.11.2026.", $p->ecrire('payable', ['échéance' => '30.11.2026', 'section de paiement' => '']),
            'sans section de paiement, la pastille vide ne laisse pas d\'espace avant le point');
        self::assertSame('Prix en francs suisses, TVA comprise dans le total.', $p->ecrire('prix_tva'));
    }

    /** Une phrase dont la donnée manque ne paraît pas : pas de date de visite, pas de « Visite du ». */
    public function testUnePhraseSansSaDonneeNeParaitPas(): void
    {
        $p = new PhrasesLettre();
        self::assertNull($p->ecrire('visite', ['date' => '']));
        self::assertNull($p->ecrire('visite', ['date' => null]));
        self::assertNull($p->ecrire('chantier', []));
        self::assertNotNull($p->ecrire('reference', ["n° de l'offre" => '12', "date de l'offre" => '']), 'la date de l\'offre est facultative');
    }

    /** L'accord suit le nombre d'éléments non compris ; la phrase commence par une majuscule. */
    public function testNonComprisAccordeEtCommenceParUneMajuscule(): void
    {
        $p = new PhrasesLettre();
        self::assertSame("N'est pas compris\u{00A0}: peinture de finition.", $p->ecrire('non_compris', PhrasesLettre::nonCompris(['peinture de finition.'])));
        self::assertSame("Ne sont pas compris\u{00A0}: peinture\u{00A0}; nettoyage.", $p->ecrire('non_compris', PhrasesLettre::nonCompris(['peinture', 'nettoyage'])));
        self::assertNull($p->ecrire('non_compris', PhrasesLettre::nonCompris([])));
    }

    /** Les mots de l'activité : un prestataire a un « Lieu » et un « Échange du ». */
    public function testLesPhrasesDOrigineSuiventLActivite(): void
    {
        $p = new PhrasesLettre();
        self::assertSame('Échange du 12 novembre 2026.', $p->ecrire('visite', ['date' => '12 novembre 2026'], Activite::Prestations));
        self::assertSame("Lieu\u{00A0}: Rue du Test 9.", $p->ecrire('chantier', ['adresse' => 'Rue du Test 9'], Activite::Prestations));
        self::assertSame("Début\u{00A0}: lundi.", $p->ecrire('debut', ['début' => 'lundi'], Activite::Prestations));
        self::assertSame("Lieu\u{00A0}: Rue du Test 9.", $p->ecrire('chantier', ['adresse' => 'Rue du Test 9'], Activite::Exterieur));
    }

    /** D-0396 (15.12) : la formule d'appel, le début et la fin vont dans les douze modèles, sans choix ; D-0387 : une phrase
     * tirée de l'offre envoyée par un ancien écran n'est plus prise. */
    public function testLesPhrasesVontPartoutSansChoix(): void
    {
        [$p] = PhrasesLettre::depuisSaisie(['lettre_partout' => '0', 'phrase_merci' => 'Grand merci.']);
        self::assertNotNull($p);
        self::assertTrue($p->partout);
        self::assertSame([], $p->reecrites);
        self::assertArrayNotHasKey('lettre_partout', $p->versChamps());
        self::assertArrayNotHasKey('phrase_merci', $p->versChamps());
    }

    /** Chaque phrase a un nom, son moment, et ses pastilles sont dans sa phrase d'origine. */
    public function testChaquePhraseEstDecrite(): void
    {
        foreach (PhrasesLettre::DOCUMENT as $cle => $p) {
            $origine = PhrasesLettre::origine($cle, Activite::Batiment);
            foreach ($p['pastilles'] as $pastille) {
                self::assertStringContainsString('[' . $pastille . ']', $origine, $cle);
            }
            foreach ($p['requises'] as $requise) {
                self::assertContains($requise, $p['pastilles'], $cle);
            }
            self::assertNotSame('', $p['quand'], $cle);
        }
        // Quatorze : l'escompte de la facture est une ligne sous le total, pas une phrase (Xavier, 2026-11-23).
        self::assertCount(14, PhrasesLettre::DOCUMENT);
    }
}
