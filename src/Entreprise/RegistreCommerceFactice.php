<?php

declare(strict_types=1);

namespace OffreGen\Entreprise;

use OffreGen\Adresse\Adresse;
use OffreGen\Adresse\Localites;

/**
 * Registre du commerce de développement et de test (REGISTRE_COMMERCE vide ou autre que « lindas ») : les entreprises de
 * la maquette, rien ne sort de la machine. « panne » dans le texte simule un registre qui ne répond pas.
 */
final class RegistreCommerceFactice implements RegistreEntreprises
{
    /** @var list<array{string, string, string, string, string, string}> nom, rue, numéro, NPA, localité, IDE */
    private const ENTREPRISES = [
        ['Peinture Morel Sàrl', 'Rue du Stand', '12', '2800', 'Delémont', 'CHE-123.456.789'],
        ['Morel Peinture et Plâtrerie SA', 'Route de Lausanne', '40', '1950', 'Sion', 'CHE-234.567.891'],
        ['Luc Morel, Peinture', 'Rue de la Gare', '3', '2950', 'Courgenay', 'CHE-345.678.912'],
        ['Gypserie du Jura Sàrl', 'Rue de la Préfecture', '1', '2800', 'Delémont', 'CHE-456.789.123'],
    ];

    public function chercher(string $texte, int $nombre): array
    {
        $mots = array_values(array_filter(explode(' ', Localites::cle($texte)), static fn (string $m): bool => $m !== ''));
        if (in_array('panne', $mots, true)) {
            throw new RegistreIndisponible('Panne simulée.');
        }
        if (RegistreCommerce::requeteLucene($texte) === null) {
            return [];
        }
        $trouvees = [];
        foreach (self::ENTREPRISES as [$nom, $rue, $numero, $npa, $localite, $ide]) {
            $cle = Localites::cle($nom);
            $tous = true;
            foreach ($mots as $mot) {
                $tous = $tous && preg_match('/\b' . preg_quote($mot, '/') . '/', $cle) === 1;
            }
            if ($tous) {
                $trouvees[] = new EntrepriseInscrite($nom, new Adresse($rue, $numero, $npa, $localite), $ide);
            }
        }
        return array_slice($trouvees, 0, $nombre);
    }
}
