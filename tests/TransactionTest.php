<?php

declare(strict_types=1);

namespace Tests;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use EugeneErg\DbalIcuI18nTranslator\DbalTransaction;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use PHPUnit\Framework\Attributes\Test;

use function array_map;
use function range;

/**
 * @internal
 */
final class TransactionTest extends DatabaseTestCase
{
    private static function deadlock(): DeadlockException
    {
        return new DeadlockException(new class('A deadlock.') extends AbstractException {}, null);
    }

    #[Test]
    public function theWorkIsRunAgainAfterADeadlock(): void
    {
        $attempts = 0;
        $result = $this->storage->transaction->run([], static function () use (&$attempts): int {
            return ++$attempts < 3 ? throw self::deadlock() : $attempts;
        });

        $this->assertSame(3, $result);
    }

    #[Test]
    public function aWorkThatDeadlocksEveryTimeFails(): void
    {
        $attempts = 0;

        try {
            $this->storage->transaction->run([], static function () use (&$attempts): never {
                ++$attempts;

                throw self::deadlock();
            });
        } catch (DeadlockException) {
        }

        $this->assertSame(3, $attempts);
    }

    #[Test]
    public function inATransactionOfTheApplicationItIsNotRunAgain(): void
    {
        $attempts = 0;

        $this->connection->beginTransaction();

        try {
            $this->storage->transaction->run([], static function () use (&$attempts): never {
                ++$attempts;

                throw self::deadlock();
            });
        } catch (DeadlockException) {
            $this->assertSame(1, $attempts);
        } finally {
            $this->connection->rollBack();
        }
    }

    #[Test]
    public function manyMessagesAreLockedAtOnce(): void
    {
        $ids = array_map(static fn (int $id): GroupId => new GroupId((string) $id), range(1, 2000));

        $this->assertTrue($this->storage->transaction->run($ids, fn (): bool => $this->connection->isTransactionActive()));
    }

    #[Test]
    public function anotherProcessWaitsForTheSameMessageAndTheSameFileOnly(): void
    {
        [$first, $second] = $this->storage->groups->createMany([new NewGroup('Open', '{0}', 'en'), new NewGroup('Close', '{0}', 'en')]);
        $file = $this->storage->paths->createMany([new NewPath('file')])[0];
        $platform = $this->connection->getDatabasePlatform();

        if ($platform instanceof SQLitePlatform) {
            $this->expectNotToPerformAssertions(); // in memory it has one connection: see the next test

            return;
        }

        $other = self::connect();
        $other->executeStatement($platform instanceof AbstractMySQLPlatform ? 'SET innodb_lock_wait_timeout = 1' : "SET lock_timeout = '200ms'");
        $this->storage->transaction->run([$first->id, $file->id], function () use ($other, $first, $second, $file): void {
            $this->assertFalse($this->waits($other, $second->id));
            $this->assertTrue($this->waits($other, $first->id));
            $this->assertTrue($this->waits($other, $file->id));
        });
        $this->assertFalse($this->waits($other, $first->id));
        $other->close();
    }

    #[Test]
    public function inSqliteAnotherProcessWaitsFromTheStart(): void
    {
        $name = tempnam(sys_get_temp_dir(), 'icu');
        $this->assertIsString($name);
        $storage = new DbalStorage(self::connect('sqlite:///' . $name));
        $storage->schema()->install($storage->connection);
        $group = $storage->groups->createMany([new NewGroup('Open', '{0}', 'en')])[0];
        $other = self::connect('sqlite:///' . $name);
        $other->executeStatement('PRAGMA busy_timeout = 100');

        $storage->transaction->run([$group->id], fn () => $this->assertTrue($this->waits($other, $group->id)));
        $this->assertFalse($this->waits($other, $group->id));

        $other->close();
        $storage->connection->close();
        unlink($name);
    }

    private function waits(Connection $connection, GroupId|PathId $id): bool
    {
        try {
            (new DbalTransaction($connection))->run([$id], static fn (): null => null);
        } catch (DriverException) {
            return true;
        }

        return false;
    }
}
