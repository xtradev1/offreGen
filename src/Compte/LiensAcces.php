<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\Base;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotPersonnes;
use OffreGen\Donnees\DepotLiensAcces;
use OffreGen\Systeme\Courriel;
use OffreGen\Systeme\Messagerie;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Liens envoyés par courriel pour choisir un mot de passe : « mot de passe oublié » (une heure) et accès d'un nouveau
 * compte (sept jours, A3 = A). Un lien sert une fois ; s'en servir ferme les autres liens du compte et les sessions
 * ouvertes ailleurs. Le jeton (256 bits) n'est gardé que sous forme d'empreinte.
 */
final class LiensAcces
{
    public const OUBLI = 'oubli';
    public const ACCES = 'acces';
    /** Entrée dans une démo : par un code QR (une heure) ou par un message (24 heures). Aucun mot de passe. */
    public const DEMO_QR = 'demo_qr';
    public const DEMO_MSG = 'demo_msg';
    /** « Revenir dans votre démo », envoyé au courriel du prospect : sert plusieurs fois, jusqu'à la fin de la démo. */
    public const DEMO_RETOUR = 'demo_ret';
    /**
     * « Créer mon compte gratuit », dans le courriel qui apporte l'offre dictée sur la page de vente (chantier
     * 2026-11-27_site-vente) : 7 jours, comme un lien d'accès. Le visiteur lit son courriel le soir ou le lendemain.
     * C'est la preuve de son adresse : le compte gratuit d'un visiteur ne se crée que par lui (Xavier, 2026-12-03).
     */
    public const DEMO_SITE = 'demo_site';
    private const MOTIFS_DEMO = [self::DEMO_QR, self::DEMO_MSG, self::DEMO_RETOUR, self::DEMO_SITE];
    /** Invitation dans une entreprise Équipe (docs/plans/2026-12-07_comptes-equipe) : 7 jours, une fois, par /rejoindre. */
    public const INVITATION = 'invitation';
    public const DEMANDES_PAR_HEURE = 3;
    private const DUREES = [self::OUBLI => '+1 hour', self::ACCES => '+7 days', self::INVITATION => '+7 days', self::DEMO_QR => '+1 hour', self::DEMO_MSG => '+24 hours',
        self::DEMO_SITE => '+7 days'];
    private const FORMAT_JETON = '/^[A-Za-z0-9_-]{43}$/';

    public function __construct(
        private readonly Base $base,
        private readonly DepotLiensAcces $liens,
        private readonly DepotArtisans $artisans,
        private readonly Messagerie $messagerie,
        private readonly PasswordHasherInterface $hacheur,
        private readonly ClockInterface $horloge,
        private readonly LoggerInterface $journal,
        private readonly string $adresseApplication,
        private readonly string $nomApplication,
        private readonly ?DepotPersonnes $personnes = null,
    ) {
    }

