<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Les démos de l'équipe finies depuis longtemps, les comptes gratuits jamais confirmés, et leur effacement complet
 * (Compte\SuppressionDemos). Hors portée d'artisan par nature : ne sert qu'à la tâche de nuit bin/supprimer-demos.
 */
final class DepotDemosFinies
{
    /** Les tables d'un compte, dans l'ordre que demandent leurs clés étrangères. Le journal de l'équipe reste. */
    private const EFFACER = [
        'DELETE FROM facture_pdf WHERE artisan_id = :a',
        'DELETE FROM facture_ligne WHERE artisan_id = :a',
        'UPDATE facture SET refaite_depuis = NULL WHERE artisan_id = :a',
        'DELETE FROM facture WHERE artisan_id = :a',
        'DELETE FROM ligne WHERE artisan_id = :a',
        'DELETE FROM offre WHERE artisan_id = :a',
        'DELETE FROM client WHERE artisan_id = :a',
        'DELETE FROM enregistrement WHERE artisan_id = :a',
        'DELETE FROM import_ligne WHERE artisan_id = :a',
        'DELETE FROM import_catalogue WHERE artisan_id = :a',
        'DELETE FROM produit WHERE artisan_id = :a',
        'DELETE FROM demande_appel WHERE artisan_id = :a',
        'DELETE FROM jeton_acces WHERE artisan_id = :a',
    ];

    public function __construct(private readonly Base $base)
    {
    }

    /**
     * Les démos de l'équipe finies avant cette limite. Jamais un essai, une démonstration partagée (sans date de fin)
     * ou un membre de l'équipe.
     *
     * @return list<array{id: int, logo_fichier: string|null}>
     */
    public function finiesAvant(\DateTimeImmutable $limite): array
    {
        /** @var list<array{id: int, logo_fichier: string|null}> */
        return $this->base->lire(
            'SELECT id, logo_fichier FROM artisan WHERE demo = 1 AND demo_fin IS NOT NULL AND demo_fin <= :l AND administrateur = 0 AND role IS NULL ORDER BY id',
            ['l' => Dates::versBase($limite)],
        );
    }

    /**
     * Les comptes gratuits créés avant cette limite dont aucun mot de passe n'a été choisi (chantier onboarding, lot 13,
     * R9). Jamais un membre de l'équipe, même invité sans mot de passe.
     *
     * @return list<array{id: int, logo_fichier: string|null}>
     */
    public function gratuitsSansMotDePasseAvant(\DateTimeImmutable $limite): array
    {
        /** @var list<array{id: int, logo_fichier: string|null}> */
        return $this->base->lire(
            'SELECT id, logo_fichier FROM artisan WHERE ' . self::GRATUIT_SANS_MOT_DE_PASSE . ' ORDER BY id',
            ['l' => Dates::versBase($limite)],
        );
    }

    /**
     * Un compte gratuit jamais confirmé, créé avant la limite :l, sans abonnement : une facture se garde, et sa clé
     * étrangère faisait échouer la suppression chaque nuit (revue du 6 décembre, correction 5).
     */
    private const GRATUIT_SANS_MOT_DE_PASSE = 'demo = 0 AND compte_gratuit_le IS NOT NULL AND compte_gratuit_le <= :l AND acces_en_attente = 1
        AND offres_max IS NOT NULL AND essai_fin IS NULL AND administrateur = 0 AND role IS NULL
        AND NOT EXISTS (SELECT 1 FROM abonnement WHERE abonnement.artisan_id = artisan.id)';

    /**
     * Efface le compte et tout ce qui lui appartient, en une transaction. Relu dans la transaction : une démo passée à
     * l'essai entre-temps n'est pas touchée, ni un compte gratuit dont le mot de passe vient d'être choisi.
     *
     * @param bool $gratuit un compte gratuit sans mot de passe (gratuitsSansMotDePasseAvant) ; sinon une démo finie
     * @throws \RuntimeException si le compte n'est plus ce qu'il était à la lecture (rien n'est effacé)
     */
    /**
     * Un compte fermé depuis plus de 30 jours (comptes Équipe, D-0111) : ses offres, clients, factures, dictées et
     * personnes partent, ses adresses se libèrent. Ses abonnements sont les factures de Dicta, à garder : s'il en a, la
     * ligne du compte reste, anonymisée (plus d'adresse de connexion, de mot de passe, de contact ni d'IBAN) ; sinon elle
     * part aussi.
     */
    public function effacerFerme(int $id, \DateTimeImmutable $limite): void
    {
        $this->base->transaction(function () use ($id, $limite): void {
            if ($this->base->valeur('SELECT id FROM artisan WHERE id = :a AND ferme_le IS NOT NULL AND ferme_le <= :l FOR UPDATE', ['a' => $id, 'l' => Dates::versBase($limite)]) === null) {
                throw new \RuntimeException("le compte $id a été rouvert pendant la suppression, rien n'est effacé");
            }
            foreach (self::EFFACER as $sql) {
                $this->base->ecrire($sql, ['a' => $id]);
            }
            $this->base->ecrire('DELETE FROM personne WHERE artisan_id = :a', ['a' => $id]);
            if ((int) $this->base->valeur('SELECT COUNT(*) FROM abonnement WHERE artisan_id = :a', ['a' => $id]) === 0) {
                $this->base->ecrire('DELETE FROM artisan WHERE id = :a', ['a' => $id]);
                return;
            }
            $this->base->ecrire("UPDATE artisan SET courriel = CONCAT('efface-', id, '@efface.invalid'), mot_de_passe = '*', contact_nom = NULL,
                courriel_contact = NULL, telephone = NULL, iban = NULL, logo_fichier = NULL, courriel_saisi = NULL, code_parrainage = NULL, code_recu = NULL,
                version_session = version_session + 1 WHERE id = :a", ['a' => $id]);
        });
    }

    public function effacer(int $id, \DateTimeImmutable $limite, bool $gratuit = false): void
    {
        $this->base->transaction(function () use ($id, $limite, $gratuit): void {
            foreach (self::EFFACER as $sql) {
                $this->base->ecrire($sql, ['a' => $id]);
            }
            $effaces = $this->base->ecrire(
                'DELETE FROM artisan WHERE id = :a AND ' . ($gratuit ? self::GRATUIT_SANS_MOT_DE_PASSE : 'demo = 1 AND demo_fin <= :l AND administrateur = 0 AND role IS NULL'),
                ['a' => $id, 'l' => Dates::versBase($limite)],
            );
            if ($effaces !== 1) {
                throw new \RuntimeException("le compte $id a changé pendant la suppression, rien n'est effacé");
            }
        });
    }
}
