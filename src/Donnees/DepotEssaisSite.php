<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Les essais sans compte de la page de vente (chantier 2026-11-27_site-vente) : une ligne par dictée d'un visiteur.
 * Hors portée d'artisan, comme FileTraitement : le visiteur n'a pas de session. Chaque lecture exige l'empreinte du
 * témoin de son navigateur, qui tient lieu d'identifiant : un essai ne se lit jamais par un numéro venu de la requête.
 *
 * Les limites se vérifient après l'écriture, jamais avant (revue de sécurité du 2026-12-03) : la ligne est posée, puis
 * comptée avec les autres ; au-delà de la limite, elle est retirée. Une rafale de requêtes simultanées se compte
 * elle-même et ne passe pas.
 *
 * @phpstan-type EssaiSite array{id: int, artisan_id: int|null, uuid: string|null, cree_le: string, metier_le: string|null, courriel: string|null, courriel_le: string|null, compte_le: string|null}
 */
final class DepotEssaisSite
{
    private const COLONNES = 'id, artisan_id, uuid, cree_le, metier_le, courriel, courriel_le, compte_le';
    /**
     * L'offre de l'enregistrement « e » est rédigée et n'a aucune ligne, pas même une ligne retirée par le visiteur :
     * l'IA n'a rien trouvé à chiffrer (micro muet, bruit). Les lignes retirées comptent : vider son offre à la main ne
     * rend pas un essai.
     */
    private const SANS_LIGNE = "e.statut = 'pret' AND NOT EXISTS (SELECT 1 FROM offre o JOIN ligne l ON l.offre_id = o.id WHERE o.enregistrement_id = e.id AND o.artisan_id = e.artisan_id)";

    public function __construct(private readonly Base $base)
    {
    }

    /** Une place prise pour un envoi d'audio, avant tout travail : elle compte déjà dans les limites. */
    public function reserver(string $navigateur, string $ip, \DateTimeImmutable $quand): int
    {
        $this->base->ecrire('INSERT INTO essai_site (navigateur, ip, cree_le) VALUES (:n, :i, :q)', ['n' => $navigateur, 'i' => $ip, 'q' => Dates::versBase($quand)]);
        return $this->base->dernierId();
    }

    /**
     * Une demande de compte gratuit sans dictée (CompteDirect) : elle compte dans les limites de courriels, pas dans les
     * envois d'audio. Son navigateur est tiré au sort : aucun témoin ne la désigne, la fenêtre de l'essai ne la lit pas.
     */
    public function reserverSansDictee(string $ip, \DateTimeImmutable $quand): int
    {
        $this->base->ecrire('INSERT INTO essai_site (navigateur, ip, cree_le, sans_dictee) VALUES (:n, :i, :q, 1)',
            ['n' => bin2hex(random_bytes(32)), 'i' => $ip, 'q' => Dates::versBase($quand)]);
        return $this->base->dernierId();
    }

    /** La demande sans dictée reçoit son compte de visiteur. */
    public function attacherCompte(int $id, int $artisanId): void
    {
        $this->base->ecrire('UPDATE essai_site SET artisan_id = :a WHERE id = :id AND artisan_id IS NULL AND sans_dictee = 1', ['a' => $artisanId, 'id' => $id]);
    }

    /** La place devient un essai : son compte de visiteur et sa dictée. */
    public function attacher(int $id, int $artisanId, string $uuid): void
    {
        $this->base->ecrire('UPDATE essai_site SET artisan_id = :a, uuid = :u WHERE id = :id AND artisan_id IS NULL', ['a' => $artisanId, 'u' => $uuid, 'id' => $id]);
    }

    /** L'envoi est refusé : sa place est rendue, tant qu'aucun compte ne lui est attaché. */
    public function oublier(int $id): void
    {
        $this->base->ecrire('DELETE FROM essai_site WHERE id = :id AND artisan_id IS NULL', ['id' => $id]);
    }

    /**
     * Le dernier essai de ce navigateur dont le compte existe encore : c'est le seul que ses pages lisent.
     *
     * @return EssaiSite|null
     */
    public function dernier(string $navigateur): ?array
    {
        /** @var EssaiSite|null */
        return $this->base->un(
            'SELECT ' . self::COLONNES . ' FROM essai_site WHERE navigateur = :n AND artisan_id IS NOT NULL ORDER BY id DESC LIMIT 1',
            ['n' => $navigateur],
        );
    }

    /**
     * Les envois d'audio depuis une date, places réservées comprises : par ce navigateur, par cette adresse IP, en tout.
     * Une demande de compte sans dictée n'en est pas un.
     *
     * @return array{navigateur: int, ip: int, tous: int}
     */
    public function envois(string $navigateur, string $ip, \DateTimeImmutable $depuis): array
    {
        return $this->compter('cree_le > :d AND sans_dictee = 0', $navigateur, $ip, $depuis);
    }

