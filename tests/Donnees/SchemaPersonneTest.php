<?php

declare(strict_types=1);

namespace OffreGen\Tests\Donnees;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use PHPUnit\Framework\TestCase;

/**
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 1) : la table des membres et des invitées, et qui a
 * dicté. Tout est nullable ou a une valeur par défaut : l'ancienne version tourne sur la base migrée.
 */
final class SchemaPersonneTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
    }

    private function inviter(int $artisanId, ?string $courriel): void
    {
        $requete = BaseDeTest::pdo()->prepare("INSERT INTO personne (artisan_id, courriel, nom, invitee_le) VALUES (:a, :c, 'Léa Essai', '2026-12-14 10:00:00')");
        $requete->execute(['a' => $artisanId, 'c' => $courriel]);
    }

    public function testUneInviteeAttendSansMotDePasseAvecSesCourrielsOuverts(): void
    {
        $this->inviter($this->jeu->a, 'lea@exemple.ch');
        self::assertSame(['statut' => 'invitee', 'mot_de_passe' => null, 'version_session' => 0, 'vue_offres' => null, 'courriel_offre_prete' => 1, 'courriel_dictee_echec' => 1],
            BaseDeTest::ligne("SELECT statut, mot_de_passe, version_session, vue_offres, courriel_offre_prete, courriel_dictee_echec FROM personne WHERE courriel = 'lea@exemple.ch'"));
    }

    public function testUneAdresseNeSertQuAUnePersonne(): void
    {
        $this->inviter($this->jeu->a, 'lea@exemple.ch');
        $this->expectException(\PDOException::class);
        $this->inviter($this->jeu->b, 'lea@exemple.ch');
    }

    public function testLesPersonnesRetireesLiberentLeurAdresse(): void
    {
        $this->inviter($this->jeu->a, null);
        $this->inviter($this->jeu->b, null);
        self::assertSame(2, BaseDeTest::compter('personne', 'courriel IS NULL'));
    }

    public function testUneOffreSansDicteParEstCelleDuTitulaire(): void
    {
        self::assertSame(['dicte_par' => null], BaseDeTest::ligne("SELECT dicte_par FROM offre WHERE id = {$this->jeu->offre['a']}"));
        self::assertSame(['personne_id' => null], BaseDeTest::ligne("SELECT personne_id FROM enregistrement WHERE id = {$this->jeu->enregistrement['a']}"));
        self::assertSame(['vue_offres' => null], BaseDeTest::ligne("SELECT vue_offres FROM artisan WHERE id = {$this->jeu->a}"));
    }

    public function testLesPersonnesPartentAvecLeurEntreprise(): void
    {
        $this->inviter($this->jeu->a, 'lea@exemple.ch');
        BaseDeTest::vider();
        self::assertSame(0, BaseDeTest::compter('personne'));
    }
}
