<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Les gestes du suivi d'une offre (docs/plans/2026-11-28_relance-offres/PLAN.md, lot 3), par les routes, comme les
 * envoie l'écran. Horloge : samedi 7 novembre 2026, 10 h (UTC).
 */
final class SuiviOffreGestesTest extends TestCase
{
    private Jeu $jeu;
    private MockClock $horloge;
    private Navigateur $a;
    private string $offre;
    private int $id;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->horloge = new MockClock('2026-11-07 10:00:00', 'UTC');
        $this->a = new Navigateur(Monde::conteneur($this->horloge));
        $this->a->connecter('a@exemple.ch');
        $this->id = $this->jeu->offre['a'];
        $this->offre = '/offres/' . $this->id;
        BaseDeTest::pdo()->exec("UPDATE offre SET client_id = {$this->jeu->client['a']} WHERE id = {$this->id}");
    }

    private function page(string $chemin): string
    {
        $r = $this->a->get($chemin);
        self::assertSame(200, $r->getStatusCode(), $chemin);
        return html_entity_decode((string) $r->getContent(), ENT_QUOTES);
    }

    /** @param array<string, string> $champs */
    private function geste(string $suite, array $champs = [], int $code = 303): void
    {
        $this->page($this->offre);
        self::assertSame($code, $this->a->post($this->offre . $suite, $champs)->getStatusCode(), $suite);
    }

    /** @return array<string, mixed> */
    private function enBase(): array
    {
        return BaseDeTest::ligne("SELECT envoyee_le, premier_envoi_le, acceptee_le, acceptee_apres_relance, refusee_le, refus_motif, classee_le, rappel_reporte_au, relances_depuis_envoi, derniere_relance_le, modifiee_le FROM offre WHERE id = {$this->id}");
    }

    private function envoyer(): void
    {
        $this->page($this->offre . '/apercu');
        self::assertSame(303, $this->a->post($this->offre . '/envoyee', [])->getStatusCode());
    }

    public function testLEnvoiEstNoteAvecPasEnvoyee(): void
    {
        $this->envoyer();
        $o = $this->enBase();
        self::assertSame(['2026-11-07 10:00:00', '2026-11-07 10:00:00'], [$o['envoyee_le'], $o['premier_envoi_le']]);
        $page = $this->page($this->offre);
        self::assertStringContainsString('Envoi noté. Sans réponse, Dicta vous la rappelle dans 7 jours.', $page);
        self::assertStringContainsString('action="' . $this->offre . '/annuler/envoi"', $page);
        self::assertStringContainsString('>Pas envoyée</button>', $page);
        // Les onglets « Offre | Suivi ».
        self::assertStringContainsString('<nav class="onglets-offre"', $page);
        self::assertStringContainsString('href="' . $this->offre . '/suivi" data-onglet="suivi">Suivi', $page);
    }

    /**
     * Les onglets sont là avant l'envoi aussi (Xavier, 2026-12-01 : « je vois pas l'onglet Suivi ») ; « Suivi » dit que
     * le suivi commence à l'envoi et y mène.
     */
    public function testUneOffreJamaisEnvoyeeALesOngletsEtMeneALEnvoi(): void
    {
        $page = $this->page($this->offre);
        self::assertStringContainsString('<nav class="onglets-offre"', $page);
        $suivi = $this->page($this->offre . '/suivi');
        self::assertStringContainsString('Le suivi commence quand le PDF sort de Dicta', $suivi);
        // Le bouton du bas mène à l'envoi ; le panneau n'en ajoute pas un second.
        self::assertSame(1, substr_count($suivi, 'class="btn primary grand"'));
        self::assertStringNotContainsString('Renvoyer l\'offre', $suivi);
        self::assertStringNotContainsString('Réactualiser', $suivi);
    }

    /**
     * Une seule page, deux panneaux (Xavier, 2026-12-01 : « ça doit vraiment être switch ») : /offres/N ouvre « Offre »,
     * /offres/N/suivi ouvre « Suivi » ; l'autre panneau est dans la page, caché.
     */
    public function testLesDeuxPanneauxSontDansLaMemePage(): void
    {
        $this->envoyer();
        $offre = $this->page($this->offre);
        self::assertStringContainsString('<div id="panneau-offre" data-panneau="offre">', $offre);
        self::assertStringContainsString('<section class="suivi" id="suivi-offre" data-panneau="suivi" hidden>', $offre);
        self::assertStringContainsString('<a href="' . $this->offre . '" data-onglet="offre" aria-current="page">Offre</a>', $offre);

        $suivi = $this->page($this->offre . '/suivi');
        self::assertStringContainsString('<div id="panneau-offre" data-panneau="offre" hidden>', $suivi);
        self::assertStringContainsString('<section class="suivi" id="suivi-offre" data-panneau="suivi">', $suivi);
        self::assertStringContainsString('data-onglet="suivi" aria-current="page"', $suivi);
        self::assertStringContainsString('<main class="screen en-suivi"', $suivi);
        // Les lignes de l'offre y sont aussi : le changement d'onglet ne demande rien au serveur.
        self::assertStringContainsString('id="lignes"', $suivi);
        self::assertStringContainsString('>Voir l\'offre</a>', $suivi);
    }

    /**
     * Retour de Xavier (2026-12-06) : arrivé par le suivi, l'onglet Offre, + Ligne, puis Terminé ouvrait l'offre entière
     * dans la fenêtre. L'onglet change l'adresse sans recharger ; la fenêtre la lisait une fois, au chargement. Elle la
     * lit au moment du geste. Le parcours cliqué : docs/plans/2026-12-05_audit-ux/banc/termine.js.
     */
    public function testLaFenetreLitLAdresseAuMomentDuGeste(): void
    {
        $app = (string) file_get_contents(dirname(__DIR__, 2) . '/public/js/app.js');
        $fenetre = substr($app, (int) strpos($app, 'function fichesEnFenetre()'));
        $fenetre = substr($fenetre, 0, (int) strpos($fenetre, "\n}\n"));
        self::assertStringContainsString('const ici = () => window.location.pathname;', $fenetre);
        self::assertStringContainsString('if (u.pathname === ici()) fermer();', $fenetre);
        self::assertDoesNotMatchRegularExpression('/\bici\b(?!\(\))(?! =)/', preg_replace('#//[^\n]*#', '', $fenetre) ?? '');
    }

    /** « Je ne l'ai pas envoyée » depuis le panneau « Suivi » y reste ; « Pas envoyée » du message mène à l'offre. */
    public function testPasEnvoyeeDepuisLeSuiviResteDansLeSuivi(): void
    {
        $this->envoyer();
        $this->page($this->offre . '/suivi');
        $r = $this->a->post($this->offre . '/annuler/envoi', ['retour' => 'suivi']);
        self::assertSame($this->offre . '/suivi', $r->headers->get('Location'));
        self::assertNull($this->enBase()['envoyee_le']);
        $this->envoyer();
        $this->page($this->offre);
        self::assertSame($this->offre, $this->a->post($this->offre . '/annuler/envoi', [])->headers->get('Location'));
    }

    public function testPasEnvoyeeRendLEtatDAvant(): void
    {
        $this->envoyer();
        $this->geste('/annuler/envoi');
        self::assertNull($this->enBase()['envoyee_le']);
        self::assertNull($this->enBase()['premier_envoi_le']);
        // Renvoyée, relancée : « Pas envoyée » ne retire plus rien.
        $this->envoyer();
        $this->geste('/relances', ['canal' => 'message']);
        $this->geste('/annuler/envoi', [], 409);
        self::assertSame('2026-11-07 10:00:00', $this->enBase()['envoyee_le']);
    }

    public function testUnRenvoiRetireNeRemetQueLEnvoiPrecedent(): void
    {
        $this->envoyer();
        $this->horloge->modify('+2 days');
        $this->envoyer();
        $this->geste('/annuler/envoi');
        self::assertSame(['2026-11-07 10:00:00', '2026-11-07 10:00:00'], [$this->enBase()['envoyee_le'], $this->enBase()['premier_envoi_le']]);
    }

    public function testLeCalendrierEtLesDeuxRelances(): void
    {
        $this->envoyer();
        self::assertStringContainsString('Envoyée le 07.11.2026. Dicta vous la rappelle le 14.11.2026.', $this->page($this->offre . '/suivi'));
        $this->horloge->modify('+7 days');
        $suivi = $this->page($this->offre . '/suivi');
        self::assertStringContainsString('À relancer', $suivi);
        self::assertStringContainsString('class="point rouge"', $suivi);
        // La fenêtre de relance : le premier message, le numéro absent (le client n'en a pas).
        $fenetre = $this->page($this->offre . '/relancer');
        self::assertStringContainsString('Bonjour, le 7 novembre, je vous ai envoyé mon offre', $fenetre);
        self::assertStringNotContainsString('href="tel:', $fenetre);
        $this->geste('/relances', ['canal' => 'message']);
        self::assertSame([1, '2026-11-14 10:00:00'], [(int) $this->enBase()['relances_depuis_envoi'], $this->enBase()['derniere_relance_le']]);
        self::assertStringContainsString('Relance notée. Dicta vous la rappelle dans 7 jours.', $this->page($this->offre . '/suivi'));
        $this->horloge->modify('+7 days');
        self::assertStringContainsString('Bonjour, je vous recontacte au sujet de mon offre', $this->page($this->offre . '/relancer'));
        $this->geste('/relances', ['canal' => 'telephone']);
        // La deuxième relance : plus de rappel, le classement annoncé (fin de validité le 07.12, classée le 21.12).
        self::assertStringContainsString('Relance notée. Sans réponse, l\'offre sera classée le 21.12.2026.', $this->page($this->offre . '/suivi'));
        $this->horloge->modify('+10 days');
        self::assertStringNotContainsString('À relancer', $this->page($this->offre . '/suivi'));
    }

    public function testLeNumeroDuClientEtLeResultatDeLAppel(): void
    {
        BaseDeTest::pdo()->exec("UPDATE client SET telephone = '079 123 45 67' WHERE id = {$this->jeu->client['a']}");
        $this->envoyer();
        $fenetre = $this->page($this->offre . '/relancer');
        self::assertStringContainsString('href="tel:0791234567"', $fenetre);
        self::assertStringContainsString('Appeler le 079 123 45 67', $fenetre);
        $appel = $this->page($this->offre . '/appel');
        foreach (['Offre acceptée', 'Offre refusée', 'Décision plus tard', 'Pas eu au téléphone'] as $choix) {
            self::assertStringContainsString($choix, $appel);
        }
        // Pas eu au téléphone : aucune relance comptée, rappel le lendemain.
        $this->geste('/rappel', ['appel' => '1']);
        self::assertSame([0, '2026-11-08'], [(int) $this->enBase()['relances_depuis_envoi'], $this->enBase()['rappel_reporte_au']]);
        $this->geste('/rappel', []);
        self::assertSame('2026-11-10', $this->enBase()['rappel_reporte_au']);
    }

    public function testAccepterApresUneRelanceEtAnnuler(): void
    {
        $this->envoyer();
        $this->geste('/relances', ['canal' => 'message']);
        $this->geste('/reponse', ['reponse' => 'acceptee']);
        self::assertSame(['2026-11-07 10:00:00', 1], [$this->enBase()['acceptee_le'], (int) $this->enBase()['acceptee_apres_relance']]);
        $suivi = $this->page($this->offre . '/suivi');
        self::assertStringContainsString('Acceptée le 07.11.2026.', $suivi);
        self::assertStringContainsString('action="' . $this->offre . '/annuler/acceptee"', $suivi);
        $this->geste('/annuler/acceptee');
        self::assertSame([null, 0], [$this->enBase()['acceptee_le'], (int) $this->enBase()['acceptee_apres_relance']]);
    }

    public function testRefuserAvecUnMotifPuisRemettreEnAttente(): void
    {
        $this->envoyer();
        self::assertStringContainsString('Trop cher', $this->page($this->offre . '/refus'));
        $this->geste('/reponse', ['reponse' => 'refusee', 'motif' => 'prix']);
        self::assertSame(['2026-11-07 10:00:00', 'prix'], [$this->enBase()['refusee_le'], $this->enBase()['refus_motif']]);
        self::assertStringContainsString("Refusée le 07.11.2026\u{00A0}: trop cher.", $this->page($this->offre . '/suivi'));
        $this->geste('/reponse', ['reponse' => 'attente']);
        self::assertNull($this->enBase()['refusee_le']);
        // Un motif inconnu n'est pas gardé.
        $this->geste('/reponse', ['reponse' => 'refusee', 'motif' => 'nimporte']);
        self::assertNull($this->enBase()['refus_motif']);
    }

    /**
     * Plus de « Réactualiser l'offre » (Xavier, 2026-12-01, S1 : « cela doit se faire quand il y a un changement dans
     * l'offre et là il suffit de changer ») : une offre classée qu'on modifie prend la date du jour sur son PDF ; renvoyée,
     * elle se rouvre.
     */
    public function testUneOffreClasseeModifieePuisRenvoyeeSeRouvre(): void
    {
        $this->envoyer();
        $this->geste('/reponse', ['reponse' => 'classee']);
        self::assertSame('2026-11-07 10:00:00', $this->enBase()['classee_le']);
        $this->horloge->modify('+3 days');
        $this->page($this->offre . '/modifier');
        self::assertSame(303, $this->a->post($this->offre . '/modifier', ['titre' => 'Façade, deuxième version'])->getStatusCode());
        self::assertSame('2026-11-10 10:00:00', $this->enBase()['modifiee_le']);
        // Le PDF porte la date du changement : valable jusqu'au 10.12.2026 (30 jours).
        self::assertStringContainsString('10.12.2026', $this->page($this->offre . '/document'));
        $this->envoyer();
        self::assertNull($this->enBase()['classee_le']);
        self::assertStringContainsString('Envoyée le 10.11.2026.', $this->page($this->offre . '/suivi'));
        self::assertSame(404, $this->a->post($this->offre . '/reactualiser', [])->getStatusCode());
    }

    /** Le panneau « Suivi » d'une offre, de son ouverture à sa fermeture. */
    private function panneau(): string
    {
        $page = $this->page($this->offre . '/suivi');
        $debut = strpos($page, '<section class="suivi" id="suivi-offre"');
        self::assertNotFalse($debut);
        return substr($page, $debut, (int) strpos($page, '</section>', $debut) - $debut);
    }

    /** @return list<string> le texte des boutons du panneau, dans l'ordre */
    private static function boutons(string $panneau): array
    {
        preg_match_all('#class="btn grand[^"]*"[^>]*>([^<]+)</#', $panneau, $m);
        return $m[1];
    }

    /**
     * Des boutons de même taille, l'un sous l'autre (Xavier, 2026-12-01, S1 A et S3 B) : les liens « Classer sans
     * réponse » et « Je ne l'ai pas envoyée » deviennent des boutons ; « Voir l'offre » ouvre le PDF (S2 B).
     */
    public function testLesGestesDuSuiviSontTousDesBoutonsDeMemeTaille(): void
    {
        $this->envoyer();
        $panneau = $this->panneau();
        self::assertSame(['Relancer', 'Acceptée', 'Refusée', 'Renvoyer l\'offre', 'Voir l\'offre', 'Classer sans réponse', 'Je ne l\'ai pas envoyée'], self::boutons($panneau));
        self::assertStringNotContainsString('class="lien"', $panneau);
        self::assertStringNotContainsString('Réactualiser', $panneau);
        self::assertStringContainsString('<a class="btn grand" href="' . $this->offre . '/apercu?depuis=suivi">Voir l\'offre</a>', $panneau);
        // « Renvoyer l'offre » confie le PDF au partage du téléphone (suivi-offres.js), puis note le renvoi.
        self::assertMatchesRegularExpression('#<form method="post" action="' . $this->offre . '/envoyee" data-partager-envoi data-pdf="' . $this->offre . '/pdf" data-fichier="Offre-\d+\.pdf" data-titre="[^"]+" data-apercu="' . $this->offre . '/apercu\?depuis=suivi">#', $panneau);
        // Relancée : « Je ne l'ai pas envoyée » s'en va.
        $this->geste('/relances', ['canal' => 'message']);
        self::assertNotContains('Je ne l\'ai pas envoyée', self::boutons($this->panneau()));
        $this->geste('/reponse', ['reponse' => 'acceptee']);
        self::assertSame(['Voir l\'offre', 'Renvoyer l\'offre', 'Remettre en attente'], self::boutons($this->panneau()));
    }

    /** « Voir l'offre » depuis le suivi : la flèche du PDF ramène au suivi ; depuis l'offre, à l'offre. */
    public function testLePdfOuvertDepuisLeSuiviYRamene(): void
    {
        $this->envoyer();
        self::assertStringContainsString('<a class="back" href="' . $this->offre . '/suivi">Suivi</a>', $this->page($this->offre . '/apercu?depuis=suivi'));
        self::assertStringContainsString('<a class="back" href="' . $this->offre . '">Offre</a>', $this->page($this->offre . '/apercu'));
    }

    /** Renvoyée depuis le suivi, elle y reste ; le message dit renvoi, et qu'une offre acceptée le reste. */
    public function testRenvoyerDepuisLeSuivi(): void
    {
        $this->envoyer();
        $this->horloge->modify('+2 days');
        $this->page($this->offre . '/suivi');
        $r = $this->a->post($this->offre . '/envoyee', ['retour' => 'suivi']);
        self::assertSame($this->offre . '/suivi', $r->headers->get('Location'));
        self::assertSame('2026-11-09 10:00:00', $this->enBase()['envoyee_le']);
        self::assertStringContainsString('Renvoi noté. Sans réponse, Dicta vous la rappelle dans 7 jours.', $this->page($this->offre . '/suivi'));
        $this->geste('/reponse', ['reponse' => 'acceptee']);
        $this->page($this->offre . '/suivi');
        $this->a->post($this->offre . '/envoyee', ['retour' => 'suivi']);
        self::assertStringContainsString('Renvoi noté, l\'offre reste acceptée.', $this->page($this->offre . '/suivi'));
        self::assertNotNull($this->enBase()['acceptee_le']);
    }

    public function testUneReponseInconnueOuUneRelanceAvantLEnvoiSontRefusees(): void
    {
        $this->geste('/relances', ['canal' => 'message'], 409);
        $this->envoyer();
        $this->geste('/reponse', ['reponse' => 'peut-etre'], 409);
        self::assertSame(1, BaseDeTest::compter('offre_evenement', "offre_id = {$this->id}"));
    }

    public function testFacturerUneOffreEnAttenteDemandeDAbordDeLAccepter(): void
    {
        $this->envoyer();
        self::assertStringContainsString('href="' . $this->offre . '/facturer/accepter" data-en-feuille', $this->page($this->offre . '/suivi'));
        $fenetre = $this->page($this->offre . '/facturer/accepter');
        self::assertStringContainsString("Cette offre n'est pas encore acceptée", $fenetre);
        self::assertStringContainsString('href="' . $this->offre . '/facturer">Accepter et facturer</a>', $fenetre);
        $this->page($this->offre . '/facturer');
        self::assertSame(303, $this->a->post($this->offre . '/facturer', ['genre' => 'finale', 'numero' => '2026-050', 'date' => '2026-11-07', 'echeance' => '2026-12-07', 'suite' => 'creer'])->getStatusCode());
        self::assertSame('2026-11-07 10:00:00', $this->enBase()['acceptee_le']);
        // Acceptée : « Facturer » va droit à la facture.
        self::assertSame(303, $this->a->get($this->offre . '/facturer/accepter')->getStatusCode());
    }

    public function testLHistoriqueMontreLesGestesNonAnnules(): void
    {
        $this->envoyer();
        $this->geste('/relances', ['canal' => 'message']);
        $this->geste('/reponse', ['reponse' => 'acceptee']);
        $this->geste('/annuler/acceptee');
        $suivi = $this->page($this->offre . '/suivi');
        self::assertStringContainsString('<li><span>Relancée par message</span><time>07.11.2026</time></li><li><span>Envoyée</span>', $suivi);
        self::assertStringNotContainsString('<span>Acceptée</span>', $suivi);
    }
}
