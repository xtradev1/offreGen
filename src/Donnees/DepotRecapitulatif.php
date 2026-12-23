<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Ce que lit le récapitulatif envoyé à Xavier (registre D-0084), tous comptes confondus, sur une fenêtre [de, a) :
 * les comptes gratuits créés, les abonnements payés, et ce que Payrexx a fait des abonnements en cours. Les comptes
 * de démonstration n'y figurent pas.
 *
 * @phpstan-type CompteNouveau array{id: int, entreprise: string, courriel: string}
 * Le montant est celui du prélèvement quand Payrexx l'a confirmé (paiement_abonnement), sinon le prix de l'abonnement :
 * avec un code de promotion, ce prix repasse au prix normal dès la fin de la réduction (registre D-0375). Le code n'est
 * donné que pour un prélèvement réduit.
 *
 * @phpstan-type AbonnementPaye array{artisan_id: int, entreprise: string, formule: string, rythme: string, montant_centimes: int, code: string|null, moyen: string, deja_abonne: int}
 * @phpstan-type EvenementPayrexx array{artisan_id: int, entreprise: string, resultat: string, statut: string|null, formule: string, rythme: string, montant_centimes: int, code: string|null}
 */
final class DepotRecapitulatif
{
    /** Le montant prélevé (alias p de paiement_abonnement) et le code (alias cp) d'un prélèvement réduit. */
    private const MONTANT = 'COALESCE(p.montant_centimes, ab.montant_centimes) AS montant_centimes,
        IF(p.parrainage IS NOT NULL, \'parrainage\', IF(p.montant_centimes < COALESCE(ab.prix_normal_centimes, ab.montant_centimes), cp.code, NULL)) AS code';

    public function __construct(private readonly Base $base)
    {
    }

    /** @return list<CompteNouveau> les comptes gratuits créés dans la fenêtre */
    public function comptesGratuits(\DateTimeImmutable $de, \DateTimeImmutable $a): array
    {
        /** @var list<CompteNouveau> */
        return $this->base->lire(
            'SELECT id, entreprise, courriel FROM artisan
             WHERE demo = 0 AND compte_gratuit_le >= :de AND compte_gratuit_le < :a
             ORDER BY compte_gratuit_le, id',
            ['de' => Dates::versBase($de), 'a' => Dates::versBase($a)],
        );
    }

    /**
     * Les abonnements payés dans la fenêtre (QR-facture ou premier prélèvement Payrexx). deja_abonne vaut 1 quand le
     * compte avait déjà payé un abonnement avant : ce n'est pas un nouvel abonné.
     *
     * @return list<AbonnementPaye>
     */
    public function abonnementsPayes(\DateTimeImmutable $de, \DateTimeImmutable $a): array
    {
        /** @var list<AbonnementPaye> */
        return $this->base->lire(
            'SELECT ab.artisan_id, ar.entreprise, ab.formule, ab.rythme, ab.moyen, ' . self::MONTANT . ',
                    EXISTS (SELECT 1 FROM abonnement av WHERE av.artisan_id = ab.artisan_id AND av.paye_le IS NOT NULL AND av.paye_le < ab.paye_le) AS deja_abonne
             FROM abonnement ab JOIN artisan ar ON ar.id = ab.artisan_id
             LEFT JOIN paiement_abonnement p ON p.id = (SELECT MIN(p1.id) FROM paiement_abonnement p1 WHERE p1.abonnement_id = ab.id)
             LEFT JOIN code_promo cp ON cp.id = ab.code_promo_id
             WHERE ar.demo = 0 AND ab.paye_le >= :de AND ab.paye_le < :a
             ORDER BY ab.paye_le, ab.id',
            ['de' => Dates::versBase($de), 'a' => Dates::versBase($a)],
        );
    }

    /**
     * Les parrains qui ont franchi un palier de filleuls payants dans la fenêtre (parrainage, D-0529, D-0539 : 10, 25, 50,
     * 100). Un filleul payant est confirmé : il a payé son deuxième mois. Les codes des commerciaux ne comptent pas.
     *
     * @return list<array{entreprise: string, palier: int}>
     */
    public function paliersParrains(\DateTimeImmutable $de, \DateTimeImmutable $a): array
    {
        /** @var list<array{entreprise: string, avant: int|string, apres: int|string}> $lignes */
        $lignes = $this->base->lire(
            "SELECT ar.entreprise, COALESCE(SUM(p.confirme_le < :de), 0) AS avant, COUNT(*) AS apres
             FROM parrainage p JOIN artisan ar ON ar.id = p.parrain_id
             WHERE p.nature = 'parrain' AND p.confirme_le IS NOT NULL AND p.confirme_le < :a AND ar.demo = 0
             GROUP BY ar.id, ar.entreprise HAVING apres > avant ORDER BY apres DESC, ar.entreprise",
            ['de' => Dates::versBase($de), 'a' => Dates::versBase($a)],
        );
        $paliers = [];
        foreach ($lignes as $l) {
            $palier = \OffreGen\Compte\Parrainage::palierFranchi((int) $l['avant'], (int) $l['apres']);
            if ($palier !== null) {
                $paliers[] = ['entreprise' => $l['entreprise'], 'palier' => $palier];
            }
        }
        return $paliers;
    }

    /**
     * Les renouvellements, les prélèvements refusés et les résiliations reçus de Payrexx dans la fenêtre. Le premier
     * paiement n'y est pas : il se lit dans abonnementsPayes.
     *
     * @return list<EvenementPayrexx>
     */
    public function evenementsPayrexx(\DateTimeImmutable $de, \DateTimeImmutable $a): array
    {
        /** @var list<EvenementPayrexx> */
        return $this->base->lire(
            "SELECT ab.artisan_id, ar.entreprise, e.resultat, e.statut, ab.formule, ab.rythme, " . self::MONTANT . "
             FROM payrexx_evenement e
             JOIN abonnement ab ON ab.id = e.abonnement_id
             JOIN artisan ar ON ar.id = ab.artisan_id
             LEFT JOIN paiement_abonnement p ON e.objet = 'transaction' AND p.transaction_id = e.objet_id AND p.abonnement_id = ab.id
             LEFT JOIN code_promo cp ON cp.id = ab.code_promo_id
             WHERE ar.demo = 0 AND e.recu_le >= :de AND e.recu_le < :a
               AND (e.resultat IN ('renouvele', 'refuse') OR (e.resultat = 'statut' AND e.statut = 'cancelled'))
             ORDER BY e.id",
            ['de' => Dates::versBase($de), 'a' => Dates::versBase($a)],
        );
    }
}
