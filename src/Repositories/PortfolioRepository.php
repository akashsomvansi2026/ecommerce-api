<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOStatement;
use Throwable;

final class PortfolioRepository
{
    public function __construct(private PDO $db) {}

    public function run(string $sql, array $values = []): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        foreach (array_values($values) as $index => $value) {
            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_bool($value) => PDO::PARAM_BOOL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            };
            $statement->bindValue($index + 1, $value, $type);
        }
        $statement->execute();
        return $statement;
    }

    public function one(string $sql, array $values = []): ?array
    {
        return $this->run($sql, $values)->fetch() ?: null;
    }

    public function all(string $sql, array $values = []): array
    {
        return $this->run($sql, $values)->fetchAll();
    }

    public function insert(string $table, array $fields): int
    {
        $columns = implode(', ', array_map(self::identifier(...), array_keys($fields)));
        $parameters = implode(', ', array_fill(0, count($fields), '?'));
        $this->run('INSERT INTO ' . self::table($table) . " ($columns) VALUES ($parameters)", $fields);
        return (int) $this->db->lastInsertId();
    }

    public function update(string $table, int $id, array $fields): void
    {
        $assignments = array_map(
            static fn (string $field) => self::identifier($field) . ' = ?',
            array_keys($fields)
        );
        $sql = 'UPDATE ' . self::table($table) . ' SET ' . implode(', ', $assignments) . ' WHERE Id = ?';
        $this->run($sql, [...array_values($fields), $id]);
    }

    public function transaction(callable $operation): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $operation();
            $this->db->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public static function table(string $name): string
    {
        return self::identifier('portfolio_' . $name);
    }

    private static function identifier(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name)) {
            throw new \LogicException('Invalid database identifier');
        }
        return '`' . $name . '`';
    }
}
