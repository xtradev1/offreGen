<?php

declare(strict_types=1);

namespace OffreGen\Tests\Donnees;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;

/**
 * Paiement par Payrexx (docs/plans/2026-11-23_paiement-payrexx/PLAN.md, lot 1) : les colonnes de l'abonnement et du
 * compte, la table des événements reçus, celle des alertes, l'interrupteur de panne. Toutes nullables ou avec une
 * valeur par défaut : l'ancienne version tourne sur la base migrée.
 */
final class ColonnesPayrexxTest extends TestCase
{
    /** @return array<string, array{string, string, string|null}> */
    private static function colonnes(string $table, string $condition = '1'): array
    {
        $requete = BaseDeTest::pdo()->query(
            "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND $condition"
        );
        self::assertNotFalse($requete);
        $colonnes = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $colonnes[(string) $c['COLUMN_NAME']] = [(string) $c['COLUMN_TYPE'], (string) $c['IS_NULLABLE'], $c['COLUMN_DEFAULT'] === null ? null : (string) $c['COLUMN_DEFAULT']];
        }
        ksort($colonnes);
        return $colonnes;
    }

    public function testLAbonnementPorteLeMoyenEtLEtatChezPayrexx(): void
    {
        self::assertSame([
            'moyen' => ['varchar(8)', 'NO', "'qr'"],
            'nouvelle_le' => ['datetime', 'YES', 'NULL'],
            'payrexx_abonnement_id' => ['int(10) unsigned', 'YES', 'NULL'],
            'payrexx_page_id' => ['int(10) unsigned', 'YES', 'NULL'],
            'payrexx_statut' => ['varchar(12)', 'YES', 'NULL'],
            'refuse_le' => ['datetime', 'YES', 'NULL'],
            'verifie_le' => ['datetime', 'YES', 'NULL'],
        ], self::colonnes('abonnement', "COLUMN_NAME IN ('moyen', 'nouvelle_le', 'payrexx_abonnement_id', 'payrexx_page_id', 'payrexx_statut', 'refuse_le', 'verifie_le')"));
    }

    /** Le webhook retrouve l'abonnement par l'identifiant de Payrexx (PLAN, décision fragile 2). */
    public function testLIdentifiantPayrexxEstIndexe(): void
    {
        self::assertSame(1, BaseDeTest::compter('information_schema.STATISTICS',
            "TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'abonnement' AND COLUMN_NAME = 'payrexx_abonnement_id'"));
    }

    /** SPEC D2 : Xavier ouvre ou ferme la dictée d'un compte. */
    public function testLeComptePorteLesDerogationsDeXavier(): void
    {
        self::assertSame([
            'dictee_fermee_le' => ['datetime', 'YES', 'NULL'],
            'dictee_ouverte_jusqu_au' => ['date', 'YES', 'NULL'],
        ], self::colonnes('artisan', "COLUMN_NAME IN ('dictee_fermee_le', 'dictee_ouverte_jusqu_au')"));
    }

    /** SPEC A5 : un webhook rejoué ne compte qu'une fois ; la clé est unique. */
    public function testLesEvenementsRecusOntUneCleUnique(): void
    {
        self::assertSame([
            'abonnement_id' => ['int(10) unsigned', 'YES', 'NULL'],
            'cle' => ['char(64)', 'NO', null],
            'id' => ['int(10) unsigned', 'NO', null],
            'objet' => ['varchar(16)', 'NO', null],
            'objet_id' => ['int(10) unsigned', 'YES', 'NULL'],
            'recu_le' => ['datetime', 'NO', null],
            'reference' => ['varchar(40)', 'YES', 'NULL'],
            'resultat' => ['varchar(24)', 'NO', null],
            'statut' => ['varchar(16)', 'YES', 'NULL'],
        ], self::colonnes('payrexx_evenement'));
        self::assertSame(1, BaseDeTest::compter('information_schema.STATISTICS',
            "TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrexx_evenement' AND COLUMN_NAME = 'cle' AND NON_UNIQUE = 0"));
    }

    /** Registre D-0228 : une ligne par prélèvement confirmé, une transaction et un numéro de facture ne servent qu'une fois. */
    public function testChaquePrelevementASaLigneDeFacture(): void
    {
        self::assertSame([
            'abonnement_id' => ['int(10) unsigned', 'NO', null],
            // Réduction d'un code au moment du paiement (D-0470).
            'code_promo' => ['varchar(20)', 'YES', 'NULL'],
            'debut' => ['date', 'NO', null],
            'fin' => ['date', 'NO', null],
            'fin_carte' => ['char(4)', 'YES', 'NULL'],
            // Passage d'Équipe à Solo (D-0432) : la formule payée, quand elle diffère de celle de l'abonnement.
            'formule' => ['varchar(16)', 'YES', 'NULL'],
            'id' => ['int(10) unsigned', 'NO', null],
            'marque' => ['varchar(24)', 'YES', 'NULL'],
            'montant_centimes' => ['int(10) unsigned', 'NO', null],
            'numero' => ['varchar(24)', 'NO', null],
            'paye_le' => ['datetime', 'NO', null],
            'prix_normal_centimes' => ['int(10) unsigned', 'YES', 'NULL'],
            'rembourse_centimes' => ['int(10) unsigned', 'YES', 'NULL'],
            'rembourse_demande_le' => ['datetime', 'YES', 'NULL'],
            'rembourse_le' => ['datetime', 'YES', 'NULL'],
            'remise_pourcent' => ['tinyint(3) unsigned', 'YES', 'NULL'],
            'transaction_id' => ['int(10) unsigned', 'NO', null],
            // Les colonnes du parrainage (docs/plans/2026-12-19_parrainage, lot 1) : ColonnesParrainageTest.
        ], self::colonnes('paiement_abonnement', "COLUMN_NAME NOT IN ('parrainage', 'parrainage_mois')"));
        self::assertSame(2, BaseDeTest::compter('information_schema.STATISTICS',
            "TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'paiement_abonnement' AND COLUMN_NAME IN ('transaction_id', 'numero') AND NON_UNIQUE = 0"));
    }

    /** Prélèvements par Dicta (registres D-0399, D-0410) : le moyen enregistré et sa date, un essai de chaque rang une seule fois. */
    public function testUnEssaiDeChaqueRangNePartQuUneFois(): void
    {
        self::assertSame([
            'jeton_fin_carte' => ['char(4)', 'YES', 'NULL'],
            'jeton_le' => ['datetime', 'YES', 'NULL'],
            'jeton_marque' => ['varchar(24)', 'YES', 'NULL'],
            'payrexx_jeton' => ['int(10) unsigned', 'YES', 'NULL'],
        ], self::colonnes('abonnement', "COLUMN_NAME IN ('payrexx_jeton', 'jeton_marque', 'jeton_fin_carte', 'jeton_le')"));
        // Passage d'Équipe à Solo (D-0432) : le jour du passage ; un membre retiré par lui.
        self::assertSame(['passage_solo_le' => ['date', 'YES', 'NULL']], self::colonnes('abonnement', "COLUMN_NAME = 'passage_solo_le'"));
        self::assertSame(['motif_retrait' => ['varchar(16)', 'YES', 'NULL']], self::colonnes('personne', "COLUMN_NAME = 'motif_retrait'"));
        self::assertSame(['relu_le' => ['datetime', 'YES', 'NULL'], 'tentative' => ['tinyint(3) unsigned', 'NO', '1']],
            self::colonnes('prelevement', "COLUMN_NAME IN ('tentative', 'relu_le')"));
        self::assertSame(3, BaseDeTest::compter('information_schema.STATISTICS',
            "TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'prelevement' AND INDEX_NAME = 'uq_prelevement_tentative' AND NON_UNIQUE = 0"));
        self::assertSame(0, BaseDeTest::compter('information_schema.STATISTICS',
            "TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'prelevement' AND INDEX_NAME = 'uq_prelevement_echeance'"));
    }

    /** SPEC F : un courriel par sorte et par heure, qui compte les cas. */
    public function testLesAlertesSeComptentParSorte(): void
    {
        self::assertSame([
            'cas' => ['int(10) unsigned', 'NO', '0'],
            'envoyee_le' => ['datetime', 'YES', 'NULL'],
            'sorte' => ['varchar(24)', 'NO', null],
        ], self::colonnes('alerte_payrexx'));
    }

    /** SPEC D2 : « Payrexx en panne », éteint au départ. */
    public function testLInterrupteurDePanneExisteEteint(): void
    {
        self::assertSame(['allume' => 0], array_map('intval', BaseDeTest::ligne("SELECT allume FROM interrupteur WHERE nom = 'payrexx_panne'")));
    }

    /** Un abonnement d'avant la migration reste payé par QR-facture. */
    public function testUnAbonnementExistantResteEnQrFacture(): void
    {
        BaseDeTest::vider();
        $artisan = (new Jeu())->a;
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance)
                    VALUES ($artisan, 'solo', 'mois', 4400, 'DICTA-2026-9001', '2026-12-07 10:00:00', '2026-12-07', '2027-01-06', '2026-12-12')");
        self::assertSame('qr', BaseDeTest::ligne("SELECT moyen FROM abonnement WHERE numero = 'DICTA-2026-9001'")['moyen']);
        BaseDeTest::vider();
    }
}
