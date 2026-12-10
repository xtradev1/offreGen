<?php

declare(strict_types=1);

namespace OffreGen\Tests\Paiement;

use OffreGen\Paiement\Payrexx;
use OffreGen\Paiement\PayrexxRefus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class PayrexxTest extends TestCase
{
    /** @var list<array{verbe: string, url: string, options: array<mixed>}> */
    private array $appels = [];

    private function payrexx(string $reponse, int $code = 200): Payrexx
    {
        $http = new MockHttpClient(function (string $verbe, string $url, array $options) use ($reponse, $code): MockResponse {
            $this->appels[] = ['verbe' => $verbe, 'url' => $url, 'options' => $options];
            return new MockResponse($reponse, ['http_code' => $code]);
        });
        return new Payrexx($http, 'dicta-test', 'cle-secrete');
    }

    public function testLaCleVaDansLEnteteEtLInstanceDansLAdresse(): void
    {
        $this->payrexx('{"status":"success","data":[]}')->verifierCle();
        $appel = $this->appels[0];
        self::assertSame('GET', $appel['verbe']);
        self::assertSame('https://api.payrexx.com/v1.19/SignatureCheck/?instance=dicta-test', $appel['url']);
        self::assertContains('X-API-KEY: cle-secrete', $appel['options']['headers']);
        self::assertStringNotContainsString('cle-secrete', $appel['url']);
    }

    public function testUnePageDAbonnementPorteLesDureesEtLaReference(): void
    {
        $data = $this->payrexx('{"status":"success","data":[{"id":42,"link":"https://dicta-test.payrexx.com/?payment=abc"}]}')
            ->creerPage(4400, 'essai-mois-1', 'Dicta, essai mois', 'https://test.exemple/', ['intervalle' => 'P1M', 'periode' => 'P1M', 'preavis' => 'P0D'], ['visa', 'twint']);
        self::assertSame('https://dicta-test.payrexx.com/?payment=abc', $data[0]['link']);
        $appel = $this->appels[0];
        self::assertSame('POST', $appel['verbe']);
        self::assertSame('https://api.payrexx.com/v1.19/Gateway/?instance=dicta-test', $appel['url']);
        parse_str((string) $appel['options']['body'], $champs);
        self::assertSame('4400', $champs['amount']);
        self::assertSame('CHF', $champs['currency']);
        self::assertSame('essai-mois-1', $champs['referenceId']);
        self::assertSame('1', $champs['subscriptionState']);
        self::assertSame('P1M', $champs['subscriptionInterval']);
        self::assertSame('P1M', $champs['subscriptionPeriod']);
        self::assertSame('P0D', $champs['subscriptionCancellationInterval']);
        self::assertSame(['visa', 'twint'], $champs['pm']);
        self::assertSame('https://test.exemple/?payrexx=paye', $champs['successRedirectUrl']);
        self::assertSame('fr', $champs['language']);
    }

    /** Essai du 9 décembre : Payrexx ne décode pas le « + », le client lisait « Dicta+Solo,+au+mois ». */
    public function testLesEspacesDuLibellePartentEnPourCentVingt(): void
    {
        $this->payrexx('{"status":"success","data":[{"id":1}]}')->creerPage(4400, 'test-DICTA-2026-0001', 'Abonnement Dicta Solo, mensuel', 'https://t/');
        $corps = (string) $this->appels[0]['options']['body'];
        self::assertStringContainsString('purpose=Abonnement%20Dicta%20Solo%2C%20mensuel', $corps);
        self::assertStringNotContainsString('+', $corps);
        self::assertContains('Content-Type: application/x-www-form-urlencoded', $this->appels[0]['options']['headers']);
    }

    /** Essai du 10 décembre : payé par TWINT, Payrexx n'avait aucune adresse et n'a envoyé aucun courriel. */
    public function testLAdresseDuClientPartAvecLaPage(): void
    {
        $this->payrexx('{"status":"success","data":[{"id":1}]}')->creerPage(4400, 'r', 'l', 'https://t/', null, [], 'artisan@exemple.ch');
        parse_str((string) $this->appels[0]['options']['body'], $champs);
        self::assertSame(['email' => ['value' => 'artisan@exemple.ch']], $champs['fields']);
    }

    public function testUnePageUniqueNOuvreAucunAbonnement(): void
    {
        $this->payrexx('{"status":"success","data":[{"id":1}]}')->creerPage(100, 'r', 'l', 'https://t/');
        parse_str((string) $this->appels[0]['options']['body'], $champs);
        self::assertArrayNotHasKey('subscriptionState', $champs);
        self::assertArrayNotHasKey('pm', $champs);
        self::assertArrayNotHasKey('fields', $champs);
    }

    public function testModifierEtResilierVisentLAbonnement(): void
    {
        $p = $this->payrexx('{"status":"success","data":[{"id":7}]}');
        $p->modifierMontant(7, 2200);
        $p->resilier(7);
        self::assertSame('PUT', $this->appels[0]['verbe']);
        self::assertSame('https://api.payrexx.com/v1.19/Subscription/7/?instance=dicta-test', $this->appels[0]['url']);
        parse_str((string) $this->appels[0]['options']['body'], $champs);
        self::assertSame('2200', $champs['amount']);
        self::assertSame('DELETE', $this->appels[1]['verbe']);
        self::assertSame('https://api.payrexx.com/v1.19/Subscription/7/?instance=dicta-test', $this->appels[1]['url']);
    }

    public function testUnRefusDonneLeMessageDePayrexx(): void
    {
        try {
            $this->payrexx('{"status":"error","message":"The API secret is not correct."}', 401)->verifierCle();
            self::fail('Refus attendu');
        } catch (PayrexxRefus $e) {
            self::assertSame(401, $e->getCode());
            self::assertStringContainsString('The API secret is not correct.', $e->getMessage());
        }
    }

    public function testUnStatutAutreQueSuccessEstUnRefusMemeEn200(): void
    {
        $this->expectException(PayrexxRefus::class);
        $this->payrexx('{"status":"error","message":"Invalid amount"}')->creerPage(1, 'r', 'l', 'https://t/');
    }

    public function testUneReponseQuiNEstPasDuJsonEstUnRefus(): void
    {
        $this->expectException(PayrexxRefus::class);
        $this->payrexx('<html>Maintenance</html>', 503)->abonnements();
    }
}
