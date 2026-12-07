<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Compte\ContactSite;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le contact de la page de vente (docs/plans/2026-11-27_site-vente, lot 4) : une question par écrit et une
 * démonstration réservée, par un visiteur sans compte. L'horloge part d'un jeudi : les créneaux sautent le week-end.
 */
final class ContactSiteTest extends TestCase
{
    private Dossiers $dossiers;
    private MockClock $horloge;
    /** @var array<int, string> */
    private array $jetons = [];

    protected function setUp(): void
    {
        new Jeu();
        $this->dossiers = new Dossiers();
        // Jeudi 3 décembre 2026, 10 h à Zurich.
        $this->horloge = new MockClock('2026-12-03 09:00:00', 'UTC');
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function visiteur(string $ip = '203.0.113.7'): Navigateur
    {
        return new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env()), $ip);
    }

    /** @param array<string, string> $champs */
    private function poster(Navigateur $n, string $chemin, array $champs): Response
    {
        $cle = spl_object_id($n);
        if (!isset($this->jetons[$cle])) {
            self::assertSame(1, preg_match('/<meta name="csrf" content="([^"]+)">/', (string) $n->get('/')->getContent(), $m));
            $this->jetons[$cle] = html_entity_decode($m[1] ?? '', ENT_QUOTES);
        }
        return $n->post($chemin, $champs + ['_csrf' => $this->jetons[$cle]], json: true);
    }

    /** @return array<string, mixed> */
    private static function json(Response $r): array
    {
        $d = json_decode((string) $r->getContent(), true);
        self::assertIsArray($d, (string) $r->getContent());
        /** @var array<string, mixed> $d */
        return $d;
    }

    /** @return list<array{jour: string, heures: list<array{heure: string, libre: bool}>}> */
    private function creneaux(Navigateur $n): array
    {
        $r = $n->get('/demo-creneaux');
        self::assertSame(200, $r->getStatusCode());
        /** @var list<array{jour: string, heures: list<array{heure: string, libre: bool}>}> */
        return self::json($r)['jours'];
    }

    public function testUneQuestionPartALExploitantAvecLAdresseDeReponse(): void
    {
        $n = $this->visiteur();
        $r = $this->poster($n, '/question', ['courriel' => ' Paul@Morand.Example ', 'question' => "Peut-on importer un catalogue Excel ?\r\nMerci."]);
        self::assertSame(200, $r->getStatusCode(), (string) $r->getContent());
        self::assertSame(['ok' => true], self::json($r));
        self::assertCount(0, $this->dossiers->courriels(), 'Le courriel part après la réponse.');
        $n->c->apresReponse()->executer();
        $courriels = $this->dossiers->courriels();
        self::assertCount(1, $courriels);
        $eml = (string) file_get_contents($courriels[0]);
        self::assertStringContainsString('To: info@xtradev.ch', $eml);
        self::assertStringContainsString('Reply-To: paul@morand.example', $eml);
        self::assertStringContainsString('Peut-on importer un catalogue Excel ?', $eml);
        $ligne = BaseDeTest::ligne('SELECT genre, courriel, texte, ip FROM contact_site');
        self::assertSame(['question', 'paul@morand.example', "Peut-on importer un catalogue Excel ?\nMerci."], [$ligne['genre'], $ligne['courriel'], $ligne['texte']]);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $ligne['ip'], "L'adresse IP n'est pas gardée en clair.");
    }

    public function testUneQuestionMalRemplieOuEnTropEstRefusee(): void
    {
        $n = $this->visiteur();
        foreach ([
            ['courriel' => '', 'question' => 'Bonjour'],
            ['courriel' => 'pas-une-adresse', 'question' => 'Bonjour'],
            ['courriel' => 'a@exemple.ch', 'question' => "  \n "],
            ['courriel' => 'a@exemple.ch', 'question' => str_repeat('é', ContactSite::QUESTION_MAX + 1)],
        ] as $champs) {
            self::assertSame(422, $this->poster($n, '/question', $champs)->getStatusCode(), json_encode($champs) ?: '');
        }
        // Une adresse jetable : Xavier ne pourrait pas compter sur la réponse (2026-12-03, « refusé par défaut »).
        self::assertSame(422, $this->poster($n, '/question', ['courriel' => 'paul@yopmail.com', 'question' => 'Bonjour'])->getStatusCode());
        self::assertSame(403, $n->post('/question', ['courriel' => 'a@exemple.ch', 'question' => 'Bonjour'], avecJeton: false)->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('contact_site'));
        for ($i = 0; $i < ContactSite::PAR_IP; $i++) {
            self::assertSame(200, $this->poster($n, '/question', ['courriel' => 'a@exemple.ch', 'question' => "Question $i"])->getStatusCode());
        }
        self::assertSame(429, $this->poster($n, '/question', ['courriel' => 'a@exemple.ch', 'question' => 'Encore'])->getStatusCode());
        // Une autre adresse IP n'est pas touchée ; une heure plus tard, la première non plus.
        self::assertSame(200, $this->poster($this->visiteur('198.51.100.9'), '/question', ['courriel' => 'b@exemple.ch', 'question' => 'Bonjour'])->getStatusCode());
        $this->horloge->modify('+61 minutes');
        self::assertSame(200, $this->poster($n, '/question', ['courriel' => 'a@exemple.ch', 'question' => 'Encore'])->getStatusCode());
    }

    public function testLesCreneauxSontLesCinqProchainsJoursOuvrables(): void
    {
        $jours = $this->creneaux($this->visiteur());
        // Depuis le jeudi 3 : vendredi 4, puis lundi 7 à jeudi 10. Ni samedi ni dimanche, ni le jour même.
        self::assertSame(['2026-12-04', '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10'], array_column($jours, 'jour'));
        foreach ($jours as $jour) {
            self::assertSame(ContactSite::HEURES, array_column($jour['heures'], 'heure'));
            self::assertNotContains(false, array_column($jour['heures'], 'libre'));
        }
    }

    public function testUnCreneauReserveNEstPlusPropose(): void
    {
        $n = $this->visiteur();
        $r = $this->poster($n, '/demo-reserver', ['jour' => '2026-12-07', 'heure' => '10:00', 'nom' => "  Paul\tMorand ", 'telephone' => '079 123 45 67']);
        self::assertSame(200, $r->getStatusCode(), (string) $r->getContent());
        $n->c->apresReponse()->executer();
        $courriels = $this->dossiers->courriels();
        self::assertCount(1, $courriels);
        $eml = (string) file_get_contents($courriels[0]);
        self::assertStringContainsString('To: info@xtradev.ch', $eml);
        self::assertStringContainsString('Paul Morand attend votre appel au 079 123 45 67.', $eml);
        self::assertStringContainsString("lundi 7 décembre à 10\u{00A0}h\u{00A0}00", $eml);
        // 10 h à Zurich en hiver : 9 h en UTC, comme la base le garde.
        self::assertSame('2026-12-07 09:00:00', BaseDeTest::ligne('SELECT creneau FROM contact_site')['creneau']);

        $lundi = array_column($this->creneaux($n)[1]['heures'], 'libre', 'heure');
        self::assertFalse($lundi['10:00']);
        self::assertTrue($lundi['07:30']);
        // Un autre visiteur qui touche le même créneau : refusé, la grille se remet à jour chez lui.
        $autre = $this->poster($this->visiteur('198.51.100.9'), '/demo-reserver', ['jour' => '2026-12-07', 'heure' => '10:00', 'nom' => 'Anne', 'telephone' => '032 123 45 67']);
        self::assertSame(409, $autre->getStatusCode());
        self::assertSame("Ce créneau vient d'être pris. Choisissez-en un autre.", self::json($autre)['erreur']);
        self::assertSame(1, BaseDeTest::compter('contact_site'));
    }

    public function testUneReservationHorsDeLaGrilleOuMalRemplieEstRefusee(): void
    {
        $n = $this->visiteur();
        $bon = ['jour' => '2026-12-07', 'heure' => '10:00', 'nom' => 'Paul Morand', 'telephone' => '079 123 45 67'];
        foreach ([
            'samedi' => ['jour' => '2026-12-05'], 'jour même' => ['jour' => '2026-12-03'], 'trop loin' => ['jour' => '2026-12-11'], 'date fausse' => ['jour' => 'lundi'],
            'heure hors grille' => ['heure' => '11:00'], 'sans nom' => ['nom' => '  '], 'numéro court' => ['telephone' => '079 12'], 'numéro en lettres' => ['telephone' => 'zéro sept neuf'],
        ] as $nom => $faux) {
            self::assertSame(422, $this->poster($n, '/demo-reserver', $faux + $bon)->getStatusCode(), $nom);
        }
        self::assertSame(403, $n->post('/demo-reserver', $bon, avecJeton: false)->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('contact_site'));
        // Trois réservations par adresse IP et par jour.
        foreach (['07:30', '10:00', '12:15'] as $heure) {
            self::assertSame(200, $this->poster($n, '/demo-reserver', ['heure' => $heure] + $bon)->getStatusCode());
        }
        self::assertSame(429, $this->poster($n, '/demo-reserver', ['heure' => '13:30'] + $bon)->getStatusCode());
    }

    /**
     * Constaté le 2026-12-04 sur la production : la page de vente ouverte en visiteur, le compte créé dans un autre
     * onglet par le lien du courriel, puis sept envois refusés (403) depuis le premier onglet. La session ouverte
     * entre-temps a jeté le jeton de la page : la page en redemande un et renvoie.
     */
    public function testUnePageOuverteAvantLaConnexionRedemandeUnJetonEtEnvoie(): void
    {
        $n = $this->visiteur();
        $question = ['courriel' => 'paul@morand.example', 'question' => 'Peut-on importer un catalogue Excel ?'];
        self::assertSame(1, preg_match('/<meta name="csrf" content="([^"]+)">/', (string) $n->get('/')->getContent(), $m));
        $ancien = html_entity_decode($m[1] ?? '', ENT_QUOTES);
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());

        self::assertSame(403, $n->post('/question', $question + ['_csrf' => $ancien], json: true)->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('contact_site'));

        $r = $n->get('/jeton');
        self::assertSame(200, $r->getStatusCode());
        self::assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
        $neuf = self::json($r)['jeton'];
        self::assertIsString($neuf);
        self::assertNotSame($ancien, $neuf);
        self::assertSame(200, $n->post('/question', $question + ['_csrf' => $neuf], json: true)->getStatusCode());
        self::assertSame(1, BaseDeTest::compter('contact_site'));
    }

    /**
     * Xavier, 2026-12-07 : « la démo aujourd'hui, elle doit être désactivée ». Sans DEMOS_RESERVABLES=1, la page ne
     * propose plus de démo, les créneaux ne se lisent pas, une réservation n'entre pas ; la question passe toujours.
     */
    public function testSansLInterrupteurLaDemoNeSeReservePasEtLaQuestionPasse(): void
    {
        $n = new Navigateur(Monde::conteneur($this->horloge, ['DEMOS_RESERVABLES' => ''] + $this->dossiers->env()), '203.0.113.7');
        $page = (string) $n->get('/')->getContent();
        self::assertStringNotContainsString('Réserver une démo', $page);
        self::assertStringNotContainsString('data-onglet-vers="moment"', $page);
        self::assertStringNotContainsString('form-moment', $page);
        self::assertStringContainsString('id="form-question"', $page);
        self::assertStringContainsString('data-onglet-vers="question"', $page);

        self::assertSame(404, $n->get('/demo-creneaux')->getStatusCode());
        $r = $this->poster($n, '/demo-reserver', ['jour' => '2026-12-07', 'heure' => '10:00', 'nom' => 'Paul Morand', 'telephone' => '079 123 45 67']);
        self::assertSame(404, $r->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('contact_site'));

        self::assertSame(200, $this->poster($n, '/question', ['courriel' => 'a@exemple.ch', 'question' => 'Combien ?'])->getStatusCode());
        self::assertSame(1, BaseDeTest::compter('contact_site'));
    }

    public function testAvecLInterrupteurLaPageProposeLaDemo(): void
    {
        $page = (string) $this->visiteur()->get('/')->getContent();
        self::assertStringContainsString('Réserver une démo', $page);
        self::assertStringContainsString('id="form-moment"', $page);
    }
}
