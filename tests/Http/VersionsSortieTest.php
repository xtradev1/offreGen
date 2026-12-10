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
 * La sortie d'une offre (docs/plans/2026-12-05_audit-ux/SPEC.md, points 1 à 15). Xavier, 2026-12-05 : « L'artisan ne
 * doit jamais avoir besoin de comprendre le système de révision » ; Dicta garde chaque PDF sorti, sans rien demander.
 */
final class VersionsSortieTest extends TestCase
{
    private Jeu $jeu;
    private Navigateur $a;
    private int $id;
    private string $offre;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->a = new Navigateur(Monde::conteneur());
        $this->a->connecter('a@exemple.ch');
        $this->id = $this->jeu->offre['a'];
        $this->offre = '/offres/' . $this->id;
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = {$this->jeu->client['a']} WHERE id = {$this->id}");
        BaseDeTest::pdo()->exec("UPDATE artisan SET tva_pour_dix_mille = 810 WHERE id IN ({$this->jeu->a}, {$this->jeu->b})");
    }

    /**
     * Un geste de l'aperçu : le jeton du formulaire vient de la page, comme dans le navigateur.
     *
     * @param array<string, string> $champs
     */
    private function poster(string $chemin, array $champs = []): \Symfony\Component\HttpFoundation\Response
    {
        $this->a->get($this->offre . '/apercu');
        return $this->a->post($chemin, $champs);
    }

    private function versions(): int
    {
        return (int) BaseDeTest::ligne('SELECT COUNT(*) AS n FROM offre_version')['n'];
    }

    /** @return array<string, mixed> */
    private function derniere(): array
    {
        return BaseDeTest::ligne("SELECT v.rang, v.sortie, v.envoyee_le, v.total_ttc, v.octets, p.contenu FROM offre_version v JOIN offre_version_pdf p ON p.version_id = v.id WHERE v.offre_id = {$this->id} ORDER BY v.rang DESC LIMIT 1");
    }

    private function prix(int $centimes): void
    {
        $depot = new DepotOffres($this->jeu->base, new Portee($this->jeu->a));
        $l = $depot->lignes($this->id)[0];
        self::assertTrue($depot->corrigerLigne($this->id, $l['id'], $l['designation'], $l['quantite_milliemes'], $l['unite'], $centimes));
    }

    public function testOuvrirLApercuNeGardeAucuneVersion(): void
    {
        for ($i = 0; $i < 10; $i++) {
            self::assertSame(200, $this->a->get($this->offre . '/apercu')->getStatusCode());
            self::assertSame(200, $this->a->get($this->offre . '/pdf')->getStatusCode());
        }
        self::assertSame(0, $this->versions());
    }

    public function testLePartageAboutiGardeLePdfEtNoteLEnvoi(): void
    {
        $servi = (string) $this->a->get($this->offre . '/pdf')->getContent();
        self::assertStringStartsWith('%PDF', $servi);
        self::assertSame(303, $this->poster($this->offre . '/envoyee')->getStatusCode());
        self::assertSame(1, $this->versions());
        $v = $this->derniere();
        self::assertSame('partage', $v['sortie']);
        self::assertNotNull($v['envoyee_le']);
        // Le fichier gardé est celui que l'aperçu venait de servir, et c'est lui que l'aperçu sert ensuite.
        self::assertSame($servi, $v['contenu']);
        self::assertSame(strlen($servi), (int) $v['octets']);
        self::assertSame($servi, (string) $this->a->get($this->offre . '/pdf')->getContent());
        // Un renvoi du même contenu ne fait pas une version de plus.
        self::assertSame(303, $this->poster($this->offre . '/envoyee')->getStatusCode());
        self::assertSame(1, $this->versions());
    }

    public function testSurUnPcLePdfTelechargeEstGardePuisMarqueEnvoye(): void
    {
        $page = (string) $this->a->get($this->offre . '/apercu')->getContent();
        self::assertStringContainsString("<form method=\"post\" action=\"{$this->offre}/versions\" data-apres-telechargement>", $page);
        self::assertStringContainsString('<span data-libelle-partage>Partager le PDF</span>', $page);
        self::assertStringNotContainsString('Marquer comme envoyée', $page);

        $r = $this->poster($this->offre . '/versions');
        self::assertSame(303, $r->getStatusCode());
        self::assertSame($this->offre . '/apercu', $r->headers->get('Location'));
        $v = $this->derniere();
        self::assertSame('telechargement', $v['sortie']);
        self::assertNull($v['envoyee_le']);
        self::assertNull(BaseDeTest::ligne("SELECT envoyee_le FROM offre WHERE id = {$this->id}")['envoyee_le']);

        $page = (string) $this->a->get($this->offre . '/apercu')->getContent();
        self::assertSame(1, preg_match('#<div class="actionbar avec-phrase" id="actions-apercu">(.*?)</div>#s', $page, $m));
        $barre = $m[1] ?? '';
        self::assertStringContainsString('<b>PDF téléchargé.</b>', $barre);
        self::assertMatchesRegularExpression("#<form method=\"post\" action=\"{$this->offre}/envoyee\" data-marquer-envoyee>.*Marquer comme envoyée</button></form>#s", $barre);
        self::assertSame(1, substr_count($barre, 'primary'));

        // « Marquer comme envoyée » note l'envoi sur la version déjà gardée.
        self::assertSame(303, $this->poster($this->offre . '/envoyee')->getStatusCode());
        self::assertSame(1, $this->versions());
        self::assertNotNull($this->derniere()['envoyee_le']);
        $page = (string) $this->a->get($this->offre . '/apercu')->getContent();
        self::assertStringContainsString('<a class="btn primary grand" href="/">Retour aux offres</a>', $page);
        self::assertStringNotContainsString('Marquer comme envoyée', $page);
    }

    public function testUneOffreModifieeSortUnNouveauPdfEtLAncienReste(): void
    {
        $this->poster($this->offre . '/envoyee');
        $premier = (string) $this->derniere()['contenu'];
        $this->prix(3000);
        $page = (string) $this->a->get($this->offre . '/apercu')->getContent();
        self::assertStringContainsString('<p class="phrase">Ce PDF contient vos modifications. Votre offre précédente est conservée automatiquement.</p>', $page);
        self::assertStringContainsString('<span data-libelle-partage>Partager le PDF</span>', $page);
        $nouveau = (string) $this->a->get($this->offre . '/pdf')->getContent();
        self::assertNotSame($premier, $nouveau);
        // Une modification n'envoie rien et ne garde rien.
        self::assertSame(1, $this->versions());

        $this->poster($this->offre . '/envoyee');
        self::assertSame(2, $this->versions());
        self::assertSame(2, (int) $this->derniere()['rang']);
        self::assertSame($premier, (string) BaseDeTest::ligne("SELECT p.contenu FROM offre_version v JOIN offre_version_pdf p ON p.version_id = v.id WHERE v.offre_id = {$this->id} AND v.rang = 1")['contenu']);
    }

    public function testUnPrixRemisRetrouveLePdfGardeMemeSiLEntrepriseAChangeDeNom(): void
    {
        $this->poster($this->offre . '/envoyee');
        $garde = (string) $this->derniere()['contenu'];
        $this->prix(3000);
        self::assertNotSame($garde, (string) $this->a->get($this->offre . '/pdf')->getContent());
        $this->prix(1850);
        BaseDeTest::pdo()->exec("UPDATE artisan SET entreprise = 'Entreprise A, nouveau nom' WHERE id = {$this->jeu->a}");
        self::assertSame($garde, (string) $this->a->get($this->offre . '/pdf')->getContent());
        $page = (string) $this->a->get($this->offre . '/apercu')->getContent();
        self::assertStringNotContainsString('Ce PDF contient vos modifications', $page);
        self::assertStringContainsString('Retour aux offres', $page);
    }

    public function testPasEnvoyeeGardeLaVersionEtRetireSonEnvoi(): void
    {
        $this->poster($this->offre . '/envoyee');
        self::assertSame(303, $this->poster($this->offre . '/annuler/envoi')->getStatusCode());
        self::assertSame(1, $this->versions());
        self::assertNull($this->derniere()['envoyee_le']);
        self::assertNull(BaseDeTest::ligne("SELECT envoyee_le FROM offre WHERE id = {$this->id}")['envoyee_le']);
        // Le PDF est sorti : l'aperçu propose de la marquer envoyée.
        self::assertStringContainsString('Marquer comme envoyée', (string) $this->a->get($this->offre . '/apercu')->getContent());
    }

    public function testUneOffreSortieGardeSaTvaEtSonArrondi(): void
    {
        $total = static fn (string $page): string => preg_match('#id="total-fixe"[^>]*><small>[^<]*</small><b class="num" data-total-bouton>([^<]+)</b>#', $page, $m) === 1 ? $m[1] : '';
        $avant = $total((string) $this->a->get($this->offre)->getContent());
        self::assertNotSame('', $avant);
        $this->poster($this->offre . '/versions');
        $o = BaseDeTest::ligne("SELECT tva_figee, arrondi_fige FROM offre WHERE id = {$this->id}");
        self::assertSame(810, (int) $o['tva_figee']);
        self::assertSame((int) $this->derniere()['total_ttc'], (int) round(100 * (float) str_replace(['CHF', ' ', "\u{00A0}", '’', "'"], '', $avant)));

        BaseDeTest::pdo()->exec("UPDATE artisan SET tva_pour_dix_mille = 0, arrondi_cinq_centimes = 0 WHERE id IN ({$this->jeu->a}, {$this->jeu->b})");
        // L'offre, la liste et le PDF gardent le total de la sortie.
        self::assertSame($avant, $total((string) $this->a->get($this->offre)->getContent()));
        self::assertStringContainsString('data-montant="' . $this->derniere()['total_ttc'] . '"', (string) $this->a->get('/')->getContent());
        self::assertSame((string) $this->derniere()['contenu'], (string) $this->a->get($this->offre . '/pdf')->getContent());
        // Une offre jamais sortie suit les réglages : celle de B a changé de total.
        $b = new Navigateur(Monde::conteneur());
        $b->connecter('b@exemple.ch');
        self::assertNotSame($avant, $total((string) $b->get('/offres/' . $this->jeu->offre['b'])->getContent()));
    }

    /**
     * Revue du 05.12, J2 : une offre acceptée avant que l'artisan ait choisi sa TVA ne fige pas un taux de 0 pour toujours.
     */
    public function testSansTvaChoisieLAcceptationNeFigeAucunTaux(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET tva_pour_dix_mille = NULL WHERE id = {$this->jeu->a}");
        self::assertSame(303, $this->poster($this->offre . '/reponse', ['reponse' => 'acceptee'])->getStatusCode());
        self::assertSame(1, $this->versions());
        self::assertNull(BaseDeTest::ligne("SELECT tva_figee FROM offre WHERE id = {$this->id}")['tva_figee']);
    }

    /** SPEC, point 5 (revue du 05.12, J8) : Offre-1.pdf, puis Offre-1-B.pdf. */
    public function testLeFichierQuiPartPorteLaReferenceDeSaVersion(): void
    {
        self::assertStringContainsString('download="Offre-1.pdf"', (string) $this->a->get($this->offre . '/apercu')->getContent());
        $this->poster($this->offre . '/envoyee');
        self::assertStringContainsString('download="Offre-1.pdf"', (string) $this->a->get($this->offre . '/apercu')->getContent());
        $this->prix(3000);
        self::assertStringContainsString('download="Offre-1-B.pdf"', (string) $this->a->get($this->offre . '/apercu')->getContent());
    }

    public function testSansLesDonneesDeLEntrepriseRienNeSort(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET tva_pour_dix_mille = NULL WHERE id = {$this->jeu->a}");
        self::assertSame(409, $this->poster($this->offre . '/versions')->getStatusCode());
        self::assertSame(0, $this->versions());
    }

    public function testLOffreDUnAutreNeSortPas(): void
    {
        self::assertSame(404, $this->poster('/offres/' . $this->jeu->offre['b'] . '/versions')->getStatusCode());
        self::assertSame(0, $this->versions());
    }
}
