<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotPersonnes;
use OffreGen\Donnees\JournalConnexions;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Connexion par courriel et mot de passe, gardée dans la session.
 * Après ESSAIS_MAX échecs en FENETRE_MINUTES (même courriel ou même adresse IP), plus aucun essai n'est vérifié.
 *
 * Comptes Équipe (docs/plans/2026-12-07_comptes-equipe/PLAN.md) : un membre se connecte avec l'adresse de sa ligne
 * `personne`. Sa session porte l'entreprise (artisan_id), sa personne et le numéro de session de la personne. Sans
 * personne dans la session, c'est le titulaire, comme avant.
 */
final class Authentification
{
    public const ESSAIS_MAX = 5;
    public const FENETRE_MINUTES = 15;
    public const ESSAIS_RESEAU_MAX = 20;
    public const ESSAIS_COURRIEL_MAX = 20;
    private const CLE_SESSION = 'artisan_id';
    private const CLE_VERSION = 'version_session';
    private const CLE_ATTENTE = 'second_facteur_attente';
    private const CLE_PERSONNE = 'personne_id';
    /** L'entreprise d'un membre qui vient d'être retiré : la page de connexion le lui dit une fois (D-0362, G1). */
    private const CLE_RETIRE = 'acces_retire';
    /** Un membre retiré par le passage à Solo (D-0435) : la connexion dit seulement que ce compte n'est plus valable. */
    private const CLE_FINI = 'acces_fini';

    /**
     * Hachage d'un mot de passe aléatoire jeté, aux paramètres des vrais : un courriel inconnu coûte
     * le même temps de vérification qu'un courriel connu, la durée de la réponse ne trahit pas les comptes.
     */
    private const HACHE_FACTICE = '$argon2id$v=19$m=65536,t=4,p=1$U1Z0UWkvdlFWd1lHZnM4cg$tTQEvQsxa297hBuIaVx4x9ek9OdJWOfMSVfHkv+qBUY';

    public function __construct(
        private readonly DepotArtisans $artisans,
        private readonly JournalConnexions $journal,
        private readonly PasswordHasherInterface $hacheur,
        private readonly ClockInterface $horloge,
        private readonly SecondFacteur $secondFacteur,
        /** @var (\Closure(int, int, int): void)|null appelé quand des codes faux bloquent un compte : id, nombre, minutes */
        private readonly ?\Closure $surBlocage = null,
        private readonly ?DepotPersonnes $personnes = null,
    ) {
    }

    /**
     * Le frein, à trois seuils (audit du 2026-12-15, registres D-0414 et D-0419).
     * - ESSAIS_MAX échecs en FENETRE_MINUTES sur ce courriel depuis ce réseau : ce courriel est fermé depuis ce réseau
     *   seulement. Avant, cinq mauvais mots de passe tapés par n'importe qui sur l'adresse d'un artisan le tenaient
     *   dehors, lui, où qu'il soit ; et deux artisans sur le même Wi-Fi se bloquaient l'un l'autre.
     * - ESSAIS_RESEAU_MAX échecs en FENETRE_MINUTES depuis ce réseau, tous courriels confondus : le réseau est fermé
     *   (un mot de passe essayé sur beaucoup de comptes).
     * - ESSAIS_COURRIEL_MAX échecs en une heure sur ce courriel, tous réseaux confondus : le courriel est fermé (une
     *   attaque répartie sur beaucoup d'adresses).
     */
    private function tropDEchecs(string $courriel, string $ip, \DateTimeImmutable $maintenant): bool
    {
        $fenetre = $maintenant->modify('-' . self::FENETRE_MINUTES . ' minutes');
        return $this->journal->echecsDuCouple($courriel, $ip, $fenetre) >= self::ESSAIS_MAX
            || $this->journal->echecsDuReseau($ip, $fenetre) >= self::ESSAIS_RESEAU_MAX
            || $this->journal->echecsDuCourriel($courriel, $maintenant->modify('-1 hour')) >= self::ESSAIS_COURRIEL_MAX;
    }

