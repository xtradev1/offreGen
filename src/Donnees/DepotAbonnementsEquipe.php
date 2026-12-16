<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

use OffreGen\Compte\Abonnement as Regles;

/**
 * Les abonnements vus par l'équipe (parcours d'achat, lot 4) : « Paiements à vérifier », le bloc de la fiche, « Marquer
 * payé » et « Annuler ». Hors portée d'artisan par nature, comme DepotEquipe : chaque lecture et chaque écriture passe
 * par la PorteeEquipe du membre (un commercial n'atteint que ses clients) ; les routes qui écrivent sont réservées à
 * l'administrateur.
 *
 * @phpstan-type AbonnementEquipe array{id: int, artisan_id: int, formule: string, rythme: string, montant_centimes: int, numero: string, reference: string|null, demande_le: string, debut: string, fin: string, echeance: string, statut: string, paye_le: string|null, marque_par: int|null, annule_le: string|null, entreprise: string, courriel: string, dictee_avant_paiement: int, moyen: string, payrexx_abonnement_id: int|null, payrexx_statut: string|null, refuse_le: string|null, nouvelle_le: string|null, verifie_le: string|null, dictee_ouverte_jusqu_au: string|null, dictee_fermee_le: string|null, payrexx_panne: int|null, payrexx_jeton: int|null, jeton_marque: string|null, jeton_fin_carte: string|null}
 */
final class DepotAbonnementsEquipe
{
    /** dictee_avant_paiement : pour Compte\Abonnement::etat, le même calcul que DepotAbonnements. */
    private static function select(): string
    {
        return 'SELECT b.id, b.artisan_id, b.formule, b.rythme, b.montant_centimes, b.numero, b.reference, b.demande_le, b.debut, b.fin, b.echeance,
                b.statut, b.paye_le, b.marque_par, b.annule_le, a.entreprise, a.courriel, ' . DepotAbonnements::dicteeAvantPaiement('b') . ' AS dictee_avant_paiement,
                b.moyen, b.payrexx_abonnement_id, b.payrexx_statut, b.refuse_le, b.nouvelle_le, b.verifie_le, b.payrexx_jeton, b.jeton_marque, b.jeton_fin_carte, ' . DepotAbonnements::payrexx('b') . '
         FROM abonnement b JOIN artisan a ON a.id = b.artisan_id
         WHERE (:tout = 1 OR a.cree_par = :acteur)';
    }

    public function __construct(private readonly Base $base)
    {
    }

    /** @return list<AbonnementEquipe> les factures en attente de paiement, la plus ancienne échéance d'abord */
    public function enAttente(PorteeEquipe $p): array
    {
        /** @var list<AbonnementEquipe> */
        // Les QR-factures seulement : un abonnement Payrexx en attente attend son webhook, pas un virement à vérifier.
        return $this->base->lire(self::select() . " AND b.statut = :attente AND b.moyen = 'qr' ORDER BY b.echeance, b.id LIMIT 200", self::portee($p) + ['attente' => Regles::ATTENTE]);
    }

    /** @return list<AbonnementEquipe> les abonnements d'un compte, le plus récent d'abord */
    public function duCompte(PorteeEquipe $p, int $artisanId): array
    {
        /** @var list<AbonnementEquipe> */
        return $this->base->lire(self::select() . ' AND b.artisan_id = :a ORDER BY b.id DESC LIMIT 50', self::portee($p) + ['a' => $artisanId]);
    }

    /** @return AbonnementEquipe|null null hors de la portée */
    public function parId(PorteeEquipe $p, int $id): ?array
    {
        /** @var AbonnementEquipe|null */
        return $this->base->un(self::select() . ' AND b.id = :id', self::portee($p) + ['id' => $id]);
    }

    /** Le paiement est arrivé sur le compte de Xavier : vrai si la facture était en attente. */
    public function marquerPaye(PorteeEquipe $p, int $id, int $acteur, \DateTimeImmutable $maintenant): bool
    {
        return $this->base->ecrire(
            'UPDATE abonnement b JOIN artisan a ON a.id = b.artisan_id SET b.statut = :paye, b.paye_le = :q, b.marque_par = :m
             WHERE b.id = :id AND b.statut = :attente AND b.moyen = \'qr\' AND (:tout = 1 OR a.cree_par = :acteur)',
            self::portee($p) + ['paye' => Regles::PAYE, 'q' => Dates::versBase($maintenant), 'm' => $acteur, 'id' => $id, 'attente' => Regles::ATTENTE],
        ) === 1;
    }

    /**
     * Annule un abonnement en attente ou payé (remboursement sous garantie, réglé à la main) : vrai s'il n'était pas
     * déjà annulé. La date d'un paiement reste : elle compte pour la garantie (DepotAbonnements::premierPaiement).
     */
    public function annuler(PorteeEquipe $p, int $id, int $acteur, \DateTimeImmutable $maintenant): bool
    {
        return $this->base->ecrire(
            'UPDATE abonnement b JOIN artisan a ON a.id = b.artisan_id SET b.statut = :annule, b.annule_le = :q, b.marque_par = :m
             WHERE b.id = :id AND b.statut <> :annule2 AND (:tout = 1 OR a.cree_par = :acteur)',
            self::portee($p) + ['annule' => Regles::ANNULE, 'annule2' => Regles::ANNULE, 'q' => Dates::versBase($maintenant), 'm' => $acteur, 'id' => $id],
        ) === 1;
    }

    /** @return array{tout: int, acteur: int} */
    private static function portee(PorteeEquipe $p): array
    {
        return ['tout' => $p->toutVoir ? 1 : 0, 'acteur' => $p->acteurId];
    }
}
