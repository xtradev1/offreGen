<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotRecapitulatif;
use Psr\Clock\ClockInterface;

/**
 * Le récapitulatif de Xavier (registre D-0084) : nouveaux comptes gratuits, nouveaux abonnés (formule, montant),
 * renouvellements, prélèvements refusés et renouvellements arrêtés. Lancé chaque matin par bin/recapituler.
 *
 * Réglage RECAPITULATIF du .env : « jour » (par défaut) couvre la veille ; « semaine » part le lundi et couvre les sept
 * jours d'avant ; « aucun » coupe l'envoi. Rien de nouveau : aucun courriel.
 */
final class RecapitulatifAdmin
{
    public const MODES = ['jour', 'semaine', 'aucun'];

    private const ZONE = 'Europe/Zurich';
    private const NB = "\u{00A0}";

    public function __construct(
        private readonly DepotRecapitulatif $depot,
        private readonly CourrielsAbonnement $courriels,
        private readonly ClockInterface $horloge,
        private readonly string $mode,
    ) {
    }

    /** @return bool vrai si un courriel est parti */
    public function envoyer(): bool
    {
        $contenu = $this->contenu();
        if ($contenu === null) {
            return false;
        }
        $this->courriels->envoyerRecapitulatif($contenu['sujet'], $contenu['titre'], $contenu['texte'], $contenu['lignes']);
        return true;
    }

    /**
     * Le courriel à envoyer maintenant, ou null : réglage « aucun », « semaine » un autre jour que le lundi, ou rien de
     * nouveau sur la période.
     *
     * @return array{sujet: string, titre: string, texte: string, lignes: list<string>}|null
     */
    public function contenu(): ?array
    {
        $mode = in_array($this->mode, self::MODES, true) ? $this->mode : 'jour';
        $aujourdhui = \DateTimeImmutable::createFromInterface($this->horloge->now())->setTimezone(new \DateTimeZone(self::ZONE))->setTime(0, 0);
        if ($mode === 'aucun' || ($mode === 'semaine' && $aujourdhui->format('N') !== '1')) {
            return null;
        }
        $de = $aujourdhui->modify($mode === 'semaine' ? '-7 days' : '-1 day');
        $gratuits = $this->depot->comptesGratuits($de, $aujourdhui);
        $payes = $this->depot->abonnementsPayes($de, $aujourdhui);
        $evenements = $this->depot->evenementsPayrexx($de, $aujourdhui);
        // Les parrains qui ont atteint 10, 25, 50 ou 100 filleuls payants (parrainage, D-0529, D-0539).
        $paliers = $this->depot->paliersParrains($de, $aujourdhui);

        $nouveaux = array_values(array_filter($payes, static fn (array $p): bool => (int) $p['deja_abonne'] === 0));
        $repris = array_values(array_filter($payes, static fn (array $p): bool => (int) $p['deja_abonne'] === 1));
        $parSorte = static fn (string $sorte): array => array_values(array_filter($evenements, static fn (array $e): bool => $e['resultat'] === $sorte));
        $renouveles = $parSorte('renouvele');
        $refuses = $parSorte('refuse');
        $arretes = $parSorte('statut');
        if ($gratuits === [] && $payes === [] && $evenements === [] && $paliers === []) {
            return null;
        }

        $dernier = $aujourdhui->modify('-1 day');
        $quand = $mode === 'semaine'
            ? 'du ' . ($de->format('n') === $dernier->format('n') ? (string) preg_replace('/ .*$/', '', self::jour($de)) : self::jour($de)) . ' au ' . self::jour($dernier)
            : 'du ' . self::jour($de, true);
        $bilan = [];
        if ($nouveaux !== []) {
            $bilan[] = self::nombre(count($nouveaux), 'nouvel abonné', 'nouveaux abonnés') . ' (' . Abonnement::prix(array_sum(array_map(static fn (array $p): int => (int) $p['montant_centimes'], $nouveaux))) . ')';
        }
        if ($gratuits !== []) {
            $bilan[] = self::nombre(count($gratuits), 'compte gratuit', 'comptes gratuits');
        }
        $autres = count($repris) + count($renouveles) + count($refuses) + count($arretes) + count($paliers);
        if ($autres > 0) {
            $bilan[] = self::nombre($autres, 'autre changement', 'autres changements');
        }

        $lignes = [];
        $section = static function (string $titre, array $elements, \Closure $ligne) use (&$lignes): void {
            if ($elements === []) {
                return;
            }
            $lignes[] = $titre . self::NB . ':';
            foreach ($elements as $e) {
                $lignes[] = '- ' . $ligne($e);
            }
        };
        $abonnement = static fn (array $p): string => $p['entreprise'] . ', ' . self::formule($p['formule'], $p['rythme']) . ', ' . Abonnement::prix((int) $p['montant_centimes'])
            . (($p['code'] ?? null) !== null ? ' avec ' . $p['code'] : '');
        $section('Nouveaux abonnés', $nouveaux, static fn (array $p): string => $abonnement($p) . ($p['moyen'] === 'payrexx' ? ', par carte' : ', par QR-facture'));
        $section('Comptes gratuits', $gratuits, static fn (array $g): string => $g['entreprise'] . ' (' . $g['courriel'] . ')');
        $section('Abonnements repris', $repris, $abonnement);
        $section('Renouvelés', $renouveles, $abonnement);
        $section('Prélèvement refusé', $refuses, $abonnement);
        $section('Renouvellement arrêté', $arretes, $abonnement);
        $section('Parrains', $paliers, static fn (array $p): string => $p['entreprise'] . ' a ' . $p['palier'] . ' filleuls payants.');

        return [
            'sujet' => 'Dicta' . self::NB . ': ' . implode(', ', $bilan),
            'titre' => 'Le point ' . $quand,
            'texte' => ucfirst(implode(', ', $bilan)) . '.',
            'lignes' => $lignes,
        ];
    }

    private static function nombre(int $n, string $un, string $plusieurs): string
    {
        return $n === 1 ? "1 $un" : "$n $plusieurs";
    }

    private static function formule(string $formule, string $rythme): string
    {
        return ($formule === 'equipe' ? 'Équipe' : ucfirst($formule)) . ($rythme === 'an' ? " à l'année" : ' au mois');
    }

    /** « 8 décembre », ou « mardi 8 décembre » ; le 1er du mois écrit « 1er ». */
    private static function jour(\DateTimeImmutable $jour, bool $avecJourDeLaSemaine = false): string
    {
        $texte = (string) (new \IntlDateFormatter('fr_CH', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, self::ZONE, null, $avecJourDeLaSemaine ? 'EEEE d MMMM' : 'd MMMM'))->format($jour);
        return (string) preg_replace('/(^| )1 /', '${1}1er ', $texte, 1);
    }
}