    /**
     * Les essais dont le compte a été supprimé et qui sont plus anciens qu'une date : leur ligne part, avec l'adresse
     * de courriel qu'elle portait et son journal d'envois (clé étrangère). Un essai devenu compte reste.
     *
     * @return int le nombre d'essais effacés
     */
    public function purger(\DateTimeImmutable $avant): int
    {
        return $this->base->ecrire('DELETE FROM essai_site WHERE artisan_id IS NULL AND cree_le < :d', ['d' => Dates::versBase($avant)]);
    }

    /**
     * Les offres d'essai depuis une date, comptées au choix du métier (Xavier, 2026-11-28).
     *
     * @return array{navigateur: int, ip: int, tous: int}
     */
    public function essais(string $navigateur, string $ip, \DateTimeImmutable $depuis): array
    {
        // Une dictée finie en échec ne compte pas : le visiteur n'a rien reçu (revue du 2026-12-03). Une offre rédigée
        // sans ligne non plus (Xavier, 2026-12-04) ; une offre encore en rédaction compte, pour que la garde tienne
        // pendant le traitement.
        return $this->compter("metier_le > :d AND NOT EXISTS (SELECT 1 FROM enregistrement e WHERE e.uuid = essai_site.uuid AND (e.statut = 'echec' OR ("
            . self::SANS_LIGNE . ')))', $navigateur, $ip, $depuis);
    }

    /** L'offre de cet enregistrement est rédigée sans aucune ligne (SANS_LIGNE). */
    public function redigeeSansLigne(string $uuid): bool
    {
        return $this->base->valeur('SELECT 1 FROM enregistrement e WHERE e.uuid = :u AND ' . self::SANS_LIGNE, ['u' => $uuid]) !== false;
    }

    /**
     * @param string $condition une condition écrite ici, jamais un texte venu d'une requête ; elle porte « :d »
     * @return array{navigateur: int, ip: int, tous: int}
     */
    private function compter(string $condition, string $navigateur, string $ip, \DateTimeImmutable $depuis): array
    {
        $l = $this->base->un(
            "SELECT COALESCE(SUM(navigateur = :n), 0) AS navigateur, COALESCE(SUM(ip = :i), 0) AS ip, COUNT(*) AS tous
             FROM essai_site WHERE $condition",
            ['n' => $navigateur, 'i' => $ip, 'd' => Dates::versBase($depuis)],
        ) ?? [];
        return ['navigateur' => (int) ($l['navigateur'] ?? 0), 'ip' => (int) ($l['ip'] ?? 0), 'tous' => (int) ($l['tous'] ?? 0)];
    }

    /** Le métier est choisi : l'essai compte. Faux s'il l'était déjà. */
    public function noterMetier(int $id, \DateTimeImmutable $quand): bool
    {
        return $this->base->ecrire('UPDATE essai_site SET metier_le = :q WHERE id = :id AND metier_le IS NULL', ['q' => Dates::versBase($quand), 'id' => $id]) === 1;
    }

    /** Le choix du métier est refusé (limite atteinte) : l'essai ne compte plus. */
    public function annulerMetier(int $id): void
    {
        $this->base->ecrire('UPDATE essai_site SET metier_le = NULL WHERE id = :id', ['id' => $id]);
    }

    /** L'adresse où l'offre part : notée sur l'essai, et au journal des envois, qui porte les limites. */
    public function noterCourriel(int $id, string $ip, string $courriel, \DateTimeImmutable $quand): int
    {
        $this->base->ecrire('UPDATE essai_site SET courriel = :c, courriel_le = :q WHERE id = :id', ['c' => $courriel, 'q' => Dates::versBase($quand), 'id' => $id]);
        $this->base->ecrire('INSERT INTO essai_site_courriel (essai_id, ip, courriel, cree_le) VALUES (:e, :i, :c, :q)',
            ['e' => $id, 'i' => $ip, 'c' => $courriel, 'q' => Dates::versBase($quand)]);
        return $this->base->dernierId();
    }

    /** L'envoi est refusé (limite atteinte) : sa ligne de journal part, l'adresse de l'essai redevient la précédente. */
    public function annulerCourriel(int $envoiId, int $essaiId, ?string $courrielAvant, ?string $courrielLeAvant): void
    {
        $this->base->ecrire('DELETE FROM essai_site_courriel WHERE id = :id', ['id' => $envoiId]);
        $this->base->ecrire('UPDATE essai_site SET courriel = :c, courriel_le = :q WHERE id = :id', ['c' => $courrielAvant, 'q' => $courrielLeAvant, 'id' => $essaiId]);
    }

