<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Http\Route;
use OffreGen\Paiement\WebhookPayrexx;
use OffreGen\Tests\Outils\Monde;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class PayrexxWebhookTest extends TestCase
{
    private const CORPS = '{"subscription":{"id":55,"status":"active","referenceId":"essai-mois-2"}}';

    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir() . '/payrexx-webhook-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        @unlink($this->dossier . '/' . WebhookPayrexx::FICHIER);
        @rmdir($this->dossier);
    }

    /** @param array<string, string> $env */
    private function envoyer(array $env, string $corps, ?string $signature): Response
    {
        // Comme Apache, la longueur du corps : sans elle, le 413 que Payrexx a reçu le 8 décembre passait inaperçu.
        $serveur = ['CONTENT_TYPE' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($corps)];
        if ($signature !== null) {
            $serveur['HTTP_X_WEBHOOK_SIGNATURE'] = $signature;
        }
        $c = Monde::conteneur(null, $env + ['PAYREXX_DOSSIER' => $this->dossier]);
        return $c->noyau()->traiter(Request::create('/payrexx/webhook', 'POST', [], [], [], $serveur, $corps));
    }

    /** @return list<array<mixed>> */
    private function journal(): array
    {
        $fichier = $this->dossier . '/' . WebhookPayrexx::FICHIER;
        if (!is_file($fichier)) {
            return [];
        }
        return array_map(static fn (string $l): array => (array) json_decode($l, true), file($fichier, FILE_IGNORE_NEW_LINES) ?: []);
    }

    public function testSansCleLaRouteNExistePas(): void
    {
        $reponse = $this->envoyer([], self::CORPS, hash_hmac('sha256', self::CORPS, 'x'));
        self::assertSame(404, $reponse->getStatusCode());
        self::assertSame([], $this->journal());
    }

    public function testUnCorpsSigneEstNoteSansJetonCsrf(): void
    {
        $reponse = $this->envoyer(['PAYREXX_CLE' => 'cle-api'], self::CORPS, hash_hmac('sha256', self::CORPS, 'cle-api'));
        self::assertSame(200, $reponse->getStatusCode());
        $lignes = $this->journal();
        self::assertCount(1, $lignes);
        self::assertSame('cle api', $lignes[0]['signature']);
        self::assertSame('subscription', $lignes[0]['objet']);
        self::assertSame(55, $lignes[0]['id']);
        self::assertSame('active', $lignes[0]['statut']);
        self::assertSame('essai-mois-2', $lignes[0]['reference']);
    }

    /** PLAN lot 4 : un webhook signé de ce site ouvre l'abonnement ; le même corps sous un autre préfixe ne touche à rien. */
    public function testUnPaiementSigneOuvreLAbonnementDuSite(): void
    {
        $jeu = new \OffreGen\Tests\Outils\Jeu();
        $abonnement = (new \OffreGen\Donnees\DepotAbonnements($jeu->base, new \OffreGen\Donnees\Portee($jeu->a)))
            ->ouvrirPayrexx('solo', 'mois', new \DateTimeImmutable('2026-12-07 09:00:00', new \DateTimeZone('UTC')));
        $autre = json_encode(['transaction' => ['id' => 9, 'status' => 'confirmed', 'invoice' => ['referenceId' => 'dicta-' . $abonnement['numero']]]], JSON_THROW_ON_ERROR);
        self::assertSame(200, $this->envoyer(['PAYREXX_CLE' => 'cle-api', 'PAYREXX_PREFIXE' => 'test'], $autre, hash_hmac('sha256', $autre, 'cle-api'))->getStatusCode());
        self::assertSame('attente', \OffreGen\Tests\Outils\BaseDeTest::ligne('SELECT statut FROM abonnement WHERE id = ' . (int) $abonnement['id'])['statut']);
        $corps = json_encode(['transaction' => ['id' => 10, 'status' => 'confirmed', 'amount' => 4400, 'invoice' => ['referenceId' => 'test-' . $abonnement['numero'], 'currency' => 'CHF'], 'subscription' => ['id' => 77]]], JSON_THROW_ON_ERROR);
        self::assertSame(200, $this->envoyer(['PAYREXX_CLE' => 'cle-api', 'PAYREXX_PREFIXE' => 'test'], $corps, hash_hmac('sha256', $corps, 'cle-api'))->getStatusCode());
        self::assertSame('paye', \OffreGen\Tests\Outils\BaseDeTest::ligne('SELECT statut FROM abonnement WHERE id = ' . (int) $abonnement['id'])['statut']);
    }

    public function testLaCleDuWebhookPasseAvantCelleDeLApi(): void
    {
        $env = ['PAYREXX_CLE' => 'cle-api', 'PAYREXX_WEBHOOK_CLE' => 'cle-webhook'];
        self::assertSame(200, $this->envoyer($env, self::CORPS, hash_hmac('sha256', self::CORPS, 'cle-webhook'))->getStatusCode());
        self::assertSame('cle webhook', $this->journal()[0]['signature']);
    }

    public function testUneSignatureFausseEstRefuseeEtLeCorpsNEstPasGarde(): void
    {
        $reponse = $this->envoyer(['PAYREXX_CLE' => 'cle-api'], self::CORPS, hash_hmac('sha256', self::CORPS, 'autre-cle'));
        self::assertSame(401, $reponse->getStatusCode());
        $lignes = $this->journal();
        self::assertSame('fausse', $lignes[0]['signature']);
        self::assertArrayNotHasKey('corps', $lignes[0]);
        self::assertStringNotContainsString('essai-mois-2', (string) file_get_contents($this->dossier . '/' . WebhookPayrexx::FICHIER));
    }

    /** 8 décembre : en mode test, un envoi refusé garde de quoi trouver sur quelle forme du corps Payrexx signe. */
    public function testEnModeTestUnRefusNoteLaFormeQuiSigne(): void
    {
        $formulaire = 'transaction%5Bid%5D=44808043&transaction%5Bstatus%5D=confirmed';
        parse_str($formulaire, $donnees);
        $signature = hash_hmac('sha256', (string) json_encode($donnees), 'cle-webhook');
        $env = ['PAYREXX_CLE' => 'cle-api', 'PAYREXX_WEBHOOK_CLE' => 'cle-webhook', 'PAYREXX_MODE' => 'test'];
        self::assertSame(401, $this->envoyer($env, $formulaire, $signature)->getStatusCode());
        $ligne = $this->journal()[0];
        self::assertSame('fausse', $ligne['signature']);
        self::assertSame(['webhook' => ['json', 'json_lisible']], $ligne['formes']);
        self::assertSame($formulaire, $ligne['corps_brut']);
        self::assertSame(64, $ligne['longueur_signature']);
        self::assertContains('x-webhook-signature', $ligne['entetes']);
    }

    public function testHorsModeTestUnRefusNeGardeNiCorpsNiReleve(): void
    {
        $env = ['PAYREXX_CLE' => 'cle-api', 'PAYREXX_MODE' => 'live'];
        self::assertSame(401, $this->envoyer($env, self::CORPS, hash_hmac('sha256', self::CORPS, 'autre-cle'))->getStatusCode());
        $ligne = $this->journal()[0];
        self::assertArrayNotHasKey('corps_brut', $ligne);
        self::assertArrayNotHasKey('formes', $ligne);
    }

    public function testSansSignatureLEnvoiEstRefuse(): void
    {
        self::assertSame(401, $this->envoyer(['PAYREXX_CLE' => 'cle-api'], self::CORPS, null)->getStatusCode());
        self::assertSame('absente', $this->journal()[0]['signature']);
    }

    public function testUnCorpsTropGrosEstRefuseSansEtreLu(): void
    {
        $corps = str_repeat('a', WebhookPayrexx::TAILLE_MAX + 1);
        self::assertSame(413, $this->envoyer(['PAYREXX_CLE' => 'cle-api'], $corps, hash_hmac('sha256', $corps, 'cle-api'))->getStatusCode());
        self::assertSame([], $this->journal());
    }

    public function testLeWebhookEstLaSeuleRouteSansJeton(): void
    {
        $service = array_values(array_map(
            static fn (Route $r): string => $r->nom,
            array_filter(Monde::conteneur()->noyau()->routes(), static fn (Route $r): bool => $r->droit === Route::SERVICE),
        ));
        self::assertSame(['payrexx_webhook'], $service);
    }

    public function testUnePagePubliqueEnPostExigeToujoursLeJeton(): void
    {
        $reponse = Monde::conteneur()->noyau()->traiter(Request::create('/compte-gratuit', 'POST', ['courriel' => 'x@exemple.ch']));
        self::assertSame(403, $reponse->getStatusCode());
    }
}
