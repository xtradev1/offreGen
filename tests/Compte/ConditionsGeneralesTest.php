<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Compte\ConditionsGenerales;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * La version des conditions générales qu'un compte accepte à sa création (Xavier, 2026-12-04). Une version désigne un
 * texte : ce test tient l'empreinte de chacune, pour qu'un texte modifié ne garde jamais l'ancienne date.
 */
final class ConditionsGeneralesTest extends TestCase
{
    /**
     * Empreinte SHA-256 de templates/juridique/conditions.html.twig, version par version. La ligne d'une version qu'un
     * compte de production a acceptée ne se retire pas : avec git, elle dit quel texte ce compte a accepté.
     */
    private const EMPREINTES = [
        '2026-12-06' => 'b4c5a08659eb78c9ecda1d8f4cc0aa028ffbe912b276c027d6057cd6140111c4',
        '2026-12-07' => 'dfbc5a2227f3baac29d863bac788d410c6a9d05b2900c3e39b9230396c3214fa',
        '2026-12-16' => '774dee597d4e6079d7129c4248fee8f4d270b86c8ee3589d8c1575fc36666234',
    ];

    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function testLeTexteNeChangePasSansNouvelleVersion(): void
    {
        $texte = (string) file_get_contents(dirname(__DIR__, 2) . '/templates/juridique/conditions.html.twig');
        self::assertSame(
            self::EMPREINTES[ConditionsGenerales::VERSION],
            hash('sha256', $texte),
            'Le texte des conditions a changé : donner à ConditionsGenerales::VERSION la date du nouveau texte, la reporter'
            . ' dans le bloc « version » du gabarit, puis ajouter ici son empreinte.',
        );
    }

    public function testLaPageAfficheLaVersionQueLeCompteEnregistre(): void
    {
        $version = new \DateTimeImmutable(ConditionsGenerales::VERSION);
        $jour = $version->format('j') === '1' ? '1er' : $version->format('j');
        $date = $jour . "\u{00A0}" . self::MOIS[(int) $version->format('n') - 1] . ' ' . $version->format('Y');
        $page = html_entity_decode((string) (new Navigateur(Monde::conteneur()))->get('/conditions')->getContent(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        self::assertMatchesRegularExpression('#<p class="version">[^<]* ' . preg_quote($date, '#') . '</p>#u', $page);
    }

    public function testLeCompteALesDeuxColonnesVidesParDefaut(): void
    {
        $requete = BaseDeTest::pdo()->query(
            "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'artisan' AND COLUMN_NAME IN ('conditions_version', 'conditions_acceptees_le')"
        );
        self::assertNotFalse($requete);
        $colonnes = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $colonnes[$c['COLUMN_NAME']] = [$c['COLUMN_TYPE'], $c['IS_NULLABLE'], $c['COLUMN_DEFAULT']];
        }
        ksort($colonnes);
        self::assertSame([
            'conditions_acceptees_le' => ['datetime', 'YES', 'NULL'],
            'conditions_version' => ['varchar(20)', 'YES', 'NULL'],
        ], $colonnes);
    }
}
