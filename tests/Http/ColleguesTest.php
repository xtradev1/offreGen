<?php

declare(strict_types=1);

namespace OffreGen\Tests\Http;

use OffreGen\Tests\Outils\BaseDeTest;
use OffreGen\Tests\Outils\Dossiers;
use OffreGen\Tests\Outils\Jeu;
use OffreGen\Tests\Outils\Monde;
use OffreGen\Tests\Outils\Navigateur;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md, lot 4 ; prototype validé le 14.12, D-0358, D-0360,
 * D-0362) : le titulaire invite, renvoie, annule, retire ; l'invitée rejoint par le lien de son courriel.
 */
final class ColleguesTest extends TestCase
{
    private Jeu $jeu;
    private Dossiers $dossiers;
    private MockClock $horloge;

    protected function setUp(): void
    {
        $this->jeu = new Jeu();
        $this->dossiers = new Dossiers();
        $this->horloge = new MockClock('2026-12-14 10:00:00', 'UTC');
        BaseDeTest::pdo()->exec("UPDATE artisan SET contact_nom = 'Camille Test' WHERE id = {$this->jeu->a}");
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le)
            VALUES ({$this->jeu->a}, 'equipe', 'mois', 7900, 'DICTA-TEST-0001', '2026-12-01 09:00:00', '2026-12-01', '2026-12-31', '2026-12-06', 'paye', '2026-12-01 09:05:00')");
    }

    protected function tearDown(): void
    {
        $this->dossiers->effacer();
    }

    private function navigateur(): Navigateur
    {
        return new Navigateur(Monde::conteneur($this->horloge, $this->dossiers->env() + ['APP_URL' => 'https://exemple.test']));
    }

    private function titulaire(): Navigateur
    {
        $n = $this->navigateur();
        self::assertSame(303, $n->connecter('a@exemple.ch')->getStatusCode());
        return $n;
    }

    private function inviter(Navigateur $n, string $nom, string $courriel): \Symfony\Component\HttpFoundation\Response
    {
        $n->get('/equipe/inviter');
        $reponse = $n->post('/equipe/inviter', ['nom' => $nom, 'courriel' => $courriel]);
        $n->c->apresReponse()->executer();
        return $reponse;
    }

    /** Le lien du dernier courriel d'invitation parti à cette adresse. */
    private function lien(string $courriel): string
    {
        $lien = null;
        foreach ($this->dossiers->courriels() as $f) {
            $contenu = (string) file_get_contents($f);
            if (str_contains($contenu, $courriel) && preg_match('#https://exemple\.test(/rejoindre/[A-Za-z0-9_-]{43})\b#', $contenu, $m) === 1) {
                $lien = $m[1];
            }
        }
        self::assertNotNull($lien, "aucune invitation pour $courriel");
        return $lien;
    }

    private function idDe(string $courriel): int
    {
        return (int) BaseDeTest::ligne("SELECT id FROM personne WHERE courriel = '$courriel'")['id'];
    }

    public function testLInvitationPartEtPrendUnePlace(): void
    {
        $a = $this->titulaire();
        $reponse = $this->inviter($a, 'Léa Essai', 'Lea@Exemple.ch');
        self::assertSame('/reglages/equipe', $reponse->headers->get('Location'));
        $page = (string) $a->get('/reglages/equipe')->getContent();
        self::assertStringContainsString('2 places prises sur 3', $page);
        self::assertStringContainsString('Invitée jusqu’au 21.12', $page);
        self::assertStringContainsString('Annuler l’invitation', $page);
        $courriel = '';
        foreach ($this->dossiers->courriels() as $f) {
            $courriel .= quoted_printable_decode((string) file_get_contents($f));
        }
        self::assertStringContainsString('Camille Test vous invite', $courriel);
        self::assertStringContainsString('Le lien est valable 7 jours.', $courriel);
    }

    public function testLesErreursSeDisentSousLesChamps(): void
    {
        $a = $this->titulaire();
        $vide = (string) $this->inviter($a, '', 'pas-une-adresse')->getContent();
        self::assertStringContainsString('Un nom est nécessaire.', $vide);
        self::assertStringContainsString('Cette adresse n’est pas valide.', $vide);
        self::assertStringContainsString('Cette adresse est déjà dans l’équipe.', (string) $this->inviter($a, 'Moi', 'a@exemple.ch')->getContent());
        // D-0360 : l'adresse d'un autre compte Dicta se refuse au moment d'inviter.
        $refus = $this->inviter($a, 'Marc Bühler', 'b@exemple.ch');
        self::assertSame(422, $refus->getStatusCode());
        self::assertStringContainsString('Cette adresse est déjà associée à un compte Dicta. Essayez-en une autre.', (string) $refus->getContent());
        self::assertSame(0, BaseDeTest::compter('personne'));
        self::assertSame([], $this->dossiers->courriels());
    }

    public function testLaQuatriemePlaceEstRefusee(): void
    {
        $a = $this->titulaire();
        $this->inviter($a, 'Léa Essai', 'lea@exemple.ch');
        $this->inviter($a, 'Noé Essai', 'noe@exemple.ch');
        $page = (string) $a->get('/reglages/equipe')->getContent();
        self::assertStringContainsString('Les 3 places sont prises.', $page);
        self::assertStringNotContainsString('href="/equipe/inviter"', $page);
        // Le bouton a disparu ; un envoi direct du formulaire est refusé aussi.
        self::assertSame('/reglages/equipe', $a->get('/equipe/inviter')->headers->get('Location'));
        $a->get('/reglages/equipe');
        self::assertStringContainsString('Les 3 places sont prises.', (string) $a->post('/equipe/inviter', ['nom' => 'Ana Test', 'courriel' => 'ana@exemple.ch'])->getContent());
        self::assertSame(2, BaseDeTest::compter('personne'));
    }

    public function testAnnulerLibereLaPlaceEtLeLienNeVautPlus(): void
    {
        $a = $this->titulaire();
        $this->inviter($a, 'Léa Essai', 'lea@exemple.ch');
        $lien = $this->lien('lea@exemple.ch');
        $a->get('/reglages/equipe');
        self::assertSame(303, $a->post('/equipe/' . $this->idDe('lea@exemple.ch') . '/annuler', [])->getStatusCode());
        self::assertStringContainsString('1 place prise sur 3', (string) $a->get('/reglages/equipe')->getContent());
        self::assertSame(410, $this->navigateur()->get($lien)->getStatusCode());
        self::assertFalse($a->c->artisans()->adressePrise('lea@exemple.ch'), 'l’adresse se libère');
    }

    public function testRenvoyerRemplaceLeLien(): void
    {
        $a = $this->titulaire();
        $this->inviter($a, 'Léa Essai', 'lea@exemple.ch');
        $ancien = $this->lien('lea@exemple.ch');
        $this->horloge->modify('+3 days');
        $a->get('/reglages/equipe');
        $a->post('/equipe/' . $this->idDe('lea@exemple.ch') . '/renvoyer', []);
        $a->c->apresReponse()->executer();
        $nouveau = $this->lien('lea@exemple.ch');
        self::assertNotSame($ancien, $nouveau);
        self::assertSame(410, $this->navigateur()->get($ancien)->getStatusCode());
        self::assertSame(200, $this->navigateur()->get($nouveau)->getStatusCode());
        self::assertStringContainsString('Invitée jusqu’au 24.12', (string) $a->get('/reglages/equipe')->getContent());
    }

    public function testLInviteeRejointEtEntreDansLesOffres(): void
    {
        $a = $this->titulaire();
        $this->inviter($a, 'Léa Essai', 'lea@exemple.ch');
        $lea = $this->navigateur();
        $page = (string) $lea->get($this->lien('lea@exemple.ch'))->getContent();
        self::assertStringContainsString('Rejoindre Entreprise A', $page);
        self::assertStringContainsString('Invitation de Camille Test.', $page);
        self::assertStringContainsString('value="lea@exemple.ch"', $page);
        self::assertSame(422, $lea->post($this->lien('lea@exemple.ch'), ['nom' => 'Léa Essai', 'mot_de_passe' => 'court'])->getStatusCode());
        $reponse = $lea->post($this->lien('lea@exemple.ch'), ['nom' => 'Léa Essai-Morand', 'mot_de_passe' => 'Un-mot-de-passe-de-Lea']);
        self::assertSame('/', $reponse->headers->get('Location'));
        // Elle part sur ses offres (D-0359) ; « Toutes » montre celles de l'entreprise.
        self::assertStringNotContainsString('Offre a', (string) $lea->get('/')->getContent());
        $lea->post('/offres/vue', ['vue' => 'toutes']);
        self::assertStringContainsString('Offre a', (string) $lea->get('/')->getContent());
        self::assertSame(['statut' => 'membre', 'nom' => 'Léa Essai-Morand'], BaseDeTest::ligne("SELECT statut, nom FROM personne WHERE courriel = 'lea@exemple.ch'"));
        self::assertSame(410, $this->navigateur()->get($this->lien('lea@exemple.ch'))->getStatusCode(), 'le lien sert une fois');
        self::assertSame(303, $this->navigateur()->connecter('lea@exemple.ch', 'Un-mot-de-passe-de-Lea')->getStatusCode());
        // Le titulaire la voit membre, avec « Retirer ».
        self::assertStringContainsString('aria-label="Retirer Léa Essai-Morand"', (string) $a->get('/reglages/equipe')->getContent());
    }

    public function testUnLienExpireDitQuiInvitait(): void
    {
        $a = $this->titulaire();
        $this->inviter($a, 'Léa Essai', 'lea@exemple.ch');
        $this->horloge->modify('+8 days');
        $reponse = $this->navigateur()->get($this->lien('lea@exemple.ch'));
        self::assertSame(410, $reponse->getStatusCode());
        self::assertStringContainsString('Ce lien a expiré', (string) $reponse->getContent());
        self::assertStringContainsString('Demandez une nouvelle invitation à Camille Test.', (string) $reponse->getContent());
        self::assertStringContainsString('Invitation expirée', (string) $a->get('/reglages/equipe')->getContent());
    }

    public function testRetirerFermeLaSessionEtGardeLesOffres(): void
    {
        $a = $this->titulaire();
        $this->inviter($a, 'Léa Essai', 'lea@exemple.ch');
        $lea = $this->navigateur();
        $lea->get($this->lien('lea@exemple.ch'));
        $lea->post($this->lien('lea@exemple.ch'), ['nom' => 'Léa Essai', 'mot_de_passe' => 'Un-mot-de-passe-de-Lea']);
        $id = $this->idDe('lea@exemple.ch');
        BaseDeTest::pdo()->exec("UPDATE offre SET dicte_par = $id WHERE id = {$this->jeu->offre['a']}");
        self::assertStringContainsString('Ses offres restent dans Entreprise A.', (string) $a->get("/equipe/$id/retirer")->getContent());
        self::assertSame(303, $a->post("/equipe/$id/retirer", [])->getStatusCode());
        self::assertSame('/connexion', $lea->get('/reglages')->headers->get('Location'));
        self::assertStringContainsString('Votre accès à Entreprise A a été retiré.', (string) $lea->get('/connexion')->getContent());
        self::assertStringNotContainsString('a été retiré', (string) $lea->get('/connexion')->getContent(), 'le message se dit une fois');
        self::assertSame(['dicte_par' => $id], BaseDeTest::ligne("SELECT dicte_par FROM offre WHERE id = {$this->jeu->offre['a']}"));
        self::assertStringContainsString('1 place prise sur 3', (string) $a->get('/reglages/equipe')->getContent());
        self::assertFalse($a->c->artisans()->adressePrise('lea@exemple.ch'), 'son adresse se libère');
    }

    /** Revue du 14.12 : chaque envoi compte, refus d'adresse, renvois et invitations annulées compris. */
    public function testLePlafondDesInvitationsCompteChaqueEnvoi(): void
    {
        $a = $this->titulaire();
        $this->inviter($a, 'Léa Essai', 'lea@exemple.ch');
        $lea = $this->idDe('lea@exemple.ch');
        // Dix-neuf renvois : vingt courriels d'invitation en un jour.
        for ($i = 0; $i < 19; $i++) {
            $a->get('/reglages/equipe');
            $a->post("/equipe/$lea/renvoyer", []);
        }
        $a->get('/reglages/equipe');
        self::assertSame(404, $a->post("/equipe/$lea/renvoyer", [])->getStatusCode(), 'le vingt et unième envoi est refusé');
        // Annuler puis inviter de nouveau ne remet pas le compte à zéro ; un essai d'adresse non plus.
        $a->get('/reglages/equipe');
        $a->post("/equipe/$lea/annuler", []);
        self::assertStringContainsString('Trop d’invitations aujourd’hui.', (string) $this->inviter($a, 'Marc Bühler', 'b@exemple.ch')->getContent());
        self::assertSame(['statut' => 'annulee', 'courriel' => null], BaseDeTest::ligne("SELECT statut, courriel FROM personne WHERE id = $lea"));
    }

    /** Isolation des routes /equipe/{id}/… (IsolationRoutesTest::PARAMETRE_SANS_RESSOURCE renvoie ici). */
    public function testUnTitulaireNeTouchePasAuxPersonnesDUneAutreEntreprise(): void
    {
        BaseDeTest::pdo()->exec("INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, paye_le)
            VALUES ({$this->jeu->b}, 'equipe', 'mois', 7900, 'DICTA-TEST-0002', '2026-12-01 09:00:00', '2026-12-01', '2026-12-31', '2026-12-06', 'paye', '2026-12-01 09:05:00')");
        $requete = BaseDeTest::pdo()->prepare("INSERT INTO personne (artisan_id, courriel, nom, mot_de_passe, statut, invitee_le) VALUES (:b, :c, :n, :h, :s, '2026-12-14 09:00:00')");
        $requete->execute(['b' => $this->jeu->b, 'c' => 'invitee-b@exemple.ch', 'n' => 'Invitée de B', 'h' => null, 's' => 'invitee']);
        $invitee = (int) BaseDeTest::pdo()->lastInsertId();
        $requete->execute(['b' => $this->jeu->b, 'c' => 'membre-b@exemple.ch', 'n' => 'Membre de B', 'h' => 'x', 's' => 'membre']);
        $membre = (int) BaseDeTest::pdo()->lastInsertId();
        $avant = BaseDeTest::lire('SELECT id, courriel, statut, invitee_le, version_session FROM personne ORDER BY id');
        $a = $this->titulaire();
        self::assertSame(404, $a->get("/equipe/$membre/retirer")->getStatusCode());
        $a->get('/equipe/inviter');
        $jeton = $a->jeton();
        foreach (["/equipe/$invitee/renvoyer", "/equipe/$invitee/annuler", "/equipe/$membre/retirer"] as $chemin) {
            self::assertSame(404, $a->post($chemin, ['_csrf' => $jeton])->getStatusCode(), "$chemin ouvert à A");
        }
        self::assertSame($avant, BaseDeTest::lire('SELECT id, courriel, statut, invitee_le, version_session FROM personne ORDER BY id'));
        self::assertStringNotContainsString('de B', (string) $a->get('/reglages/equipe')->getContent());
    }

    public function testUneEntrepriseSansEquipeNInvitePersonne(): void
    {
        BaseDeTest::pdo()->exec("UPDATE abonnement SET formule = 'solo'");
        $a = $this->titulaire();
        self::assertSame(404, $a->get('/equipe/inviter')->getStatusCode());
        $a->get('/reglages');
        self::assertSame(404, $a->post('/equipe/inviter', ['nom' => 'Léa', 'courriel' => 'lea@exemple.ch'])->getStatusCode());
        self::assertSame(0, BaseDeTest::compter('personne'));
    }
}