    /**
     * Rien ne dit à l'appelant si le compte existe : appelé après la réponse, il ne change ni la page ni son délai.
     * Ni courriel inconnu, ni compte de démonstration (adresse inventée), ni plus de trois demandes par heure.
     */
    public function demanderOubli(string $courriel): void
    {
        $artisan = $this->artisans->parCourriel($courriel);
        // Un membre d'une entreprise Équipe retrouve le sien de la même façon ; une invitée attend son lien d'invitation.
        $membre = $artisan === null ? $this->personnes?->parCourriel($courriel) : null;
        if ($membre !== null && $membre['statut'] === DepotPersonnes::MEMBRE && $membre['courriel'] !== null) {
            $destinataire = ['id' => $membre['artisan_id'], 'personne' => $membre['id'], 'courriel' => $membre['courriel']];
        } elseif ($artisan !== null && $artisan['demo'] !== 1) {
            $destinataire = ['id' => $artisan['id'], 'personne' => null, 'courriel' => $artisan['courriel']];
        } else {
            return;
        }
        $maintenant = $this->horloge->now();
        if ($this->liens->compterDepuis($destinataire['id'], self::OUBLI, $maintenant->modify('-1 hour'), $destinataire['personne']) >= self::DEMANDES_PAR_HEURE) {
            $this->journal->info("offreGen, mot de passe oublié : plafond de demandes atteint pour le compte {$destinataire['id']}.");
            return;
        }
        $lien = $this->lien($this->emettre($destinataire['id'], self::OUBLI, $destinataire['personne']));
        // Textes relus par l'agent XtraDev les 2026-11-18 et 2026-11-23, corrigés par Xavier le 2026-12-02 (relecture des
        // textes) ; mise en forme : maquette v8, validée le 23.11.
        (new Courriel(
            "Choisir un nouveau mot de passe pour {$this->nomApplication}",
            'Nouveau mot de passe',
            '',
            'Choisir mon mot de passe',
            $lien,
            ['Le lien sert une seule fois et est valable une heure.'],
            "Vous n'avez rien demandé\u{00A0}? Ignorez ce courriel, votre mot de passe ne change pas.",
        ))->envoyer($this->messagerie, $destinataire['courriel'], $this->nomApplication, $this->adresseApplication);
    }

    /** Accès d'un compte que Xavier vient de créer : l'artisan choisit lui-même son mot de passe (A3 = A). */
    public function envoyerAcces(string $courriel): void
    {
        $artisan = $this->artisans->parCourriel($courriel) ?? throw new \InvalidArgumentException("Aucun compte pour $courriel.");
        if ($artisan['demo'] === 1) {
            throw new \InvalidArgumentException("$courriel est un compte de démonstration : aucun courriel ne part.");
        }
        $lien = $this->lien($this->emettre($artisan['id'], self::ACCES));
        (new Courriel(
            "Votre accès à {$this->nomApplication}",
            "Votre compte {$this->nomApplication} est ouvert",
            "Un compte est ouvert pour {$artisan['entreprise']} avec votre adresse. Choisissez votre mot de passe dans les 7\u{00A0}jours\u{00A0}:",
            'Choisir mon mot de passe',
            $lien,
            ["Le lien sert une seule fois. Passé ce délai, demandez un nouveau lien en cliquant sur «\u{00A0}Mot de passe oublié\u{00A0}» sur la page de connexion."],
        ))->envoyer($this->messagerie, $artisan['courriel'], $this->nomApplication, $this->adresseApplication);
    }

    /**
     * Le lien d'accès lui-même, sans courriel : pour un site qui n'envoie pas de courriels, l'administrateur le
     * transmet à la personne (D6, 2026-11-19). Même jeton qu'envoyerAcces : 7 jours, une seule fois.
     */
    public function lienDAcces(int $artisanId): string
    {
        return $this->lien($this->emettre($artisanId, self::ACCES));
    }

    public function artisanDuLien(string $jeton): ?int
    {
        if (preg_match(self::FORMAT_JETON, $jeton) !== 1) {
            return null;
        }
        $lien = $this->liens->valide(self::empreinte($jeton), $this->horloge->now());
        // Un lien de démo ouvre une démo, une invitation passe par /rejoindre : ni l'un ni l'autre ne sert ici.
        return $lien === null || in_array($lien['motif'], [...self::MOTIFS_DEMO, self::INVITATION], true) ? null : $lien['artisan_id'];
    }

    /** Le lien d'une invitation : l'ancien de cette personne ne vaut plus (renvoi). @return string le jeton */
    public function emettreInvitation(int $artisanId, int $personneId): string
    {
        // Les liens précédents de cette invitée tombent ; ils restent comptés dans le plafond des envois.
        $this->liens->annulerTout($artisanId, $this->horloge->now(), $personneId);
        return $this->emettre($artisanId, self::INVITATION, $personneId);
    }

