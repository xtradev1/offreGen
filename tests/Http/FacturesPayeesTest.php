<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\Portee;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Refonte 2026-12 (docs/plans/2026-12-08_refonte-pc/PLAN.md, lot 4 ; D-0142) : une facture se note payée à la main,
 * revient à encaisser, et la tuile « Payées » compte la période choisie. Horloge des tests : 7 novembre 2026.
 */
final class FacturesPayeesTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
        (new DepotOffres($this->jeu->base, new Portee($this->jeu->a)))->rattacherClient($this->jeu->offre['a'], $this->jeu->client['a'], $this->jeu->maintenant);
    }

    private function page(string $chemin): string
    {
        $r = $this->a->get($chemin);
        self::assertSame(200, $r->getStatusCode(), $chemin);
        return (string) $r->getContent();
    }

    /** Une facture finale créée et émise d'un coup, comme « Créer la facture ». */
    private function emise(): int
    {
        $facturer = '/offres/' . $this->jeu->offre['a'] . '/facturer';
        $this->page($facturer);
        $r = $this->a->post($facturer, ['genre' => 'finale', 'numero' => '', 'date' => '2026-11-07', 'echeance' => '2026-12-07', 'suite' => 'creer']);
        self::assertSame(303, $r->getStatusCode(), (string) $r->getContent());
        return (int) BaseDeTest::ligne('SELECT MAX(id) AS id FROM facture')['id'];
    }

    /**
     * Un geste sur l'état de la facture, depuis la liste (le jeton CSRF vient d'une page).
     *
     * @param array<string, string> $champs
     */
    private function poster(Navigateur $n, string $chemin, array $champs = []): int
    {
        $n->get('/factures');
        return $n->post($chemin, $champs)->getStatusCode();
    }

    private function payeeLe(int $id): ?string
    {
        $v = BaseDeTest::ligne("SELECT payee_le FROM facture WHERE id = $id")['payee_le'];
        return $v === null ? null : (string) $v;
    }

    /** Règle de simplicité (S6, mesure du 10.12) : l'envoi d'une facture s'annule depuis le message qui suit. */
    public function testLEnvoiDUneFactureSAnnule(): void
    {
        $id = $this->emise();
        $envoyee = static fn (): ?string => (($v = BaseDeTest::ligne("SELECT envoyee_le FROM facture WHERE id = $id")['envoyee_le']) === null ? null : (string) $v);
        self::assertSame(303, $this->poster($this->a, "/factures/$id/envoyee"));
        self::assertNotNull($envoyee());
        $apercu = html_entity_decode($this->page("/factures/$id/apercu"), ENT_QUOTES);
        self::assertStringContainsString('action="/factures/' . $id . '/pas-envoyee"', $apercu);
        self::assertStringContainsString(">Annuler l'envoi</button>", $apercu);
        self::assertSame(303, $this->poster($this->a, "/factures/$id/pas-envoyee"));
        self::assertNull($envoyee());
        // Rien à retirer : refusé ; un autre artisan ne touche pas la facture.
        self::assertSame(409, $this->poster($this->a, "/factures/$id/pas-envoyee"));
        $b = new Navigateur(Monde::conteneur());
        $b->connecter('b@exemple.ch');
        $this->poster($this->a, "/factures/$id/envoyee");
        self::assertSame(404, $this->poster($b, "/factures/$id/pas-envoyee"));
        self::assertNotNull($envoyee());
    }

    public function testMarquerPayeeLaNoteAujourdhuiEtLaRangeDansPayees(): void
    {
        $id = $this->emise();
        $liste = $this->page('/factures');
        self::assertMatchesRegularExpression('#<tr class="groupe"><td colspan="3">À encaisser<span>1</span>#', $liste);
        self::assertStringNotContainsString('class="etat acceptee">Payée</span>', $liste);

        $r = $this->a->post("/factures/$id/payee", ['retour' => 'liste']);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame('/factures', $r->headers->get('Location'));
        self::assertSame('2026-11-07', $this->payeeLe($id));

        $liste = $this->page('/factures');
        self::assertMatchesRegularExpression('#<tr class="groupe"><td colspan="3">Payées · ce mois<span>1</span>#', $liste);
        self::assertStringContainsString('class="etat acceptee">Payée</span>', $liste);
        self::assertStringContainsString('payée le 07.11.2026', $liste);
        // « Annuler » du message remet la facture à encaisser.
        self::assertStringContainsString('action="/factures/' . $id . '/a-encaisser"', $liste);
        // La facture elle-même dit « Payée le … » : « Émise, payable jusqu'au … » restait (campagne Haiku, 09.12).
        $apercu = $this->page("/factures/$id/apercu");
        self::assertStringContainsString('Payée le 07.11.2026', $apercu);
        self::assertStringNotContainsString('Émise, payable jusqu', $apercu);
    }

    public function testRemettreAEncaisserEfface(): void
    {
        $id = $this->emise();
        $this->poster($this->a, "/factures/$id/payee");
        $this->a->get('/factures');
        $r = $this->a->post("/factures/$id/a-encaisser", []);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame("/factures/$id/apercu", $r->headers->get('Location'));
        self::assertNull($this->payeeLe($id));
        self::assertStringContainsString('Émise, payable jusqu', $this->page("/factures/$id/apercu"));
        // Déjà à encaisser : rien à remettre.
        self::assertSame(409, $this->poster($this->a, "/factures/$id/a-encaisser"));
    }

    public function testUnBrouillonOuUneAnnuleeNeSeMarquePasPayee(): void
    {
        $id = $this->emise();
        BaseDeTest::pdo()->exec("UPDATE facture SET statut = 'brouillon' WHERE id = $id");
        self::assertSame(409, $this->poster($this->a, "/factures/$id/payee"));
        BaseDeTest::pdo()->exec("UPDATE facture SET statut = 'annulee' WHERE id = $id");
        self::assertSame(409, $this->poster($this->a, "/factures/$id/payee", ['retour' => 'liste']));
        self::assertNull($this->payeeLe($id));
    }

    public function testLaPeriodeChoisitLesPayeesComptees(): void
    {
        $id = $this->emise();
        BaseDeTest::pdo()->exec("UPDATE facture SET payee_le = '2026-08-14' WHERE id = $id");
        // Payée en août : ni ce mois (novembre), ni ce trimestre (octobre à décembre), mais cette année.
        self::assertStringNotContainsString('class="etat acceptee">Payée</span>', $this->page('/factures'));
        self::assertStringNotContainsString('class="etat acceptee">Payée</span>', $this->page('/factures?periode=trimestre'));
        $annee = $this->page('/factures?periode=annee');
        self::assertMatchesRegularExpression('#<tr class="groupe"><td colspan="3">Payées · cette année<span>1</span>#', $annee);
        self::assertStringContainsString('<option value="annee" selected>Cette année</option>', $annee);
    }

    public function testUnAutreArtisanNeTouchePasLaFacture(): void
    {
        $id = $this->emise();
        $b = new Navigateur(Monde::conteneur());
        $b->connecter('b@exemple.ch');
        self::assertSame(404, $this->poster($b, "/factures/$id/payee"));
        $this->poster($this->a, "/factures/$id/payee");
        self::assertSame(404, $this->poster($b, "/factures/$id/a-encaisser"));
        self::assertSame('2026-11-07', $this->payeeLe($id));
    }
}
