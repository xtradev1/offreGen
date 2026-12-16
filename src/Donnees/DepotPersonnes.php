<?php

declare(strict_types=1);

namespace OffreGen\Donnees;

/**
 * Les membres et les invitées des entreprises abonnées à Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md). Le
 * titulaire reste la ligne `artisan`. Hors portée pour la connexion (on cherche une adresse avant de savoir qui entre) ;
 * chaque lecture d'une liste ou d'une personne précise exige l'entreprise.
 *
 * @phpstan-type Personne array{id: int, artisan_id: int, courriel: string|null, nom: string, mot_de_passe: string|null, statut: string, version_session: int, invitee_le: string, rejoint_le: string|null, retiree_le: string|null, vue_offres: string|null, courriel_offre_prete: int, courriel_dictee_echec: int, motif_retrait: string|null}
 */
final class DepotPersonnes
{
    public const INVITEE = 'invitee';
    public const MEMBRE = 'membre';
    public const RETIREE = 'retiree';
    /** Une invitation annulée : la ligne reste pour compter les envois (Compte\Collegues::INVITATIONS_PAR_JOUR). */
    public const ANNULEE = 'annulee';

    private const COLONNES = 'id, artisan_id, courriel, nom, mot_de_passe, statut, version_session, invitee_le, rejoint_le, retiree_le, vue_offres, courriel_offre_prete, courriel_dictee_echec, motif_retrait';

    public function __construct(private readonly Base $base)
    {
    }

    /** @return Personne|null le membre ou l'invitée qui porte cette adresse (une retirée n'en a plus) */
    public function parCourriel(string $courriel): ?array
    {
        /** @var Personne|null */
        return $this->base->un('SELECT ' . self::COLONNES . ' FROM personne WHERE courriel = :c', ['c' => DepotArtisans::normaliser($courriel)]);
    }

    /** @return Personne|null */
    public function parId(int $id): ?array
    {
        /** @var Personne|null */
        return $this->base->un('SELECT ' . self::COLONNES . ' FROM personne WHERE id = :id', ['id' => $id]);
    }

    /** @return Personne|null la personne, si elle appartient à cette entreprise */
    public function dansLEntreprise(Portee $portee, int $id): ?array
    {
        /** @var Personne|null */
        return $this->base->un('SELECT ' . self::COLONNES . ' FROM personne WHERE id = :id AND artisan_id = :a', ['id' => $id, 'a' => $portee->artisanId]);
    }

    /** @return list<Personne> les membres et les invitées, dans l'ordre d'arrivée ; sans les retirées */
    public function deLEntreprise(Portee $portee): array
    {
        /** @var list<Personne> */
        return $this->base->lire('SELECT ' . self::COLONNES . ' FROM personne WHERE artisan_id = :a AND statut IN (:i, :m) ORDER BY id',
            ['a' => $portee->artisanId, 'i' => self::INVITEE, 'm' => self::MEMBRE]);
    }

    /**
     * Nouveau mot de passe d'un membre : son numéro de session avance, ses autres sessions tombent. $versionAttendue,
     * comme pour un titulaire (DepotArtisans::remplacerMotDePasse) : null pour un lien d'oubli.
     *
     * @return int|null le nouveau numéro ; null si le numéro avait changé, ou si la personne n'est plus membre
     */
    public function remplacerMotDePasse(int $id, string $hache, ?int $versionAttendue = null): ?int
    {
        return $this->base->transaction(function () use ($id, $hache, $versionAttendue): ?int {
            $touchees = $this->base->ecrire(
                'UPDATE personne SET mot_de_passe = :h, version_session = version_session + 1 WHERE id = :id AND statut = :m'
                . ($versionAttendue === null ? '' : ' AND version_session = :v'),
                ['h' => $hache, 'id' => $id, 'm' => self::MEMBRE] + ($versionAttendue === null ? [] : ['v' => $versionAttendue]),
            );
            if ($touchees !== 1) {
                return null;
            }
            return (int) $this->base->valeur('SELECT version_session FROM personne WHERE id = :id', ['id' => $id]);
        });
    }

