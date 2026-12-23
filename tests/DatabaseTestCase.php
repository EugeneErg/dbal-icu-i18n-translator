<?php

declare(strict_types=1);

namespace Tests;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use EugeneErg\DbalIcuI18nTranslator\Tables;
use PHPUnit\Framework\TestCase;

use function getenv;
use function is_string;

/**
 * A fresh database for every test: SQLite in memory, or the database of DBAL_TEST_URL
 * (e.g. pdo-pgsql://user:password@localhost/db), whose translator tables are dropped first.
 *
 * @phpstan-import-type Params from DriverManager
 *
 * @internal
 */
abstract class DatabaseTestCase extends TestCase
{
    protected Connection $connection;

    protected DbalStorage $storage;

    protected function setUp(): void
    {
        $this->connection = self::connect();
        $this->dropTables();
        $this->storage = new DbalStorage($this->connection);
        $this->storage->schema()->install($this->connection);
    }

    protected function tearDown(): void
    {
        $this->dropTables();
        $this->connection->close();
    }

    protected static function connect(string|null $url = null): Connection
    {
        return DriverManager::getConnection(self::parameters($url));
    }

    /**
     * @return Params
     */
    protected static function parameters(string|null $url = null): array
    {
        $url ??= getenv('DBAL_TEST_URL');

        return (new DsnParser(['sqlite' => 'pdo_sqlite', 'pdo-pgsql' => 'pdo_pgsql', 'pdo-mysql' => 'pdo_mysql']))
            ->parse(is_string($url) && $url !== '' ? $url : 'sqlite:///:memory:');
    }

    protected function tables(): Tables
    {
        return $this->storage->tables;
    }

    private function dropTables(): void
    {
        $manager = $this->connection->createSchemaManager();

        foreach (['icu_i18n_group_translates', 'icu_i18n_paths', 'icu_i18n_translates', 'icu_i18n_groups', 'other_table'] as $table) {
            if ($manager->tablesExist([$table])) {
                $this->connection->executeStatement('DROP TABLE ' . $table);
            }
        }
    }
}
