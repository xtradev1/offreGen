<?php

declare(strict_types=1);

namespace OffreGen\Tests\Compte;

use OffreGen\Audio\Uuid;
use OffreGen\Donnees\DepotAbonnements;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotRappelsGratuits;
use OffreGen\Donnees\Portee;
use OffreGen\Offre\LigneExtraite;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Les rappels de fin d'offres gratuites (docs/plans/2026-12-06_parcours-achat/SPEC.md, D) : à la 4e offre, à la 5e,
 * deux jours puis sept jours après la réception de la 5e dictée. Chacun une fois par compte, jamais pour un compte
 * abonné, sans mot de passe, coupé dans ses réglages, ni pour une démo, un compte sans plafond ou l'équipe.
 *
 * Le jeu donne à A et à B une dictée et son offre (une ligne de 231.25, le 7 novembre, sans durée). Ici, sans TVA ni
 * arrondi : le total de A au plafond vaut 231.25 + 4 x 3292.25 = 13 400.25, ses minutes 4 x 10,5 = 42.
 */
final class RappelsGratuitsTest extends TestCase
{
    private const NB = "\u{00A0}";
    private const IBAN = 'CH9300762011623852957';
    private const SIGNATURE = 'Xavier Freléchoz, XtraDev, Delémont';
    private const PIED = 'Pour ne plus recevoir ce courriel' . self::NB . ': Réglages, puis Courriels.';

    private Jeu $jeu;
    private Dossiers $dossiers;
    private MockClock $horloge;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
        $this->horloge = new MockClock('2026-11-30 10:00:00', 'UTC');
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 5, tva_pour_dix_mille = 0, arrondi_cinq_centimes = 0 WHERE id IN ({$this->jeu->a}, {$this->jeu->b})");
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private static function utc(string $quand): \DateTimeImmutable
    {
        return new \DateTimeImmutable($quand, new \DateTimeZone('UTC'));
    }

    /** Une dictée reçue ; son offre d'une ligne, prête à $prete (null : pas encore prête). Rend l'enregistrement. */
    private function dicter(int $artisan, string $recue, ?string $prete, int $centimes = 329225, int $dureeMs = 630000): int
    {
        $id = (new DepotEnregistrements($this->jeu->base, new Portee($artisan)))
            ->creer(Uuid::v4(), 'dictee.m4a', 'audio/mp4', 1000, 'x.m4a', self::utc($recue), dureeMs: $dureeMs);
        if ($prete !== null) {
            $this->offre($artisan, $id, $prete, $centimes);
        }
        return $id;
    }

    private function offre(int $artisan, int $enregistrement, string $prete, int $centimes = 329225): void
    {
        (new DepotOffres($this->jeu->base, new Portee($artisan)))->creerDepuisEnregistrement(
            $enregistrement, 'Offre dictée', [new LigneExtraite('Travaux', 1000, 'forfait', $centimes, false, null)], self::utc($prete));
    }

    /** Les quatre dictées qui manquent à A pour son plafond, la dernière reçue et prête à $cinquieme. */
    private function auPlafond(int $artisan, string $cinquieme, int $centimes = 329225, int $dureeMs = 630000): void
    {
        $derniere = self::utc($cinquieme);
        foreach (['-3 days', '-2 days', '-1 day', '+0 seconds'] as $ecart) {
            $quand = $derniere->modify($ecart)->format('Y-m-d H:i:s');
            $this->dicter($artisan, $quand, $quand, $centimes, $dureeMs);
        }
    }

    /**
     * Un passage du cron à cette heure-là : le nombre de courriels envoyés.
     *
     * @param array<string, string> $vente les réglages VENTE_* ; [] : vente fermée
     */
    private function passage(string $quand, array $vente = FactureAbonnementTest::VENTE): int
    {
        $this->horloge->modify($quand);
        return Monde::conteneur($this->horloge, $this->dossiers->env() + ['APP_URL' => 'https://exemple.test'] + $vente)->rappelsGratuits()->envoyer();
    }

