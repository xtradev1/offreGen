<?php

declare(strict_types=1);

namespace OffreGen\Tests\Offre;

use OffreGen\Offre\SuiviOffre;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le calendrier d'une offre, jour par jour (docs/plans/2026-11-28_relance-offres/PLAN.md, lot 2). Offre de départ :
 * créée et envoyée le lundi 2 novembre 2026, valable 30 jours, donc jusqu'au 2 décembre ; sans réponse, classée le
 * 16 décembre.
 *
 * @phpstan-import-type Suivi from SuiviOffre
 */
final class SuiviOffreTest extends TestCase
{
    /**
     * @param array<string, mixed> $autres
     * @return Suivi
     */
    private static function offre(array $autres = []): array
    {
        /** @var Suivi $offre */
        $offre = $autres + [
            'cree_le' => '2026-11-02 08:00:00', 'modifiee_le' => null, 'envoyee_le' => '2026-11-02 09:00:00',
            'acceptee_le' => null, 'refusee_le' => null, 'refus_motif' => null, 'classee_le' => null, 'rouverte_le' => null,
            'rappel_reporte_au' => null, 'relances_depuis_envoi' => 0, 'derniere_relance_le' => null,
            'titre' => 'Volets, ponçage et vernis', 'numero' => 12,
        ];
        return $offre;
    }

    private static function le(string $jour, string $heure = '10:00:00'): \DateTimeImmutable
    {
        return new \DateTimeImmutable("$jour $heure", new \DateTimeZone('UTC'));
    }

    /** @param Suivi $offre */
    private static function cle(array $offre, string $jour, int $aRelire = 0, string $heure = '10:00:00'): string
    {
        return SuiviOffre::etat($offre, $aRelire, 30, self::le($jour, $heure))->cle;
    }

    /** @return iterable<string, array{string, string}> */
    public static function sansRelance(): iterable
    {
        yield 'jour de l\'envoi' => ['2026-11-02', 'envoyee'];
        yield 'J6' => ['2026-11-08', 'envoyee'];
        yield 'J7, premier rappel' => ['2026-11-09', 'a_relancer'];
        yield 'fin de validité' => ['2026-12-02', 'a_relancer'];
        yield 'lendemain de la fin de validité : aucun rappel de plus, toujours rouge' => ['2026-12-03', 'a_relancer'];
        yield 'veille du classement' => ['2026-12-15', 'a_relancer'];
        yield 'classée 14 jours après la fin de validité' => ['2026-12-16', 'classee'];
        yield 'J46' => ['2026-12-18', 'classee'];
    }

    #[DataProvider('sansRelance')]
    public function testUneOffreSansReponseNiRelance(string $jour, string $attendu): void
    {
        self::assertSame($attendu, self::cle(self::offre(), $jour));
    }

    public function testDeuxRelancesEtPasPlus(): void
    {
        $une = self::offre(['relances_depuis_envoi' => 1, 'derniere_relance_le' => '2026-11-10 07:00:00']);
        self::assertSame('relancee', self::cle($une, '2026-11-10'));
        self::assertSame('relancee', self::cle($une, '2026-11-16'));
        self::assertSame('a_relancer', self::cle($une, '2026-11-17'));
        self::assertSame('deuxieme', SuiviOffre::etat($une, 0, 30, self::le('2026-11-17'))->message);
        self::assertSame('premiere', SuiviOffre::etat(self::offre(), 0, 30, self::le('2026-11-09'))->message);

        $deux = self::offre(['relances_depuis_envoi' => 2, 'derniere_relance_le' => '2026-11-17 07:00:00']);
        foreach (['2026-11-17', '2026-11-24', '2026-12-03', '2026-12-15'] as $jour) {
            self::assertSame('relancee', self::cle($deux, $jour), $jour);
        }
        self::assertSame('classee', self::cle($deux, '2026-12-16'));
    }