    /** @return array<int, string> le nom de chaque personne qui a pu dicter, retirées comprises (« Dicté par ») */
    public function noms(Portee $portee): array
    {
        $noms = [];
        foreach ($this->base->lire('SELECT id, nom FROM personne WHERE artisan_id = :a', ['a' => $portee->artisanId]) as $l) {
            $noms[(int) $l['id']] = (string) $l['nom'];
        }
        return $noms;
    }

    /** Vrai quand l'entreprise a au moins un membre (le sélecteur et « Dicté par » n'ont de sens qu'à plusieurs). */
    public function aDesMembres(Portee $portee): bool
    {
        return (int) $this->base->valeur('SELECT COUNT(*) FROM personne WHERE artisan_id = :a AND statut = :m', ['a' => $portee->artisanId, 'm' => self::MEMBRE]) > 0;
    }

    /**
     * Le choix du sélecteur, retenu pour chaque personne (D-0359) : sur le membre, ou sur l'entreprise pour le titulaire.
     *
     * @param 'miennes'|'toutes' $vue
     */
    public function changerVue(Portee $portee, ?int $personneId, string $vue): void
    {
        if ($personneId === null) {
            $this->base->ecrire('UPDATE artisan SET vue_offres = :v WHERE id = :a', ['v' => $vue, 'a' => $portee->artisanId]);
            return;
        }
        $this->base->ecrire('UPDATE personne SET vue_offres = :v WHERE id = :id AND artisan_id = :a', ['v' => $vue, 'id' => $personneId, 'a' => $portee->artisanId]);
    }

    /** Le choix retenu ; null : jamais choisi (départ : ses offres pour un membre, toutes pour le titulaire). */
    public function vue(Portee $portee, ?int $personneId): ?string
    {
        $v = $personneId === null
            ? $this->base->valeur('SELECT vue_offres FROM artisan WHERE id = :a', ['a' => $portee->artisanId])
            : $this->base->valeur('SELECT vue_offres FROM personne WHERE id = :id AND artisan_id = :a', ['id' => $personneId, 'a' => $portee->artisanId]);
        return $v === 'miennes' || $v === 'toutes' ? $v : null;
    }

    /** Les deux cases de la rubrique Courriels d'un membre (D-0110). */
    public function changerCourriels(Portee $portee, int $id, bool $offrePrete, bool $dicteeEchec): void
    {
        $this->base->ecrire('UPDATE personne SET courriel_offre_prete = :o, courriel_dictee_echec = :e WHERE id = :id AND artisan_id = :a',
            ['o' => $offrePrete ? 1 : 0, 'e' => $dicteeEchec ? 1 : 0, 'id' => $id, 'a' => $portee->artisanId]);
    }

    /** Les places prises : le titulaire, les membres et les invitées (D-0358). */
    public function placesPrises(Portee $portee): int
    {
        return 1 + (int) $this->base->valeur('SELECT COUNT(*) FROM personne WHERE artisan_id = :a AND statut IN (:i, :m)',
            ['a' => $portee->artisanId, 'i' => self::INVITEE, 'm' => self::MEMBRE]);
    }

    /**
     * Les courriels d'invitation envoyés depuis $depuis, renvois et invitations annulées compris : un lien par envoi
     * (Compte\Collegues::INVITATIONS_PAR_JOUR).
     */
    public function invitationsDepuis(Portee $portee, \DateTimeImmutable $depuis): int
    {
        return (int) $this->base->valeur("SELECT COUNT(*) FROM jeton_acces WHERE artisan_id = :a AND motif = 'invitation' AND cree_le > :d",
            ['a' => $portee->artisanId, 'd' => Dates::versBase($depuis)]);
    }