    /** @return list<array{a: string, objet: string, texte: string, html: string}> les courriels écrits, dans l'ordre */
    private function courriels(): array
    {
        $fichiers = $this->dossiers->courriels();
        sort($fichiers);
        $liste = [];
        foreach ($fichiers as $f) {
            $c = (string) file_get_contents($f);
            self::assertSame(1, preg_match('/^To: (.+)\r\n/m', $c, $a));
            self::assertSame(1, preg_match('/^Subject: =\?UTF-8\?B\?([^?]*)\?=\r\n/m', $c, $s));
            self::assertSame(1, preg_match('#text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n(.*?)\r\n--=_dicta#s', $c, $t));
            self::assertSame(1, preg_match('#text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n(.*?)\r\n--=_dicta#s', $c, $h));
            $liste[] = ['a' => $a[1] ?? '', 'objet' => (string) base64_decode($s[1] ?? '', true), 'texte' => $t[1] ?? '', 'html' => $h[1] ?? ''];
        }
        return $liste;
    }

    /** Le texte entier d'un rappel, tel que la version texte du courriel le donne. */
    private static function attendu(string $titre, string $texte, string $lien): string
    {
        $titre = preg_match('/[.!?]$/u', $titre) === 1 ? $titre : $titre . '.';
        return implode("\r\n\r\n", ['Bonjour,', $titre, $texte . "\r\n" . $lien, self::PIED, self::SIGNATURE . "\r\nDicta"]);
    }

    /** @return array<string, string|null> les quatre dates de rappel du compte */
    private function notes(int $artisan): array
    {
        /** @var array<string, string|null> */
        return BaseDeTest::ligne("SELECT rappel_gratuit_4_le AS r4, rappel_gratuit_5_le AS r5, rappel_gratuit_j2_le AS j2, rappel_gratuit_j7_le AS j7 FROM artisan WHERE id = $artisan");
    }

    public function testQuatreRappelsChacunUneFoisAuBonMomentTextesExacts(): void
    {
        $a = $this->jeu->a;
        // Trois dictées sur cinq : rien.
        $this->dicter($a, '2026-11-30 08:00:00', '2026-11-30 08:01:00');
        $this->dicter($a, '2026-11-30 08:10:00', '2026-11-30 08:11:00');
        self::assertSame(0, $this->passage('2026-11-30 10:00:00'));
        // La 4e dictée reçue, son offre pas encore prête : rien.
        $quatrieme = $this->dicter($a, '2026-12-01 09:00:00', null);
        self::assertSame(0, $this->passage('2026-12-01 09:00:30'));
        // Son offre prête : le rappel de la 4e offre, une seule fois.
        $this->offre($a, $quatrieme, '2026-12-01 09:01:00');
        self::assertSame(1, $this->passage('2026-12-01 09:10:00'));
        self::assertSame(0, $this->passage('2026-12-01 09:20:00'));
        // La 5e reçue, pas prête : rien. Prête : le rappel de la 5e offre, une seule fois.
        $cinquieme = $this->dicter($a, '2026-12-02 10:00:00', null);
        self::assertSame(0, $this->passage('2026-12-02 10:00:30'));
        $this->offre($a, $cinquieme, '2026-12-02 10:01:00');
        self::assertSame(1, $this->passage('2026-12-02 10:10:00'));
        self::assertSame(0, $this->passage('2026-12-02 10:20:00'));
        // Deux jours après la réception de la 5e dictée, pas avant.
        self::assertSame(0, $this->passage('2026-12-04 09:59:00'));
        self::assertSame(1, $this->passage('2026-12-04 10:00:00'));
        self::assertSame(0, $this->passage('2026-12-04 10:10:00'));
        // Sept jours après, pas avant ; puis plus jamais rien.
        self::assertSame(0, $this->passage('2026-12-09 09:59:00'));
        self::assertSame(1, $this->passage('2026-12-09 10:00:00'));
        self::assertSame(0, $this->passage('2026-12-09 10:10:00'));
        self::assertSame(0, $this->passage('2027-02-01 10:00:00'));

        $courriels = $this->courriels();
        self::assertSame(array_fill(0, 4, 'a@exemple.ch'), array_column($courriels, 'a'));
        $solo = 'Solo, CHF' . self::NB . '39 par mois, sans engagement';
        $formules = 'https://exemple.test/formules';
        $abonner = 'https://exemple.test/abonnement/nouveau';
        $attendus = [
            ['Il vous reste 1 offre gratuite',
                "Vous avez dicté 4 offres. La cinquième est encore gratuite. Ensuite, la dictée passe par un abonnement" . self::NB . ": $solo.",
                'Voir les formules', $formules],
            ['Vos 5 offres gratuites sont faites',
                'Elles restent dans votre compte' . self::NB . ': vous pouvez les corriger et les envoyer. Pour dicter la suivante, choisissez votre formule. Solo coûte CHF' . self::NB . '39 par mois, sans engagement.',
                "S'abonner à Solo", $abonner],
            ['CHF' . self::NB . '13’400 chiffrés en 42 minutes',
                "C'est ce que vos 5 offres gratuites ont donné. Pour dicter la suivante" . self::NB . ": $solo. Si Dicta ne vous convient pas dans les 30 jours, je vous rembourse.",
                "S'abonner à Solo", $abonner],
            ['Et votre prochaine offre' . self::NB . '?',
                "Vos 5 offres sont toujours dans votre compte. C'est mon dernier message à ce sujet. Pour dicter la suivante" . self::NB . ": $solo, satisfait ou remboursé 30 jours.",
                "S'abonner à Solo", $abonner],
        ];
        foreach ($attendus as $i => [$objet, $texte, $bouton, $lien]) {
            self::assertSame($objet, $courriels[$i]['objet'], "objet $i");
            self::assertSame(self::attendu($objet, $texte, $lien), $courriels[$i]['texte'], "texte $i");
            self::assertStringContainsString('href="' . $lien . '"', $courriels[$i]['html']);
            self::assertStringContainsString('>' . htmlspecialchars($bouton, ENT_QUOTES) . '</a>', $courriels[$i]['html']);
        }
        self::assertNotContains(null, $this->notes($a));
    }

