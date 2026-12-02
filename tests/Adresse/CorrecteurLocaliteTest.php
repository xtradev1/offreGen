<?php

declare(strict_types=1);

namespace OffreGen\Tests\Adresse;

use OffreGen\Adresse\CorrecteurLocalite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Banc du 2026-12-02 (ETAT du chantier 2026-12-01_recette-video) : transcriptions abîmées de localités jurassiennes. */
final class CorrecteurLocaliteTest extends TestCase
{
    private const DELEMONT = '2800';

    /** @return iterable<string, array{string, string}> lieu dicté, localité attendue */
    public static function abimees(): iterable
    {
        yield 'trait d\'union' => ['Port-Entruy', 'Porrentruy'];
        yield 'mots coupés' => ['for en trucs', 'Porrentruy'];
        yield 'courant blanc' => ['courant blanc', 'Courrendlin'];
        yield 'courant blin' => ['courant blin', 'Courrendlin'];
        yield 'Bassecourt' => ['Basse court', 'Bassecourt'];
        yield 'Glovelier' => ['glove lié', 'Glovelier'];
        yield 'Saignelégier' => ['saigne les giers', 'Saignelégier'];
        yield 'Tramelan' => ['trame lent', 'Tramelan'];
        yield 'Soyhières' => ['soit hier', 'Soyhières'];
        yield 'Le Noirmont' => ['le noir mont', 'Le Noirmont'];
        yield 'casse et accents' => ['delemont', 'Delémont'];
    }

    #[DataProvider('abimees')]
    public function testUneLocaliteAbimeeReprendSonNomOfficiel(string $dicte, string $attendue): void
    {
        self::assertSame(['avant' => $dicte, 'apres' => $attendue], CorrecteurLocalite::corriger($dicte, self::DELEMONT));
    }

    public function testSeulLeDernierMorceauEstLu(): void
    {
        self::assertSame(['avant' => 'Port-Entruy', 'apres' => 'Porrentruy'], CorrecteurLocalite::corriger('rue de la Gare 3, Port-Entruy', self::DELEMONT));
        self::assertSame(['avant' => 'Port-Entruy', 'apres' => 'Porrentruy'], CorrecteurLocalite::corriger('rue des Lilas 3 à Port-Entruy', self::DELEMONT));
        self::assertSame(['avant' => 'Porentrui', 'apres' => 'Porrentruy'], CorrecteurLocalite::corriger('2900 Porentrui', self::DELEMONT));
    }

    /** @return iterable<string, array{string}> */
    public static function intouchables(): iterable
    {
        yield 'nom juste' => ['Delémont'];
        yield 'nom juste, avec la rue' => ['rue de la Gare 3, Porrentruy'];
        yield 'une rue seule' => ['rue de la Gare 3'];
        yield 'une rue sans numéro' => ['chemin des Prés'];
        yield 'pas un lieu' => ['chez lui'];
        yield 'ville française, hors de la région' => ['Belfort'];
        yield 'code postal français' => ['25000 Besançon'];
        yield 'pays nommé' => ['Audincourt, France'];
        yield 'vide' => [' , '];
    }

    #[DataProvider('intouchables')]
    public function testCeQuiNEstPasUneLocaliteAbimeeResteTel(string $lieu): void
    {
        self::assertNull(CorrecteurLocalite::corriger($lieu, self::DELEMONT));
    }

    /** Sans la région, « Belfort » devenait « Belfaux » : c'est elle qui protège les villes voisines. */
    public function testSansRegionToutLaSuisseEstCandidate(): void
    {
        self::assertSame(['avant' => 'Port-Entruy', 'apres' => 'Porrentruy'], CorrecteurLocalite::corriger('Port-Entruy', null));
        self::assertSame(['avant' => 'Belfort', 'apres' => 'Belfaux'], CorrecteurLocalite::corriger('Belfort', null));
    }

    public function testLeRemplacementPorteSurLeMotEntier(): void
    {
        self::assertSame('Peinture du salon, Porrentruy', CorrecteurLocalite::remplacer('Peinture du salon, Port-Entruy', 'Port-Entruy', 'Porrentruy'));
        self::assertSame('Halle, Alle', CorrecteurLocalite::remplacer('Halle, alle', 'alle', 'Alle'));
    }
}