    public function connecter(Request $requete, string $courriel, string $motDePasse): ResultatConnexion
    {
        $ip = $requete->getClientIp() ?? '0.0.0.0';
        $maintenant = $this->horloge->now();

        // Un essai refusé pendant le blocage n'est pas noté (revue du 2026-11-18, M3) : noté comme un échec, il
        // prolongeait le blocage, et quiconque connaît le courriel d'un artisan pouvait le tenir dehors.
        if ($this->tropDEchecs($courriel, $ip, $maintenant)) {
            return ResultatConnexion::TropDEssais;
        }

        $artisan = $this->artisans->parCourriel($courriel);
        // Un compte fermé par l'administration (D-0111) : personne n'y entre plus, ni le titulaire ni ses membres.
        if ($artisan !== null && $artisan['ferme_le'] !== null) {
            // La même durée qu'un mauvais mot de passe : la réponse ne dit pas qu'un compte fermé existe à cette adresse.
            $this->hacheur->verify($artisan['mot_de_passe'], $motDePasse);
            $this->journal->noter($artisan['id'], $courriel, $ip, false, $maintenant);
            return ResultatConnexion::Refusee;
        }
        // Pas de titulaire à cette adresse : un membre, peut-être. Une invitée qui n'a pas rejoint n'a pas de mot de passe.
        $membre = $artisan === null ? $this->personnes?->parCourriel($courriel) : null;
        if ($membre !== null && ($membre['statut'] !== DepotPersonnes::MEMBRE || $membre['mot_de_passe'] === null)) {
            $membre = null;
        }
        if ($membre !== null) {
            return $this->connecterMembre($requete, $membre, $courriel, $motDePasse, $ip, $maintenant);
        }
        $hache = $artisan['mot_de_passe'] ?? self::HACHE_FACTICE;
        // Vérifier d'abord, toujours : même coût que le compte existe ou non.
        $correct = $this->hacheur->verify($hache, $motDePasse);
        if (!$correct || $artisan === null) {
            $this->journal->noter($artisan['id'] ?? null, $courriel, $ip, false, $maintenant);
            return ResultatConnexion::Refusee;
        }

        if ($this->hacheur->needsRehash($hache)) {
            $this->artisans->changerMotDePasse($artisan['id'], $this->hacheur->hash($motDePasse));
        }
        $ouverture = $this->ouvrirSession($requete, $artisan['id'], $artisan['version_session']);
        if ($ouverture === Ouverture::CodeAttendu) {
            // La connexion n'est réussie qu'avec le code : notée par confirmerAttente (revue du 2026-12-02).
            return ResultatConnexion::CodeAttendu;
        }
        $this->journal->noter($artisan['id'], $courriel, $ip, true, $maintenant);
        return ResultatConnexion::Reussie;
    }

    /**
     * @param array{id: int, artisan_id: int, mot_de_passe: string|null, version_session: int} $membre
     */
    private function connecterMembre(Request $requete, array $membre, string $courriel, string $motDePasse, string $ip, \DateTimeImmutable $maintenant): ResultatConnexion
    {
        $hache = $membre['mot_de_passe'] ?? self::HACHE_FACTICE;
        $ferme = ($this->artisans->parId($membre['artisan_id'])['ferme_le'] ?? null) !== null;
        if (!$this->hacheur->verify($hache, $motDePasse) || $ferme) {
            $this->journal->noter($membre['artisan_id'], $courriel, $ip, false, $maintenant);
            return ResultatConnexion::Refusee;
        }
        if ($this->hacheur->needsRehash($hache)) {
            $this->personnes?->rehacher($membre['id'], $this->hacheur->hash($motDePasse));
        }
        $this->ouvrirSession($requete, $membre['artisan_id'], $membre['version_session'], false, null, $membre['id']);
        $this->journal->noter($membre['artisan_id'], $courriel, $ip, true, $maintenant);
        return ResultatConnexion::Reussie;
    }

