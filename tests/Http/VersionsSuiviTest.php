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
use Symfony\Component\HttpFoundation\Response;

/**
 * L'offre modifiée après sa sortie, vue de l'offre, de la liste et du suivi (docs/plans/2026-12-05_audit-ux/SPEC.md,
 * points 7 à 17). Xavier, 2026-12-05 : « L'utilisateur doit pouvoir comprendre immédiatement si les dernières
 * modifications ont été transmises au client. »
 */
final class VersionsSuiviTest extends TestCase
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
        // Comme les écritures de l'écran : la date de modification avance, que le contenu ait changé ou non.
        $depot->marquerModifiee($this->id, new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC')));
    }

    public function testUnPrixChangeDitModificationsAEnvoyerEtRemisRedevientEnvoyee(): void
    {
        $this->poster($this->offre . '/envoyee');
        $page = $this->page($this->offre);
        self::assertStringContainsString('class="etat attente">Envoyée</span>', $page);
        self::assertStringNotContainsString('data-renvoi', $page);

        $this->prix(3000);
        $page = $this->page($this->offre);
        self::assertStringContainsString('<span>Modifications à envoyer. Votre offre précédente est conservée automatiquement.</span></div>', $page);
        self::assertStringContainsString('class="etat relance">À envoyer</span>', $page);
        self::assertStringContainsString('<small class="etat-onglet">À envoyer</small>', $page);
        // Refonte 2026-12 (D-0160) : « Générer l'offre » devient « Envoyer au client » (formulaire d'envoi, aperçu en data-apercu).
        self::assertMatchesRegularExpression('#<form method="post" action="' . $this->offre . '/envoyee" data-partager-envoi [^>]*data-apercu="' . $this->offre . '/apercu">.*?Envoyer au client</span></button>#s', $page);
        // La liste la range dans « À envoyer », pastille « Modifiée » (refonte 2026-12, D-0160).
        self::assertMatchesRegularExpression('#data-groupe="a_envoyer".*?<tr class="ligne" id="o' . $this->id . '"[^>]*>.*?<span class="etat relance">Modifiée</span>#s', $this->page('/'));
        // Le suivi dit ce que le client a en main.
        $suivi = $this->page($this->offre . '/suivi');
        self::assertMatchesRegularExpression('#Votre client a l(?:\'|&\#039;)offre du \d\d\.\d\d\.\d{4}.*?Montant de cette offre&nbsp;: CHF[^<]*250\.00\. Vos modifications ne partent pas toutes seules#su', $suivi);
        // Des modifications attendent : « Renvoyer l'offre » devient l'action principale, « Relancer le client » une rangée.
        self::assertMatchesRegularExpression('#<div class="suivi-principale">\s*<form method="post" action="' . $this->offre . '/envoyee" data-partager-envoi[^>]*>.*?<button class="btn primary principal" type="submit"><svg[^>]*>.*?</svg><span data-libelle-pc="Télécharger le PDF">Renvoyer l(?:\'|&\#039;)offre</span></button>#s', $suivi);
        self::assertStringContainsString('<a class="rangee" href="' . $this->offre . '/relancer" data-en-feuille>', $suivi);
        self::assertStringContainsString('<span class="status jaune">Modifications à envoyer</span>', $suivi);

        // Le prix remis : la date de modification a avancé, le contenu est le même, l'offre redevient « Envoyée ».
        $this->prix(1850);
        $page = $this->page($this->offre);
        self::assertStringNotContainsString('data-renvoi', $page);
        self::assertStringContainsString('class="etat attente">Envoyée</span>', $page);
        // Refonte 2026-12 (D-0160) : l'offre envoyée propose « Relancer » (plus « Facturer » avant l'acceptation).
        self::assertMatchesRegularExpression('#<a class="btn primary garder " href="' . $this->offre . '/relancer" data-en-feuille>.*?Relancer</a>#s', $page);
        self::assertMatchesRegularExpression('#<tr class="ligne" id="o' . $this->id . '"[^>]*>.*?<span class="etat attente">Envoyée</span>#s', $this->page('/'));
    }

    public function testLaRelanceJointLaVersionQueLeClientARecue(): void
    {
        $this->poster($this->offre . '/envoyee');
        $recue = (string) BaseDeTest::ligne("SELECT p.contenu FROM offre_version v JOIN offre_version_pdf p ON p.version_id = v.id WHERE v.offre_id = {$this->id}")['contenu'];
        $this->prix(3000);
        $fenetre = $this->page($this->offre . '/relancer');
        self::assertStringContainsString('data-pdf="' . $this->offre . '/versions/1/pdf"', $fenetre);
        $r = $this->a->get($this->offre . '/versions/1/pdf');
        self::assertSame(200, $r->getStatusCode());
        self::assertSame($recue, (string) $r->getContent());
        self::assertSame('inline; filename="Offre-1.pdf"', $r->headers->get('Content-Disposition'));
        self::assertSame('attachment; filename="Offre-1.pdf"', $this->a->get($this->offre . '/versions/1/pdf?telecharger=1')->headers->get('Content-Disposition'));
        self::assertSame(404, $this->a->get($this->offre . '/versions/2/pdf')->getStatusCode());
    }

    public function testUnPdfTelechargeSeMarqueEnvoyeDepuisLeSuivi(): void
    {
        $this->poster($this->offre . '/versions');
        $suivi = $this->page($this->offre . '/suivi');
        self::assertMatchesRegularExpression('#PDF téléchargé le \d\d\.\d\d\.\d{4}, pas encore marquée envoyée\.#', $suivi);
        self::assertStringNotContainsString('Le suivi commence quand le PDF sort de Dicta', $suivi);
        self::assertMatchesRegularExpression('#<form class="suivi-principale" method="post" action="' . $this->offre . '/envoyee">.*?<button class="btn primary principal" type="submit"><svg[^>]*>.*?</svg><span>Marquer comme envoyée</span></button></form>#s', $suivi);

        $r = $this->a->post($this->offre . '/envoyee', ['retour' => 'suivi']);
        self::assertSame(303, $r->getStatusCode());
        self::assertSame($this->offre . '/suivi', $r->headers->get('Location'));
        $suivi = $this->page($this->offre . '/suivi');
        self::assertStringNotContainsString('Marquer comme envoyée', $suivi);
        self::assertStringContainsString('class="status info">En attente de réponse</span>', $suivi);
        self::assertSame(1, (int) BaseDeTest::ligne('SELECT COUNT(*) AS n FROM offre_version')['n']);
    }

    /**
     * Revue du 05.12, J3 : l'état se lit contre ce que le client a reçu. Un PDF téléchargé sur un PC et jamais marqué
     * envoyé ne remet pas l'offre « Envoyée ».
     */
    public function testEnvoyeeModifieePuisTelechargeeSansMarquerResteModificationsAEnvoyer(): void
    {
        $this->poster($this->offre . '/envoyee');
        $this->prix(3000);
        $this->poster($this->offre . '/versions');
        $page = $this->page($this->offre);
        self::assertStringContainsString('class="etat relance">À envoyer</span>', $page);
        self::assertMatchesRegularExpression('#<tr class="ligne" id="o' . $this->id . '"[^>]*>.*?<span class="etat relance">Modifiée</span>#s', $this->page('/'));
        // L'aperçu propose de la marquer, et le PDF gardé dit qu'il remplace le précédent.
        self::assertStringContainsString('Marquer comme envoyée', $this->page($this->offre . '/apercu'));
        $this->poster($this->offre . '/envoyee');
        self::assertStringContainsString('class="etat attente">Envoyée</span>', $this->page($this->offre));
        self::assertSame(2, (int) BaseDeTest::ligne('SELECT COUNT(*) AS n FROM offre_version')['n']);
    }

    /** Revue du 05.12, J3 et J4 : « Pas envoyée » après un renvoi rend à l'offre ce que le client a vraiment en main. */
    public function testPasEnvoyeeApresUnRenvoiRedonneModificationsAEnvoyer(): void
    {
        $this->poster($this->offre . '/envoyee');
        $this->prix(3000);
        $this->poster($this->offre . '/envoyee');
        self::assertStringContainsString('class="etat attente">Envoyée</span>', $this->page($this->offre));
        $this->a->get($this->offre . '/suivi');
        self::assertSame(303, $this->a->post($this->offre . '/annuler/envoi', ['retour' => 'suivi'])->getStatusCode());
        self::assertStringContainsString('class="etat relance">À envoyer</span>', $this->page($this->offre));
        $versions = BaseDeTest::pdo()->query("SELECT rang, envoyee_le IS NOT NULL AS envoyee FROM offre_version WHERE offre_id = {$this->id} ORDER BY rang");
        self::assertNotFalse($versions);
        self::assertSame([[1, 1], [2, 0]], array_map(static fn (array $v): array => [(int) $v['rang'], (int) $v['envoyee']], $versions->fetchAll(\PDO::FETCH_ASSOC)));
    }

    /** Revue du 05.12, J4 : envoyée, modifiée, téléchargée, puis « Je ne l'ai pas envoyée » : plus aucune version envoyée. */
    public function testPasEnvoyeeRetireLEnvoiDeToutesLesVersions(): void
    {
        $this->poster($this->offre . '/envoyee');
        $this->prix(3000);
        $this->poster($this->offre . '/versions');
        $this->a->get($this->offre . '/suivi');
        self::assertSame(303, $this->a->post($this->offre . '/annuler/envoi', ['retour' => 'suivi'])->getStatusCode());
        self::assertSame(0, (int) BaseDeTest::ligne('SELECT COUNT(*) AS n FROM offre_version WHERE envoyee_le IS NOT NULL')['n']);
        self::assertNull(BaseDeTest::ligne("SELECT envoyee_empreinte FROM offre WHERE id = {$this->id}")['envoyee_empreinte']);
        self::assertStringNotContainsString('Version envoyée', $this->page($this->offre . '/suivi'));
    }

    public function testModifieeApresUnTelechargementLeSuiviNeProposePlusDeMarquer(): void
    {
        $this->poster($this->offre . '/versions');
        $this->prix(3000);
        self::assertStringNotContainsString('Marquer comme envoyée', $this->page($this->offre . '/suivi'));
        self::assertStringNotContainsString('Marquer comme envoyée', $this->page($this->offre . '/apercu'));
    }
}
