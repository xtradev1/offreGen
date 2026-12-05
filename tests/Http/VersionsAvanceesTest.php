<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Compte\Marque;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\Portee;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use OffreGen\Tests\Outils\OffreDEssai;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * « Options avancées » du suivi, l'acceptation et la reprise d'une version (docs/plans/2026-12-05_audit-ux/SPEC.md,
 * points 6 et 18 à 22). Xavier, 2026-12-05 : les versions restent « disponibles sans encombrer l'interface principale »,
 * et « c'est la dernière version qui est acceptée même si elle n'a pas été considérée comme envoyée ».
 */
final class VersionsAvanceesTest extends TestCase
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
        BaseDeTest::pdo()->exec("UPDATE artisan SET tva_pour_dix_mille = 810 WHERE id = {$this->jeu->a}");
    }

    /** @param array<string, string> $champs */
    private function poster(string $chemin, array $champs = []): Response
    {
        $this->a->get($this->offre . '/apercu');
        return $this->a->post($chemin, $champs);
    }

    private function page(string $chemin): string
    {
        $r = $this->a->get($chemin);
        self::assertSame(200, $r->getStatusCode(), $chemin);
        return (string) $r->getContent();
    }

    private function prix(int $centimes): void
    {
        $depot = new DepotOffres($this->jeu->base, new Portee($this->jeu->a));
        $l = $depot->lignes($this->id)[0];
        self::assertTrue($depot->corrigerLigne($this->id, $l['id'], $l['designation'], $l['quantite_milliemes'], $l['unite'], $centimes));
    }

    /** @return list<array<string, mixed>> */
    private function versions(): array
    {
        $requete = BaseDeTest::pdo()->query("SELECT v.rang, v.sortie, v.envoyee_le, v.empreinte, v.total_ttc, MD5(p.contenu) AS pdf FROM offre_version v JOIN offre_version_pdf p ON p.version_id = v.id WHERE v.offre_id = {$this->id} ORDER BY v.rang");
        self::assertNotFalse($requete);
        return array_values($requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function testLesVersionsSontSousOptionsAvanceesFermees(): void
    {
        // Jamais sortie : rien à ouvrir.
        self::assertStringNotContainsString('options-avancees', $this->page($this->offre . '/suivi'));

        $this->poster($this->offre . '/envoyee');
        $suivi = $this->page($this->offre . '/suivi');
        self::assertStringContainsString('<details class="suivi-avance" id="options-avancees">', $suivi);
        self::assertStringContainsString('<small>1 version, anciens PDF, historique</small>', $suivi);
        self::assertMatchesRegularExpression('#<b>Version envoyée</b><small>Réf\. 1 · CHF[^<]*250\.00 · envoyée le \d\d\.\d\d\.\d{4}</small>#u', $suivi);
        self::assertStringNotContainsString('Ce qui a changé', $suivi);

        $this->prix(3000);
        $suivi = $this->page($this->offre . '/suivi');
        self::assertMatchesRegularExpression('#<b>Brouillon en cours</b><small>CHF[^<]*405\.40 \(\+ CHF[^<]*155\.40\) · modifications à envoyer</small>#u', $suivi);
        self::assertStringContainsString('href="' . $this->offre . '/versions/2/ecarts" data-en-feuille>Ce qui a changé</a>', $suivi);
        $ecarts = $this->page($this->offre . '/versions/2/ecarts');
        self::assertMatchesRegularExpression('#<b class="ecart-nom">Peinture murale a</b>\s*<span class="ecart-quoi">Prix</span>\s*<span class="ecart-avant">18\.50</span><span aria-hidden="true">→</span>\s*<b>30\.00</b>#', $ecarts);
        self::assertMatchesRegularExpression('#<b>CHF[^<]*405\.40</b><small>\+ CHF[^<]*155\.40</small>#u', $ecarts);

        $this->poster($this->offre . '/envoyee');
        $suivi = $this->page($this->offre . '/suivi');
        self::assertStringContainsString('<small>2 versions, anciens PDF, historique</small>', $suivi);
        self::assertMatchesRegularExpression('#<b>Version envoyée</b><small>Réf\. 1-B · CHF[^<]*405\.40 \(\+ CHF[^<]*155\.40\) · envoyée le#u', $suivi);
        self::assertMatchesRegularExpression('#<b>Ancienne version</b><small>Réf\. 1 · CHF[^<]*250\.00 · envoyée le#u', $suivi);
        self::assertStringContainsString('<a class="btn" href="' . $this->offre . '/versions/1/apercu">Voir le PDF</a>', $suivi);
        self::assertStringNotContainsString('Brouillon en cours', $suivi);
        // Plus de brouillon : le rang qui suit la dernière version ne désigne rien.
        self::assertSame(404, $this->a->get($this->offre . '/versions/3/ecarts')->getStatusCode());
        self::assertSame(200, $this->a->get($this->offre . '/versions/2/ecarts')->getStatusCode());

        $ancienne = $this->page($this->offre . '/versions/1/apercu');
        self::assertStringContainsString('data-pdf="' . $this->offre . '/versions/1/pdf"', $ancienne);
        self::assertMatchesRegularExpression('#<p class="phrase">Version 1, envoyée le \d\d\.\d\d\.\d{4}\. Ce PDF reste tel qu\'il est sorti\.</p>#', $ancienne);
        self::assertStringContainsString('<a class="btn grand" href="' . $this->offre . '/versions/1/pdf?telecharger=1">Télécharger</a>', $ancienne);
        self::assertStringContainsString('Reprendre cette version</button></form>', $ancienne);
        self::assertStringNotContainsString('data-partager', $ancienne);

        // Le mot « révision » ne paraît nulle part (note de Xavier, 2026-12-05).
        foreach ([$suivi, $ancienne, $ecarts, $this->page($this->offre), $this->page($this->offre . '/apercu')] as $ecran) {
            self::assertStringNotContainsStringIgnoringCase('révision', $ecran);
        }
    }

    public function testReprendreUneVersionLaRemetDansLOffreSansToucherAuxPdfGardes(): void
    {
        $this->poster($this->offre . '/envoyee');
        $this->prix(3000);
        $this->poster($this->offre . '/envoyee');
        $avant = $this->versions();

        $this->a->get($this->offre . '/versions/1/apercu');
        $r = $this->a->post($this->offre . '/versions/1/reprendre', []);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame($this->offre, $r->headers->get('Location'));
        self::assertSame($avant, $this->versions());
        $lignes = (new DepotOffres($this->jeu->base, new Portee($this->jeu->a)))->lignes($this->id);
        self::assertCount(1, $lignes);
        self::assertSame(['Peinture murale a', 12500, 'm²', 1850, $this->jeu->produit['a']], [$lignes[0]['designation'], $lignes[0]['quantite_milliemes'], $lignes[0]['unite'], $lignes[0]['prix_centimes'], $lignes[0]['produit_id']]);
        $page = $this->page($this->offre);
        self::assertStringContainsString('Version 1 reprise dans l', $page);
        self::assertStringContainsString('class="status a-verifier">Modifications à envoyer</span>', $page);

        // Renvoyée, elle fait une troisième version, au contenu de la première.
        $this->poster($this->offre . '/envoyee');
        $versions = $this->versions();
        self::assertCount(3, $versions);
        self::assertSame($versions[0]['empreinte'], $versions[2]['empreinte']);
        self::assertSame($versions[0]['total_ttc'], $versions[2]['total_ttc']);
        self::assertSame(array_slice($versions, 0, 2), $avant);
    }

    public function testAccepteeGardeLaCopieDeCeQuiEstAccepteMemeJamaisEnvoye(): void
    {
        // Le client a dit oui au téléphone : l'offre n'est jamais sortie de Dicta.
        self::assertSame(303, $this->poster($this->offre . '/reponse', ['reponse' => 'acceptee'])->getStatusCode());
        $versions = $this->versions();
        self::assertCount(1, $versions);
        self::assertSame(['acceptation', null, '25000'], [$versions[0]['sortie'], $versions[0]['envoyee_le'], (string) $versions[0]['total_ttc']]);
        $suivi = $this->page($this->offre . '/suivi');
        self::assertMatchesRegularExpression('#<li><span>Acceptée, réf\. 1, CHF[^<]*250\.00</span>#u', $suivi);
        self::assertMatchesRegularExpression('#<b>Version acceptée</b><small>Réf\. 1 · CHF[^<]*250\.00 · gardée à l&\#039;acceptation le#u', $suivi);
        // Une copie gardée à l'acceptation n'est pas un PDF téléchargé : rien à « marquer ».
        self::assertStringNotContainsString('Marquer comme envoyée', $suivi . $this->page($this->offre . '/apercu'));
        // L'offre acceptée ne reprend aucune version, et son ancienne version ne le propose pas.
        $this->a->get($this->offre . '/versions/1/apercu');
        self::assertSame(409, $this->a->post($this->offre . '/versions/1/reprendre', [])->getStatusCode());
        self::assertStringNotContainsString('Reprendre cette version', $this->page($this->offre . '/versions/1/apercu'));
        self::assertSame(200, $this->a->get($this->offre . '/versions/1/pdf')->getStatusCode());
    }

    public function testAccepteeAvecDesModificationsPasEnvoyeesGardeLOffreDuMoment(): void
    {
        $this->poster($this->offre . '/envoyee');
        $this->prix(3000);
        self::assertSame(303, $this->poster($this->offre . '/reponse', ['reponse' => 'acceptee'])->getStatusCode());
        $versions = $this->versions();
        self::assertCount(2, $versions);
        self::assertSame(['acceptation', '40540'], [$versions[1]['sortie'], (string) $versions[1]['total_ttc']]);
        self::assertMatchesRegularExpression('#<li><span>Acceptée, réf\. 1-B, CHF[^<]*405\.40</span>#u', $this->page($this->offre . '/suivi'));
        // L'acceptation retirée, la copie reste et l'offre redevient « Modifications à envoyer » : le client n'a pas ce PDF
        // (revue du 05.12, J3).
        $this->a->get($this->offre . '/suivi');
        self::assertSame(303, $this->a->post($this->offre . '/annuler/acceptee', [])->getStatusCode());
        self::assertCount(2, $this->versions());
        self::assertStringContainsString('class="status a-verifier">Modifications à envoyer</span>', $this->page($this->offre));
        self::assertStringNotContainsString('Marquer comme envoyée', $this->page($this->offre . '/apercu'));
    }

    public function testUneOffreEnvoyeeAvantCeChantierLeDit(): void
    {
        BaseDeTest::pdo()->exec("UPDATE offre SET envoyee_le = '2026-11-05 08:00:00', premier_envoi_le = '2026-11-05 08:00:00' WHERE id = {$this->id}");
        $suivi = $this->page($this->offre . '/suivi');
        self::assertStringContainsString('<b>Version envoyée</b><small>envoyée le 05.11.2026, PDF non conservé</small>', $suivi);
        self::assertStringNotContainsString('Voir le PDF</a>', (string) preg_replace('#.*id="options-avancees">#s', '', $suivi));
    }

    /** @return array<string, array{string}> */
    public static function modeles(): array
    {
        return array_combine(array_keys(Marque::MODELES), array_map(static fn (string $cle): array => [$cle], array_keys(Marque::MODELES)));
    }

    /** SPEC, point 6 : à partir de la deuxième version, le PDF dit qu'il remplace le précédent, dans chaque modèle. */
    #[DataProvider('modeles')]
    public function testLePdfDUneOffreDejaSortieEtChangeeDitQuIlRemplaceLePrecedent(string $modele): void
    {
        $c = Monde::conteneur();
        $lignes = OffreDEssai::lignes($modele === 'lettre' ? 6 : 8);
        $premier = OffreDEssai::html($c, $this->jeu->a, OffreDEssai::offre(), $lignes, new Marque($modele, '#B8470F'));
        self::assertStringNotContainsString('Mise à jour du', $premier);
        // Téléchargée sur un PC et jamais envoyée : le client n'a rien reçu, ce PDF ne remplace rien.
        $jamaisEnvoyee = OffreDEssai::html($c, $this->jeu->a, OffreDEssai::offre(['version_empreinte' => 'aaaaaaaaaaaaaaaa']), $lignes, new Marque($modele, '#B8470F'));
        self::assertStringNotContainsString('Mise à jour du', $jamaisEnvoyee);
        $suivant = OffreDEssai::html($c, $this->jeu->a, OffreDEssai::offre(['envoyee_le' => '2026-11-06 10:00:00', 'version_empreinte' => 'aaaaaaaaaaaaaaaa',
            'envoyee_empreinte' => 'aaaaaaaaaaaaaaaa']), $lignes, new Marque($modele, '#B8470F'));
        self::assertMatchesRegularExpression('#<div class="doc-maj">Mise à jour du \d\d\.\d\d\.\d{4}\. Remplace la version précédente\.</div>#', $suivant);
        self::assertSame(1, $c->documentPdf()->pages($suivant), 'la mention ne pousse pas l\'offre courante sur une deuxième page');
    }
}
