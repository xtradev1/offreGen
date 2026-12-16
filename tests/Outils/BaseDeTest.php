<?php

declare(strict_types=1);

namespace OffreGen\Tests\Outils;

use OffreGen\Donnees\FabriqueConnexion;
use OffreGen\Http\Conteneur;

/**
 * Accès à la base de test. Refuse toute base dont le nom ne finit pas par _test :
 * les tests vident les tables, ils ne doivent jamais toucher la base de développement.
 */
final class BaseDeTest
{
    private static ?\PDO $pdo = null;

    /** @return array<string, string> */
    public static function env(): array
    {
        $env = Conteneur::lireEnvironnement(dirname(__DIR__, 2));
        $env['APP_ENV'] = 'test';
        // Une variable du shell ne doit pas changer le comportement d'un test.
        // ADRESSES et REGISTRE_COMMERCE aussi : aucun test n'appelle swisstopo ni le registre du commerce (lot 15).
        // Rien ne part non plus par courriel : ni envoi réel, ni redirection, ni alerte.
        unset($env['TRAITEMENT_IMMEDIAT'], $env['AUDIO_DOSSIER'], $env['COURRIELS_DOSSIER'], $env['TRANSCRIPTION'], $env['EXTRACTION'], $env['ADRESSES'], $env['REGISTRE_COMMERCE'],
            $env['MESSAGERIE'], $env['MAILER_DSN'], $env['COURRIELS_EXPEDITEUR'], $env['COURRIELS_REDIRIGER_VERS'], $env['COURRIELS_ENVOI_REEL_JUSQU_A'], $env['ALERTES_A'], $env['PURGE_AUDIO'],
            $env['CONTACT_ALERTE_SECURITE'], $env['CONTACT_ALERTE_COURRIEL']);
        // Aucun test n'appelle Payrexx ni n'ouvre son webhook sans le demander (PayrexxWebhookTest).
        unset($env['PAYREXX_INSTANCE'], $env['PAYREXX_CLE'], $env['PAYREXX_WEBHOOK_CLE'], $env['PAYREXX_MODE'], $env['PAYREXX_RETOUR_URL'], $env['PAYREXX_DOSSIER']);
        // Une clé fixe, la même sur toutes les copies et pour les tests d'outils/deployer-test.sh : aucun .env n'en a besoin.
        $env['SECOND_FACTEUR_CLE'] = base64_encode(str_repeat('t', 32));
        // Indexation fermée et pages juridiques lisibles, quel que soit le .env du poste : les tests qui regardent
        // l'autre état le demandent eux-mêmes (ReferencementTest, PagesJuridiquesEnCoursTest).
        unset($env['INDEXABLE'], $env['ESSAIS_PAR_JOUR']);
        $env['PAGES_JURIDIQUES'] = 'publiees';
        // Réservation des démos ouverte : ContactSiteTest regarde aussi l'état coupé.
        $env['DEMOS_RESERVABLES'] = '1';
        return $env;
    }

    public static function fabrique(): FabriqueConnexion
    {
        $fabrique = new FabriqueConnexion(self::env());
        if (!str_ends_with($fabrique->nomBase(), '_test')) {
            throw new \LogicException('Les tests refusent la base ' . $fabrique->nomBase() . ' : il faut une base *_test.');
        }
        return $fabrique;
    }

    public static function pdo(): \PDO
    {
        return self::$pdo ??= self::fabrique()->pdo();
    }

    public static function compter(string $table, string $condition = '1'): int
    {
        $requete = self::pdo()->query("SELECT COUNT(*) FROM $table WHERE $condition");
        if ($requete === false) {
            throw new \RuntimeException("Comptage impossible sur $table");
        }
        return (int) $requete->fetchColumn();
    }

    /** @return list<array<string, mixed>> toutes les lignes, pour comparer un état avant et après */
    public static function lire(string $sql): array
    {
        $requete = self::pdo()->query($sql);
        /** @var list<array<string, mixed>> */
        return $requete === false ? [] : $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed> la première ligne ; échoue s'il n'y en a pas */
    public static function ligne(string $sql): array
    {
        $requete = self::pdo()->query($sql);
        $ligne = $requete === false ? false : $requete->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($ligne)) {
            throw new \RuntimeException("Aucune ligne : $sql");
        }
        /** @var array<string, mixed> $ligne */
        return $ligne;
    }

    /** Vide les tables métier, dans l'ordre des clés étrangères. */
    public static function vider(): void
    {
        $pdo = self::pdo();
        // Une facture refaite désigne l'ancienne : on détache avant d'effacer.
        $pdo->exec('UPDATE facture SET refaite_depuis = NULL');
        // Un compte peut en désigner un autre comme créateur : on détache avant d'effacer.
        $pdo->exec('UPDATE artisan SET cree_par = NULL, apporte_par = NULL');
        // Les essais de la page de vente survivent à leur compte (artisan_id remis à NULL) : ils partent en premier,
        // juste après les parcours des affiches qui les désignent (leurs étapes partent avec eux, ON DELETE CASCADE).
        foreach (['parcours', 'affiche_remise', 'affiche', 'affiche_lot', 'affiche_lieu', 'essai_site', 'contact_site', 'prospect_note', 'prospect', 'import_ligne', 'import_catalogue', 'facture_pdf', 'facture_ligne', 'facture', 'ligne', 'offre_evenement', 'offre', 'client', 'produit', 'dictee_etape', 'dictee_rejeu', 'enregistrement', 'journal_connexion', 'jeton_acces', 'personne', 'demande_appel', 'journal_admin', 'journal_securite', 'payrexx_evenement', 'alerte_payrexx', 'paiement_abonnement', 'abonnement', 'artisan'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        // Les codes de secours et les appareils retenus partent avec les comptes (ON DELETE CASCADE). L'interrupteur du
        // second facteur revient coupé, comme la migration le pose : un test qui l'allume ne le laisse pas aux suivants.
        $pdo->exec("UPDATE interrupteur SET allume = 0, change_le = NULL WHERE nom IN ('second_facteur', 'payrexx_panne')");
    }
}
