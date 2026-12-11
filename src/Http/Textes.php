<?php

declare(strict_types=1);

namespace OffreGen\Http;

/**
 * Les textes de l'interface, rangés par identifiant. Né avec l'onboarding (chantier 2026-11-21_onboarding, PLAN.md,
 * lot 1bis : textes validés par Xavier dans la page des textes puis versés dans config/textes-onboarding.json,
 * insécables comprises, décision O20), il porte aussi les langues depuis D-0321 (2026-12-11).
 *
 * Le français est la langue de base : config/textes-onboarding.json fait foi. Une autre langue vit dans
 * config/traductions/<langue>.json, une entrée par identifiant : {id, source, texte}, où source est le texte français
 * traduit. Un texte qui manque dans la langue demandée sort en français ; tests/Regles/TraductionsTest refuse
 * qu'un fichier de langue soit incomplet, garde une source périmée ou perde une variable.
 *
 * Un texte peut porter du gras (<b>) : il vient du dépôt, jamais d'une saisie, et sort tel quel. Ses variables
 * ({prenom}, {jours}) sont échappées. Un identifiant inconnu est une faute de gabarit : exception.
 */
final class Textes
{
    public const BASE = 'fr';

    /** Langues prévues (D-0321) ; une langue n'est traduite que si son fichier existe. */
    public const LANGUES = ['fr', 'de', 'it', 'en'];

    /** @var array<string, string>|null */
    private ?array $textes = null;

    public function __construct(
        private readonly string $fichier,
        private readonly string $langue = self::BASE,
        private readonly ?string $dossierTraductions = null,
    ) {
        if (!in_array($langue, self::LANGUES, true)) {
            throw new \InvalidArgumentException("Langue inconnue : $langue");
        }
    }

    public function langue(): string
    {
        return $this->langue;
    }

    /** @param array<string, string|int> $variables */
    public function texte(string $id, array $variables = []): string
    {
        $texte = $this->tous()[$id] ?? throw new \OutOfBoundsException("Texte inconnu : $id");
        $remplacements = [];
        foreach ($variables as $cle => $valeur) {
            $remplacements['{' . $cle . '}'] = htmlspecialchars((string) $valeur, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return strtr($texte, $remplacements);
    }

    /**
     * Le texte sans balise ni échappement, pour un courriel (Systeme\Courriel échappe sa version HTML) ou un message
     * d'erreur que le gabarit échappe. Seul le gras est retiré : un texte avec un lien n'a rien à faire ici.
     *
     * @param array<string, string|int> $variables
     */
    public function enClair(string $id, array $variables = []): string
    {
        $texte = str_replace(['<b>', '</b>'], '', $this->tous()[$id] ?? throw new \OutOfBoundsException("Texte inconnu : $id"));
        if (str_contains($texte, '<')) {
            throw new \LogicException("Le texte $id porte du HTML : il ne se lit pas en clair.");
        }
        $remplacements = [];
        foreach ($variables as $cle => $valeur) {
            $remplacements['{' . $cle . '}'] = (string) $valeur;
        }
        return strtr($texte, $remplacements);
    }

    /** @return array<string, string> */
    public function tous(): array
    {
        if ($this->textes === null) {
            $this->textes = [];
            foreach (self::lire($this->fichier) as $t) {
                $this->textes[$t['id']] = $t['texte'];
            }
            $traduction = $this->dossierTraductions . '/' . $this->langue . '.json';
            if ($this->langue !== self::BASE && $this->dossierTraductions !== null && is_file($traduction)) {
                foreach (self::lire($traduction) as $t) {
                    if (isset($this->textes[$t['id']])) {
                        $this->textes[$t['id']] = $t['texte'];
                    }
                }
            }
        }
        return $this->textes;
    }

    /** @return list<array{id: string, texte: string, source?: string, ecran?: string, lecteur?: string}> */
    public static function lire(string $fichier): array
    {
        /** @var list<array{id: string, texte: string, source?: string, ecran?: string, lecteur?: string}> */
        return json_decode((string) file_get_contents($fichier), true, 4, JSON_THROW_ON_ERROR);
    }
}
