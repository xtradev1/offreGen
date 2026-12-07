<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Compte\ConditionsGenerales;
use OffreGen\Compte\EssaisSite;
use OffreGen\Donnees\DepotEssaisSite;
use OffreGen\Donnees\PorteeEquipe;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le compte gratuit sans passer par l'essai (Xavier, 2026-12-05) : la page « /compte-gratuit », le courriel et son lien,
 * la page du compte, la connexion. Et ses garde-fous : aucune énumération des comptes, limites par adresse et par
 * adresse IP, adresses jetables, jeton CSRF, aucun compte sans le clic du courriel, nettoyage des comptes jamais ouverts.
 */
final class CompteDirectTest extends TestCase
{
    private Dossiers $dossiers;
    private MockClock $horloge;

    protected function setUp(): void
    {
        new Jeu();
        $this->dossiers = new Dossiers();
        $this->horloge = new MockClock('2026-12-05 09:00:00', 'UTC');
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function visiteur(string $ip = '203.0.113.7'): Navigateur
    {
        return new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env()), $ip);
    }

    /** Comme le visiteur : la page, puis « Recevoir le lien » (le jeton CSRF vient de la page). */
    private function demander(Navigateur $n, string $courriel, string $metier = 'peintre'): Response
    {
        self::assertSame(200, $n->get('/compte-gratuit')->getStatusCode());
        return $n->post('/compte-gratuit', ['courriel' => $courriel, 'metier' => $metier]);
    }

    private static function texte(Response $r): string
    {
        return html_entity_decode((string) $r->getContent(), ENT_QUOTES | ENT_HTML5);
    }

    /** @return list<string> les courriels partis à cette adresse */
    private function courrielsPour(string $courriel): array
    {
        $liste = [];
        foreach ($this->dossiers->courriels() as $fichier) {
            $eml = (string) file_get_contents($fichier);
            if (str_contains($eml, "To: $courriel")) {
                $liste[] = $eml;
            }
        }
        return $liste;
    }

    private function lienPour(string $courriel): string
    {
        foreach ($this->courrielsPour($courriel) as $eml) {
            if (preg_match('#http://localhost:8000(/d/[A-Za-z0-9_-]{43})#', $eml, $m) === 1) {
                return $m[1];
            }
        }
        self::fail("Aucun courriel avec un lien pour $courriel.");
    }

    public function testLeParcoursEntierDuFormulaireALaConnexion(): void
    {
        $n = $this->visiteur();
        $page = $n->get('/compte-gratuit');
        self::assertSame(200, $page->getStatusCode());
        self::assertSame('no-store, private', $page->headers->get('Cache-Control'));
        $html = self::texte($page);
        self::assertStringContainsString("Vous avez 5\u{00A0}offres gratuites à dicter, sans carte bancaire.", $html);
        self::assertStringContainsString("C'est l'adresse de votre compte. Vous y recevez un lien pour créer votre mot de passe.", $html);
        self::assertStringContainsString("Dicta commence avec des prix d'exemple de votre métier.", $html);
        self::assertStringContainsString('<option value="" disabled selected>Choisissez votre métier</option>', $html);
        // Les métiers de l'essai : mêmes clés et mêmes libellés que la page de vente, rangés par activité.
        self::assertStringContainsString('<optgroup label="Bâtiment">', $html);
        self::assertStringContainsString('<option value="paysagiste">Jardinier, paysagiste</option>', $html);
        self::assertStringContainsString('<option value="prestation">Autre prestation</option>', $html);
        self::assertSame(13, substr_count($html, '<option value="') - 1);
        self::assertStringContainsString('Recevoir le lien', $html);

        $envoi = $n->post('/compte-gratuit', ['courriel' => ' Luc.Morel@Exemple.ch ', 'metier' => 'peintre']);
        self::assertSame(200, $envoi->getStatusCode(), (string) $envoi->getContent());
        $ecran = self::texte($envoi);
        self::assertStringContainsString("Votre lien est prêt\u{00A0}!", $ecran);
        self::assertStringContainsString('Il a été envoyé à <b id="envoye-courriel">luc.morel@exemple.ch</b>', $ecran);
        self::assertStringContainsString("Corriger l'adresse", $ecran);
        self::assertStringContainsString("À vous de jouer\u{00A0}!", $ecran);
        self::assertStringContainsString("Ouvrez votre courriel et cliquez sur «\u{00A0}Créer mon compte gratuit\u{00A0}».", $ecran);
        self::assertStringContainsString("Courriel introuvable\u{00A0}? Vérifiez vos indésirables.", $ecran);
        // Rien n'est préparé ni envoyé avant la fin de la réponse.
        self::assertCount(0, $this->dossiers->courriels());
        self::assertSame(0, BaseDeTest::compter('essai_site', 'artisan_id IS NOT NULL'));
        $n->c->apresReponse()->executer();

        $courriels = $this->courrielsPour('luc.morel@exemple.ch');
        self::assertCount(1, $courriels);
        self::assertStringContainsString('Créez votre compte Dicta', $courriels[0]);
        self::assertStringContainsString('Votre compte gratuit vous attend.', $courriels[0]);
        self::assertStringContainsString("Ignorez-le\u{00A0}: le compte s'ouvre seulement par ce bouton.", $courriels[0]);
        // Le compte de visiteur est prêt, avec le catalogue du métier, sans offre ni dictée.
        $visiteur = BaseDeTest::ligne('SELECT a.id, a.demo, a.metier, a.courriel_saisi, a.offres_max, a.offres_offertes FROM essai_site s JOIN artisan a ON a.id = s.artisan_id');
        self::assertSame([1, 'peintre', 'luc.morel@exemple.ch', 0, 0], [$visiteur['demo'], $visiteur['metier'], $visiteur['courriel_saisi'], $visiteur['offres_max'], $visiteur['offres_offertes']]);
        $id = (int) $visiteur['id'];
        self::assertGreaterThan(10, BaseDeTest::compter('produit', "artisan_id = $id"));
        self::assertSame(0, BaseDeTest::compter('offre', "artisan_id = $id"));
        self::assertSame(0, BaseDeTest::compter('enregistrement', "artisan_id = $id"));

        // Le bouton du courriel ouvre la page du compte : l'adresse reçue, fixe, et la phrase du métier, vraie ici.
        $lien = $this->lienPour('luc.morel@exemple.ch');
        $ailleurs = $this->visiteur('198.51.100.20');
        $compte = self::texte($ailleurs->get($lien));
        self::assertStringContainsString("Des lignes et des prix d'exemple pour votre métier, peintre, y sont déjà. Vous avez 5 offres gratuites à dicter", $compte);
        self::assertStringContainsString('value="luc.morel@exemple.ch" required readonly', $compte);
        // C'est l'écran qui fait accepter les conditions générales : le compte préparé n'a encore rien accepté.
        self::assertStringContainsString('vous acceptez les <a href="/conditions">conditions générales</a>', $compte);
        $acceptation = static fn (): array => array_values(BaseDeTest::ligne("SELECT conditions_version, conditions_acceptees_le FROM artisan WHERE id = $id"));
        self::assertSame([null, null], $acceptation());
        $creation = $ailleurs->post($lien, ['courriel' => 'tiers@exemple.ch', 'mot_de_passe' => 'un-mot-de-passe-long']);
        self::assertSame(303, $creation->getStatusCode(), (string) $creation->getContent());
        self::assertSame('/', $creation->headers->get('Location'));

        $cree = BaseDeTest::ligne("SELECT id, demo, demo_fin, offres_max, acces_en_attente, metier, compte_gratuit_le FROM artisan WHERE courriel = 'luc.morel@exemple.ch'");
        self::assertSame([$id, 0, null, 5, 0, 'peintre'], [$cree['id'], $cree['demo'], $cree['demo_fin'], $cree['offres_max'], $cree['acces_en_attente'], $cree['metier']]);
        self::assertNotNull($cree['compte_gratuit_le']);
        // La version acceptée et le moment sont gardés, comme pour le compte ouvert par le lien d'un commercial.
        self::assertSame([ConditionsGenerales::VERSION, '2026-12-05 09:00:00'], $acceptation());
        self::assertSame(0, BaseDeTest::compter('artisan', "courriel = 'tiers@exemple.ch'"), 'Le champ du formulaire ne compte pas : l\'adresse est celle qui a reçu le lien.');
        self::assertNotNull(BaseDeTest::ligne('SELECT compte_le FROM essai_site')['compte_le']);
        self::assertSame(5, $ailleurs->c->plafondEssai($id)?->restantes);
        // Le lien a servi ; le compte s'ouvre ailleurs avec son mot de passe.
        self::assertSame(410, $this->visiteur('198.51.100.21')->get($lien)->getStatusCode());
        self::assertSame(303, $this->visiteur('198.51.100.22')->connecter('luc.morel@exemple.ch', 'un-mot-de-passe-long')->getStatusCode());
        self::assertSame('/bienvenue/entreprise', $ailleurs->get('/')->headers->get('Location'));
    }

    public function testUneAdresseDejaInscriteVoitLeMemeEcranEtRecoitLaConnexion(): void
    {
        $artisans = BaseDeTest::compter('artisan');
        $neuf = $this->demander($un = $this->visiteur('203.0.113.1'), 'neuf@exemple.ch');
        $inscrite = $this->demander($deux = $this->visiteur('203.0.113.2'), 'a@exemple.ch');
        // La page ne dit rien : même code, même écran, à l'adresse et au jeton près.
        self::assertSame($neuf->getStatusCode(), $inscrite->getStatusCode());
        $sans = static fn (Response $r, string $adresse): string => (string) preg_replace('/name="_csrf" value="[^"]+"/', '', str_replace($adresse, 'ADRESSE', (string) $r->getContent()));
        self::assertSame($sans($neuf, 'neuf@exemple.ch'), $sans($inscrite, 'a@exemple.ch'));
        // Même journal, mêmes limites.
        self::assertSame(2, BaseDeTest::compter('essai_site_courriel'));

        $un->c->apresReponse()->executer();
        $deux->c->apresReponse()->executer();
        self::assertCount(1, $this->courrielsPour('neuf@exemple.ch'));
        $recu = $this->courrielsPour('a@exemple.ch');
        self::assertCount(1, $recu);
        self::assertStringContainsString('Vous avez déjà un compte Dicta', $recu[0]);
        self::assertStringContainsString('http://localhost:8000/connexion', $recu[0]);
        self::assertStringNotContainsString('/d/', $recu[0]);
        // Rien ne se prépare pour elle : ni compte de visiteur, ni lien. L'adresse neuve, elle, a les siens.
        self::assertSame($artisans + 1, BaseDeTest::compter('artisan'));
        self::assertSame(1, BaseDeTest::compter('jeton_acces', "motif = 'demo_site'"));
        self::assertSame(0, BaseDeTest::compter('essai_site', "courriel = 'a@exemple.ch' AND artisan_id IS NOT NULL"));
    }

    public function testTroisLiensParAdresseEtSixParAdresseIpEn24Heures(): void
    {
        foreach (['203.0.113.1', '203.0.113.2', '203.0.113.3'] as $ip) {
            self::assertSame(200, $this->demander($this->visiteur($ip), 'cible@exemple.ch')->getStatusCode());
        }
        $refus = $this->demander($this->visiteur('203.0.113.4'), 'Cible@exemple.ch');
        self::assertSame(429, $refus->getStatusCode());
        self::assertStringContainsString("Trop de liens demandés aujourd'hui. Revenez demain.", self::texte($refus));
        self::assertStringContainsString('value="Cible@exemple.ch"', self::texte($refus), 'Le formulaire revient rempli.');
        // Un refus ne compte pas, et ne laisse aucune ligne.
        self::assertSame(3, BaseDeTest::compter('essai_site_courriel', "courriel = 'cible@exemple.ch'"));
        self::assertSame(3, BaseDeTest::compter('essai_site', 'sans_dictee = 1'));
        // La limite est partagée avec les offres de l'essai : la page ne sert pas à remplir la boîte d'un tiers.
        $this->horloge->modify('+25 hours');
        self::assertSame(200, $this->demander($this->visiteur('203.0.113.4'), 'cible@exemple.ch')->getStatusCode());

        $meme = $this->visiteur('198.51.100.50');
        for ($i = 1; $i <= 6; $i++) {
            self::assertSame(200, $this->demander($meme, "p$i@exemple.ch")->getStatusCode(), "demande $i");
        }
        self::assertSame(429, $this->demander($meme, 'p7@exemple.ch')->getStatusCode());
        self::assertSame(200, $this->demander($this->visiteur('198.51.100.51'), 'p7@exemple.ch')->getStatusCode());
    }

    public function testUneDemandeNeCoutePasLesEnvoisDAudioDeLEssai(): void
    {
        $n = $this->visiteur('198.51.100.60');
        for ($i = 1; $i <= 6; $i++) {
            self::assertSame(200, $this->demander($n, "q$i@exemple.ch")->getStatusCode());
        }
        $ip = EssaisSite::empreinteIp('198.51.100.60', $this->horloge->now(), $n->c->cleEmpreintes());
        $envois = (new DepotEssaisSite($n->c->base()))->envois(str_repeat('0', 64), $ip, $this->horloge->now()->modify('-24 hours'));
        self::assertSame(['navigateur' => 0, 'ip' => 0, 'tous' => 0], $envois);
        // Et la fenêtre de l'essai n'y lit rien : aucun témoin ne désigne une demande.
        self::assertSame(['etat' => 'aucun'], json_decode((string) $n->get('/essai/etat')->getContent(), true));
    }

    public function testUneAdresseJetableOuUnMetierInconnuSontRefusesSansRienEcrire(): void
    {
        $n = $this->visiteur();
        foreach (['paul@yopmail.com', ' Paul@Mailinator.COM '] as $jetable) {
            $refus = $this->demander($n, $jetable);
            self::assertSame(422, $refus->getStatusCode(), $jetable);
            self::assertStringContainsString("Dicta n'accepte pas les adresses jetables. Indiquez votre adresse habituelle.", self::texte($refus));
        }
        foreach (['' => 'Indiquez votre courriel.', 'pas-une-adresse' => null] as $saisi => $message) {
            $refus = $this->demander($n, $saisi);
            self::assertSame(422, $refus->getStatusCode());
            if ($message !== null) {
                self::assertStringContainsString($message, self::texte($refus));
            }
        }
        foreach (['', 'plombier', 'peintre<script>'] as $metier) {
            $refus = $this->demander($n, 'paul@bluewin.ch', $metier);
            self::assertSame(422, $refus->getStatusCode(), $metier);
            self::assertStringContainsString('Choisissez votre métier.', self::texte($refus));
            self::assertStringContainsString('<option value="" disabled selected>', self::texte($refus));
        }
        self::assertSame(0, BaseDeTest::compter('essai_site'));
        self::assertSame(0, BaseDeTest::compter('essai_site_courriel'));
        $n->c->apresReponse()->executer();
        self::assertCount(0, $this->dossiers->courriels());
    }

    public function testSansJetonCsrfRienNePart(): void
    {
        $n = $this->visiteur();
        $n->get('/compte-gratuit');
        foreach ([$n->post('/compte-gratuit', ['courriel' => 'paul@bluewin.ch', 'metier' => 'peintre'], avecJeton: false),
            $n->post('/compte-gratuit', ['courriel' => 'paul@bluewin.ch', 'metier' => 'peintre', '_csrf' => 'invente'])] as $refus) {
            self::assertSame(403, $refus->getStatusCode());
        }
        self::assertSame(0, BaseDeTest::compter('essai_site'));
        self::assertSame(0, $n->c->apresReponse()->nombre());
    }

    public function testAucunCompteNeSOuvreSansLeClicDuCourriel(): void
    {
        $n = $this->visiteur();
        self::assertSame(200, $this->demander($n, 'paul@bluewin.ch')->getStatusCode());
        $n->c->apresReponse()->executer();
        // Le compte de visiteur n'a ni l'adresse, ni mot de passe, ni session : rien ne l'ouvre.
        self::assertSame(0, BaseDeTest::compter('artisan', "courriel = 'paul@bluewin.ch'"));
        $visiteur = BaseDeTest::ligne('SELECT a.courriel, a.mot_de_passe FROM essai_site s JOIN artisan a ON a.id = s.artisan_id');
        self::assertSame('*', $visiteur['mot_de_passe']);
        self::assertNotSame(303, $this->visiteur('198.51.100.70')->connecter('paul@bluewin.ch', 'un-mot-de-passe-long')->getStatusCode());
        self::assertNotSame(303, $this->visiteur('198.51.100.71')->connecter((string) $visiteur['courriel'], '*')->getStatusCode());
        // « Mot de passe oublié » n'ouvre rien non plus : l'adresse n'est celle d'aucun compte.
        $liens = BaseDeTest::compter('jeton_acces', "motif IN ('oubli', 'acces')");
        $oubli = $this->visiteur('198.51.100.72');
        $oubli->get('/mot-de-passe/oubli');
        $oubli->post('/mot-de-passe/oubli', ['courriel' => 'paul@bluewin.ch']);
        $oubli->c->apresReponse()->executer();
        self::assertSame($liens, BaseDeTest::compter('jeton_acces', "motif IN ('oubli', 'acces')"));
        self::assertCount(1, $this->courrielsPour('paul@bluewin.ch'), 'Seul le courriel du lien est parti.');
    }

    public function testUnCompteJamaisOuvertPartAvecLeNettoyageDeLaNuit(): void
    {
        $n = $this->visiteur();
        self::assertSame(200, $this->demander($n, 'paul@bluewin.ch')->getStatusCode());
        $n->c->apresReponse()->executer();
        $id = (int) BaseDeTest::ligne('SELECT artisan_id FROM essai_site')['artisan_id'];
        // Hors de la liste des démos de l'équipe, comme le compte de visiteur de l'essai.
        self::assertNotContains($id, array_column($n->c->depotEquipe()->artisans(new PorteeEquipe($id, true), 'demos', ''), 'id'));
        $this->horloge->modify('+29 days');
        self::assertSame(0, $n->c->suppressionDemos()->supprimer()['supprimees']);
        self::assertSame(0, $n->c->essaisSite()->purger());
        $this->horloge->modify('+2 days');
        // bin/supprimer-demos : les démos finies, puis les essais sans compte.
        self::assertSame(['supprimees' => 1, 'gratuits' => 0, 'erreurs' => 0], $n->c->suppressionDemos()->supprimer());
        self::assertSame(0, BaseDeTest::compter('artisan', "id = $id"));
        self::assertSame(0, BaseDeTest::compter('produit', "artisan_id = $id"));
        self::assertSame(1, $n->c->essaisSite()->purger());
        self::assertSame(0, BaseDeTest::compter('essai_site'));
        self::assertSame(0, BaseDeTest::compter('essai_site_courriel'), "L'adresse ne reste nulle part.");
        // Le lien parti ne vaut plus rien.
        self::assertSame(410, $n->get($this->lienPour('paul@bluewin.ch'))->getStatusCode());
    }

    public function testCorrigerLAdresseRendLeFormulaireRempliSansRienEnvoyer(): void
    {
        $n = $this->visiteur();
        $envoi = $this->demander($n, 'pual@bluewin.ch', 'paysagiste');
        self::assertStringContainsString('name="corriger" value="1"', (string) $envoi->getContent());
        $n->c->apresReponse()->executer();
        $retour = $n->post('/compte-gratuit', ['courriel' => 'pual@bluewin.ch', 'metier' => 'paysagiste', 'corriger' => '1']);
        self::assertSame(200, $retour->getStatusCode());
        $html = self::texte($retour);
        self::assertStringContainsString('value="pual@bluewin.ch"', $html);
        self::assertStringContainsString('<option value="paysagiste" selected>Jardinier, paysagiste</option>', $html);
        self::assertStringContainsString('<option value="" disabled>', $html);
        self::assertSame(1, BaseDeTest::compter('essai_site_courriel'));
        self::assertSame(0, $n->c->apresReponse()->nombre());
        self::assertSame(200, $n->post('/compte-gratuit', ['courriel' => 'paul@bluewin.ch', 'metier' => 'paysagiste'])->getStatusCode());
        $n->c->apresReponse()->executer();
        self::assertCount(1, $this->courrielsPour('paul@bluewin.ch'));
        // La page du compte nomme le métier tel que le catalogue le connaît.
        self::assertStringContainsString("pour votre métier, paysagiste, y sont déjà", self::texte($n->get($this->lienPour('paul@bluewin.ch'))));
    }

    public function testLesDeuxEntrees(): void
    {
        $n = $this->visiteur();
        $connexion = self::texte($n->get('/connexion'));
        self::assertStringContainsString("<p class=\"vers-compte\">Pas encore de compte\u{00A0}? <a href=\"/compte-gratuit\">Créer mon compte gratuit</a></p>", $connexion);
        // La fenêtre de l'essai, étape « Dicter » : le bouton sous « Recommencer » (variante B).
        $vente = self::texte($n->get('/decouvrir'));
        self::assertSame(1, preg_match('#id="rec-encore">Recommencer</button>(.*?)</div>#s', $vente, $m));
        self::assertStringContainsString('<a class="rec-passer" id="rec-passer" href="/compte-gratuit">Passer la dictée et créer mon compte</a>', $m[1] ?? '');
        // Un artisan connecté n'a rien à y faire.
        $a = $this->visiteur('198.51.100.80');
        self::assertSame(303, $a->connecter('a@exemple.ch')->getStatusCode());
        self::assertSame('/', $a->get('/compte-gratuit')->headers->get('Location'));
    }
}
