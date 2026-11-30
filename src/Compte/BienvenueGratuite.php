<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\Base;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\DepotEquipe;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotReglages;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Formats;
use OffreGen\Http\Textes;
use OffreGen\Offre\Rabais;
use OffreGen\Offre\Totaux;
use OffreGen\Systeme\Courriel;
use OffreGen\Systeme\Messagerie;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Les deux courriels d'un compte gratuit créé par son client (chantier onboarding, lot 13 b, R12 ; Xavier, 2026-11-30 :
 * « que ça fasse un mail direct. Et une fois que le gars a fait sa première offre, il reçoit un deuxième mail »). Le
 * premier part à la création : créer son mot de passe. Le second nomme la première offre ; il redemande le mot de passe
 * s'il n'est pas encore créé, sinon il mène à l'offre. Le second part par la passe de chaque minute (bin/traiter-file).
 */
final class BienvenueGratuite
{
    public function __construct(
        private readonly Base $base,
        private readonly DepotEquipe $equipe,
        private readonly LiensAcces $liens,
        private readonly Messagerie $messagerie,
        private readonly Textes $textes,
        private readonly ClockInterface $horloge,
        private readonly LoggerInterface $journal,
        private readonly string $nomApplication,
        private readonly string $adresseApplication,
        private readonly string $repondreA,
    ) {
    }

    /** Le courriel de la création (prototype du parcours, écran m1b), envoyé après la réponse. */
    public function accueillir(int $artisanId, string $courriel, int $offres, ?string $presentePar): void
    {
        self::courrielCreation($this->textes, $this->liens->lienDAcces($artisanId), $offres, $presentePar, $this->repondreA)
            ->envoyer($this->messagerie, $courriel, $this->nomApplication, $this->adresseApplication);
    }

    /** @return int le nombre de courriels de première offre envoyés */
    public function envoyer(): int
    {
        $maintenant = \DateTimeImmutable::createFromInterface($this->horloge->now());
        $envoyes = 0;
        foreach ($this->equipe->premieresOffresAEnvoyer() as $compte) {
            $portee = new Portee($compte['id']);
            $premiere = (new DepotOffres($this->base, $portee))->premiere();
            if ($premiere === null || !$this->equipe->noterPremiereOffre($compte['id'], $maintenant)) {
                continue;
            }
            try {
                $motDePasse = $compte['acces_en_attente'] === 1;
                $lien = $motDePasse ? $this->liens->lienDAcces($compte['id']) : $this->adresseApplication . '/offres/' . $premiere['id'];
                $restantes = PlafondEssai::de($compte['offres_max'], (new DepotEnregistrements($this->base, $portee))->recus())->restantes ?? 0;
                self::courrielPremiereOffre($this->textes, $lien, $motDePasse, $premiere['titre'], $this->total($portee, $premiere), $restantes, $compte['presente_par'], $this->repondreA)
                    ->envoyer($this->messagerie, $compte['courriel'], $this->nomApplication, $this->adresseApplication);
                $envoyes++;
            } catch (\Throwable $e) {
                // Noté avant l'envoi : une messagerie en panne ne fait pas repartir le courriel à chaque passage.
                $this->journal->error("offreGen, courriel de la première offre du compte gratuit {$compte['id']} : " . $e->getMessage());
            }
        }
        return $envoyes;
    }

    /** Le courriel de la création : il n'y a que le mot de passe à créer. */
    public static function courrielCreation(Textes $textes, string $lien, int $offres, ?string $presentePar, string $repondreA): Courriel
    {
        $apres = [$textes->enClair('cg.b.delai')];
        // Une phrase au pluriel : un compte de l'administration à une seule offre ne la reçoit pas mal accordée.
        if ($offres > 1) {
            $apres[] = $textes->enClair('cg.b.vide.offres', ['offres' => $offres]);
        }
        $apres[] = $textes->enClair('cg.b.question');
        return new Courriel(
            $textes->enClair('cg.b.vide.objet'),
            $textes->enClair('cg.b.vide.titre'),
            $textes->enClair('cg.b.vide.texte'),
            $textes->enClair('cg.b.bouton'),
            $lien,
            $apres,
            self::pied($textes, $presentePar, 'cg.b.pied.vide'),
            $textes->enClair('cg.b.signature'),
            $repondreA,
        );
    }

    /**
     * Le courriel de la première offre (prototype du parcours, écran m1). Sans mot de passe créé, il le redemande et son
     * bouton ouvre la page où le créer ; sinon, son bouton ouvre l'offre.
     *
     * @param string $total le total tel que la liste des offres le montre
     */
    public static function courrielPremiereOffre(Textes $textes, string $lien, bool $motDePasse, string $titre, string $total, int $restantes, ?string $presentePar, string $repondreA): Courriel
    {
        $apres = $motDePasse ? [$textes->enClair('cg.b.delai')] : [];
        if ($restantes > 0) {
            $apres[] = $restantes === 1 ? $textes->enClair('cg.b.offre.reste1') : $textes->enClair('cg.b.offre.reste', ['restantes' => $restantes]);
        }
        // Mot de passe créé, la phrase de l'entreprise est déjà dans le texte, avant l'envoi (relecteur XtraDev, 30.11).
        if ($motDePasse) {
            $apres[] = $textes->enClair('cg.b.offre.entreprise');
        }
        $apres[] = $textes->enClair('cg.b.question');
        return new Courriel(
            $textes->enClair('cg.b.offre.objet', ['titre' => $titre]),
            $textes->enClair('cg.b.offre.titre', ['titre' => $titre, 'total' => $total]),
            $textes->enClair($motDePasse ? 'cg.b.offre.texte' : 'cg.b.vue.texte'),
            $textes->enClair($motDePasse ? 'cg.b.bouton' : 'cg.b.vue.bouton'),
            $lien,
            $apres,
            $motDePasse ? self::pied($textes, $presentePar, 'cg.b.pied.offre') : null,
            $textes->enClair('cg.b.signature'),
            $repondreA,
        );
    }

    /** Qui a ouvert le compte, ce qui arrive si ce n'était pas lui, et que faire d'un lien expiré. */
    private static function pied(Textes $textes, ?string $presentePar, string $garde): string
    {
        return implode(' ', [
            $presentePar === null ? $textes->enClair('cg.b.pied.adresse') : $textes->enClair('cg.b.pied.rdv', ['presente_par' => $presentePar]),
            $textes->enClair($garde, ['jours' => CompteGratuit::JOURS_SANS_MOT_DE_PASSE]),
            $textes->enClair('cg.b.pied.lien'),
        ]);
    }

    /**
     * Le total de l'offre, calculé comme celui de la liste des offres (AccueilControleur::totauxEtARelire).
     *
     * @param array{id: int, rabais: string|null} $offre
     */
    private function total(Portee $portee, array $offre): string
    {
        $lignes = (new DepotOffres($this->base, $portee))->lignesDe([$offre['id']])[$offre['id']] ?? [];
        $r = (new DepotReglages($this->base, $portee))->lire();
        return Formats::chf(Totaux::calculer($lignes, $r->tvaPourDixMille, $r->arrondiCinqCentimes, Rabais::liste($offre['rabais']))['ttc']);
    }
}
