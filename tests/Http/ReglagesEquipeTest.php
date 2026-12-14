<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * La rubrique « Équipe » des réglages (chantier 2026-12-07_comptes-equipe, lot 0) : elle n'existe que pour une entreprise
 * abonnée à Équipe (D-0127) et liste les personnes avec les places prises sur 3.
 */
final class ReglagesEquipeTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
    }

    private function abonner(int $artisanId, string $formule): void
    {
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le)
            VALUES ($artisanId, '$formule', 'mois', 7900, 'DICTA-TEST-$artisanId', '2026-12-01 09:00:00', '2026-12-01', '2026-12-31', '2026-12-06', 'paye', '2026-12-01 09:05:00')");
    }

    private function connecte(string $courriel): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(new MockClock('2026-12-14 10:00:00', 'UTC')));
        self::assertSame(303, $n->connecter($courriel)->getStatusCode());
        return $n;
    }

    public function testLaRubriqueListeLeTitulaireDUneEntrepriseEquipe(): void
    {
        $this->abonner($this->jeu->a, 'equipe');
        $n = $this->connecte('a@exemple.ch');
        $r = $n->get('/reglages/equipe');
        self::assertSame(200, $r->getStatusCode());
        $html = (string) $r->getContent();
        self::assertStringContainsString('1 place prise sur 3', $html);
        self::assertStringContainsString('a@exemple.ch', $html);
        self::assertStringContainsString('Titulaire', $html);
        self::assertStringContainsString('href="/reglages/equipe"', (string) $n->get('/reglages')->getContent());
    }

    public function testUnCompteSoloNAPasDeRubriqueEquipe(): void
    {
        $this->abonner($this->jeu->a, 'solo');
        $n = $this->connecte('a@exemple.ch');
        self::assertStringNotContainsString('/reglages/equipe', (string) $n->get('/reglages')->getContent());
        self::assertSame(404, $n->get('/reglages/equipe')->getStatusCode());
    }

    public function testUnCompteSansAbonnementNAPasDeRubriqueEquipe(): void
    {
        $n = $this->connecte('b@exemple.ch');
        self::assertSame(404, $n->get('/reglages/equipe')->getStatusCode());
    }
}
