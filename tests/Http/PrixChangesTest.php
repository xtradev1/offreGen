<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Audio\Traiteur;
use OffreGen\Http\Controleur\FormulesControleur;
use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;

/**
 * Décisions de Xavier du 2026-12-07 : « Les prix ont évolué », vue une fois par chaque membre de l'équipe quand les prix
 * en vigueur changent (lus dans la table, comme partout) ; la réponse « Où vont mes enregistrements ? » ne promet
 * l'effacement de l'audio (14 jours) que si la purge tourne.
 */
final class PrixChangesTest extends TestCase
{
    private Jeu $jeu;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = 'commercial' WHERE id = {$this->jeu->a}");
    }

    /** @param array<string, string> $env */
    private function commercial(array $env = []): Navigateur
    {
        $n = new Navigateur(Monde::conteneur(null, $env));
        $n->connecter('a@exemple.ch');
        return $n;
    }

    private static function lisible(string $page): string
    {
        return str_replace(["\u{00A0}", '&#039;'], [' ', "'"], $page);
    }

    private function prixVus(): ?string
    {
        $requete = BaseDeTest::pdo()->prepare('SELECT prix_vus FROM artisan WHERE id = ?');
        $requete->execute([$this->jeu->a]);
        $v = $requete->fetchColumn();
        return $v === null || $v === false ? null : (string) $v;
    }

    public function testLaPremierePageNoteLesPrixSansFenetre(): void
    {
        self::assertNull($this->prixVus());
        $page = self::lisible((string) $this->commercial()->get('/admin/suivi')->getContent());
        self::assertStringNotContainsString('Les prix ont évolué', $page);
        self::assertSame(json_encode(FormulesControleur::prixAnnonces()), $this->prixVus());
    }

    public function testUnChangementDePrixSeMontreUneFois(): void
    {
        $avant = ['solo' => 40, 'solo_an' => 35, 'solo_plein' => 55, 'equipe' => 80, 'equipe_an' => 70, 'equipe_plein' => 110];
        BaseDeTest::pdo()->prepare('UPDATE artisan SET prix_vus = ? WHERE id = ?')->execute([json_encode($avant), $this->jeu->a]);
        $n = $this->commercial();
        $page = self::lisible((string) $n->get('/admin/suivi')->getContent());
        $prix = FormulesControleur::prixAnnonces();
        foreach (['Les prix ont évolué', "Ces prix s'appliquent dès maintenant à vos nouveaux clients.",
                     "<b>Solo : CHF {$prix['solo']} par mois, ou CHF {$prix['solo_an']} par mois à l'année</b><small>Avant : CHF 40 par mois, ou CHF 35 par mois à l'année</small>",
                     "<b>Équipe : CHF {$prix['equipe']} par mois, ou CHF {$prix['equipe_an']} par mois à l'année</b><small>Avant : CHF 80 par mois, ou CHF 70 par mois à l'année</small>",
                     "J'ai compris"] as $attendu) {
            self::assertStringContainsString($attendu, $page, $attendu);
        }
        self::assertSame(json_encode($prix), $this->prixVus());
        // Vue une fois : la page suivante ne la montre plus.
        self::assertStringNotContainsString('Les prix ont évolué', self::lisible((string) $n->get('/admin/aide-vente')->getContent()));
    }

    /** D-0064 (2026-12-07) : la fenêtre est réservée aux commerciaux ; un administrateur ne la voit pas. */
    public function testUnAdministrateurNeLaVoitPas(): void
    {
        BaseDeTest::pdo()->exec("UPDATE artisan SET role = NULL, administrateur = 1, prix_vus = '{\"solo\":1}' WHERE id = {$this->jeu->a}");
        $page = self::lisible((string) $this->commercial()->get('/admin/tableau')->getContent());
        self::assertStringNotContainsString('Les prix ont évolué', $page);
        self::assertSame('{"solo":1}', $this->prixVus());
    }

    public function testLaReponseSurLesEnregistrementsEstCelleDeXavier(): void
    {
        $aide = self::lisible((string) $this->commercial()->get('/admin/aide-vente')->getContent());
        self::assertStringContainsString('Vos enregistrements sont en Suisse. Ils ne sont ni gardés ni utilisés pour entraîner des modèles. Les données sont confidentielles.', $aide);
        self::assertStringNotContainsString('Selon Infomaniak', $aide);
        self::assertSame(14, Traiteur::CONSERVATION_AUDIO_JOURS);
    }
}
