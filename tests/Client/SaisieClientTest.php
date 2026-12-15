<?php

declare(strict_types=1);

namespace OffreGen\Tests\Client;

use OffreGen\Adresse\Adresse;
use OffreGen\Client\SaisieClient;
use OffreGen\Offre\SaisieRefusee;
use PHPUnit\Framework\TestCase;

final class SaisieClientTest extends TestCase
{
    public function testUneFicheJusteEstNettoyee(): void
    {
        self::assertEquals(
            ['nom' => 'Mme Rossi', 'civilite' => null, 'adresse' => new Adresse('Rue du Stand', '3', '2800', 'Delémont'), 'telephone' => '+41 79 555 44 10', 'courriel' => 'rossi@exemple.ch'], // D-0211 : un seul format
            SaisieClient::lire(['nom' => '  Mme   Rossi ', 'adresse_rue' => ' Rue du  Stand', 'adresse_numero' => '3', 'adresse_npa' => '2800',
                                'adresse_localite' => 'delemont', 'adresse_pays' => 'CH', 'telephone' => ' 079 555 44 10', 'courriel' => ' rossi@exemple.ch ']),
        );
        // Seul le nom est obligatoire.
        self::assertEquals(['nom' => 'Famille Chappuis', 'civilite' => null, 'adresse' => new Adresse(), 'telephone' => null, 'courriel' => null], SaisieClient::lire(['nom' => 'Famille Chappuis']));
    }

    public function testChaqueChampFauxEstSignale(): void
    {
        try {
            SaisieClient::lire(['nom' => ' ', 'adresse_rue' => 'Rue du Stand', 'adresse_npa' => '0001', 'telephone' => 'abc', 'courriel' => 'pas-un-courriel']);
            self::fail('saisie acceptée');
        } catch (SaisieRefusee $e) {
            self::assertSame(['nom', 'adresse_npa', 'telephone', 'courriel'], array_keys($e->erreurs));
        }
    }

    /** D-0390 : Madame, Monsieur, ou rien (« Autre ») ; deviner coche la puce d'avance d'après le nom. */
    public function testLaCiviliteSeChoisitOuSeDevine(): void
    {
        self::assertSame('madame', SaisieClient::lire(['nom' => 'Rossi', 'civilite' => 'madame'])['civilite']);
        self::assertSame('monsieur', SaisieClient::lire(['nom' => 'Rossi', 'civilite' => 'monsieur'])['civilite']);
        self::assertNull(SaisieClient::lire(['nom' => 'Rossi', 'civilite' => ''])['civilite']);
        self::assertNull(SaisieClient::lire(['nom' => 'Rossi', 'civilite' => 'docteur'])['civilite']);
        foreach (['Madame Rossi' => 'madame', 'Mme Rossi' => 'madame', 'Monsieur Rossi' => 'monsieur', 'M. Rossi' => 'monsieur',
            'Famille Rossi' => null, 'Monsieur et Madame Rossi' => null, 'Rossi SA' => null, 'Marc Rossi' => null] as $nom => $attendue) {
            self::assertSame($attendue, SaisieClient::deviner($nom), $nom);
        }
    }
}
