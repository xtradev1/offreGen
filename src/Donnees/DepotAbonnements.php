<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

use OffreGen\Compte\Abonnement as Regles;
use OffreGen\Facture\QrFacture;

/**
 * Les abonnements d'un compte (docs/plans/2026-12-06_parcours-achat, lot 2) : la demande, la facture et son paiement.
 * Porté par compte : l'abonnement d'un autre compte n'existe pas ici.
 *
 * @phpstan-type LignePaiement array{id: int, numero: string, montant_centimes: int, paye_le: string, debut: string, fin: string, marque: string|null, fin_carte: string|null, formule: string, rythme: string, deduction_centimes: int|null, deduction_jours: int|null, premier: int}
 * @phpstan-type LigneAbonnement array{id: int, artisan_id: int, formule: string, rythme: string, montant_centimes: int, numero: string, reference: string|null, demande_le: string, debut: string, fin: string, echeance: string, statut: string, paye_le: string|null, marque_par: int|null, annule_le: string|null, moyen: string, code_promo_id: int|null, prix_normal_centimes: int|null, reduit_restant: int, deduction_centimes: int|null, deduction_jours: int|null, payrexx_page_id: int|null, payrexx_abonnement_id: int|null, payrexx_statut: string|null, refuse_le: string|null, nouvelle_le: string|null, verifie_le: string|null, dictee_avant_paiement: int, dictee_ouverte_jusqu_au: string|null, dictee_fermee_le: string|null, payrexx_panne: int|null, payrexx_jeton: int|null, jeton_marque: string|null, jeton_fin_carte: string|null, passage_solo_le: string|null}
 */
final class DepotAbonnements
{
    private const COLONNES = 'id, artisan_id, formule, rythme, montant_centimes, numero, reference, demande_le, debut, fin, echeance, statut, paye_le, marque_par, annule_le, moyen, payrexx_page_id, payrexx_abonnement_id, payrexx_statut, refuse_le, nouvelle_le, verifie_le, code_promo_id, prix_normal_centimes, reduit_restant, deduction_centimes, deduction_jours, payrexx_jeton, jeton_marque, jeton_fin_carte, passage_solo_le';

    /**
     * 1 si l'abonnement de cette table (son alias dans la requête) peut ouvrir la dictée avant son paiement, 0 sinon
     * (Compte\Abonnement::etat) : le compte n'a aucun abonnement antérieur resté sans paiement après avoir servi. Un
     * abonnement antérieur sans paye_le est annulé ou arrivé à son terme (un seul court à la fois, ouvrir) ; il compte
     * s'il est allé à son terme, ou si une dictée a été reçue entre sa demande et son annulation. Annuler sans avoir
     * rien dicté (changer d'avis entre le mois et l'année) ne retire donc rien. Un abonnement payé puis annulé
     * (remboursé) garde sa date de paiement, il ne compte pas.
     */
    public static function dicteeAvantPaiement(string $alias): string
    {
        return "NOT EXISTS (SELECT 1 FROM abonnement anterieur WHERE anterieur.artisan_id = $alias.artisan_id AND anterieur.id < $alias.id AND anterieur.paye_le IS NULL"
            . " AND (anterieur.annule_le IS NULL OR EXISTS (SELECT 1 FROM enregistrement e WHERE e.artisan_id = anterieur.artisan_id"
            . " AND e.statut <> '" . Statut::ECHEC . "' AND e.recu_le >= anterieur.demande_le AND e.recu_le <= anterieur.annule_le)))";
    }

    private static function colonnes(): string
    {
        return self::COLONNES . ', ' . self::dicteeAvantPaiement('abonnement') . ' AS dictee_avant_paiement, ' . self::payrexx('abonnement');
    }