    /** @return int la nouvelle invitée */
    public function inviter(Portee $portee, string $nom, string $courriel, \DateTimeImmutable $quand): int
    {
        $this->base->ecrire('INSERT INTO personne (artisan_id, courriel, nom, statut, invitee_le) VALUES (:a, :c, :n, :s, :q)',
            ['a' => $portee->artisanId, 'c' => DepotArtisans::normaliser($courriel), 'n' => $nom, 's' => self::INVITEE, 'q' => Dates::versBase($quand)]);
        return $this->base->dernierId();
    }

    /** Une invitation renvoyée : ses 7 jours repartent de ce moment. */
    public function renouveler(Portee $portee, int $id, \DateTimeImmutable $quand): void
    {
        $this->base->ecrire('UPDATE personne SET invitee_le = :q WHERE id = :id AND artisan_id = :a AND statut = :i',
            ['q' => Dates::versBase($quand), 'id' => $id, 'a' => $portee->artisanId, 'i' => self::INVITEE]);
    }

    /** L'invitation est annulée : la place et l'adresse se libèrent, son lien ne vaut plus ; la ligne reste notée. */
    public function annulerInvitation(Portee $portee, int $id): bool
    {
        return $this->base->transaction(function () use ($portee, $id): bool {
            $fait = $this->base->ecrire('UPDATE personne SET statut = :n, courriel = NULL WHERE id = :id AND artisan_id = :a AND statut = :i',
                ['n' => self::ANNULEE, 'id' => $id, 'a' => $portee->artisanId, 'i' => self::INVITEE]) === 1;
            if ($fait) {
                $this->base->ecrire('UPDATE jeton_acces SET utilise_le = NOW() WHERE personne_id = :p AND artisan_id = :a AND utilise_le IS NULL', ['p' => $id, 'a' => $portee->artisanId]);
            }
            return $fait;
        });
    }

    /**
     * Un membre retiré : son adresse se libère, son mot de passe part, son numéro de session avance (sa session tombe à
     * la requête suivante). La ligne reste : ses offres gardent son nom.
     */
    public function retirer(Portee $portee, int $id, \DateTimeImmutable $quand): bool
    {
        return $this->base->ecrire(
            'UPDATE personne SET statut = :r, courriel = NULL, mot_de_passe = NULL, version_session = version_session + 1, retiree_le = :q
             WHERE id = :id AND artisan_id = :a AND statut = :m',
            ['r' => self::RETIREE, 'q' => Dates::versBase($quand), 'id' => $id, 'a' => $portee->artisanId, 'm' => self::MEMBRE],
        ) === 1;
    }

    /**
     * L'invitée a choisi son mot de passe : elle devient membre. À appeler dans la transaction qui consomme le lien.
     *
     * @return array{artisan: int, personne: int, version: int}|null null si elle n'est plus invitée (annulée entre-temps)
     */
    public function rejoindre(int $id, string $nom, string $hache, \DateTimeImmutable $quand): ?array
    {
        $touchees = $this->base->ecrire(
            'UPDATE personne SET statut = :m, nom = IF(:n = \'\', nom, :n2), mot_de_passe = :h, rejoint_le = :q WHERE id = :id AND statut = :i',
            ['m' => self::MEMBRE, 'n' => $nom, 'n2' => mb_substr($nom, 0, 120), 'h' => $hache, 'q' => Dates::versBase($quand), 'id' => $id, 'i' => self::INVITEE],
        );
        $p = $touchees === 1 ? $this->parId($id) : null;
        return $p === null ? null : ['artisan' => $p['artisan_id'], 'personne' => $p['id'], 'version' => $p['version_session']];
    }

    /** Le hachage est à refaire (paramètres plus forts) : le numéro de session ne bouge pas. */
    public function rehacher(int $id, string $hache): void
    {
        $this->base->ecrire('UPDATE personne SET mot_de_passe = :h WHERE id = :id', ['h' => $hache, 'id' => $id]);
    }
}