    /**
     * Session neuve : une session posée avant par un tiers ne sert à rien, et rien de la session d'avant (message en
     * attente, jeton CSRF) ne passe au compte qui entre (revue du 2026-11-18, M5). Sert aussi après un lien d'accès.
     *
     * Second facteur (docs/plans/2026-12-02_second-facteur/PLAN.md, lot 3) : tous les chemins qui ouvrent une session
     * passent ici. Quand le compte doit taper un code, la session ne reçoit que l'attente : artisanConnecte() rend null,
     * le noyau ferme toutes les pages, /connexion mène à /connexion/code. $secondFacteurPasse : le code vient d'être tapé,
     * ou la session d'avant l'avait passé (retour d'une démo d'entraînement). $apres : la page où mener après le code.
     * $personneId : un membre d'une entreprise Équipe ; $versionSession est alors le numéro de sa personne. Le second
     * facteur, réservé à l'équipe de Dicta (SecondFacteur::exige), ne le concerne pas.
     */
    public function ouvrirSession(Request $requete, int $artisanId, int $versionSession, bool $secondFacteurPasse = false, ?string $apres = null, ?int $personneId = null): Ouverture
    {
        $session = $requete->getSession();
        // Le témoin de l'appareil se lit avant de vider la session : il est dans la requête, pas dans la session.
        $exige = $personneId === null && !$secondFacteurPasse && $this->secondFacteur->exige($artisanId, $requete);
        $session->invalidate();
        if ($exige) {
            $session->set(self::CLE_ATTENTE, ['id' => $artisanId, 'version' => $versionSession, 'depuis' => $this->horloge->now()->getTimestamp(), 'apres' => $apres, 'cle_neuve' => null]);
            return Ouverture::CodeAttendu;
        }
        $session->set(self::CLE_SESSION, $artisanId);
        $session->set(self::CLE_VERSION, $versionSession);
        if ($personneId !== null) {
            $session->set(self::CLE_PERSONNE, $personneId);
        }
        return Ouverture::Ouverte;
    }

    /**
     * La session qui attend le code : jetée après SecondFacteur::ATTENTE_MINUTES, ou si le mot de passe a changé depuis.
     *
     * @return array{id: int, version: int, depuis: int, apres: string|null, cle_neuve: string|null}|null
     */
    public function attente(Request $requete): ?array
    {
        if (!$requete->hasSession()) {
            return null;
        }
        $attente = $requete->getSession()->get(self::CLE_ATTENTE);
        if (!is_array($attente) || !is_int($attente['id'] ?? null) || !is_int($attente['version'] ?? null) || !is_int($attente['depuis'] ?? null)) {
            return null;
        }
        $artisan = $this->artisans->parId($attente['id']);
        $perimee = $this->horloge->now()->getTimestamp() - $attente['depuis'] > SecondFacteur::ATTENTE_MINUTES * 60;
        if ($artisan === null || $artisan['version_session'] !== $attente['version'] || $perimee) {
            $requete->getSession()->remove(self::CLE_ATTENTE);
            return null;
        }
        return [
            'id' => $attente['id'],
            'version' => $attente['version'],
            'depuis' => $attente['depuis'],
            'apres' => is_string($attente['apres'] ?? null) ? $attente['apres'] : null,
            'cle_neuve' => is_string($attente['cle_neuve'] ?? null) ? $attente['cle_neuve'] : null,
        ];
    }

    /** La clé tirée pour l'installation, gardée dans l'attente jusqu'au premier code juste (rien en base avant). */
    public function poserCleNeuve(Request $requete, string $cle): void
    {
        $attente = $this->attente($requete) ?? throw new \LogicException('Aucune session en attente du code.');
        $attente['cle_neuve'] = $cle;
        $requete->getSession()->set(self::CLE_ATTENTE, $attente);
    }

    /**
     * Le code est juste : la session s'ouvre pour de bon (neuve, comme toute ouverture).
     *
     * @return array{id: int, version: int, apres: string|null}|null null si l'attente a disparu entre-temps
     */
    public function confirmerAttente(Request $requete): ?array
    {
        $attente = $this->attente($requete);
        if ($attente === null) {
            return null;
        }
        $this->ouvrirSession($requete, $attente['id'], $attente['version'], true);
        $courriel = $this->artisans->parId($attente['id'])['courriel'] ?? '';
        $this->journal->noter($attente['id'], $courriel, $requete->getClientIp() ?? '0.0.0.0', true, $this->horloge->now());
        return ['id' => $attente['id'], 'version' => $attente['version'], 'apres' => $attente['apres']];
    }

    /** Les autres sessions viennent de tomber (nouveau numéro) : celle-ci reste ouverte, sous un identifiant neuf. */
    public function garderCetteSession(Request $requete, int $versionSession): void
    {
        $requete->getSession()->migrate(true);
        $requete->getSession()->set(self::CLE_VERSION, $versionSession);
    }

