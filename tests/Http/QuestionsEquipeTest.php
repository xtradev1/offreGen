<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Compte\CompteGratuit;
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
            '<p class="reponse">' . Demos::PAR_JOUR . ' par jour.</p>',
            'après ses ' . CompteGratuit::OFFRES . ' offres gratuites',
            'supprimé ' . CompteGratuit::JOURS_SANS_MOT_DE_PASSE . ' jours après sa création',
            'sous « À rappeler »',
            'Un compte gratuit à son nom : ' . CompteGratuit::OFFRES . ' offres',
            'reste noté comme amené par vous',
            'CHF 44 par mois pour 20 offres, CHF 88 pour 100. À l\'année : CHF 39 et CHF 79 par mois.',
            'réservés aux 50 premiers clients',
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
        // Maquette de Xavier du 2026-12-06 : trois raisons en cartes, quatre arguments pour rassurer (textes de Xavier du 2026-12-08), un conseil terrain.
        self::assertSame(1, preg_match('#<ul class="bv-cartes">(.*?)</ul>#s', $gains, $m));
        self::assertSame(3, substr_count($m[1] ?? '', '<li>'));
        foreach (['Moins de temps au bureau', "Plus d'offres envoyées", 'Plus de temps facturable', 'Prix vérifiés', 'Base clients qui grandit seule', 'Offres à votre image', 'Données métier sécurisées', 'Conseil terrain'] as $titre) {
            self::assertStringContainsString("<b>$titre</b>", $gains, $titre);
        }

        self::assertSame(1, preg_match('#<ul class="bv-rassure">(.*?)</ul>#s', $gains, $m));
        self::assertSame(4, substr_count($m[1] ?? '', '<li>'));
        self::assertStringContainsString('4 arguments pour rassurer', $gains);

        $prix = self::lisible((string) $n->get('/admin/bienvenue?ecran=4')->getContent());
        foreach (['Le prix à annoncer', 'Tarif de lancement', 'CHF 44', "ou CHF 39 par mois à l'année", '20 offres / mois', 'CHF 88', "ou CHF 79 par mois à l'année", '100 offres / mois', 'Réservé aux 50 premiers clients', "Voyons si l'abonnement coûte moins que le temps qu'il vous ferait gagner.", 'data-calculette'] as $attendu) {
            self::assertStringContainsString($attendu, $prix, $attendu);
        }
        // Le prix plein ne s'affiche plus (Xavier, 2026-12-07 : « juste dire que c'est un tarif de lancement »).
        foreach (['<s>', 'CHF 55', 'CHF 110', '20 %'] as $absent) {
            self::assertStringNotContainsString($absent, $prix, $absent);
        }
        self::assertStringNotContainsString('44.90', $prix);

        $fin = self::lisible((string) $n->get('/admin/bienvenue?ecran=5')->getContent());
        self::assertStringContainsString("Commencer l'entraînement", $fin);
        self::assertStringContainsString('href="/admin/questions"', $fin);
    }

    public function testLAideALaVenteCompteAnnonceEtConclut(): void
    {
        $aide = self::lisible((string) $this->commercial()->get('/admin/aide-vente')->getContent());
        self::assertSame(5, substr_count($aide, 'À montrer :'));
        // La calculette : les chiffres de départ et leur résultat, posés par le serveur ; le script recompte ensuite.
        foreach ([
            'data-calculette', 'data-solo-max="20"', '/js/calculette-gain.js',
            'value="10" data-champ="offres"', 'value="30" data-champ="minutes"', 'value="80" data-champ="tarif"',
            'data-sortie="temps">5 h<', 'data-sortie="valeur">CHF 400<', 'data-sortie="formule">Abonnement Dicta Solo<',
            'data-sortie="prix">CHF 44<', 'data-sortie="nette">CHF 356<', 'Combien Dicta peut-il vous faire gagner',
            'Conclure', "CHF 44 par mois pour 20 offres, ou CHF 39 par mois à l'année", '« Voir les formules »', 'proposez-lui de dicter sa prochaine visite',
            '« Et après le lancement ? »', 'Le prix passera à CHF 55 par mois pour Solo et CHF 110 pour Équipe.',
            '« C\'est cher. »', '« Je vais réfléchir. »', 'le temps gagné sur chacune, votre tarif horaire.',
        ] as $attendu) {
            self::assertStringContainsString($attendu, $aide, $attendu);
        }
        // L'ancien prix a disparu, et rien ne contredit la CSP.
        self::assertStringNotContainsString('44.90', $aide);
        self::assertStringNotContainsString(' style="', $aide);
        // Le prix, puis ce qui freine, avant les autres objections.
        self::assertLessThan(strpos($aide, '« C\'est cher. »'), strpos($aide, '« C\'est combien ? »'));
        self::assertLessThan(strpos($aide, '« C\'est cher. »'), strpos($aide, '« Et après le lancement ? »'));
        foreach (["Passer à l'essai", 'reste ouverte', 'au lieu de', 'abonnés'] as $absent) {
            self::assertStringNotContainsString($absent, $aide, $absent);
        }
        self::assertLessThan(strpos($aide, '« Où vont mes enregistrements ? »'), strpos($aide, '« Je vais réfléchir. »'));
    }

    public function testUnNumeroDEcranHorsBornesRevientDansLaBienvenue(): void
    {
        $n = $this->commercial();
        self::assertStringContainsString('5 sur 5', (string) $n->get('/admin/bienvenue?ecran=99')->getContent());
        self::assertStringContainsString('1 sur 5', (string) $n->get('/admin/bienvenue?ecran=0')->getContent());
    }
}
