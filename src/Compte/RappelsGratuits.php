<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\Base;
use OffreGen\Donnees\Dates;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotRappelsGratuits;
use OffreGen\Donnees\DepotReglages;
use OffreGen\Donnees\Portee;
use OffreGen\Systeme\Courriel;
use OffreGen\Systeme\Messagerie;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Les rappels de fin d'offres gratuites (docs/plans/2026-12-06_parcours-achat/SPEC.md, D), lancés par cron toutes les
 * dix minutes (bin/rappeler-gratuits). Quatre courriels, chacun une fois par compte, noté avant l'envoi :
 * - r4 : le compte a reçu toutes ses dictées sauf une, et chacune a son offre (« Il vous reste 1 offre gratuite ») ;
 * - r5 : le plafond est atteint et sa dernière offre existe ;
 * - j2 et j7 : deux jours, puis sept jours après la réception de la dernière dictée gratuite.
 *
 * À chaque passage, seul le dernier rappel dû compte : les précédents encore vides sont notés sans envoi. Un rappel dû
 * depuis plus de JOURS_DE_VALIDITE jours est noté sans envoi : à la mise en service, un compte au plafond depuis
 * longtemps ne reçoit pas tous ses rappels d'un coup.
 *
 * Les textes sont ceux de la SPEC (relus par relecteur-xtradev), écrits pour un plafond de 5 offres ; un plafond offert
 * plus haut (commercial, administration) remplace le nombre, comme les textes du compte gratuit ({offres}). Signés
 * comme BienvenueGratuite. Le pied de Courriel::dicteeEchouee sert de lien de sortie (SPEC D3).
 *
 * @phpstan-import-type CompteARappeler from DepotRappelsGratuits
 */
final class RappelsGratuits
{
    public const JOURS_DE_VALIDITE = 3;
    private const NB = "\u{00A0}";
    private const PIED = 'Pour ne plus recevoir ce courriel' . self::NB . ': Réglages, puis Courriels.';

    public function __construct(
        private readonly Base $base,
        private readonly DepotRappelsGratuits $depot,
        private readonly Messagerie $messagerie,
        private readonly ClockInterface $horloge,
        private readonly LoggerInterface $journal,
        private readonly string $signataire,
        private readonly string $repondreA,
        private readonly string $nomApplication,
        private readonly string $adresseApplication,
        private readonly bool $venteOuverte,
    ) {
    }

    /** @return int le nombre de courriels envoyés */
    public function envoyer(): int
    {
        // Vente fermée (FactureAbonnement::venteOuverte) : les boutons mèneraient à une fenêtre qui propose un appel. Rien
        // n'est envoyé ni noté : à l'ouverture de la vente, le dernier rappel dû part (revue du 6 décembre, correction 4).
        if (!$this->venteOuverte) {
            return 0;
        }
        $maintenant = \DateTimeImmutable::createFromInterface($this->horloge->now());
        $envoyes = 0;
        foreach ($this->depot->comptes() as $compte) {
            if (!CompteGratuit::est($compte)) {
                continue;
            }
            $du = self::du($compte['offres_max'], $this->depot->dictees($compte['id']), $maintenant);
            if ($du === null || $compte[DepotRappelsGratuits::COLONNES[$du['rappel']]] !== null
                || !$this->depot->noter($compte['id'], $du['rappel'], $maintenant)) {
                continue;
            }
            if ($du['heure']->modify('+' . self::JOURS_DE_VALIDITE . ' days') < $maintenant) {
                continue;
            }
            try {
                $this->courriel($du['rappel'], $compte['id'], $compte['offres_max'])
                    ->envoyer($this->messagerie, $compte['courriel'], $this->nomApplication, $this->adresseApplication);
                $envoyes++;
            } catch (\Throwable $e) {
                // Noté avant l'envoi : une messagerie en panne ne fait pas repartir le rappel à chaque passage.
                $this->journal->error("offreGen, rappel de fin d'offres gratuites {$du['rappel']} du compte {$compte['id']} : " . $e->getMessage());
            }
        }
        return $envoyes;
    }