    /**
     * Un code du second facteur, freiné comme la connexion : un code faux compte comme un mot de passe faux, dans la même
     * fenêtre, pour le même courriel ou la même adresse IP (SPEC 11). $verifier ne s'appelle pas pendant le blocage.
     *
     * @param \Closure(): bool $verifier
     */
    public function essayerCode(Request $requete, int $artisanId, \Closure $verifier): ResultatConnexion
    {
        $artisan = $this->artisans->parId($artisanId);
        if ($artisan === null) {
            return ResultatConnexion::Refusee;
        }
        // Blocage du compte par paliers (Xavier, 2026-12-02) : rien n'est vérifié ni compté pendant le blocage.
        if ($this->secondFacteur->bloqueJusqua($artisanId) !== null) {
            return ResultatConnexion::TropDEssais;
        }
        $ip = $requete->getClientIp() ?? '0.0.0.0';
        $maintenant = $this->horloge->now();
        if ($this->tropDEchecs($artisan['courriel'], $ip, $maintenant)) {
            return ResultatConnexion::TropDEssais;
        }
        if (!$verifier()) {
            $this->journal->noter($artisanId, $artisan['courriel'], $ip, false, $maintenant);
            $palier = $this->secondFacteur->noterEchec($artisanId);
            if ($palier === null) {
                return ResultatConnexion::Refusee;
            }
            if ($this->surBlocage !== null) {
                ($this->surBlocage)($artisanId, $palier['nombre'], $palier['minutes']);
            }
            // Le blocage commence avec ce code faux : la personne le lit tout de suite.
            return ResultatConnexion::TropDEssais;
        }
        $this->secondFacteur->effacerEchecs($artisanId);
        return ResultatConnexion::Reussie;
    }

    /** Le message d'un code refusé pendant un blocage : la durée qui reste, ou celle du frein commun. */
    public function messageBlocage(int $artisanId): string
    {
        $fin = $this->secondFacteur->bloqueJusqua($artisanId);
        $minutes = $fin === null ? self::FENETRE_MINUTES : (int) ceil(($fin->getTimestamp() - $this->horloge->now()->getTimestamp()) / 60);
        return "Trop d'essais. Réessayez dans " . SecondFacteur::duree(max(1, $minutes)) . '.';
    }

    /**
     * Le mot de passe actuel, redemandé avant d'en changer. Freiné comme la connexion (revue du 2026-11-18) : avec une
     * session volée, il ne se devine pas par essais successifs, et chaque essai coûte un hachage.
     */
    public function verifierMotDePasseActuel(Request $requete, int $artisanId, string $motDePasse): ResultatConnexion
    {
        $artisan = $this->compteDeLaSession($requete, $artisanId);
        if ($artisan === null || $artisan['mot_de_passe'] === null) {
            return ResultatConnexion::Refusee;
        }
        $ip = $requete->getClientIp() ?? '0.0.0.0';
        $maintenant = $this->horloge->now();
        if ($this->tropDEchecs($artisan['courriel'], $ip, $maintenant)) {
            return ResultatConnexion::TropDEssais;
        }
        if (!$this->hacheur->verify($artisan['mot_de_passe'], $motDePasse)) {
            $this->journal->noter($artisanId, $artisan['courriel'], $ip, false, $maintenant);
            return ResultatConnexion::Refusee;
        }
        return ResultatConnexion::Reussie;
    }

    /**
     * L'adresse et le mot de passe de qui est connecté : le membre de la session, ou le titulaire.
     *
     * @return array{courriel: string, mot_de_passe: string|null}|null
     */
    private function compteDeLaSession(Request $requete, int $artisanId): ?array
    {
        $personneId = $this->personneConnectee($requete);
        if ($personneId !== null) {
            $p = $this->personnes?->parId($personneId);
            return $p === null || $p['artisan_id'] !== $artisanId || $p['courriel'] === null ? null : ['courriel' => $p['courriel'], 'mot_de_passe' => $p['mot_de_passe']];
        }
        $a = $this->artisans->parId($artisanId);
        return $a === null ? null : ['courriel' => $a['courriel'], 'mot_de_passe' => $a['mot_de_passe']];
    }

    /** L'adresse de qui est connecté (membre ou titulaire), pour l'écran du mot de passe et ses courriels. */
    public function courrielDeLaSession(Request $requete, int $artisanId): string
    {
        return $this->compteDeLaSession($requete, $artisanId)['courriel'] ?? '';
    }

