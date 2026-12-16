<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

use OffreGen\Compte\Abonnement;
use OffreGen\Donnees\Dates;

/**
 * Qui dicte, pour un abonnement payé par Payrexx (docs/plans/2026-11-23_paiement-payrexx/SPEC.md, B1 à B5, D2 ;
 * registre D-0043 à D-0045). Fonctions pures : la ligne vient de DepotAbonnements, avec les dérogations du compte et
 * l'interrupteur de panne.
 *
 * Dans l'ordre :
 * - annulé dans Dicta : annule ;
 * - Xavier a fermé la dictée : ferme (la panne n'y change rien) ;
 * - Xavier l'a ouverte jusqu'à un jour : actif jusqu'à ce jour compris ;
 * - jamais payé : attente, même pour Équipe (le délai ne vaut qu'au renouvellement) ;
 * - un prélèvement refusé : sursis pendant le délai de la formule (Solo 0, Équipe 2 jours), puis refuse ; Payrexx en
 *   panne : actif ;
 * - renouvellement arrêté, résilié ou abandonné sans refus : actif jusqu'au dernier jour de la période, puis termine ;
 * - sinon actif, même l'échéance passée : sans réponse de Payrexx, personne n'est bloqué (Xavier est alerté, B4).
 *
 * Les jours (fin, dictee_ouverte_jusqu_au) sont ceux de Zurich, comptés en entier ; les instants sont en UTC (Dates).
 */
final class AccesPayrexx
{
    /** Les statuts de Payrexx après lesquels plus aucun prélèvement ne part. */
    public const FINIS = ['in_notice', 'cancelled', 'failed'];
    /** La durée de vie d'une tentative de paiement en attente du webhook. */
    public const ATTENTE_MINUTES = 30;

    /**
     * @param array<string, mixed> $abonnement
     * @return 'attente'|'actif'|'sursis'|'refuse'|'ferme'|'termine'|'annule'
     */
    public static function etat(array $abonnement, \DateTimeImmutable $maintenant): string
    {
        $aujourdhui = Abonnement::jour($maintenant)->format('Y-m-d');
        if ($abonnement['statut'] === Abonnement::ANNULE) {
            return 'annule';
        }
        if (self::texte($abonnement, 'dictee_fermee_le') !== null) {
            return 'ferme';
        }
        $ouverte = self::texte($abonnement, 'dictee_ouverte_jusqu_au');
        if ($ouverte !== null && $aujourdhui <= $ouverte) {
            return 'actif';
        }
        if ($abonnement['statut'] !== Abonnement::PAYE) {
            // Une page de paiement quittée sans retour (onglet fermé) : au bout de 30 minutes, la tentative ne compte plus ;
            // le compte retrouve ses offres gratuites et peut réessayer (revue justesse du 8 décembre, 4). Un paiement
            // confirmé plus tard l'ouvre encore (DepotPayrexx::confirmerPremier).
            $demande = self::texte($abonnement, 'demande_le');
            if ($demande !== null && Dates::depuisBase($demande) < $maintenant->modify('-' . self::ATTENTE_MINUTES . ' minutes')) {
                return 'annule';
            }
            return 'attente';
        }
        if (self::texte($abonnement, 'refuse_le') !== null) {
            // Prélevé d'avance et refusé (D-0429, conditions générales art. 7.6) : la dictée ferme au jour de l'échéance.
            if ($aujourdhui < $abonnement['fin']) {
                return 'actif';
            }
            $fin = self::finDuSursis($abonnement);
            if ($fin !== null && $maintenant < $fin) {
                return 'sursis';
            }
            return (bool) ($abonnement['payrexx_panne'] ?? false) ? 'actif' : 'refuse';
        }
        if (in_array($abonnement['payrexx_statut'] ?? null, self::FINIS, true) && $aujourdhui > $abonnement['fin']) {
            return 'termine';
        }
        return 'actif';
    }

    /**
     * Faut-il demander l'état de l'abonnement à Payrexx (SPEC B4) : payé, sans refus, prélèvement encore attendu, 24 heures
     * passées depuis le début du jour de l'échéance, et pas de question dans la dernière heure.
     *
     * @param array<string, mixed> $abonnement
     */
    public static function aVerifier(array $abonnement, \DateTimeImmutable $maintenant): bool
    {
        if ($abonnement['statut'] !== Abonnement::PAYE || self::texte($abonnement, 'refuse_le') !== null
            || in_array($abonnement['payrexx_statut'] ?? null, self::FINIS, true)) {
            return false;
        }
        $echeance = Abonnement::jour(new \DateTimeImmutable($abonnement['fin'], new \DateTimeZone('Europe/Zurich')));
        if ($maintenant < $echeance->modify('+24 hours')) {
            return false;
        }
        $verifie = self::texte($abonnement, 'verifie_le');
        return $verifie === null || Dates::depuisBase($verifie) <= $maintenant->modify('-1 hour');
    }

    /**
     * L'instant où un abonnement refusé se ferme, ou null : pas de refus, ou une formule sans délai (Solo).
     *
     * @param array<string, mixed> $abonnement
     */
    public static function finDuSursis(array $abonnement): ?\DateTimeImmutable
    {
        $refuse = self::texte($abonnement, 'refuse_le');
        $jours = Abonnement::graceJours((string) $abonnement['formule']);
        return $refuse === null || $jours === 0 ? null : Dates::depuisBase($refuse)->modify("+$jours days");
    }

    /** @param array<string, mixed> $ligne */
    private static function texte(array $ligne, string $cle): ?string
    {
        $valeur = $ligne[$cle] ?? null;
        return $valeur === null || $valeur === '' ? null : (string) $valeur;
    }
}