    /**
     * Le dernier rappel dû à cet instant, et l'heure où il l'est devenu ; null si aucun ne l'est.
     *
     * @param list<array{recu_le: string, offre_le: string|null}> $dictees les dictées qui comptent, dans l'ordre de réception
     * @return array{rappel: key-of<DepotRappelsGratuits::COLONNES>, heure: \DateTimeImmutable}|null
     */
    public static function du(int $plafond, array $dictees, \DateTimeImmutable $maintenant): ?array
    {
        $offres = array_values(array_filter(array_column($dictees, 'offre_le'), 'is_string'));
        sort($offres);
        $recues = count($dictees);
        $candidats = [];
        if ($recues >= $plafond) {
            $derniere = Dates::depuisBase($dictees[$plafond - 1]['recu_le']);
            $candidats['j7'] = $derniere->modify('+7 days');
            $candidats['j2'] = $derniere->modify('+2 days');
            if (count($offres) >= $plafond) {
                $candidats['r5'] = Dates::depuisBase($offres[$plafond - 1]);
            }
        } elseif ($plafond >= 2 && $recues === $plafond - 1 && count($offres) === $recues) {
            $candidats['r4'] = Dates::depuisBase($offres[$recues - 1]);
        }
        foreach ($candidats as $rappel => $heure) {
            if ($heure <= $maintenant) {
                return ['rappel' => $rappel, 'heure' => $heure];
            }
        }
        return null;
    }

    /** @param key-of<DepotRappelsGratuits::COLONNES> $rappel */
    private function courriel(string $rappel, int $artisanId, int $plafond): Courriel
    {
        $prix = Abonnement::prix(Abonnement::montant('solo', 'mois'));
        $solo = "Solo, $prix par mois, sans engagement";
        $suivante = 'Pour dicter la suivante' . self::NB . ": $solo";
        $abonner = ["S'abonner à Solo", $this->adresseApplication . '/abonnement/nouveau'];
        [$objet, $texte, [$bouton, $lien]] = match ($rappel) {
            'r4' => [
                'Il vous reste 1 offre gratuite',
                'Vous avez dicté ' . self::offres($plafond - 1) . '. La ' . self::rang($plafond) . ' est encore gratuite. Ensuite, la dictée passe par un abonnement' . self::NB . ": $solo.",
                ['Voir les formules', $this->adresseApplication . '/formules'],
            ],
            'r5' => [
                "Vos $plafond offres gratuites sont faites",
                'Elles restent dans votre compte' . self::NB . ": vous pouvez les corriger et les envoyer. Pour dicter la suivante, choisissez votre formule. Solo coûte $prix par mois, sans engagement.",
                $abonner,
            ],
            'j2' => [
                $this->bilan($artisanId),
                "C'est ce que vos $plafond offres gratuites ont donné. $suivante. Si Dicta ne vous convient pas dans les 30 jours, je vous rembourse.",
                $abonner,
            ],
            'j7' => [
                'Et votre prochaine offre' . self::NB . '?',
                "Vos $plafond offres sont toujours dans votre compte. C'est mon dernier message à ce sujet. $suivante, satisfait ou remboursé 30 jours.",
                $abonner,
            ],
        };
        return new Courriel($objet, $objet, $texte, $bouton, $lien, [], self::PIED, $this->signataire, $this->repondreA);
    }

    /**
     * L'objet du rappel des deux jours : « CHF 13’400 chiffrés en 42 minutes », le total des offres en francs arrondis.
     * Sans durée de dictée connue, les minutes cèdent la place au nombre d'offres (texte relu de la carte, SPEC C2).
     */
    private function bilan(int $artisanId): string
    {
        $portee = new Portee($artisanId);
        $b = BilanGratuit::calculer(new DepotOffres($this->base, $portee), new DepotReglages($this->base, $portee), new DepotEnregistrements($this->base, $portee));
        $chiffres = Abonnement::prix((int) round($b['centimes'] / 100) * 100) . ' chiffrés en ';
        if ($b['minutes'] > 0) {
            return $chiffres . $b['minutes'] . ($b['minutes'] === 1 ? ' minute' : ' minutes');
        }
        return $chiffres . self::offres($b['offres']);
    }

    private static function offres(int $nombre): string
    {
        return $nombre === 1 ? '1 offre' : "$nombre offres";
    }

    /** « cinquième », « septième » : le rang de la dernière offre gratuite, en lettres. */
    private static function rang(int $n): string
    {
        $f = new \NumberFormatter('fr', \NumberFormatter::SPELLOUT);
        $f->setTextAttribute(\NumberFormatter::DEFAULT_RULESET, '%spellout-ordinal-feminine');
        return (string) $f->format($n);
    }
}