    /** L'entreprise d'un lien d'invitation, même périmé ; null pour un jeton inconnu. */
    public function entrepriseDUneInvitation(string $jeton): ?int
    {
        return preg_match(self::FORMAT_JETON, $jeton) === 1 ? $this->liens->entrepriseDUneInvitation(self::empreinte($jeton)) : null;
    }

    /** L'invitée que désigne un lien d'invitation encore bon ; null sinon (expiré, déjà servi, inventé). */
    public function invitationDuLien(string $jeton): ?int
    {
        if (preg_match(self::FORMAT_JETON, $jeton) !== 1) {
            return null;
        }
        $lien = $this->liens->valide(self::empreinte($jeton), $this->horloge->now());
        return $lien !== null && $lien['motif'] === self::INVITATION ? $lien['personne_id'] : null;
    }

    /**
     * Consomme le lien d'invitation et fait de l'invitée un membre, dans une même transaction : deux clics en même
     * temps n'en font qu'un.
     *
     * @param \Closure(int): (array{artisan: int, personne: int, version: int}|null) $rejoindre
     * @return array{artisan: int, personne: int, version: int}|null
     */
    public function utiliserInvitation(string $jeton, \Closure $rejoindre): ?array
    {
        $maintenant = $this->horloge->now();
        return $this->base->transaction(function () use ($jeton, $rejoindre, $maintenant): ?array {
            $lien = $this->liens->valide(self::empreinte($jeton), $maintenant);
            if ($lien === null || $lien['motif'] !== self::INVITATION || $lien['personne_id'] === null || $this->liens->marquerUtilise($lien['id'], $maintenant) !== 1) {
                return null;
            }
            return $rejoindre($lien['personne_id']);
        });
    }

    /** Le membre que désigne un lien encore bon ; null pour le lien d'un titulaire, ou un lien qui ne vaut rien. */
    public function personneDuLien(string $jeton): ?int
    {
        if (preg_match(self::FORMAT_JETON, $jeton) !== 1) {
            return null;
        }
        return $this->liens->valide(self::empreinte($jeton), $this->horloge->now())['personne_id'] ?? null;
    }

    /**
     * @return array{artisan: int, version: int, motif: string, personne: int|null}|null le compte, son nouveau numéro de
     *     session, le motif du lien (oubli ou accès) et le membre qu'il désigne (null : le titulaire) ; null si le lien a
     *     expiré, a déjà servi ou n'existe pas
     */
    public function utiliser(string $jeton, string $motDePasse): ?array
    {
        // Le hachage coûte 64 Mo et 50 ms : jamais pour un lien qui ne vaut rien (envois en rafale de jetons inventés).
        if ($this->artisanDuLien($jeton) === null) {
            return null;
        }
        $hache = $this->hacheur->hash($motDePasse);
        $maintenant = $this->horloge->now();
        return $this->base->transaction(function () use ($jeton, $hache, $maintenant): ?array {
            $lien = $this->liens->valide(self::empreinte($jeton), $maintenant);
            if ($lien === null || in_array($lien['motif'], [...self::MOTIFS_DEMO, self::INVITATION], true) || $this->liens->marquerUtilise($lien['id'], $maintenant) !== 1) {
                return null;
            }
            $this->liens->annulerTout($lien['artisan_id'], $maintenant, $lien['personne_id']);
            if ($lien['personne_id'] !== null) {
                // Un membre retiré entre-temps : son lien ne vaut plus rien.
                $version = $this->personnes?->remplacerMotDePasse($lien['personne_id'], $hache);
                return $version === null ? null : ['artisan' => $lien['artisan_id'], 'version' => $version, 'motif' => $lien['motif'], 'personne' => $lien['personne_id']];
            }
            $version = $this->artisans->remplacerMotDePasse($lien['artisan_id'], $hache)
                ?? throw new \LogicException('Mot de passe non remplacé sans condition de version.');
            return ['artisan' => $lien['artisan_id'], 'version' => $version, 'motif' => $lien['motif'], 'personne' => null];
        });
    }