    /**
     * Revue du 6 décembre, correction 4 : sans les réglages VENTE_*, les boutons mèneraient à une fenêtre qui propose un
     * appel. Aucun rappel ne part ni n'est noté ; la vente ouverte, le dernier rappel dû part.
     */
    public function testVenteFermeeAucunRappelNeParNiNEstNote(): void
    {
        $this->auPlafond($this->jeu->a, '2026-12-01 10:00:00');
        self::assertSame(0, $this->passage('2026-12-01 10:10:00', []));
        self::assertSame(0, $this->passage('2026-12-03 10:10:00', []));
        self::assertSame([], $this->courriels());
        $notes = BaseDeTest::ligne("SELECT rappel_gratuit_4_le, rappel_gratuit_5_le, rappel_gratuit_j2_le, rappel_gratuit_j7_le FROM artisan WHERE id = {$this->jeu->a}");
        self::assertSame([null, null, null, null], array_values($notes));
        self::assertSame(1, $this->passage('2026-12-03 10:20:00'));
        self::assertSame(['CHF' . self::NB . '13’400 chiffrés en 42 minutes'], array_column($this->courriels(), 'objet'));
    }

    public function testUnAbonnementArreteLesRappelsUneAnnulationSansPaiementLesRend(): void
    {
        $a = $this->jeu->a;
        $this->dicter($a, '2026-11-30 08:00:00', '2026-11-30 08:01:00');
        $this->dicter($a, '2026-11-30 08:10:00', '2026-11-30 08:11:00');
        $this->dicter($a, '2026-12-01 09:00:00', '2026-12-01 09:01:00');
        $abonnement = (new DepotAbonnements($this->jeu->base, new Portee($a)))->ouvrir('solo', 'mois', self::utc('2026-12-01 09:05:00'), self::IBAN);
        // En attente de paiement : rien, ni à la 4e offre, ni à la 5e, ni après.
        self::assertSame(0, $this->passage('2026-12-01 09:10:00'));
        $this->dicter($a, '2026-12-02 10:00:00', '2026-12-02 10:01:00');
        foreach (['2026-12-02 10:10:00', '2026-12-04 10:00:00'] as $quand) {
            self::assertSame(0, $this->passage($quand), $quand);
        }
        // Payé : rien.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'paye', paye_le = '2026-12-03 08:00:00' WHERE id = {$abonnement['id']}");
        self::assertSame(0, $this->passage('2026-12-09 10:00:00'));
        self::assertSame([], $this->courriels());
        self::assertSame(['r4' => null, 'r5' => null, 'j2' => null, 'j7' => null], $this->notes($a));
        // Payé puis annulé (remboursé par l'administration) : le compte a payé une fois, la garantie est prise ; rien.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'annule', annule_le = '2026-12-09 10:05:00' WHERE id = {$abonnement['id']}");
        self::assertSame(0, $this->passage('2026-12-09 10:06:00'));
        // Annulé sans paiement : le compte redevient un compte gratuit sans abonnement, le rappel dû part.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET paye_le = NULL WHERE id = {$abonnement['id']}");
        self::assertSame(1, $this->passage('2026-12-09 10:10:00'));
        self::assertSame(['Et votre prochaine offre' . self::NB . '?'], array_column($this->courriels(), 'objet'));
    }