    /**
     * Les offres envoyées par courriel : par cet essai (depuis toujours), vers cette adresse et par cette adresse IP
     * (depuis une date).
     *
     * @return array{essai: int, adresse: int, ip: int}
     */
    public function courriels(int $essaiId, string $courriel, string $ip, \DateTimeImmutable $depuis): array
    {
        $l = $this->base->un(
            'SELECT COALESCE(SUM(essai_id = :e), 0) AS essai, COALESCE(SUM(courriel = :c AND cree_le > :d1), 0) AS adresse, COALESCE(SUM(ip = :i AND cree_le > :d2), 0) AS ip
             FROM essai_site_courriel WHERE essai_id = :e2 OR courriel = :c2 OR ip = :i2',
            ['e' => $essaiId, 'c' => $courriel, 'i' => $ip, 'd1' => Dates::versBase($depuis), 'd2' => Dates::versBase($depuis), 'e2' => $essaiId, 'c2' => $courriel, 'i2' => $ip],
        ) ?? [];
        return ['essai' => (int) ($l['essai'] ?? 0), 'adresse' => (int) ($l['adresse'] ?? 0), 'ip' => (int) ($l['ip'] ?? 0)];
    }

    /** Le compte de visiteur est devenu un compte gratuit : son essai le note. Sans effet sur un autre compte. */
    public function noterCompte(int $artisanId, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire('UPDATE essai_site SET compte_le = :q WHERE artisan_id = :a AND compte_le IS NULL', ['q' => Dates::versBase($quand), 'a' => $artisanId]);
    }

    /**
     * Le courriel noté sur le compte de visiteur, sa ligne verrouillée jusqu'à la fin de la transaction en cours : à
     * appeler dans une transaction, par qui change cette adresse ou émet un lien pour elle. Null sans adresse, ou si le
     * compte n'est plus un compte de visiteur.
     */
    public function courrielVerrouille(int $artisanId): ?string
    {
        $courriel = $this->base->valeur('SELECT courriel_saisi FROM artisan WHERE id = :id AND demo = 1 FOR UPDATE', ['id' => $artisanId]);
        return is_string($courriel) ? $courriel : null;
    }

    /**
     * Un aperçu du PDF de plus pour cet essai : chaque aperçu coûte deux rendus. Faux une fois le plafond atteint.
     */
    public function compterApercu(int $id, int $max): bool
    {
        return $this->base->ecrire('UPDATE essai_site SET apercus = apercus + 1 WHERE id = :id AND apercus < :m', ['id' => $id, 'm' => $max]) === 1;
    }

    /**
     * Le compte de visiteur : une démonstration sans créateur, que personne n'ouvre et dont le mot de passe ne vaut
     * rien (aucun hachage : rien à vérifier, rien à calculer à chaque dictée). Sa date de fin est celle de sa création :
     * SuppressionDemos compte ses 30 jours à partir d'elle. Une offre offerte : celle que le visiteur dicte sur la page
     * (Xavier, 2026-11-28 : les 5 offres gratuites viennent « en plus ») ; aucune pour un compte demandé sans dictée
     * (CompteDirect).
     */
    public function creerCompte(string $adresse, string $entreprise, \DateTimeImmutable $quand, int $offertes = 1): int
    {
        $this->base->ecrire(
            "INSERT INTO artisan (courriel, mot_de_passe, entreprise, demo, demo_fin, offres_max, offres_offertes, cree_le) VALUES (:c, '*', :e, 1, :f, :m, :o, :q)",
            ['c' => $adresse, 'e' => $entreprise, 'f' => Dates::versBase($quand), 'm' => $offertes, 'o' => $offertes, 'q' => Dates::versBase($quand)],
        );
        return $this->base->dernierId();
    }

    /** Le nom d'entreprise tapé par le visiteur, tant que son compte n'est pas créé. */
    public function nommerEntreprise(int $artisanId, string $entreprise): void
    {
        $this->base->ecrire('UPDATE artisan SET entreprise = :e WHERE id = :id AND demo = 1', ['e' => $entreprise, 'id' => $artisanId]);
    }

    /** Le courriel donné par le visiteur, que l'écran « Créer mon compte gratuit » du lien reprend (courriel_saisi). */
    public function saisirCourriel(int $artisanId, string $courriel): void
    {
        $this->base->ecrire('UPDATE artisan SET courriel_saisi = :c WHERE id = :id AND demo = 1', ['c' => $courriel, 'id' => $artisanId]);
    }
}
