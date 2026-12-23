<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Query\QueryBuilder;

use function count;

/**
 * Long lists in several statements: every database limits the parameters of one.
 *
 * @internal
 */
final readonly class Batches
{
    /**
     * The least of the limits is that of SQLite before 3.32: 999.
     */
    private const PARAMETERS = 900;

    public function __construct(private Connection $connection)
    {
    }

    /**
     * The rows of a query for every value of a list, a part of it at a time.
     *
     * @param list<string> $values
     * @param callable(QueryBuilder): QueryBuilder $query has the condition "… IN (:values)"
     *
     * @return list<array<string, mixed>>
     *
     * @throws Exception
     */
    public function select(array $values, callable $query): array
    {
        $result = [];

        foreach (array_chunk($values, self::PARAMETERS) as $part) {
            $rows = $query($this->connection->createQueryBuilder())
                ->setParameter('values', $part, ArrayParameterType::STRING)
                ->fetchAllAssociative();
            $result = [...$result, ...array_values($rows)];
        }

        return $result;
    }

    /**
     * Inserts the rows in their order. With $unique, those that another process has inserted meanwhile stay as they are.
     *
     * @param non-empty-list<string> $columns
     * @param list<list<string|null>> $rows
     *
     * @throws Exception
     */
    public function insert(string $table, array $columns, array $rows, bool $unique = false): void
    {
        $row = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $conflict = match (true) {
            !$unique => '',
            $this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform => ' ON DUPLICATE KEY UPDATE id = id',
            default => ' ON CONFLICT DO NOTHING',
        };

        foreach (array_chunk($rows, max(1, intdiv(self::PARAMETERS, count($columns)))) as $part) {
            $this->connection->executeStatement(
                'INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES ' . implode(', ', array_fill(0, count($part), $row)) . $conflict,
                array_merge(...$part),
            );
        }
    }

    /**
     * Writes the rows with these ids as they are.
     *
     * @param list<string> $ids
     *
     * @throws Exception
     */
    public function touch(string $table, array $ids): void
    {
        foreach (array_chunk($ids, self::PARAMETERS) as $part) {
            $this->connection->executeStatement('UPDATE ' . $table . ' SET id = id WHERE id IN (?)', [$part], [ArrayParameterType::STRING]);
        }
    }

    /**
     * Deletes the rows that have all the values of one of the lists.
     *
     * @param non-empty-list<string> $columns
     * @param list<list<string>> $rows
     *
     * @throws Exception
     */
    public function delete(string $table, array $columns, array $rows): void
    {
        $row = '(' . implode(' AND ', array_map(static fn (string $column): string => $column . ' = ?', $columns)) . ')';

        foreach (array_chunk($rows, max(1, intdiv(self::PARAMETERS, count($columns)))) as $part) {
            $this->connection->executeStatement(
                'DELETE FROM ' . $table . ' WHERE ' . implode(' OR ', array_fill(0, count($part), $row)),
                array_merge(...$part),
            );
        }
    }
}