    public function testLInterrupteurCoupeArreteLesRappelsSansLesNoter(): void
    {
        $a = $this->jeu->a;
        BaseDeTest::pdo()->exec("UPDATE artisan SET courriel_rappels_gratuits = 0 WHERE id = $a");
        $this->auPlafond($a, '2026-12-01 10:00:00');
        foreach (['2026-12-01 10:10:00', '2026-12-03 10:00:00', '2026-12-08 10:00:00'] as $quand) {
            self::assertSame(0, $this->passage($quand), $quand);
        }
        self::assertSame([], $this->courriels());
        self::assertSame(['r4' => null, 'r5' => null, 'j2' => null, 'j7' => null], $this->notes($a));
        // Rallumé : seul le rappel dû part, les précédents sont notés sans envoi.
        BaseDeTest::pdo()->exec("UPDATE artisan SET courriel_rappels_gratuits = 1 WHERE id = $a");
        self::assertSame(1, $this->passage('2026-12-08 10:10:00'));
        self::assertSame(0, $this->passage('2026-12-08 10:20:00'));
        self::assertSame(['Et votre prochaine offre' . self::NB . '?'], array_column($this->courriels(), 'objet'));
    }

    public function testRienSansMotDePasseNiPourUneDemoUnCompteSansPlafondOuLEquipe(): void
    {
        $a = $this->jeu->a;
        $this->auPlafond($a, '2026-12-01 10:00:00');
        $cas = [
            'acces_en_attente = 1',
            'demo = 1',
            'offres_max = NULL',
            "essai_fin = '2026-12-31 00:00:00'",
            "role = 'commercial'",
            "role = 'moderateur'",
            'administrateur = 1',
        ];
        foreach ($cas as $changement) {
            BaseDeTest::pdo()->exec("UPDATE artisan SET $changement WHERE id = $a");
            foreach (['2026-12-01 10:10:00', '2026-12-03 10:00:00', '2026-12-08 10:00:00'] as $quand) {
                self::assertSame(0, $this->passage($quand), "$changement, $quand");
            }
            BaseDeTest::pdo()->exec("UPDATE artisan SET acces_en_attente = 0, demo = 0, offres_max = 5, essai_fin = NULL, role = NULL, administrateur = 0 WHERE id = $a");
        }
        self::assertSame([], $this->courriels());
        self::assertSame(['r4' => null, 'r5' => null, 'j2' => null, 'j7' => null], $this->notes($a));
    }

    /** À la mise en service, un compte au plafond depuis longtemps ne reçoit rien : chaque rappel est noté sans envoi. */
    public function testUnRappelTropAncienEstNoteSansEnvoi(): void
    {
        $a = $this->jeu->a;
        $this->auPlafond($a, '2026-11-20 10:00:00');
        // Le dernier rappel était dû le 27 à 10 h : trois jours et une minute plus tard, il ne part plus.
        self::assertSame(0, $this->passage('2026-11-30 10:01:00'));
        self::assertSame([], $this->courriels());
        self::assertNotContains(null, $this->notes($a));
        self::assertSame(0, $this->passage('2026-12-10 10:00:00'));
        self::assertSame([], $this->courriels());
    }

