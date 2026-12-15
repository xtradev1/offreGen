<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Catalogue\CatalogueFictif;
use OffreGen\Donnees\Base;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotEssaisSite;
use OffreGen\Http\Textes;
use OffreGen\Systeme\Courriel;
use OffreGen\Systeme\Messagerie;
use Psr\Clock\ClockInterface;

/**
 * Le compte gratuit sans passer par l'essai (Xavier, 2026-12-05 : « il faudrait pouvoir créer un compte sans passer par
 * le tunnel de vente », « on va faire super simple »). Le visiteur donne son courriel et son métier ; un compte de
 * visiteur se prépare comme pour l'essai, avec le catalogue du métier, sans dictée ni offre, et le courriel « Créer mon
 * compte gratuit » part avec le même lien que celui de l'essai (LiensAcces::DEMO_SITE). Le compte ne s'ouvre que par ce
 * lien : le clic prouve l'adresse (décision du 2026-12-03), le mot de passe se choisit sur la page du lien.
 *
 * Les garde-fous sont ceux de l'essai : adresses jetables refusées (Demos::courrielDuVisiteur), courriels par adresse
 * et par adresse IP comptés dans le même journal que les offres de l'essai (EssaisSite::COURRIELS_PAR_ADRESSE,
 * COURRIELS_PAR_IP). La page ne dit jamais si l'adresse a déjà un compte : demander() rend la même chose dans les deux
 * cas, et tout ce qui les distingue se fait après la réponse (preparer()).
 */
final class CompteDirect
{
    public function __construct(
        private readonly Base $base,
        private readonly DepotEssaisSite $essais,
        private readonly Comptes $comptes,
        private readonly DepotArtisans $artisans,
        private readonly LiensAcces $liens,
        private readonly Messagerie $messagerie,
        private readonly Textes $textes,
        private readonly ClockInterface $horloge,
        private readonly string $nomApplication,
        private readonly string $adresseApplication,
        private readonly string $repondreA,
    ) {
    }

    /**
     * La demande est notée et comptée, rien n'est encore préparé ni envoyé. La ligne est écrite d'abord, les limites se
     * vérifient ensuite, elle comprise : des demandes simultanées se comptent entre elles (comme EssaisSite).
     *
     * @return array{essai: int, courriel: string} la demande à préparer après la réponse, et l'adresse mise en forme
     * @throws \InvalidArgumentException adresse absente, invalide ou jetable ; métier inconnu
     * @throws LimiteEssai trop de liens vers cette adresse, ou depuis cette adresse IP, en 24 heures
     */
    public function demander(string $ip, string $saisi, string $metier): array
    {
        $courriel = Demos::courrielDuVisiteur(trim($saisi) === '' ? throw new \InvalidArgumentException('Indiquez votre courriel.') : $saisi);
        if (!isset(CatalogueFictif::libelles()[$metier])) {
            throw new \InvalidArgumentException('Choisissez votre métier.');
        }
        $maintenant = $this->maintenant();
        $essai = $this->essais->reserverSansDictee($ip, $maintenant);
        $this->essais->noterCourriel($essai, $ip, $courriel, $maintenant);
        $envois = $this->essais->courriels($essai, $courriel, $ip, $maintenant->modify('-24 hours'));
        if ($envois['adresse'] > EssaisSite::COURRIELS_PAR_ADRESSE || $envois['ip'] > EssaisSite::COURRIELS_PAR_IP) {
            // La ligne de journal part avec elle (clé étrangère) : un refus ne compte pas.
            $this->essais->oublier($essai);
            throw new LimiteEssai(LimiteEssai::COURRIELS, "Trop de liens demandés aujourd'hui. Revenez demain.");
        }
        return ['essai' => $essai, 'courriel' => $courriel];
    }

    /**
     * Après la réponse. Une adresse qui a déjà un compte reçoit le chemin de la connexion, et rien ne se prépare : seul
     * celui qui tient la boîte apprend que le compte existe. Sinon, le compte de visiteur se prépare avec le catalogue du
     * métier, et le lien part. Non réclamé, ce compte part 30 jours après sa création (SuppressionDemos), puis sa ligne
     * d'essai et l'adresse qu'elle porte (EssaisSite::purger).
     */
    public function preparer(int $essaiId, string $courriel, string $metier): void
    {
        $signataire = $this->textes->enClair('cg.b.signature');
        $existant = $this->artisans->parCourriel($courriel);
        // Une adresse de membre d'une entreprise Équipe est déjà un compte : même réponse qu'à un titulaire.
        if ($existant !== null || $this->artisans->adressePrise($courriel)) {
            // Un compte de démonstration a une adresse inventée : personne ne lirait ce courriel (LiensAcces::demanderOubli).
            if (($existant['demo'] ?? 0) !== 1) {
                Courriel::compteDejaOuvert(rtrim($this->adresseApplication, '/') . '/connexion', $signataire, $this->repondreA)
                    ->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
            }
            return;
        }
        $maintenant = $this->maintenant();
        $id = $this->base->transaction(function () use ($essaiId, $courriel, $metier, $maintenant): int {
            // Aucune offre offerte : le compte gratuit en reçoit alors CompteGratuit::OFFRES, ni plus ni moins.
            $id = $this->essais->creerCompte('visiteur-' . bin2hex(random_bytes(8)) . '@essai.invalid', EssaisSite::ENTREPRISE_PROVISOIRE, $maintenant, 0);
            $this->essais->attacherCompte($essaiId, $id);
            $this->comptes->poserMetier($id, $metier);
            $this->essais->saisirCourriel($id, $courriel);
            return $id;
        });
        Courriel::compteDuSite($this->liens->emettreLienDuSite($id), CompteGratuit::OFFRES, $signataire, $this->repondreA)
            ->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }

    private function maintenant(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->horloge->now());
    }
}