    public function testLaValiditeNeDeclencheAucunRappel(): void
    {
        // Relancée la veille de la fin de validité : rien de rouge avant 7 jours, fin de validité ou non.
        $offre = self::offre(['relances_depuis_envoi' => 1, 'derniere_relance_le' => '2026-12-01 07:00:00']);
        foreach (['2026-12-02', '2026-12-03', '2026-12-07'] as $jour) {
            self::assertSame('relancee', self::cle($offre, $jour), $jour);
        }
        self::assertSame('a_relancer', self::cle($offre, '2026-12-08'));
    }

    public function testUneOffrePreteEtJamaisEnvoyee(): void
    {
        $offre = self::offre(['envoyee_le' => null]);
        self::assertSame('prete', self::cle($offre, '2026-11-02'));
        self::assertSame('prete', self::cle($offre, '2026-11-03'));
        self::assertSame('a_envoyer', self::cle($offre, '2026-11-04'));
        self::assertSame('a_envoyer', self::cle($offre, '2026-11-15'));
        self::assertSame('prete', self::cle($offre, '2026-11-16'));
        self::assertSame('prete', self::cle($offre, '2027-03-01'));
        // Modifiée le 10 : les deux jours repartent de là.
        $modifiee = self::offre(['envoyee_le' => null, 'modifiee_le' => '2026-11-10 08:00:00']);
        self::assertSame('prete', self::cle($modifiee, '2026-11-11'));
        self::assertSame('a_envoyer', self::cle($modifiee, '2026-11-12'));
        // Des lignes à relire passent avant tout.
        self::assertSame('a_relire', self::cle($offre, '2026-11-04', 2));
    }

    /**
     * Chantier 2026-12-05_audit-ux : quand Dicta garde le PDF sorti, c'est le contenu qui dit si l'offre a changé, plus
     * la date. Un prix changé puis remis avance la date et laisse l'offre « Envoyée ».
     */
    public function testLeContenuPasseAvantLaDateQuandLePdfEstGarde(): void
    {
        $datee = self::offre(['modifiee_le' => '2026-11-05 08:00:00']);
        self::assertSame('envoyee', SuiviOffre::etat($datee, 0, 30, self::le('2026-11-06'), false)->cle);
        $e = SuiviOffre::etat(self::offre(), 0, 30, self::le('2026-11-06'), true);
        self::assertSame(['a_renvoyer', 'jaune', 'Modifications à envoyer', 'À envoyer'], [$e->cle, $e->couleur, $e->pastille, $e->pastilleCourte()]);
        self::assertSame("Votre client a l'offre du 02.11.2026\u{00A0}: vos modifications ne lui sont pas encore parvenues.", $e->phrase);
        // Sans PDF gardé (offre envoyée avant ce chantier), la date reste la mesure.
        self::assertSame('a_renvoyer', SuiviOffre::etat($datee, 0, 30, self::le('2026-11-06'), null)->cle);
        self::assertSame('envoyee', SuiviOffre::etat(self::offre(), 0, 30, self::le('2026-11-06'), null)->cle);
        // Acceptée, elle le reste, modifiée ou non.
        self::assertSame('acceptee', SuiviOffre::etat(self::offre(['acceptee_le' => '2026-11-03 08:00:00']), 0, 30, self::le('2026-11-06'), true)->cle);
    }

    public function testModifieeDepuisLEnvoi(): void
    {
        $offre = self::offre(['modifiee_le' => '2026-11-05 08:00:00']);
        $e = SuiviOffre::etat($offre, 0, 30, self::le('2026-11-06'));
        self::assertSame(['a_renvoyer', 'jaune'], [$e->cle, $e->couleur]);
        // Le jaune passe avant le rouge : à J7, elle reste « À renvoyer ».
        self::assertSame('a_renvoyer', self::cle($offre, '2026-11-09'));
        // La date du PDF a changé : la validité court du 5 novembre, le classement aussi.
        self::assertSame('2026-12-19', $e->classement);
    }

