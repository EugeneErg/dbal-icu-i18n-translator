<?php

declare(strict_types=1);

namespace Tests;

use Closure;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use EugeneErg\DbalIcuI18nTranslator\DbalPathRepository;
use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use EugeneErg\DbalIcuI18nTranslator\OutdatedTablesException;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
use Stringable;

use function is_string;

/**
 * @internal
 */
final class FilesAtOnceTest extends DatabaseTestCase
{
    /**
     * The other process adds the file after this one has not found it and before it inserts its own.
     */
    #[Test]
    public function twoProcessesThatAddTheSameFileMakeOne(): void
    {
        $logger = new class() extends AbstractLogger {
            /**
             * @var (Closure(): void)|null
             */
            public Closure|null $beforeInsert = null;

            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $sql = $context['sql'] ?? null;

                if ($this->beforeInsert !== null && is_string($sql) && str_starts_with($sql, 'INSERT')) {
                    $work = $this->beforeInsert;
                    $this->beforeInsert = null;
                    $work();
                }
            }
        };
        $connection = DriverManager::getConnection(self::parameters(), (new Configuration())->setMiddlewares([new Middleware($logger)]));
        $storage = new DbalStorage($connection);
        $storage->schema()->install($connection);
        $other = null;
        $logger->beforeInsert = static function () use ($storage, &$other): void {
            $other = $storage->paths->createMany([new NewPath('messages')])[0];
        };

        $created = $storage->paths->createMany([new NewPath('messages')]);

        $this->assertEquals([$other], $created);
        $this->assertEquals($created, $storage->paths->listRoot(0, 10));
        $connection->close();
    }

    #[Test]
    public function aFileOfAnOlderVersionIsTaken(): void
    {
        $file = $this->storage->paths->createMany([new NewPath('messages')])[0];
        $this->connection->executeStatement('UPDATE icu_i18n_paths SET root_hash = NULL');

        $this->assertEquals([$file], $this->storage->paths->createMany([new NewPath('messages')]));
        $this->assertCount(1, $this->storage->paths->listRoot(0, 10));
    }

    #[Test]
    public function tablesOfAnOlderVersionAreBroughtUpToDate(): void
    {
        $manager = $this->connection->createSchemaManager();
        $file = $this->storage->paths->createMany([new NewPath('stored')])[0];
        $manager->dropIndex('icu_i18n_paths_root_unique', 'icu_i18n_paths');
        $this->connection->executeStatement('ALTER TABLE icu_i18n_paths DROP COLUMN root_hash');
        $paths = new DbalPathRepository($this->connection);
        $this->assertEquals([$file], $paths->createMany([new NewPath('stored')]));

        try {
            $paths->createMany([new NewPath('messages')]);
            $message = null;
        } catch (OutdatedTablesException $exception) {
            $message = $exception->getMessage();
        }

        $this->assertStringContainsString('The table icu_i18n_paths is of an older version', (string) $message);
        $this->storage->schema()->install($this->connection);
        $this->assertSame([], $this->storage->schema()->sql($this->connection));
        $this->assertSame('messages', $paths->createMany([new NewPath('messages')])[0]->value);
        $this->assertEquals($file, $paths->findRoot('stored'));
    }
}
