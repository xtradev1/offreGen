<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 2) : un membre se connecte avec sa propre adresse,
 * entre dans les offres de son entreprise, change ou retrouve son mot de passe ; sa session tombe quand il est retiré
 * ou quand son numéro de session change ; son adresse n'ouvre aucun autre compte. Le titulaire n'est pas touché.
 */
final class ConnexionMembreTest extends TestCase
{
    private const MOT_DE_PASSE_LEA = 'Lea-mot-de-passe-2026';

    private Jeu $jeu;
    private Dossiers $dossiers;
    private int $lea;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
        $requete = BaseDeTest::pdo()->prepare("INSERT INTO personne (artisan_id, courriel, nom, mot_de_passe, statut, invitee_le, rejoint_le)
            VALUES (:a, 'lea@exemple.ch', 'Léa Essai', :h, 'membre', '2026-12-10 09:00:00', '2026-12-10 09:30:00')");
        $requete->execute(['a' => $this->jeu->a, 'h' => password_hash(self::MOT_DE_PASSE_LEA, PASSWORD_ARGON2ID)]);
        $this->lea = (int) BaseDeTest::pdo()->lastInsertId();
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function navigateur(): Navigateur
    {
        return new Navigateur(Monde::conteneur(new MockClock('2026-12-14 10:00:00', 'UTC'), $this->dossiers->env() + ['APP_URL' => 'https://exemple.test']));
    }

    private function lea(): Navigateur
    {
        $n = $this->navigateur();
        self::assertSame(303, $n->connecter('lea@exemple.ch', self::MOT_DE_PASSE_LEA)->getStatusCode());
        return $n;
    }

    public function testUnMembreEntreDansLesOffresDeSonEntreprise(): void
    {
        $n = $this->lea();
        self::assertSame(200, $n->get('/')->getStatusCode());
        // Ses offres d'abord (D-0359) ; « Toutes » montre celles de l'entreprise, et rien d'une autre.
        $n->post('/offres/vue', ['vue' => 'toutes']);
        $accueil = $n->get('/');
        self::assertStringContainsString('Offre a', (string) $accueil->getContent());
        self::assertStringNotContainsString('Offre b', (string) $accueil->getContent());
    }

    public function testUnMauvaisMotDePasseEstRefuse(): void
    {
        $n = $this->navigateur();
        self::assertSame(200, $n->connecter('lea@exemple.ch', 'pas-le-bon-mot-de-passe')->getStatusCode());
        self::assertSame('/connexion', $n->get('/reglages')->headers->get('Location'));
    }

    public function testUneInviteeQuiNAPasRejointNeSeConnectePas(): void
    {
        BaseDeTest::pdo()->exec("UPDATE personne SET statut = 'invitee', rejoint_le = NULL WHERE id = $this->lea");
        $n = $this->navigateur();
        $n->connecter('lea@exemple.ch', self::MOT_DE_PASSE_LEA);
        self::assertSame('/connexion', $n->get('/reglages')->headers->get('Location'));
    }

    public function testUnMembreRetireTombeALaRequeteSuivante(): void
    {
        $n = $this->lea();
        BaseDeTest::pdo()->exec("UPDATE personne SET statut = 'retiree', courriel = NULL, retiree_le = '2026-12-14 10:05:00' WHERE id = $this->lea");
        self::assertSame('/connexion', $n->get('/reglages')->headers->get('Location'));
    }

    public function testUnNouveauNumeroDeSessionFermeLaSessionDuMembreSeulement(): void
    {
        $n = $this->lea();
        $titulaire = $this->navigateur();
        self::assertSame(303, $titulaire->connecter('a@exemple.ch')->getStatusCode());
        BaseDeTest::pdo()->exec("UPDATE personne SET version_session = version_session + 1 WHERE id = $this->lea");
        self::assertSame('/connexion', $n->get('/reglages')->headers->get('Location'));
        self::assertSame(200, $titulaire->get('/')->getStatusCode());
    }

    public function testUnMembreChangeSonMotDePasseSansToucherAuTitulaire(): void
    {
        $n = $this->lea();
        $n->get('/reglages/mot-de-passe');
        self::assertStringContainsString('lea@exemple.ch', (string) $n->get('/reglages/mot-de-passe')->getContent());
        $reponse = $n->post('/reglages/mot-de-passe', ['ancien' => self::MOT_DE_PASSE_LEA, 'mot_de_passe' => 'Un-nouveau-pour-Lea-27', 'confirmation' => 'Un-nouveau-pour-Lea-27']);
        self::assertSame(303, $reponse->getStatusCode());
        self::assertSame(200, $n->get('/')->getStatusCode(), 'la session qui change le mot de passe reste ouverte');
        self::assertSame(200, $this->navigateur()->connecter('lea@exemple.ch', self::MOT_DE_PASSE_LEA)->getStatusCode(), 'l’ancien ne vaut plus');
        self::assertSame(303, $this->navigateur()->connecter('lea@exemple.ch', 'Un-nouveau-pour-Lea-27')->getStatusCode());
        self::assertSame(303, $this->navigateur()->connecter('a@exemple.ch')->getStatusCode(), 'le titulaire garde le sien');
    }

    public function testUnMembreRetrouveSonMotDePasseParLeLien(): void
    {
        $n = $this->navigateur();
        $n->get('/mot-de-passe/oubli');
        $n->post('/mot-de-passe/oubli', ['courriel' => 'lea@exemple.ch']);
        $n->c->apresReponse()->executer();
        $lien = null;
        foreach ($this->dossiers->courriels() as $f) {
            $contenu = (string) file_get_contents($f);
            if (str_contains($contenu, 'lea@exemple.ch') && preg_match('#https://exemple\.test(/mot-de-passe/[A-Za-z0-9_-]{43})\b#', $contenu, $m) === 1) {
                $lien = $m[1];
            }
        }
        self::assertNotNull($lien, 'le lien part à l’adresse du membre');
        $n->get($lien);
        self::assertSame(303, $n->post($lien, ['mot_de_passe' => 'Un-autre-pour-Lea-27', 'confirmation' => 'Un-autre-pour-Lea-27'])->getStatusCode());
        $n->get('/');
        $n->post('/offres/vue', ['vue' => 'toutes']);
        self::assertStringContainsString('Offre a', (string) $n->get('/')->getContent(), 'le lien ouvre la session du membre dans son entreprise');
        self::assertSame(303, $this->navigateur()->connecter('lea@exemple.ch', 'Un-autre-pour-Lea-27')->getStatusCode());
        self::assertSame(303, $this->navigateur()->connecter('a@exemple.ch')->getStatusCode(), 'le titulaire garde le sien');
    }

    public function testLAdresseDUnMembreNOuvreAucunAutreCompte(): void
    {
        $c = $this->navigateur()->c;
        self::assertTrue($c->artisans()->adressePrise('LEA@exemple.ch '));
        $this->expectException(\InvalidArgumentException::class);
        $c->comptes()->creer('lea@exemple.ch', 'Autre entreprise', false, null);
    }
}
