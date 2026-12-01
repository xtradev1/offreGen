<?php

declare(strict_types=1);

namespace OffreGen\Entreprise;

use OffreGen\Adresse\Adresse;
use OffreGen\Adresse\SaisieAdresse;
use OffreGen\Compte\Reglages;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Le registre du commerce, par LINDAS, le service de données liées de la Confédération (graphe Zefix de l'Office fédéral
 * du registre du commerce ; licence « Open use. Must provide the source. » : l'écran cite la source). Notre serveur
 * l'appelle, jamais le navigateur : LINDAS reçoit les mots tapés, sans l'adresse IP de l'artisan. Rien n'est gardé.
 *
 * Par l'index plein texte de LINDAS (début de chaque mot, tous les mots exigés) : 0,23 à 0,72 seconde mesurées le
 * 2026-12-01, trouvé ou non. Une recherche par CONTAINS parcourt le graphe : 9,5 secondes, à proscrire. Règles d'usage
 * de LINDAS : un User-Agent qui nomme l'application, pas de requête sans borne, ni de charge soutenue (l'adresse IP est
 * bloquée un temps) ; AdresseControleur::APPELS_PAR_MINUTE borne aussi cette recherche-ci par session.
 */
final class RegistreCommerce implements RegistreEntreprises
{
    public const URL = 'https://lindas.admin.ch/query';
    public const USER_AGENT = 'Dicta/1.0 (offres pour artisans; recherche d\'entreprise au registre du commerce)';
    /** Mots pris dans le texte tapé, au plus. */
    public const MOTS_MAX = 6;

    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    public function chercher(string $texte, int $nombre): array
    {
        $lucene = self::requeteLucene($texte);
        if ($lucene === null) {
            return [];
        }
        try {
            $reponse = $this->http->request('POST', self::URL, [
                'headers' => ['Accept' => 'application/sparql-results+json', 'User-Agent' => self::USER_AGENT],
                'body' => ['query' => self::sparql($lucene, max(1, min($nombre, 20)))],
                'timeout' => 3,
                'max_duration' => 4,
            ]);
            $json = $reponse->toArray();
        } catch (ExceptionInterface $e) {
            throw new RegistreIndisponible('Registre du commerce indisponible.', 0, $e);
        }
        $lignes = is_array($json['results'] ?? null) && is_array($json['results']['bindings'] ?? null) ? $json['results']['bindings'] : [];
        $entreprises = [];
        foreach ($lignes as $l) {
            $e = is_array($l) ? self::lire($l) : null;
            if ($e !== null) {
                $entreprises[] = $e;
            }
        }
        return array_slice($entreprises, 0, $nombre);
    }

    /**
     * « Peinture Morel » donne « +peinture* +morel* » : chaque mot en début de mot, tous exigés. Seuls les lettres et
     * les chiffres passent (rien de la syntaxe de Lucene ni de SPARQL) ; un mot d'une lettre ne compte pas (il appellerait
     * la moitié du registre). null s'il reste moins de trois lettres.
     */
    public static function requeteLucene(string $texte): ?string
    {
        $mots = array_values(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($texte)) ?: [],
            static fn (string $m): bool => mb_strlen($m) >= 2,
        ));
        $mots = array_slice($mots, 0, self::MOTS_MAX);
        if (mb_strlen(implode('', $mots)) < 3) {
            return null;
        }
        return implode(' ', array_map(static fn (string $m): string => '+' . $m . '*', $mots));
    }

    /** La requête SPARQL : une ligne par entreprise, la plus probable d'abord. $lucene vient de requeteLucene() seulement. */
    public static function sparql(string $lucene, int $nombre): string
    {
        return <<<SPARQL
            PREFIX schema: <http://schema.org/>
            PREFIX admin: <https://schema.ld.admin.ch/>
            PREFIX luc: <http://www.ontotext.com/connectors/lucene#>
            PREFIX luc-index: <http://www.ontotext.com/connectors/lucene/instance#>
            SELECT ?o (SAMPLE(?n) AS ?nom) (SAMPLE(?r) AS ?rue) (SAMPLE(?p) AS ?npa) (SAMPLE(?l) AS ?localite) (SAMPLE(?i) AS ?ide) (MAX(?s) AS ?score) WHERE {
              ?recherche a luc-index:lindas_label ; luc:query "label:($lucene)" ; luc:entities ?o .
              ?o luc:score ?s .
              GRAPH <https://lindas.admin.ch/foj/zefix> {
                ?o a admin:ZefixOrganisation ; schema:legalName ?n .
                OPTIONAL { ?o schema:address ?a . OPTIONAL { ?a schema:streetAddress ?r } OPTIONAL { ?a schema:postalCode ?p } OPTIONAL { ?a schema:addressLocality ?l } }
                OPTIONAL { ?o schema:identifier ?i . FILTER(CONTAINS(STR(?i), "/UID/")) }
              }
            } GROUP BY ?o ORDER BY DESC(?score) LIMIT $nombre
            SPARQL;
    }

    /** @param array<mixed> $l une ligne de la réponse SPARQL ; null si elle n'a pas de nom */
    private static function lire(array $l): ?EntrepriseInscrite
    {
        $v = static fn (string $cle): string => is_array($l[$cle] ?? null) && is_string($l[$cle]['value'] ?? null) ? trim($l[$cle]['value']) : '';
        $nom = $v('nom');
        if ($nom === '' || mb_strlen($nom) > 190) {
            return null;
        }
        // « c/o Paul Yerly » puis la rue, sur deux lignes : la rue est la dernière.
        $lignesRue = preg_split('/\R/u', $v('rue')) ?: [''];
        $rueEtNumero = trim((string) end($lignesRue));
        [$rue, $numero] = preg_match(SaisieAdresse::NUMERO_AU_BOUT, $rueEtNumero, $m) === 1 ? [$m[1], str_replace(' ', '', $m[2])] : [$rueEtNumero, ''];
        $npa = preg_match('/^\d{4}$/', $v('npa')) === 1 ? $v('npa') : '';
        $localite = $v('localite');
        // Trop long pour la QR-facture (une case postale chez une fiduciaire, par exemple) : l'artisan la tape (R20).
        if (mb_strlen($rue) > Adresse::MAX['rue'] || mb_strlen($numero) > Adresse::MAX['numero'] || mb_strlen($localite) > Adresse::MAX['localite']) {
            [$rue, $numero] = ['', ''];
            $localite = mb_strlen($localite) > Adresse::MAX['localite'] ? '' : $localite;
        }
        $ide = preg_match('#/UID/(CHE\d{9})$#', $v('ide'), $u) === 1 ? (string) Reglages::ide($u[1]) : '';
        return new EntrepriseInscrite($nom, new Adresse($rue, $numero, $npa, $localite), $ide);
    }
}