    /**
     * Ce que AccesPayrexx lit en plus de la ligne (docs/plans/2026-11-23_paiement-payrexx, SPEC D2) : les dérogations de
     * Xavier sur le compte et l'interrupteur « Payrexx en panne ».
     */
    public static function payrexx(string $alias): string
    {
        return "(SELECT d.dictee_ouverte_jusqu_au FROM artisan d WHERE d.id = $alias.artisan_id) AS dictee_ouverte_jusqu_au,"
            . " (SELECT d.dictee_fermee_le FROM artisan d WHERE d.id = $alias.artisan_id) AS dictee_fermee_le,"
            . " (SELECT i.allume FROM interrupteur i WHERE i.nom = 'payrexx_panne') AS payrexx_panne";
    }

    /** Les numéros de facture : « DICTA-2026-0001 », une suite continue par année, tous comptes confondus. */
    public const PREFIXE = 'DICTA-';

    /** Les prélèvements confirmés par Payrexx des abonnements du compte, chacun avec ce que dit sa facture (D-0228). */
    private const PAIEMENTS = 'SELECT p.id, p.numero, p.montant_centimes, p.paye_le, p.debut, p.fin, p.marque, p.fin_carte, COALESCE(p.formule, a.formule) AS formule, a.rythme,
        a.deduction_centimes, a.deduction_jours, p.prix_normal_centimes, p.code_promo, p.remise_pourcent, p.parrainage, p.parrainage_mois, p.id = (SELECT MIN(p2.id) FROM paiement_abonnement p2 WHERE p2.abonnement_id = p.abonnement_id) AS premier
        FROM paiement_abonnement p JOIN abonnement a ON a.id = p.abonnement_id WHERE a.artisan_id = :a';

    public function __construct(private readonly Base $base, private readonly Portee $portee)
    {
    }

    /**
     * Ouvre un abonnement, dans une transaction : la ligne du compte est verrouillée (deux demandes du même compte ne
     * passent pas ensemble), le numéro suivant est pris, la référence de paiement se fige (QrFacture::reference, qui
     * demande l'identifiant pour un QR-IBAN).
     *
     * @param string $iban le compte du créancier (VENTE_IBAN) ; vide : pas de référence
     * @return LigneAbonnement
     * @throws \DomainException un abonnement court déjà (actif ou en retard de paiement)
     */
    public function ouvrir(string $formule, string $rythme, \DateTimeImmutable $maintenant, string $iban): array
    {
        return $this->inserer($formule, $rythme, $maintenant, $iban, 'qr');
    }

    /**
     * Ouvre un abonnement payé par Payrexx (docs/plans/2026-11-23_paiement-payrexx, SPEC A2) : en attente, sans
     * référence de QR-facture ; la référence chez Payrexx est le numéro, préfixé par le site. Une tentative Payrexx
     * jamais payée (page abandonnée) est annulée d'abord : l'artisan réessaie sans rester bloqué.
     *
     * @param array{code_id: int|null, montant: int, normal: int, periodes: int}|null $reduction un code de promotion accepté
     *        (Compte\CodePromo::reduction) ou la réduction d'un filleul, sans code de promotion (Compte\Parrainage::reductionFilleul) :
     *        le prix réduit, le prix normal et le nombre de prélèvements réduits
     * @param array{centimes: int, jours: int}|null $passage le passage d'un Solo payé à Équipe (comptes Équipe, D-0357) :
     *        la tentative se pose à côté de Solo, qui court jusqu'au paiement confirmé ; la part non utilisée de Solo est
     *        déduite du premier prélèvement, puis le prix normal revient (PrixNormalPayrexx).
     * @param array{id: int, nature: string}|null $parrain le compte dont le code de parrainage a été saisi, et ce qu'il
     *        est à cet instant (parrain ou commercial) : écrit sur la ligne, le parrainage naît au premier paiement confirmé
     * @return LigneAbonnement
     * @throws \DomainException un abonnement court déjà
     */
    public function ouvrirPayrexx(string $formule, string $rythme, \DateTimeImmutable $maintenant, bool $reprise = false, ?array $reduction = null, ?array $passage = null, ?array $parrain = null): array
    {
        return $this->inserer($formule, $rythme, $maintenant, '', 'payrexx', $reprise, $reduction, $passage, $parrain);
    }

