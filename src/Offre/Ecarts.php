<?php

declare(strict_types=1);

namespace OffreGen\Offre;

use OffreGen\Http\Formats;

/**
 * Ce qui sépare deux contenus d'une offre (Offre\Contenu), pour « Ce qui a changé » des options avancées du suivi
 * (docs/plans/2026-12-05_audit-ux/SPEC.md, point 20) : une entrée par produit, ses changements dessous, puis ce qui
 * tient à l'offre entière (objet, client, rabais, TVA, conditions, textes).
 *
 * @phpstan-type Changement array{quoi: string, avant: string, apres: string}
 * @phpstan-type Groupe array{nom: string, changements: list<Changement>}
 */
final class Ecarts
{
    /**
     * @param array<string, mixed> $avant
     * @param array<string, mixed> $apres
     * @return list<Groupe>
     */
    public static function entre(array $avant, array $apres): array
    {
        $groupes = [];
        $anciennes = self::lignes($avant);
        $nouvelles = self::lignes($apres);
        // Une ligne se retrouve par son identifiant ; reprise d'une ancienne version, elle en a un neuf : par son nom.
        $paires = [];
        foreach ($nouvelles as $n => $nouvelle) {
            foreach ($anciennes as $a => $ancienne) {
                if (($nouvelle['_']['id'] ?? null) !== null && ($nouvelle['_']['id'] ?? null) === ($ancienne['_']['id'] ?? null)) {
                    $paires[$n] = $a;
                    unset($anciennes[$a]);
                    break;
                }
            }
        }
        foreach ($nouvelles as $n => $nouvelle) {
            if (isset($paires[$n])) {
                continue;
            }
            foreach ($anciennes as $a => $ancienne) {
                if ($ancienne['designation'] === $nouvelle['designation']) {
                    $paires[$n] = $a;
                    unset($anciennes[$a]);
                    break;
                }
            }
        }
        $toutes = self::lignes($avant);
        foreach ($nouvelles as $n => $nouvelle) {
            if (!isset($paires[$n])) {
                $groupes[] = ['nom' => (string) $nouvelle['designation'], 'changements' => [['quoi' => 'Ajoutée', 'avant' => '', 'apres' => self::resume($nouvelle)]]];
                continue;
            }
            $changements = self::ligne($toutes[$paires[$n]], $nouvelle);
            if ($changements !== []) {
                $groupes[] = ['nom' => (string) $nouvelle['designation'], 'changements' => $changements];
            }
        }
        foreach ($anciennes as $ancienne) {
            $groupes[] = ['nom' => (string) $ancienne['designation'], 'changements' => [['quoi' => 'Retirée', 'avant' => self::resume($ancienne), 'apres' => '']]];
        }

        $offre = [];
        self::texte($offre, 'Objet', $avant['titre'] ?? null, $apres['titre'] ?? null);
        self::texte($offre, 'Client', self::adresse($avant['client'] ?? []), self::adresse($apres['client'] ?? []));
        self::texte($offre, 'Représentant', self::adresse($avant['representant'] ?? []), self::adresse($apres['representant'] ?? []));
        if (($avant['tva'] ?? null) !== ($apres['tva'] ?? null)) {
            $offre[] = ['quoi' => 'TVA', 'avant' => self::taux($avant['tva'] ?? null), 'apres' => self::taux($apres['tva'] ?? null)];
        }
        if (($avant['arrondi'] ?? null) !== ($apres['arrondi'] ?? null)) {
            $offre[] = ['quoi' => 'Arrondi aux 5 centimes', 'avant' => ($avant['arrondi'] ?? false) ? 'oui' : 'non', 'apres' => ($apres['arrondi'] ?? false) ? 'oui' : 'non'];
        }
        foreach (['rabais' => 'Rabais', 'conditions' => 'Conditions', 'chantier' => 'Chantier'] as $cle => $nom) {
            if (($avant[$cle] ?? null) != ($apres[$cle] ?? null)) {
                $offre[] = ['quoi' => $nom, 'avant' => '', 'apres' => self::genre($nom)];
            }
        }
        foreach (['texte_avant' => 'Texte avant les lignes', 'texte_apres' => 'Texte après les lignes'] as $cle => $nom) {
            if (($avant[$cle] ?? null) !== ($apres[$cle] ?? null)) {
                $offre[] = ['quoi' => $nom, 'avant' => '', 'apres' => 'modifié'];
            }
        }
        if ($offre !== []) {
            $groupes[] = ['nom' => 'L\'offre', 'changements' => $offre];
        }
        return $groupes;
    }