    /** Trois jours tout juste, il part encore ; un compte en retard sur plusieurs rappels ne reçoit que le dernier dû. */
    public function testUnCompteEnRetardNeRecoitQueLeDernierRappelDu(): void
    {
        $a = $this->jeu->a;
        $this->auPlafond($a, '2026-11-28 10:00:00');
        // Les rappels de la 4e et de la 5e offre, puis celui des deux jours, sont dus : seul le dernier part.
        self::assertSame(1, $this->passage('2026-12-01 22:00:00'));
        self::assertSame(0, $this->passage('2026-12-01 22:10:00'));
        $notes = $this->notes($a);
        self::assertNotNull($notes['r4']);
        self::assertNotNull($notes['r5']);
        self::assertNull($notes['j7']);
        // Le dernier, dû le 5 à 10 h, part encore trois jours tout juste plus tard.
        self::assertSame(1, $this->passage('2026-12-08 10:00:00'));
        self::assertSame(['CHF' . self::NB . '13’400 chiffrés en 42 minutes', 'Et votre prochaine offre' . self::NB . '?'], array_column($this->courriels(), 'objet'));
    }

    /** Le courriel d'un compte ne cite que ses chiffres à lui, et part à son adresse. */
    public function testChaqueCompteNeRecoitQueSesChiffres(): void
    {
        $this->auPlafond($this->jeu->a, '2026-12-01 10:00:00');
        // B : 231.25 + 4 x 1000 = 4 231.25 ; 4 x 1 minute.
        $this->auPlafond($this->jeu->b, '2026-12-01 10:00:00', 100000, 60000);
        self::assertSame(2, $this->passage('2026-12-03 10:00:00'));
        $parAdresse = array_column($this->courriels(), null, 'a');
        self::assertSame('CHF' . self::NB . '13’400 chiffrés en 42 minutes', $parAdresse['a@exemple.ch']['objet']);
        self::assertSame('CHF' . self::NB . '4’231 chiffrés en 4 minutes', $parAdresse['b@exemple.ch']['objet']);
        self::assertStringNotContainsString('4’231', $parAdresse['a@exemple.ch']['texte'] . $parAdresse['a@exemple.ch']['html']);
        self::assertStringNotContainsString('13’400', $parAdresse['b@exemple.ch']['texte'] . $parAdresse['b@exemple.ch']['html']);
        self::assertStringNotContainsString('Entreprise B', $parAdresse['a@exemple.ch']['texte'] . $parAdresse['a@exemple.ch']['html']);
    }

    /** Un plafond offert plus haut que 5 (commercial, administration) : les chiffres suivent le plafond du compte. */
    public function testLesChiffresSuiventLePlafondDuCompte(): void
    {
        $a = $this->jeu->a;
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = 7 WHERE id = $a");
        foreach (['2026-12-01 08:00:00', '2026-12-01 08:10:00', '2026-12-01 08:20:00', '2026-12-01 08:30:00', '2026-12-01 08:40:00'] as $quand) {
            $this->dicter($a, $quand, $quand);
        }
        self::assertSame(1, $this->passage('2026-12-01 08:45:00'));
        $this->dicter($a, '2026-12-01 09:00:00', '2026-12-01 09:00:00');
        self::assertSame(1, $this->passage('2026-12-01 09:10:00'));
        [$quatrieme, $cinquieme] = $this->courriels();
        self::assertStringContainsString('Vous avez dicté 6 offres. La septième est encore gratuite.', $quatrieme['texte']);
        self::assertSame('Vos 7 offres gratuites sont faites', $cinquieme['objet']);
    }

    /** Deux passages du cron en même temps : la requête qui note le rappel ne laisse gagner que l'un des deux. */
    public function testDeuxPassagesSimultanesNEnvoientQuUnRappel(): void
    {
        $depot = new DepotRappelsGratuits($this->jeu->base);
        $quand = self::utc('2026-12-01 10:00:00');
        // Une seconde d'écart : MariaDB ne compte pas une ligne réécrite à l'identique, le test ne prouverait rien.
        self::assertTrue($depot->noter($this->jeu->a, 'r5', $quand));
        self::assertFalse($depot->noter($this->jeu->a, 'r5', $quand->modify('+1 second')));
        // Noter un rappel note aussi les précédents encore vides, sans toucher aux suivants.
        self::assertNotNull($this->notes($this->jeu->a)['r4']);
        self::assertNull($this->notes($this->jeu->a)['j2']);
        self::assertSame(['r4' => null, 'r5' => null, 'j2' => null, 'j7' => null], $this->notes($this->jeu->b));
    }