    /**
     * Le mot de passe vient de changer (réglages ou « Mot de passe oublié », Xavier, 2026-11-24). Pas pour le premier
     * choix d'un mot de passe (lien d'accès) : rien n'a changé pour la personne. Rien pour une démonstration.
     */
    public function prevenirMotDePasseChange(int $artisanId, ?int $personneId = null): void
    {
        if ($personneId !== null) {
            $membre = $this->personnes?->parId($personneId);
            $courriel = $membre !== null && $membre['artisan_id'] === $artisanId ? $membre['courriel'] : null;
        } else {
            $artisan = $this->artisans->parId($artisanId);
            $courriel = $artisan === null || $artisan['demo'] === 1 ? null : $artisan['courriel'];
        }
        if ($courriel === null) {
            return;
        }
        Courriel::motDePasseChange($this->horloge->now())
            ->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }

    /** Mot de passe changé dans les réglages : un lien encore ouvert de cette personne ne doit plus le remplacer. */
    public function annulerTout(int $artisanId, ?int $personneId = null): void
    {
        $this->liens->annulerTout($artisanId, $this->horloge->now(), $personneId);
    }

    /**
     * Le lien d'entrée dans une démo, à mettre dans un code QR ou dans un message. L'appelant a vérifié que le compte
     * est une démo de sa portée.
     */
    public function emettreDemo(int $artisanId, string $motif): string
    {
        if (!in_array($motif, [self::DEMO_QR, self::DEMO_MSG], true)) {
            throw new \InvalidArgumentException('Motif de lien de démo inconnu.');
        }
        return rtrim($this->adresseApplication, '/') . '/d/' . $this->emettre($artisanId, $motif);
    }

    /**
     * Le lien « Créer mon compte gratuit » du courriel d'une offre dictée sur la page de vente. Il ne part que par
     * courriel, à l'adresse notée sur le compte de visiteur : l'appelant (EssaisSite::lienDuCompte) tient cette adresse
     * verrouillée le temps de l'émettre.
     */
    public function emettreLienDuSite(int $artisanId): string
    {
        return rtrim($this->adresseApplication, '/') . '/d/' . $this->emettre($artisanId, self::DEMO_SITE);
    }

    /** L'adresse du compte de visiteur change : les liens partis vers l'ancienne ne valent plus. */
    public function fermerLiensDuSite(int $artisanId): void
    {
        $this->liens->annulerMotif($artisanId, self::DEMO_SITE, $this->horloge->now());
    }

    /**
     * Vrai pour un lien de la page de vente encore bon : celui qui l'ouvre l'a reçu par courriel, à l'adresse notée
     * sur le compte de visiteur. Cette adresse est donc prouvée, et c'est la seule que le compte peut prendre.
     */
    public function estLienDuSite(string $jeton): bool
    {
        if (preg_match(self::FORMAT_JETON, $jeton) !== 1) {
            return false;
        }
        return ($this->liens->valide(self::empreinte($jeton), $this->horloge->now())['motif'] ?? null) === self::DEMO_SITE;
    }

    /** La démo qu'ouvre ce lien, sans le consommer ; null s'il a expiré, a servi, ou n'est pas un lien de démo. */
    public function demoDuLien(string $jeton): ?int
    {
        if (preg_match(self::FORMAT_JETON, $jeton) !== 1) {
            return null;
        }
        $lien = $this->liens->valide(self::empreinte($jeton), $this->horloge->now());
        return $lien !== null && in_array($lien['motif'], self::MOTIFS_DEMO, true) ? $lien['artisan_id'] : null;
    }