    /**
     * @param array<string, mixed> $contenu
     * @return array<int, array<string, mixed>>
     */
    private static function lignes(array $contenu): array
    {
        $lignes = $contenu['lignes'] ?? [];
        return is_array($lignes) ? array_values(array_filter($lignes, 'is_array')) : [];
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $n
     * @return list<Changement>
     */
    private static function ligne(array $a, array $n): array
    {
        $c = [];
        if ($a['quantite_milliemes'] !== $n['quantite_milliemes'] || $a['unite'] !== $n['unite']) {
            $c[] = ['quoi' => 'Quantité', 'avant' => self::quantite($a), 'apres' => self::quantite($n)];
        }
        if ($a['prix_centimes'] !== $n['prix_centimes']) {
            $c[] = ['quoi' => 'Prix', 'avant' => Formats::montant((int) $a['prix_centimes']), 'apres' => Formats::montant((int) $n['prix_centimes'])];
        }
        if ($a['designation'] !== $n['designation']) {
            $c[] = ['quoi' => 'Nom', 'avant' => (string) $a['designation'], 'apres' => (string) $n['designation']];
        }
        if ($a['offerte'] !== $n['offerte']) {
            $c[] = ['quoi' => 'Offerte', 'avant' => $a['offerte'] === 1 ? 'oui' : 'non', 'apres' => $n['offerte'] === 1 ? 'oui' : 'non'];
        }
        if ($a['nature'] !== $n['nature'] || $a['retenue'] !== $n['retenue'] || ($a['remplace'] ?? null) !== ($n['remplace'] ?? null)) {
            $c[] = ['quoi' => 'Option ou variante', 'avant' => self::nature($a), 'apres' => self::nature($n)];
        }
        if (($a['piece'] ?? null) !== ($n['piece'] ?? null)) {
            $c[] = ['quoi' => 'Pièce', 'avant' => (string) ($a['piece'] ?? 'aucune'), 'apres' => (string) ($n['piece'] ?? 'aucune')];
        }
        if (($a['tva'] ?? null) !== ($n['tva'] ?? null)) {
            $c[] = ['quoi' => 'TVA de la ligne', 'avant' => self::taux($a['tva'] ?? null), 'apres' => self::taux($n['tva'] ?? null)];
        }
        return $c;
    }

    /** @param array<string, mixed> $l */
    private static function quantite(array $l): string
    {
        return Formats::quantite((int) $l['quantite_milliemes']) . "\u{00A0}" . $l['unite'];
    }

    /** @param array<string, mixed> $l */
    private static function resume(array $l): string
    {
        return self::quantite($l) . ' à ' . Formats::montant((int) $l['prix_centimes']);
    }

    /** @param array<string, mixed> $l */
    private static function nature(array $l): string
    {
        return match ((string) $l['nature']) {
            Options::OPTION => 'option' . ((int) $l['retenue'] === 1 ? ' retenue' : ''),
            Options::VARIANTE => 'variante' . ((int) $l['retenue'] === 1 ? ' retenue' : ''),
            default => 'ligne du total',
        };
    }

    private static function taux(mixed $pourDixMille): string
    {
        return $pourDixMille === null ? 'celle de l\'offre' : ((int) $pourDixMille === 0 ? 'sans TVA' : Formats::taux((int) $pourDixMille));
    }

    private static function genre(string $nom): string
    {
        return $nom === 'Conditions' ? 'modifiées' : 'modifié';
    }

    /** @param array<array-key, mixed> $qui */
    private static function adresse(array $qui): ?string
    {
        $texte = trim(implode(', ', array_filter([(string) ($qui['nom'] ?? ''), str_replace("\n", ', ', (string) ($qui['adresse'] ?? ''))], static fn (string $t): bool => $t !== '')));
        return $texte === '' ? null : $texte;
    }

    /** @param list<Changement> $changements */
    private static function texte(array &$changements, string $quoi, mixed $avant, mixed $apres): void
    {
        if ($avant !== $apres) {
            $changements[] = ['quoi' => $quoi, 'avant' => (string) ($avant ?? 'aucun'), 'apres' => (string) ($apres ?? 'aucun')];
        }
    }
}
