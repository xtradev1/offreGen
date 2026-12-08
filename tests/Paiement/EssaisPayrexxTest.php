<?php

declare(strict_types=1);

namespace OffreGen\Tests\Paiement;

use OffreGen\Paiement\EssaisPayrexx;
use PHPUnit\Framework\TestCase;

/** Les abonnements d'essai à résilier avant le Live (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, lot 10 ; SPEC E3). */
final class EssaisPayrexxTest extends TestCase
{
    public function testSeulsLesEssaisEncoreOuvertsSontRetenus(): void
    {
        $abonnements = [
            ['id' => 1, 'status' => 'active', 'invoice' => ['referenceId' => 'test-DICTA-2026-0001']],
            ['id' => 2, 'status' => 'active', 'referenceId' => 'essai-jour-2026-12-08'],
            ['id' => 3, 'status' => 'active', 'invoice' => ['referenceId' => 'dicta-DICTA-2026-0009']],
            ['id' => 4, 'status' => 'cancelled', 'invoice' => ['referenceId' => 'test-DICTA-2026-0002']],
            ['id' => 5, 'status' => 'in_notice', 'invoice' => ['referenceId' => 'test-DICTA-2026-0003']],
            ['id' => 6, 'status' => 'active'],
            'pas un tableau',
        ];
        self::assertSame([1, 2, 5], array_column(EssaisPayrexx::aResilier($abonnements), 'id'),
            'un abonnement de production (dicta-) n\'est jamais retenu ; in_notice court encore et se résilie');
    }
}
