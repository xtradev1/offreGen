<?php

declare(strict_types=1);

namespace OffreGen\Tests\Paiement;

use OffreGen\Paiement\WebhookPayrexx;
use PHPUnit\Framework\TestCase;

final class WebhookPayrexxTest extends TestCase
{
    private const CORPS = '{"transaction":{"id":123,"status":"confirmed","referenceId":"essai-mois-1"}}';

    public function testLaBonneCleEstReconnueEtNommee(): void
    {
        $signature = hash_hmac('sha256', self::CORPS, 'cle-api');
        self::assertSame('api', WebhookPayrexx::cleQuiSigne(self::CORPS, $signature, ['webhook' => 'autre', 'api' => 'cle-api']));
        self::assertSame('api', WebhookPayrexx::cleQuiSigne(self::CORPS, strtoupper($signature) . "\n", ['api' => 'cle-api']));
    }

    public function testUneSignatureFausseAbsenteOuSansCleEstRefusee(): void
    {
        $signature = hash_hmac('sha256', self::CORPS, 'cle-api');
        self::assertNull(WebhookPayrexx::cleQuiSigne(self::CORPS . ' ', $signature, ['api' => 'cle-api']));
        self::assertNull(WebhookPayrexx::cleQuiSigne(self::CORPS, '', ['api' => 'cle-api']));
        self::assertNull(WebhookPayrexx::cleQuiSigne(self::CORPS, $signature, ['api' => '']));
        // Une signature calculée avec une clé vide ne passe pas : une clé vide n'est jamais essayée.
        self::assertNull(WebhookPayrexx::cleQuiSigne(self::CORPS, hash_hmac('sha256', self::CORPS, ''), ['api' => '']));
    }

    public function testLeCorpsSeLitEnJsonOuEnFormulaire(): void
    {
        self::assertSame(123, WebhookPayrexx::lire(self::CORPS)['transaction']['id']);
        self::assertSame('7', WebhookPayrexx::lire('subscription%5Bid%5D=7&subscription%5Bstatus%5D=active')['subscription']['id']);
    }

    public function testLeResumeDitLObjetLeStatutEtLaReference(): void
    {
        self::assertSame(['objet' => 'transaction', 'id' => 123, 'statut' => 'confirmed', 'reference' => 'essai-mois-1'], WebhookPayrexx::resume(WebhookPayrexx::lire(self::CORPS)));
        self::assertSame(['objet' => 'subscription', 'id' => 9, 'statut' => 'overdue', 'reference' => 'r-9'],
            WebhookPayrexx::resume(['subscription' => ['id' => 9, 'status' => 'overdue', 'invoice' => ['referenceId' => 'r-9']]]));
        self::assertSame('inconnu', WebhookPayrexx::resume(['autre' => 1])['objet']);
    }

    /** La forme reçue le 9 décembre (transaction 44859607) : le calendrier est dans transaction.subscription. */
    public function testLeCalendrierSeLitDansLAbonnementOuLaTransaction(): void
    {
        $abonnement = ['id' => 70274, 'start' => '2026-12-09', 'valid_until' => '2027-01-09', 'paymentInterval' => 'P1M'];
        $attendu = ['jusqu_au' => '2027-01-09', 'intervalle' => 'P1M'];
        self::assertSame($attendu, WebhookPayrexx::calendrier(['transaction' => ['id' => 44859607, 'subscription' => $abonnement]]));
        self::assertSame($attendu, WebhookPayrexx::calendrier(['subscription' => $abonnement]));
        $vide = ['jusqu_au' => null, 'intervalle' => null];
        self::assertSame($vide, WebhookPayrexx::calendrier(['subscription' => ['valid_until' => '2027-02-30', 'paymentInterval' => 'un mois']]), 'Date ou rythme mal formés');
        self::assertSame($vide, WebhookPayrexx::calendrier(['subscription' => ['valid_until' => null]]), 'Abonnement arrêté : pas de date');
        self::assertSame($vide, WebhookPayrexx::calendrier(['transaction' => ['id' => 1]]));
    }

    public function testLeJournalSArreteASaTailleMaximale(): void
    {
        $dossier = sys_get_temp_dir() . '/payrexx-journal-' . bin2hex(random_bytes(4));
        self::assertTrue(WebhookPayrexx::noter($dossier, ['a' => 1]));
        $fichier = $dossier . '/' . WebhookPayrexx::FICHIER;
        file_put_contents($fichier, str_repeat('x', WebhookPayrexx::JOURNAL_MAX));
        self::assertFalse(WebhookPayrexx::noter($dossier, ['a' => 2]));
        unlink($fichier);
        rmdir($dossier);
    }
}
