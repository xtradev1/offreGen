<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotPersonnes;
use OffreGen\Donnees\Portee;
use OffreGen\Systeme\Courriel;
use OffreGen\Systeme\Messagerie;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Les collègues d'une entreprise abonnée à Équipe (docs/plans/2026-12-07_comptes-equipe ; prototype validé le 14.12,
 * D-0358, D-0360) : le titulaire invite, renvoie, annule une invitation, retire un membre ; l'invitée rejoint par son
 * lien. « Équipe » désigne aussi le personnel de Dicta (Compte\Equipe) : d'où ce nom.
 *
 * Une invitation en attente prend une place (D-0358) et réserve l'adresse : aucun autre compte ne peut la prendre
 * entre-temps (DepotArtisans::adressePrise).
 */
final class Collegues
{
    /** Titulaire compris (SPEC, mise à jour du 14.12 : constante tant que les formules ne sont pas réglables). */
    public const PLACES = 3;
    /** Une adresse d'un autre compte se refuse (D-0360) : ce plafond freine qui voudrait en essayer beaucoup. */
    public const INVITATIONS_PAR_JOUR = 20;

    public function __construct(
        private readonly DepotPersonnes $personnes,
        private readonly DepotArtisans $artisans,
        private readonly LiensAcces $liens,
        private readonly Messagerie $messagerie,
        private readonly PasswordHasherInterface $hacheur,
        private readonly ClockInterface $horloge,
        private readonly string $adresseApplication,
        private readonly string $nomApplication,
    ) {
    }

    /**
     * @return array<string, string> les erreurs par champ (nom, courriel) ; vide quand l'invitation est partie
     */
    public function inviter(Portee $portee, string $nom, string $courriel): array
    {
        $nom = trim($nom);
        $courriel = DepotArtisans::normaliser($courriel);
        $erreurs = [];
        if ($nom === '') {
            $erreurs['nom'] = 'Un nom est nécessaire.';
        } elseif (mb_strlen($nom) > 120) {
            $erreurs['nom'] = 'Ce nom est trop long.';
        }
        $titulaire = $this->artisans->parId($portee->artisanId) ?? throw new \LogicException('Entreprise introuvable.');
        // Le plafond d'abord : un essai d'adresse refusé n'échappe pas au compte (revue du 14.12).
        $maintenant = \DateTimeImmutable::createFromInterface($this->horloge->now());
        if ($this->personnes->invitationsDepuis($portee, $maintenant->modify('-1 day')) >= self::INVITATIONS_PAR_JOUR) {
            return ['courriel' => 'Trop d’invitations aujourd’hui. Réessayez demain.'];
        }
        if (filter_var($courriel, FILTER_VALIDATE_EMAIL) === false || mb_strlen($courriel) > 190) {
            $erreurs['courriel'] = 'Cette adresse n’est pas valide.';
        } elseif ($courriel === $titulaire['courriel'] || ($this->personnes->parCourriel($courriel)['artisan_id'] ?? null) === $portee->artisanId) {
            $erreurs['courriel'] = 'Cette adresse est déjà dans l’équipe.';
        } elseif ($this->artisans->adressePrise($courriel)) {
            $erreurs['courriel'] = 'Cette adresse est déjà associée à un compte Dicta. Essayez-en une autre.';
        }
        if ($erreurs !== []) {
            return $erreurs;
        }
        if ($this->personnes->placesPrises($portee) >= self::PLACES) {
            return ['courriel' => 'Les ' . self::PLACES . ' places sont prises.'];
        }
        $id = $this->personnes->inviter($portee, $nom, $courriel, $maintenant);
        $this->envoyerInvitation($portee, $id, $courriel);
        return [];
    }

    /** Un nouveau lien de 7 jours ; l'ancien ne vaut plus. Rien pour une personne qui n'est pas une invitée de l'entreprise. */
    public function renvoyer(Portee $portee, int $personneId): bool
    {
        $p = $this->personnes->dansLEntreprise($portee, $personneId);
        $maintenant = \DateTimeImmutable::createFromInterface($this->horloge->now());
        if ($p === null || $p['statut'] !== DepotPersonnes::INVITEE || $p['courriel'] === null
            || $this->personnes->invitationsDepuis($portee, $maintenant->modify('-1 day')) >= self::INVITATIONS_PAR_JOUR) {
            return false;
        }
        $this->personnes->renouveler($portee, $personneId, \DateTimeImmutable::createFromInterface($this->horloge->now()));
        $this->envoyerInvitation($portee, $personneId, $p['courriel']);
        return true;
    }

    /** L'invitation part, son lien avec elle, et la place se libère (D-0358). */
    public function annuler(Portee $portee, int $personneId): bool
    {
        return $this->personnes->annulerInvitation($portee, $personneId);
    }

    /** Le membre perd l'accès à la requête suivante ; ses offres restent à l'entreprise, avec son nom. */
    public function retirer(Portee $portee, int $personneId): bool
    {
        return $this->personnes->retirer($portee, $personneId, \DateTimeImmutable::createFromInterface($this->horloge->now()));
    }

    /**
     * L'invitée choisit son mot de passe : elle devient membre. Le nom tapé à l'arrivée remplace celui du titulaire.
     *
     * @return array{artisan: int, personne: int, version: int}|null null si le lien n'est plus bon
     */
    public function rejoindre(string $jeton, string $nom, string $motDePasse): ?array
    {
        $personneId = $this->liens->invitationDuLien($jeton);
        if ($personneId === null) {
            return null;
        }
        $hache = $this->hacheur->hash($motDePasse);
        return $this->liens->utiliserInvitation($jeton, fn (int $id): ?array => $this->personnes->rejoindre($id, trim($nom), $hache, \DateTimeImmutable::createFromInterface($this->horloge->now())));
    }

    private function envoyerInvitation(Portee $portee, int $personneId, string $courriel): void
    {
        $titulaire = $this->artisans->parId($portee->artisanId) ?? throw new \LogicException('Entreprise introuvable.');
        $qui = $this->artisans->nomDuTitulaire($portee->artisanId);
        $lien = rtrim($this->adresseApplication, '/') . '/rejoindre/' . $this->liens->emettreInvitation($portee->artisanId, $personneId);
        // Textes du prototype relus par l'agent XtraDev (« Prêt », 14.12) ; mise en forme : gabarit unique des courriels.
        (new Courriel(
            "$qui vous invite dans {$titulaire['entreprise']}",
            "Rejoignez {$titulaire['entreprise']} sur {$this->nomApplication}",
            "$qui vous invite à préparer les offres de {$titulaire['entreprise']} avec {$this->nomApplication}.",
            'Choisir mon mot de passe',
            $lien,
            ['Le lien est valable 7 jours.'],
            "$qui a saisi votre adresse dans {$this->nomApplication}.",
        ))->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }
}
