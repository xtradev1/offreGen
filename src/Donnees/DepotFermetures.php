<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Fermer, rouvrir, changer de titulaire (comptes Équipe, lot 10 ; D-0111, D-0362). Gestes de l'administrateur sur un
 * compte client : hors portée d'artisan par nature, appelés seulement par l'administration.
 */
final class DepotFermetures
{
    public function __construct(private readonly Base $base)
    {
    }

    /**
     * Ferme un compte client : plus personne n'y entre, les sessions ouvertes tombent (titulaire et membres). Jamais un
     * compte de l'équipe de Dicta.
     */
    public function fermer(int $id, \DateTimeImmutable $quand): bool
    {
        return $this->base->transaction(function () use ($id, $quand): bool {
            $fait = $this->base->ecrire('UPDATE artisan SET ferme_le = :q, version_session = version_session + 1
                WHERE id = :id AND ferme_le IS NULL AND administrateur = 0 AND role IS NULL', ['q' => Dates::versBase($quand), 'id' => $id]) === 1;
            if ($fait) {
                $this->base->ecrire('UPDATE personne SET version_session = version_session + 1 WHERE artisan_id = :a', ['a' => $id]);
            }
            return $fait;
        });
    }

    /** Rouvre un compte fermé, tant qu'il n'est pas effacé (H2). Le renouvellement arrêté ne reprend pas. */
    public function rouvrir(int $id): bool
    {
        return $this->base->ecrire('UPDATE artisan SET ferme_le = NULL WHERE id = :id AND ferme_le IS NOT NULL', ['id' => $id]) === 1;
    }

    /** @return list<array{id: int, logo_fichier: string|null}> les comptes fermés avant $limite, pas encore effacés */
    public function fermesAvant(\DateTimeImmutable $limite): array
    {
        /** @var list<array{id: int, logo_fichier: string|null}> */
        return $this->base->lire("SELECT id, logo_fichier FROM artisan WHERE ferme_le IS NOT NULL AND ferme_le <= :l AND courriel NOT LIKE 'efface-%@efface.invalid' ORDER BY id",
            ['l' => Dates::versBase($limite)]);
    }

    /**
     * Les abonnements encore prélevés par Payrexx (un Solo dont la résiliation au passage a échoué compris), à résilier ;
     * les tentatives de paiement en attente sont annulées : payées après, elles arrivent en « payé après abandon » et
     * Xavier est alerté (Paiement\TraitementPayrexx).
     *
     * @return list<array{id: int, numero: string, payrexx_abonnement_id: int|null}>
     */
    public function abonnementsAArreter(int $id, \DateTimeImmutable $quand): array
    {
        $this->base->ecrire("UPDATE abonnement SET statut = 'annule', annule_le = :q WHERE artisan_id = :a AND moyen = 'payrexx' AND statut = 'attente'",
            ['q' => Dates::versBase($quand), 'a' => $id]);
        /** @var list<array{id: int, numero: string, payrexx_abonnement_id: int|null}> */
        return $this->base->lire("SELECT id, numero, payrexx_abonnement_id FROM abonnement WHERE artisan_id = :a AND moyen = 'payrexx' AND statut = 'paye'
            AND (payrexx_statut IS NULL OR payrexx_statut NOT IN ('in_notice', 'cancelled', 'failed')) ORDER BY id", ['a' => $id]);
    }

    /**
     * Un membre devient titulaire, le titulaire devient membre (D-0362, H1) : leurs adresses, mots de passe, noms et
     * réglages de courriel s'échangent entre la ligne `artisan` et la ligne `personne`, et « qui a dicté » suit. Leurs
     * sessions tombent. Pas pour un compte de l'équipe de Dicta, ni pour une invitée.
     */
    public function changerDeTitulaire(int $artisanId, int $personneId): bool
    {
        return $this->base->transaction(function () use ($artisanId, $personneId): bool {
            $a = $this->base->un('SELECT courriel, mot_de_passe, COALESCE(NULLIF(TRIM(contact_nom), \'\'), entreprise) AS nom, courriel_offre_prete, courriel_dictee_echec
                FROM artisan WHERE id = :a AND administrateur = 0 AND role IS NULL AND demo = 0 AND ferme_le IS NULL FOR UPDATE', ['a' => $artisanId]);
            $p = $this->base->un("SELECT courriel, mot_de_passe, nom, courriel_offre_prete, courriel_dictee_echec FROM personne
                WHERE id = :p AND artisan_id = :a AND statut = 'membre' FOR UPDATE", ['p' => $personneId, 'a' => $artisanId]);
            if ($a === null || $p === null || $p['courriel'] === null || $p['mot_de_passe'] === null) {
                return false;
            }
            // Un lien d'oubli ou d'accès ouvert avant l'échange viserait la mauvaise personne : tous ceux de l'entreprise tombent.
            $this->base->ecrire('UPDATE jeton_acces SET utilise_le = NOW() WHERE artisan_id = :a AND utilise_le IS NULL', ['a' => $artisanId]);
            // Les deux adresses sont uniques chacune dans sa table : celle du membre se libère d'abord.
            $this->base->ecrire('UPDATE personne SET courriel = NULL WHERE id = :p', ['p' => $personneId]);
            $this->base->ecrire('UPDATE artisan SET courriel = :c, mot_de_passe = :m, contact_nom = :n, courriel_offre_prete = :o, courriel_dictee_echec = :e,
                version_session = version_session + 1 WHERE id = :a',
                ['c' => $p['courriel'], 'm' => $p['mot_de_passe'], 'n' => $p['nom'], 'o' => $p['courriel_offre_prete'], 'e' => $p['courriel_dictee_echec'], 'a' => $artisanId]);
            $this->base->ecrire('UPDATE personne SET courriel = :c, mot_de_passe = :m, nom = :n, courriel_offre_prete = :o, courriel_dictee_echec = :e,
                version_session = version_session + 1, vue_offres = NULL WHERE id = :p',
                ['c' => $a['courriel'], 'm' => $a['mot_de_passe'], 'n' => mb_substr((string) $a['nom'], 0, 120), 'o' => $a['courriel_offre_prete'], 'e' => $a['courriel_dictee_echec'], 'p' => $personneId]);
            // NULL veut dire « le titulaire » : les dictées des deux s'échangent avec eux.
            foreach (['offre' => 'dicte_par', 'enregistrement' => 'personne_id'] as $table => $colonne) {
                $this->base->ecrire("UPDATE $table SET $colonne = CASE WHEN $colonne IS NULL THEN :p ELSE NULL END
                    WHERE artisan_id = :a AND ($colonne IS NULL OR $colonne = :p2)", ['p' => $personneId, 'p2' => $personneId, 'a' => $artisanId]);
            }
            return true;
        });
    }
}