    /** Réglages, Courriels : la quatrième case, cochée par défaut, pour un compte gratuit sans abonnement seulement. */
    public function testLaCaseDesReglages(): void
    {
        $n = new Navigateur(Monde::conteneur());
        $n->connecter('a@exemple.ch');
        $page = (string) $n->get('/reglages/courriels')->getContent();
        self::assertStringContainsString('<input type="checkbox" name="rappels_gratuits" value="1" checked>', $page);
        self::assertStringContainsString("Rappels de fin d'offres gratuites", $page);
        // Décochée : la colonne passe à 0, les trois autres cases restent comme envoyées.
        self::assertSame(303, $n->post('/reglages/courriels', ['offre_prete' => '1', 'dictee_echec' => '1', 'suivi' => '1'])->getStatusCode());
        self::assertSame(0, (int) BaseDeTest::ligne("SELECT courriel_rappels_gratuits AS v FROM artisan WHERE id = {$this->jeu->a}")['v']);
        self::assertStringContainsString('<input type="checkbox" name="rappels_gratuits" value="1">', (string) $n->get('/reglages/courriels')->getContent());
        self::assertSame(303, $n->post('/reglages/courriels', ['rappels_gratuits' => '1'])->getStatusCode());
        self::assertSame(1, (int) BaseDeTest::ligne("SELECT courriel_rappels_gratuits AS v FROM artisan WHERE id = {$this->jeu->a}")['v']);
        // Le réglage de A ne touche pas B.
        self::assertSame(1, (int) BaseDeTest::ligne("SELECT courriel_rappels_gratuits AS v FROM artisan WHERE id = {$this->jeu->b}")['v']);

        // Abonné (en attente) : la case disparaît, et un envoi du formulaire ne la change pas.
        $abonnement = (new DepotAbonnements($this->jeu->base, new Portee($this->jeu->a)))->ouvrir('solo', 'mois', self::utc('2026-11-07 10:00:00'), self::IBAN);
        self::assertStringNotContainsString('rappels_gratuits', (string) $n->get('/reglages/courriels')->getContent());
        self::assertSame(303, $n->post('/reglages/courriels', [])->getStatusCode());
        self::assertSame(1, (int) BaseDeTest::ligne("SELECT courriel_rappels_gratuits AS v FROM artisan WHERE id = {$this->jeu->a}")['v']);
        // Payé puis annulé : les rappels ne reviennent pas, la case non plus. Annulé sans paiement : elle revient.
        BaseDeTest::pdo()->exec("UPDATE abonnement SET statut = 'annule', paye_le = '2026-11-08 10:00:00' WHERE id = {$abonnement['id']}");
        self::assertStringNotContainsString('rappels_gratuits', (string) $n->get('/reglages/courriels')->getContent());
        BaseDeTest::pdo()->exec("UPDATE abonnement SET paye_le = NULL WHERE id = {$abonnement['id']}");
        self::assertStringContainsString('name="rappels_gratuits" value="1" checked', (string) $n->get('/reglages/courriels')->getContent());

        // Un compte sans plafond ne la voit pas non plus.
        BaseDeTest::pdo()->exec("UPDATE artisan SET offres_max = NULL WHERE id = {$this->jeu->b}");
        $b = new Navigateur(Monde::conteneur());
        $b->connecter('b@exemple.ch');
        self::assertStringNotContainsString('rappels_gratuits', (string) $b->get('/reglages/courriels')->getContent());
        self::assertSame(303, $b->post('/reglages/courriels', [])->getStatusCode());
        self::assertSame(1, (int) BaseDeTest::ligne("SELECT courriel_rappels_gratuits AS v FROM artisan WHERE id = {$this->jeu->b}")['v']);
    }

    /** La commande existe, et les deux scripts de déploiement la posent toutes les dix minutes, gardée par « test -f ». */
    public function testLaCommandeEtSesLignesDeCron(): void
    {
        $racine = dirname(__DIR__, 2);
        self::assertFileExists($racine . '/bin/rappeler-gratuits');
        foreach (['deployer-test.sh', 'deployer-production.sh'] as $script) {
            $texte = (string) file_get_contents($racine . '/outils/' . $script);
            self::assertSame(1, preg_match('#^gratuits="\*/10 \* \* \* \* cd \\\\\$HOME/\$app/current && test -f bin/rappeler-gratuits && \$php bin/rappeler-gratuits >> #m', $texte), $script);
            self::assertSame(1, preg_match('/echo "\$gratuits"/', $texte), $script);
        }
    }
}
