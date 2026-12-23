<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use EugeneErg\IcuI18nTranslator\Repositories\TransactionInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;

use const SORT_NUMERIC;

/**
 * A transaction of the connection that the repositories write to. In a transaction of yours it is a savepoint.
 */
final readonly class DbalTransaction implements TransactionInterface
{
    private const ATTEMPTS = 3;

    public function __construct(private Connection $connection, private Tables $tables = new Tables())
    {
    }

    /**
     * After a deadlock the work is run again, up to three times in all. In a transaction of yours it is not: the
     * database has rolled that back too, and only you can repeat it.
     *
     * @throws Exception
     */
    public function run(array $locked, Closure $work): mixed
    {
        $groups = [];
        $paths = [];

        foreach ($locked as $id) {
            if ($id instanceof GroupId) {
                $groups[] = $id->value;
            } else {
                $paths[] = $id->value;
            }
        }

        for ($attempt = 1;; ++$attempt) {
            try {
                return $this->connection->transactional(function () use ($groups, $paths, $work): mixed {
                    $this->lock($this->tables->groups(), $groups);
                    $this->lock($this->tables->paths(), $paths);

                    return $work();
                });
            } catch (RetryableException $exception) {
                if ($attempt === self::ATTEMPTS || $this->connection->isTransactionActive()) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * Always in the order of the ids, so that two processes do not wait for each other.
     *
     * @param list<string> $ids
     *
     * @throws Exception
     */
    private function lock(string $table, array $ids): void
    {
        sort($ids, SORT_NUMERIC);
        $batches = new Batches($this->connection);

        // SQLite locks the whole database, by the first write: begun with a read, two processes would refuse each other
        $this->connection->getDatabasePlatform() instanceof SQLitePlatform ? $batches->touch($table, $ids) : $batches->select($ids, static fn (QueryBuilder $query): QueryBuilder => $query->select('id')->from($table)->where('id IN (:values)')->orderBy('id')->forUpdate());
    }
}
