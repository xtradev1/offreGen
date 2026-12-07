<?php

declare(strict_types=1);

namespace OffreGen\Tests\Outils;

/**
 * Les requêtes préparées exécutées sur la connexion de test, quand un test la pose en classe de requête
 * (PDO::ATTR_STATEMENT_CLASS) : sert à compter ce qu'une page relit (revue du parcours d'achat, correction 6).
 */
final class RequetesComptees extends \PDOStatement
{
    /** @var list<string> */
    public static array $executees = [];

    protected function __construct()
    {
    }

    /** @param array<mixed>|null $params */
    public function execute(?array $params = null): bool
    {
        self::$executees[] = $this->queryString;
        return parent::execute($params);
    }

    /**
     * Les requêtes exécutées pendant $f qui contiennent $morceau.
     *
     * @param callable(): mixed $f
     */
    public static function compter(\PDO $pdo, string $morceau, callable $f): int
    {
        self::$executees = [];
        $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [self::class, []]);
        try {
            $f();
        } finally {
            $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        }
        return count(array_filter(self::$executees, static fn (string $q): bool => str_contains($q, $morceau)));
    }
}