    /**
     * Consomme le lien d'une démo. Le mot de passe et les sessions du compte ne changent pas : le lien ouvre une
     * session de plus. Les autres liens de la démo restent bons (un code montré, puis un message envoyé). Le lien de
     * retour, lui, n'est pas consommé : il sert jusqu'à la fin de la démo.
     *
     * @return array{artisan: int, version: int, motif: string}|null null si le lien a expiré, a déjà servi ou
     *         n'ouvre pas une démo
     */
    public function ouvrirDemo(string $jeton): ?array
    {
        if ($this->demoDuLien($jeton) === null) {
            return null;
        }
        $maintenant = $this->horloge->now();
        return $this->base->transaction(function () use ($jeton, $maintenant): ?array {
            $lien = $this->liens->valide(self::empreinte($jeton), $maintenant);
            if ($lien === null || !in_array($lien['motif'], self::MOTIFS_DEMO, true)) {
                return null;
            }
            $artisan = $this->artisans->parId($lien['artisan_id']);
            if ($artisan === null || $artisan['demo'] !== 1) {
                return null;
            }
            if ($lien['motif'] !== self::DEMO_RETOUR && $this->liens->marquerUtilise($lien['id'], $maintenant) !== 1) {
                return null;
            }
            return ['artisan' => $artisan['id'], 'version' => $artisan['version_session'], 'motif' => $lien['motif']];
        });
    }

    /**
     * Le courriel « revenir dans votre démo » (Xavier, 2026-11-20 : le prospect entre directement, « et puis qu'il
     * reçoive automatiquement un mail à son adresse », avec « un lien d'accès à la démo »). C'est le seul courriel
     * qu'une démo fait partir : il remplace, pour lui seul, la règle du 18.11. L'adresse n'est pas confirmée : le
     * message ne donne accès qu'à la démo, sans mot de passe à choisir. Un lien de retour plus ancien cesse de
     * valoir (courriel corrigé). $presentePar : la personne qui a présenté la démo, qui signe le courriel.
     */
    public function envoyerRetourDemo(int $artisanId, string $courriel, \DateTimeImmutable $fin, ?string $presentePar = null): void
    {
        $maintenant = $this->horloge->now();
        if ($fin <= $maintenant) {
            return;
        }
        $this->liens->annulerMotif($artisanId, self::DEMO_RETOUR, $maintenant);
        $lien = $this->lienRetourDemo($artisanId, $fin);
        (new Courriel(
            "Votre démo {$this->nomApplication}",
            "Votre démo reste ouverte jusqu'au " . Courriel::moment($fin),
            "Pour y revenir, sur votre téléphone ou sur un ordinateur\u{00A0}:",
            'Revenir dans ma démo',
            $lien,
            ["Ce lien ouvre votre démo sans mot de passe\u{00A0}: gardez-le pour vous."],
            "Vous n'avez pas essayé {$this->nomApplication}\u{00A0}? Ignorez ce courriel.",
            $presentePar,
        ))->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }

    /**
     * Un lien de retour de plus, valable jusqu'à la fin de la démo, sans fermer les précédents : un rappel ne doit pas
     * rendre muet le premier courriel que le prospect a gardé.
     */
    public function lienRetourDemo(int $artisanId, \DateTimeImmutable $fin): string
    {
        $jeton = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->liens->creer($artisanId, self::empreinte($jeton), self::DEMO_RETOUR, $this->horloge->now(), $fin);
        return rtrim($this->adresseApplication, '/') . '/d/' . $jeton;
    }

    /** Vrai si un lien de retour a déjà été envoyé pour cette démo. */
    public function retourDemoEnvoye(int $artisanId): bool
    {
        return $this->liens->compterDepuis($artisanId, self::DEMO_RETOUR, $this->horloge->now()->modify('-60 days')) > 0;
    }

    private function emettre(int $artisanId, string $motif, ?int $personneId = null): string
    {
        $jeton = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $maintenant = $this->horloge->now();
        $this->liens->creer($artisanId, self::empreinte($jeton), $motif, $maintenant, $maintenant->modify(self::DUREES[$motif]), $personneId);
        return $jeton;
    }

    private function lien(string $jeton): string
    {
        return rtrim($this->adresseApplication, '/') . '/mot-de-passe/' . $jeton;
    }


    private static function empreinte(string $jeton): string
    {
        return hash('sha256', $jeton);
    }
}