    /**
     * @param 'qr'|'payrexx' $moyen
     * @param bool $reprise « Payer » après un prélèvement refusé (registre D-0270) : la tentative se pose par-dessus
     *                      l'abonnement refusé, qui reste tel quel tant que le paiement n'est pas confirmé
     * @param array{code_id: int|null, montant: int, normal: int, periodes: int}|null $reduction
     * @param array{centimes: int, jours: int}|null $passage
     * @param array{id: int, nature: string}|null $parrain
     * @return LigneAbonnement
     */
    private function inserer(string $formule, string $rythme, \DateTimeImmutable $maintenant, string $iban, string $moyen, bool $reprise = false, ?array $reduction = null, ?array $passage = null, ?array $parrain = null): array
    {
        $montant = Regles::montant($formule, $rythme);
        $periode = Regles::periode($rythme, $maintenant);
        $echeance = Regles::echeance($maintenant);
        $annee = Regles::jour($maintenant)->format('Y');
        // Deux comptes qui demandent au même instant prennent le même numéro : l'index unique en refuse un, ou MariaDB
        // tranche un interblocage ; le perdant réessaie (aReessayer).
        for ($essai = 1; ; $essai++) {
            try {
                return $this->base->transaction(function () use ($formule, $rythme, $montant, $periode, $echeance, $annee, $maintenant, $iban, $moyen, $reprise, $reduction, $passage, $parrain): array {
                    $this->base->valeur('SELECT id FROM artisan WHERE id = :a FOR UPDATE', ['a' => $this->portee->artisanId]);
                    $courant = $this->courant();
                    if ($moyen === 'payrexx' && $courant !== null && $courant['moyen'] === 'payrexx' && $courant['statut'] === Regles::ATTENTE) {
                        $this->base->ecrire('UPDATE abonnement SET statut = :annule, annule_le = :q WHERE id = :id AND artisan_id = :a AND statut = :attente',
                            ['annule' => Regles::ANNULE, 'q' => Dates::versBase($maintenant), 'id' => $courant['id'], 'a' => $this->portee->artisanId, 'attente' => Regles::ATTENTE]);
                        $courant = $this->courant();
                    }
                    $etat = $courant === null ? null : Regles::etat($courant, $maintenant);
                    $aReprendre = $reprise && $courant !== null && $courant['moyen'] === 'payrexx' && $etat === 'refuse';
                    // Le passage de Solo à Équipe se pose à côté d'un Solo payé qui court, par Payrexx seulement.
                    $passer = $passage !== null && $formule === 'equipe' && $moyen === 'payrexx' && $courant !== null && $courant['formule'] === 'solo'
                        && $courant['moyen'] === 'payrexx' && $courant['statut'] === Regles::PAYE && $etat === 'actif';
                    if ($passage !== null && !$passer) {
                        throw new \DomainException('Aucun Solo payé à faire passer à Équipe.');
                    }
                    if ($passage !== null) {
                        $reduction = ['code_id' => null, 'montant' => max(0, $montant - $passage['centimes']), 'normal' => $montant, 'periodes' => 1];
                    }
                    if ($etat !== null && Regles::court($etat) && !$aReprendre && !$passer) {
                        throw new \DomainException('Un abonnement court déjà.');
                    }
                    // Le prélèvement refusé portait les mois d'un parrain (docs/plans/2026-12-19_parrainage, PLAN lot 6) : la
                    // reprise part au prix normal de l'abonnement refusé, sans réduction à finir (sinon : la moitié prix pour
                    // toujours). L'abonnement refusé n'est pas touché : un essai réduit peut encore être confirmé par Payrexx,
                    // à son montant (revue du 21 décembre 2026). Les mois le quittent quand la reprise est payée
                    // (DepotParrainages::liberer) et se posent sur le prélèvement qui la suit.
                    $moisDeParrain = $aReprendre && $courant['prix_normal_centimes'] !== null && (int) $this->base->valeur(
                        'SELECT COUNT(*) FROM parrainage WHERE pose_abonnement_id = :id AND parrain_id = :a AND pris_le IS NULL',
                        ['id' => $courant['id'], 'a' => $this->portee->artisanId],
                    ) > 0;
                    if ($moisDeParrain) {
                        $courant['montant_centimes'] = $courant['prix_normal_centimes'];
                        $courant['prix_normal_centimes'] = null;
                        $courant['reduit_restant'] = 0;
                    }
                    $numero = $this->numeroSuivant($annee);
                    // Après un refus, l'abonné garde son prix pendant 30 jours (Regles::montantDeReprise, registre D-0270).
                    $du = $aReprendre ? Regles::montantDeReprise($courant, $maintenant) : $montant;
                    // Une réduction en cours suit l'abonné qui paie de nouveau à son prix (registre D-0338) : le même prix
                    // réduit, pour les prélèvements réduits qui lui restaient.
                    if ($aReprendre) {
                        $reduction = $courant['prix_normal_centimes'] !== null && $courant['reduit_restant'] > 0 && $courant['code_promo_id'] !== null
                            && $du === $courant['montant_centimes']
                            ? ['code_id' => $courant['code_promo_id'], 'montant' => $du, 'normal' => min($courant['prix_normal_centimes'], $montant), 'periodes' => $courant['reduit_restant']]
                            : null;
                    }
                    if ($reduction !== null) {
                        $du = $reduction['montant'];
                    }
                    $this->base->ecrire(
                        'INSERT INTO abonnement (artisan_id, formule, rythme, montant_centimes, numero, demande_le, debut, fin, echeance, statut, moyen,
                                                 code_promo_id, prix_normal_centimes, reduit_restant, parrain_id, parrain_nature)
                         VALUES (:a, :f, :r, :m, :n, :d, :de, :fi, :e, :s, :mo, :c, :pn, :rr, :pa, :pna)',
                        ['a' => $this->portee->artisanId, 'f' => $formule, 'r' => $rythme, 'm' => $du, 'n' => $numero,
                         'd' => Dates::versBase($maintenant), 'de' => $periode['debut']->format('Y-m-d'), 'fi' => $periode['fin']->format('Y-m-d'),
                         'e' => $echeance->format('Y-m-d'), 's' => Regles::ATTENTE, 'mo' => $moyen,
                         'c' => $reduction['code_id'] ?? null, 'pn' => $reduction['normal'] ?? null, 'rr' => $reduction['periodes'] ?? 0,
                         'pa' => $parrain['id'] ?? null, 'pna' => $parrain['nature'] ?? null],
                    );
                    $id = $this->base->dernierId();
                    if ($passage !== null) {
                        $this->base->ecrire('UPDATE abonnement SET deduction_centimes = :c, deduction_jours = :j WHERE id = :id AND artisan_id = :a',
                            ['c' => $passage['centimes'], 'j' => $passage['jours'], 'id' => $id, 'a' => $this->portee->artisanId]);
                    }
                    $reference = $iban === '' ? null : QrFacture::reference($iban, $id, $numero);
                    $this->base->ecrire('UPDATE abonnement SET reference = :ref WHERE id = :id AND artisan_id = :a',
                        ['ref' => $reference, 'id' => $id, 'a' => $this->portee->artisanId]);
                    return $this->parId($id) ?? throw new \LogicException('Abonnement créé introuvable.');
                });
            } catch (\PDOException $e) {
                if (!self::aReessayer($e) || $essai >= 3) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Un abonné en cours prend un code (registre D-0338) : son abonnement payé passe au prix réduit pour les prélèvements
     * à venir. Faux si l'abonnement a déjà une réduction en cours ou n'est plus payé.
     *
     * @param array{code_id: int, montant: int, normal: int, periodes: int} $reduction
     */
    public function reduire(int $id, array $reduction, \DateTimeImmutable $maintenant): bool
    {
        return $this->base->transaction(function () use ($id, $reduction, $maintenant): bool {
            $pris = $this->base->ecrire(
                'UPDATE abonnement SET code_promo_id = :c, prix_normal_centimes = :pn, montant_centimes = :m, reduit_restant = :rr
                 WHERE id = :id AND artisan_id = :a AND statut = :paye AND prix_normal_centimes IS NULL',
                ['c' => $reduction['code_id'], 'pn' => $reduction['normal'], 'm' => $reduction['montant'], 'rr' => $reduction['periodes'],
                 'id' => $id, 'a' => $this->portee->artisanId, 'paye' => Regles::PAYE],
            ) === 1;
            if ($pris) {
                $this->base->ecrire('INSERT IGNORE INTO code_promo_utilisation (code_promo_id, artisan_id, abonnement_id, utilise_le) VALUES (:c, :a, :id, :q)',
                    ['c' => $reduction['code_id'], 'a' => $this->portee->artisanId, 'id' => $id, 'q' => Dates::versBase($maintenant)]);
            }
            return $pris;
        });
    }

    /**
     * Deux demandes qui se croisent : le même numéro, refusé par l'index unique (1062), ou l'interblocage que MariaDB
     * tranche en annulant l'une des deux transactions (1213 ; revue du 6 décembre, correction 10). La transaction est
     * annulée en entier : elle se rejoue.
     */
    public static function aReessayer(\PDOException $e): bool
    {
        return in_array($e->errorInfo[1] ?? null, [1062, 1213], true);
    }

    /** Le numéro qui suit le dernier de l'année, « DICTA-2026-0001 » au premier. Verrouille la fin de la suite. */
    private function numeroSuivant(string $annee): string
    {
        $prefixe = self::PREFIXE . $annee . '-';
        $dernier = $this->base->valeur(
            'SELECT numero FROM abonnement WHERE numero LIKE :p ORDER BY LENGTH(numero) DESC, numero DESC LIMIT 1 FOR UPDATE',
            ['p' => $prefixe . '%'],
        );
        $rang = is_string($dernier) ? (int) substr($dernier, strlen($prefixe)) + 1 : 1;
        return $prefixe . str_pad((string) $rang, 4, '0', STR_PAD_LEFT);
    }

    /** @return LigneAbonnement|null le dernier abonnement non annulé du compte */
    public function courant(): ?array
    {
        /** @var LigneAbonnement|null */
        return $this->base->un(
            'SELECT ' . self::colonnes() . ' FROM abonnement WHERE artisan_id = :a AND statut <> :annule ORDER BY id DESC LIMIT 1',
            ['a' => $this->portee->artisanId, 'annule' => Regles::ANNULE],
        );
    }

    /** @return LigneAbonnement|null le dernier abonnement payé du compte, quelles que soient les tentatives posées depuis */
    public function dernierPaye(): ?array
    {
        /** @var LigneAbonnement|null */
        return $this->base->un(
            'SELECT ' . self::colonnes() . ' FROM abonnement WHERE artisan_id = :a AND statut = :paye ORDER BY id DESC LIMIT 1',
            ['a' => $this->portee->artisanId, 'paye' => Regles::PAYE],
        );
    }

    /**
     * L'abonnement que l'application montre et dont dépend la dictée : le courant, sauf quand celui-ci est une tentative
     * de paiement périmée (page de Payrexx quittée sans retour) posée sur un abonnement au prélèvement refusé. Le refus
     * reste alors visible, avec son bouton « Payer » (registre D-0270). La tentative n'est pas annulée : payée tard, elle
     * ouvre encore.
     *
     * @return LigneAbonnement|null
     */
    public function enVigueur(\DateTimeImmutable $maintenant): ?array
    {
        $courant = $this->courant();
        // Un passage de Solo à Équipe en attente de paiement : Solo court jusqu'au paiement confirmé (Q1 A, comptes Équipe).
        if ($courant !== null && $courant['moyen'] === 'payrexx' && $courant['statut'] === Regles::ATTENTE && $courant['deduction_centimes'] !== null) {
            $solo = $this->dernierPaye();
            if ($solo !== null && $solo['id'] !== $courant['id'] && Regles::etat($solo, $maintenant) === 'actif') {
                return $solo;
            }
        }
        if ($courant === null || $courant['moyen'] !== 'payrexx' || $courant['statut'] !== Regles::ATTENTE || Regles::etat($courant, $maintenant) !== 'annule') {
            return $courant;
        }
        $ancien = $this->dernierPaye();
        return $ancien !== null && $ancien['moyen'] === 'payrexx' && Regles::etat($ancien, $maintenant) === 'refuse' ? $ancien : $courant;
    }

    /** @return list<LignePaiement> les prélèvements confirmés du compte, le plus récent d'abord */
    public function paiements(int $nombre = 36): array
    {
        /** @var list<LignePaiement> */
        return $this->base->lire(self::PAIEMENTS . ' ORDER BY p.paye_le DESC, p.id DESC LIMIT ' . max(1, min(120, $nombre)), ['a' => $this->portee->artisanId]);
    }

    /** @return LignePaiement|null le paiement d'un autre compte n'existe pas ici */
    public function paiement(int $id): ?array
    {
        /** @var LignePaiement|null */
        return $this->base->un(self::PAIEMENTS . ' AND p.id = :id', ['a' => $this->portee->artisanId, 'id' => $id]);
    }

    /** @return LigneAbonnement|null null si l'abonnement est à un autre compte */
    public function parId(int $id): ?array
    {
        /** @var LigneAbonnement|null */
        return $this->base->un(
            'SELECT ' . self::colonnes() . ' FROM abonnement WHERE id = :id AND artisan_id = :a',
            ['id' => $id, 'a' => $this->portee->artisanId],
        );
    }

    /** L'artisan annule une facture pas encore payée. Faux si elle n'est pas (ou plus) en attente. */
    public function annuler(int $id, \DateTimeImmutable $maintenant): bool
    {
        return $this->base->ecrire(
            'UPDATE abonnement SET statut = :annule, annule_le = :q WHERE id = :id AND artisan_id = :a AND statut = :attente',
            ['annule' => Regles::ANNULE, 'q' => Dates::versBase($maintenant), 'id' => $id, 'a' => $this->portee->artisanId, 'attente' => Regles::ATTENTE],
        ) === 1;
    }

    /** Les demandes d'abonnement du compte depuis cet instant, annulées comprises (limite de AbonnementControleur::creer). */
    public function demandesDepuis(\DateTimeImmutable $depuis): int
    {
        return (int) $this->base->valeur(
            'SELECT COUNT(*) FROM abonnement WHERE artisan_id = :a AND demande_le > :d',
            ['a' => $this->portee->artisanId, 'd' => Dates::versBase($depuis)],
        );
    }

    /** La date du premier paiement du compte (garantie de 30 jours, SPEC A7) ; null s'il n'a jamais payé. */
    public function premierPaiement(): ?\DateTimeImmutable
    {
        $paye = $this->base->valeur(
            // Un abonnement payé puis annulé (remboursé) garde sa date de paiement : elle compte encore.
            'SELECT MIN(paye_le) FROM abonnement WHERE artisan_id = :a AND paye_le IS NOT NULL',
            ['a' => $this->portee->artisanId],
        );
        return is_string($paye) ? Dates::depuisBase($paye) : null;
    }
}
