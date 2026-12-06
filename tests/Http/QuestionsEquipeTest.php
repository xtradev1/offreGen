<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Compte\Demos;
use OffreGen\Http\Textes;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * « Vos questions » et les arguments de la bienvenue (docs/plans/2026-11-21_onboarding/PLAN.md, lot 12). Les droits par
 * rôle sont vérifiés pour toutes les pages de l'administration par DroitsEquipeTest ; ici, le contenu.
 */
final class QuestionsEquipeTest extends TestCase
{
    private function commercial(): Navigateur
    {
        $jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial', entreprise = 'Nina Rey' WHERE id = {$jeu->a}");
        $n = new Navigateur(Monde::conteneur());
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    private static function lisible(string $page): string
    {
        return str_replace(["\u{00A0}", '&#039;'], [' ', "'"], $page);
    }

    public function testLeCommercialTrouveSesQuestionsAvecLesChiffresDuCode(): void
    {
        $n = $this->commercial();
        self::assertStringContainsString('href="/admin/questions"', (string) $n->get('/admin/plus')->getContent());
        self::assertStringContainsString('href="/admin/questions"', (string) $n->get('/admin/aide-vente')->getContent());
        $page = self::lisible((string) $n->get('/admin/questions')->getContent());
        // Une rubrique par question du fichier des textes : en ajouter une n'y demande que ses deux textes.
        $questions = preg_grep('/^q\.\d+\.q$/', array_keys((new Textes(__DIR__ . '/../../config/textes-onboarding.json'))->tous()));
        self::assertNotFalse($questions);
        self::assertGreaterThanOrEqual(11, count($questions));
        self::assertSame(count($questions), substr_count($page, '<details class="rubrique"'));
        foreach ([
            'Vos questions',
            Demos::PAR_JOUR . ' par jour',
            Demos::ENTRAINEMENTS_D_ARRIVEE . ' à votre arrivée, puis ' . Demos::ENTRAINEMENTS_PAR_MOIS . ' par mois',
            'après les ' . Demos::JOURS . ' jours',
            'supprimée ' . Demos::JOURS_GARDEE . ' jours plus tard',
            'sous « À rappeler »',
            'Une démo de ' . Demos::JOURS . ' jours, avec ' . Demos::OFFRES . ' offres',
            'reste noté comme amené par vous',
            'CHF 44 par mois pour 20 offres, CHF 88 pour 100',
            'href="/admin/aide-vente"',
        ] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        self::assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $page, 'une variable est restée entre accolades');
    }

    public function testLaBienvenueParleDesGainsDuClientPuisDuPrix(): void
    {
        $n = $this->commercial();
        $gains = self::lisible((string) $n->get('/admin/bienvenue?ecran=3')->getContent());
        self::assertStringContainsString('3 sur 5', $gains);
        self::assertStringContainsString('Ce que votre client y gagne', $gains);
        self::assertSame(1, preg_match('#<ol class="arguments-bienvenue">(.*?)</ol>#s', $gains, $m));
        self::assertSame(5, substr_count($m[1] ?? '', '<li>'));
        foreach (['Du temps', 'Des offres en plus', "De l'argent", 'Des prix contrôlés', 'De la confiance'] as $titre) {
            self::assertStringContainsString("<b>$titre</b>", $gains, $titre);
        }

        $prix = self::lisible((string) $n->get('/admin/bienvenue?ecran=4')->getContent());
        foreach (['Le prix à annoncer', 'CHF 44', '20 offres par mois', 'CHF 88', '100 offres par mois', 'Réservé aux 50 premiers abonnés.', "moins qu'une heure de régie"] as $attendu) {
            self::assertStringContainsString($attendu, $prix, $attendu);
        }
        self::assertStringNotContainsString('44.90', $prix);
        self::assertStringNotContainsString('au lieu de', $prix, 'Aucun prix plein tant que le prix de lancement court.');

        $fin = self::lisible((string) $n->get('/admin/bienvenue?ecran=5')->getContent());
        self::assertStringContainsString('Faire ma démo d\'entraînement', $fin);
        self::assertStringContainsString('href="/admin/questions"', $fin);
    }

    public function testLAideALaVenteCompteAnnonceEtConclut(): void
    {
        $aide = self::lisible((string) $this->commercial()->get('/admin/aide-vente')->getContent());
        self::assertSame(5, substr_count($aide, 'À montrer :'));
        // La calculette : les chiffres de départ et leur résultat, posés par le serveur ; le script recompte ensuite.
        foreach ([
            'data-calculette', 'data-solo-max="20"', '/js/calculette-gain.js',
            'value="20" data-champ="offres"', 'value="30" data-champ="minutes"', 'value="90" data-champ="tarif"',
            'data-sortie="temps">10 heures<', 'data-sortie="valeur">CHF 900<', 'data-sortie="formule">Dicta Solo : CHF 44 par mois<',
            'Conclure', 'CHF 44 par mois pour 20 offres', 'Passer à l\'essai', 'reste ouverte 7 jours',
            '« C\'est cher. »', '« Je vais réfléchir. »', 'Une heure de régie suffit à payer le mois.',
        ] as $attendu) {
            self::assertStringContainsString($attendu, $aide, $attendu);
        }
        // L'ancien prix a disparu, et rien ne contredit la CSP.
        self::assertStringNotContainsString('44.90', $aide);
        self::assertStringNotContainsString(' style="', $aide);
        // Le prix, puis ce qui freine, avant les autres objections.
        self::assertLessThan(strpos($aide, '« C\'est cher. »'), strpos($aide, '« C\'est combien ? »'));
        self::assertLessThan(strpos($aide, '« Où vont mes enregistrements ? »'), strpos($aide, '« Je vais réfléchir. »'));
    }

    public function testUnNumeroDEcranHorsBornesRevientDansLaBienvenue(): void
    {
        $n = $this->commercial();
        self::assertStringContainsString('5 sur 5', (string) $n->get('/admin/bienvenue?ecran=99')->getContent());
        self::assertStringContainsString('1 sur 5', (string) $n->get('/admin/bienvenue?ecran=0')->getContent());
    }
}