    public function testRappelReporte(): void
    {
        $offre = self::offre(['rappel_reporte_au' => '2026-11-12']);
        self::assertSame('envoyee', self::cle($offre, '2026-11-09'));
        self::assertSame('envoyee', self::cle($offre, '2026-11-11'));
        self::assertSame('a_relancer', self::cle($offre, '2026-11-12'));
    }

    public function testLeJourChangeAMinuitAZurich(): void
    {
        // Envoyée le 2 novembre à 0 h 30 à Zurich (1er novembre, 23 h 30 en UTC) : rappel le 9 à Zurich.
        $offre = self::offre(['envoyee_le' => '2026-11-01 23:30:00', 'cree_le' => '2026-11-01 23:00:00']);
        self::assertSame('envoyee', self::cle($offre, '2026-11-08', 0, '22:30:00'));
        self::assertSame('a_relancer', self::cle($offre, '2026-11-08', 0, '23:30:00'));
        // Fin de validité comptée comme le PDF : 2 novembre à Zurich plus 30 jours.
        self::assertSame('2026-12-02', SuiviOffre::finValidite($offre, 30)->format('Y-m-d'));
    }

    public function testLesReponsesPassentAvantLeCalendrier(): void
    {
        self::assertSame('acceptee', self::cle(self::offre(['acceptee_le' => '2026-11-20 08:00:00']), '2027-02-01'));
        $refusee = SuiviOffre::etat(self::offre(['refusee_le' => '2026-11-20 08:00:00', 'refus_motif' => 'prix']), 0, 30, self::le('2026-11-21'));
        self::assertSame(['refusee', "Refusée le 20.11.2026\u{00A0}: trop cher."], [$refusee->cle, $refusee->phrase]);
        self::assertSame('classee', self::cle(self::offre(['classee_le' => '2026-11-20 08:00:00']), '2026-11-21'));
        // Acceptée puis renvoyée : elle reste acceptée.
        self::assertSame('acceptee', self::cle(self::offre(['acceptee_le' => '2026-11-03 08:00:00', 'envoyee_le' => '2026-11-04 08:00:00']), '2026-11-20'));
    }

    public function testRemiseEnAttenteApresLaFinDeValidite(): void
    {
        $offre = self::offre(['rouverte_le' => '2026-12-20 09:00:00']);
        self::assertSame('2027-01-03', SuiviOffre::classement($offre, 30)->format('Y-m-d'));
        self::assertSame('a_relancer', self::cle($offre, '2026-12-21'));
        self::assertSame('classee', self::cle($offre, '2027-01-03'));
    }

    public function testLesDeuxMessages(): void
    {
        $nb = "\u{00A0}";
        self::assertSame(
            "Bonjour, le 2 novembre, je vous ai envoyé mon offre n°{$nb}12, «{$nb}Volets, ponçage et vernis{$nb}». Avez-vous pu la regarder{$nb}? Je réponds volontiers à vos questions. Meilleures salutations, Luc Morand",
            SuiviOffre::message('premiere', self::offre(), 'Luc Morand'),
        );
        self::assertSame(
            "Bonjour, je vous recontacte au sujet de mon offre n°{$nb}12, «{$nb}Volets, ponçage et vernis{$nb}», du 2 novembre. Où en est votre projet{$nb}? Meilleures salutations",
            SuiviOffre::message('deuxieme', self::offre(), ''),
        );
        self::assertStringContainsString('le 1er décembre', SuiviOffre::message('premiere', self::offre(['envoyee_le' => '2026-12-01 09:00:00']), 'L'));
    }

    public function testLesPhrasesDeLOnglet(): void
    {
        self::assertSame('Envoyée le 02.11.2026. Dicta vous la rappelle le 09.11.2026.', SuiviOffre::etat(self::offre(), 0, 30, self::le('2026-11-03'))->phrase);
        self::assertSame('Envoyée le 02.11.2026, sans réponse depuis 8 jours.', SuiviOffre::etat(self::offre(), 0, 30, self::le('2026-11-10'))->phrase);
    }
}