    /**
     * Nouveau mot de passe choisi dans les réglages : cette session reste ouverte, les autres tombent (M6).
     * Refusé si le numéro de session a changé depuis l'ouverture de cette session (un lien d'oubli a servi).
     */
    public function remplacerMotDePasse(Request $requete, int $artisanId, string $nouveau): bool
    {
        $attendue = $requete->getSession()->get(self::CLE_VERSION, 0);
        $personneId = $this->personneConnectee($requete);
        $version = $personneId !== null
            ? $this->personnes?->remplacerMotDePasse($personneId, $this->hacheur->hash($nouveau), is_int($attendue) ? $attendue : 0)
            : $this->artisans->remplacerMotDePasse($artisanId, $this->hacheur->hash($nouveau), is_int($attendue) ? $attendue : 0);
        if ($version === null) {
            return false;
        }
        $requete->getSession()->migrate(true);
        $requete->getSession()->set(self::CLE_VERSION, $version);
        return true;
    }

    public function deconnecter(Request $requete): void
    {
        $requete->getSession()->invalidate();
    }

    /** L'artisan de la session, s'il existe encore. */
    public function artisanConnecte(Request $requete): ?int
    {
        if (!$requete->hasSession()) {
            return null;
        }
        $id = $requete->getSession()->get(self::CLE_SESSION);
        if (!is_int($id)) {
            return null;
        }
        $artisan = $this->artisans->parId($id);
        // Sans numéro (session ouverte avant le 2026-11-18) : 0, celui de tout compte qui n'a jamais changé de mot de passe.
        $version = $requete->getSession()->get(self::CLE_VERSION, 0);
        $personneId = $requete->getSession()->get(self::CLE_PERSONNE);
        $personne = null;
        if (is_int($personneId)) {
            // Un membre : sa personne existe encore, dans cette entreprise, toujours membre, au même numéro de session.
            $personne = $this->personnes?->parId($personneId);
            $valide = $artisan !== null && $personne !== null && $personne['artisan_id'] === $id
                && $personne['statut'] === DepotPersonnes::MEMBRE && $version === $personne['version_session'];
        } else {
            $valide = $artisan !== null && $version === $artisan['version_session'];
        }
        // Un compte fermé (D-0111) : la session tombe, quel que soit son numéro.
        $valide = $valide && ($artisan['ferme_le'] ?? null) === null;
        if (!$valide) {
            $requete->getSession()->invalidate();
            if ($personne !== null && $personne['statut'] === DepotPersonnes::RETIREE && $artisan !== null) {
                if (($personne['motif_retrait'] ?? null) === 'solo') {
                    $requete->getSession()->set(self::CLE_FINI, true);
                } else {
                    $requete->getSession()->set(self::CLE_RETIRE, $artisan['entreprise']);
                }
            }
            return null;
        }
        return $id;
    }

    /** L'entreprise d'où ce membre vient d'être retiré, lue une seule fois ; null sinon. */
    public function accesRetire(Request $requete): ?string
    {
        if (!$requete->hasSession()) {
            return null;
        }
        $entreprise = $requete->getSession()->remove(self::CLE_RETIRE);
        return is_string($entreprise) ? $entreprise : null;
    }

    /** Vrai, une seule fois, pour un membre que le passage à Solo vient de retirer (D-0435). */
    public function accesFini(Request $requete): bool
    {
        return $requete->hasSession() && $requete->getSession()->remove(self::CLE_FINI) === true;
    }

    /** Le membre de la session ; null pour le titulaire ou sans session. À lire après artisanConnecte(). */
    public function personneConnectee(Request $requete): ?int
    {
        if (!$requete->hasSession()) {
            return null;
        }
        $id = $requete->getSession()->get(self::CLE_PERSONNE);
        return is_int($id) ? $id : null;
    }

    /** Relu en base à chaque requête : un droit retiré ferme les pages au clic suivant. */
    public function estAdministrateur(int $artisanId): bool
    {
        return ($this->artisans->parId($artisanId)['administrateur'] ?? 0) === 1;
    }

    /**
     * Le rôle d'équipe du compte, relu en base à chaque requête. Le droit administrateur ne vient que de sa colonne,
     * donnée par bin/administrateur : la colonne « role » ne porte que modérateur ou commercial.
     */
    public function role(int $artisanId): ?Role
    {
        $artisan = $this->artisans->parId($artisanId);
        if ($artisan === null) {
            return null;
        }
        if ($artisan['administrateur'] === 1) {
            return Role::Administrateur;
        }
        $role = Role::tryFrom((string) $artisan['role']);
        return $role === Role::Administrateur ? null : $role;
    }
}
