<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Donnees\DepotRappelsOffres;
use OffreGen\Donnees\Portee;
use OffreGen\Http\Conteneur;
use OffreGen\Http\Controleur\AccueilControleur;
use OffreGen\Http\Controleur\SuiviOffreControleur;
use OffreGen\Offre\SuiviOffre;
use OffreGen\Systeme\Courriel;

/**
 * Le temps qui passe sur les offres envoyées (PLAN.md, lot 7), lancé par cron (bin/rappeler-offres) :
 * 1. l'offre sans réponse se range seule, 14 jours après la fin de sa validité (V7, B) ;
 * 2. les jours choisis par l'artisan (lundi et mercredi par défaut, D-0481) dès 7 h à Zurich, un courriel groupé à l'artisan : les offres à relancer, et celles qui
 *    viennent d'être classées, nommées une fois (Xavier, 2026-11-30 : « il reçoit 2 mails, ah voilà les relances de la
 *    semaine » ; X3 : « il faut que ces infos aillent dans le mail bihebdomadaire »). Rien ne part si rien n'attend ; la
 *    case des réglages le coupe. Jamais affiché dans l'application (W2).
 */
final class RappelsOffres
{
    /** Les jours du courriel par défaut, au format ISO de PHP (1 = lundi) ; chaque artisan choisit les siens (D-0481). */
    public const JOURS = [1, 3];
    private const NOMS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

    /**
     * Les jours d'une valeur de artisan.courriel_suivi_jours (« 13 »), dans l'ordre de la semaine ; rien de valable :
     * le lundi et le mercredi.
     *
     * @return list<int>
     */
    public static function jours(string $chiffres): array
    {
        $jours = array_values(array_unique(array_filter(array_map('intval', str_split($chiffres)), static fn (int $j): bool => $j >= 1 && $j <= 7)));
        sort($jours);
        return $jours === [] ? self::JOURS : $jours;
    }

    /** @param list<int> $jours */
    public static function chiffres(array $jours): string
    {
        $jours = array_values(array_unique(array_filter($jours, static fn (int $j): bool => $j >= 1 && $j <= 7)));
        sort($jours);
        return implode('', $jours === [] ? self::JOURS : $jours);
    }

    /**
     * La phrase sous les jours (maquette A, D-0481) : « Le lundi et le mercredi, dès 7 h. », « Du lundi au vendredi,
     * dès 7 h. », « Tous les jours, dès 7 h. ».
     *
     * @param list<int> $jours
     */
    public static function phrase(array $jours): string
    {
        $nb = "\u{00A0}";
        $fin = ", dès 7{$nb}h.";
        if (count($jours) === 7) {
            return 'Tous les jours' . $fin;
        }
        $suite = count($jours) > 2 && $jours === range($jours[0], $jours[0] + count($jours) - 1);
        if ($suite) {
            return 'Du ' . self::NOMS[$jours[0]] . ' au ' . self::NOMS[$jours[count($jours) - 1]] . $fin;
        }
        $noms = array_map(static fn (int $j): string => 'le ' . self::NOMS[$j], $jours);
        $texte = count($noms) === 1 ? $noms[0] : implode(', ', array_slice($noms, 0, -1)) . ' et ' . $noms[count($noms) - 1];
        return ucfirst($texte) . $fin;
    }
    public const HEURE = 7;

    public function __construct(private readonly Conteneur $c, private readonly DepotRappelsOffres $depot)
    {
    }

    /** @return int le nombre de courriels envoyés */
    public function envoyer(): int
    {
        $maintenant = \DateTimeImmutable::createFromInterface($this->c->horloge()->now());
        $zurich = $maintenant->setTimezone(new \DateTimeZone('Europe/Zurich'));
        // L'heure vaut pour tous ; le jour, compte par compte (D-0481).
        $jour = (int) $zurich->format('N');
        $heure = (int) $zurich->format('G') >= self::HEURE;
        $debutDuJour = $zurich->setTime(0, 0)->setTimezone(new \DateTimeZone('UTC'));
        $envoyes = 0;
        foreach ($this->depot->comptes() as $compte) {
            try {
                $jourDuCourriel = $heure && in_array($jour, self::jours($compte['courriel_suivi_jours']), true);
                $envoyes += $this->compte($compte, $maintenant, $jourDuCourriel, $debutDuJour) ? 1 : 0;
            } catch (\Throwable $e) {
                // Noté avant l'envoi : une messagerie en panne ne fait pas repartir le courriel à chaque passage.
                $this->c->journal()->error("offreGen, suivi des offres du compte {$compte['id']} : " . $e->getMessage());
            }
        }
        return $envoyes;
    }

    /** @param array{id: int, courriel: string, courriel_suivi: int, courriel_suivi_envoye_le: string|null, courriel_suivi_jours: string} $compte */
    private function compte(array $compte, \DateTimeImmutable $maintenant, bool $jourDuCourriel, \DateTimeImmutable $debutDuJour): bool
    {
        $portee = new Portee($compte['id']);
        $offres = $this->c->offres($portee)->liste();
        [$totaux, $aRelire] = AccueilControleur::totauxEtARelire($this->c, $portee, $offres);
        $etats = SuiviOffreControleur::etats($this->c, $portee, $offres, $aRelire);
        $suivi = $this->c->suiviOffres($portee);
        foreach ($offres as $o) {
            if ($etats[$o['id']]->cle === 'classee' && $o['classee_le'] === null) {
                $suivi->classerSeule($o['id'], $maintenant);
            }
        }
        if (!$jourDuCourriel || $compte['courriel_suivi'] !== 1) {
            return false;
        }
        $nommees = $suivi->classeesSeulesDepuis($compte['courriel_suivi_envoye_le']);
        $ligne = static fn (array $o, string $etat): array => [
            'titre' => $o['titre'], 'montant' => $totaux[$o['id']] ?? 0, 'qui' => (string) ($o['client_nom'] ?? ''), 'etat' => $etat,
        ];
        $aRelancer = [];
        $classees = [];
        foreach ($offres as $o) {
            $e = $etats[$o['id']];
            if ($e->cle === 'a_relancer') {
                $aRelancer[] = $ligne($o, $e->phrase);
            } elseif (in_array($o['id'], $nommees, true)) {
                $classees[] = $ligne($o, 'Plus valable depuis le ' . SuiviOffre::jourEnTexte(SuiviOffre::finValidite($o, $this->c->reglages($portee)->lire()->pourOffre($o['conditions'])->validiteJours)->modify('+1 day')));
            }
        }
        if (($aRelancer === [] && $classees === []) || !$this->depot->noterCourriel($compte['id'], $maintenant, $debutDuJour)) {
            return false;
        }
        $adresse = rtrim($this->c->parametre('APP_URL', 'http://localhost:8000'), '/');
        Courriel::offresASuivre($aRelancer, $classees, $adresse . '/?filtre=afaire')
            ->envoyer($this->c->messagerie(), $compte['courriel'], $this->c->nomApplication(), $adresse);
        return true;
    }
}
