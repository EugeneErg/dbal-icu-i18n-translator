<?php

declare(strict_types=1);

namespace Tests;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use EugeneErg\DbalIcuI18nTranslator\Tables;
use EugeneErg\DbalIcuI18nTranslator\TranslatorSchema;
use PHPUnit\Framework\Attributes\Test;

use function array_map;
use function is_string;

/**
 * @internal
 */
final class SchemaTest extends DatabaseTestCase
{
    #[Test]
    public function installCreatesTheTablesOnceAndLeavesOtherTablesAlone(): void
    {
        $this->connection->executeStatement('CREATE TABLE other_table (id INT)');
        $schema = new TranslatorSchema();

        $this->assertSame([], $schema->sql($this->connection), 'installed in setUp: nothing to do');
        $this->assertSame([], $schema->install($this->connection));
        $this->assertTrue($this->connection->createSchemaManager()->tablesExist(['icu_i18n_groups', 'icu_i18n_translates', 'icu_i18n_group_translates', 'icu_i18n_paths', 'other_table']));
    }

    #[Test]
    public function aMissingTableIsCreated(): void
    {
        $this->connection->executeStatement('DROP TABLE icu_i18n_group_translates');

        $statements = (new TranslatorSchema())->install($this->connection);

        $this->assertNotSame([], $statements);
        $this->assertTrue($this->connection->createSchemaManager()->tablesExist(['icu_i18n_group_translates']));
        $this->assertSame([], (new TranslatorSchema())->sql($this->connection));
    }

    #[Test]
    public function theTablesAreUtf8mb4ByDefaultAndTakeOtherOptions(): void
    {
        foreach ((new TranslatorSchema())->tables() as $table) {
            $this->assertSame('utf8mb4', $table->getOption('charset'));
        }

        $table = (new TranslatorSchema(options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_bin']))->tables()[0];
        $this->assertSame('utf8mb4_bin', $table->getOption('collation'));
    }

    #[Test]
    public function aLatin1DatabaseKeepsEveryText(): void
    {
        if (!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            self::markTestSkipped('Only MySQL and MariaDB have a charset of their own.');
        }

        $database = $this->connection->getDatabase();
        $old = $this->connection->fetchOne('SELECT DEFAULT_CHARACTER_SET_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$database]);
        $this->connection->executeStatement("ALTER DATABASE `{$database}` CHARACTER SET latin1");

        try {
            foreach (['icu_i18n_group_translates', 'icu_i18n_paths', 'icu_i18n_translates', 'icu_i18n_groups'] as $name) {
                $this->connection->executeStatement('DROP TABLE ' . $name);
            }

            $this->storage->schema()->install($this->connection);
            [$translate] = $this->storage->translates->createMany(['Привет, 世界 😀'], 'ru');

            $this->assertSame('Привет, 世界 😀', $this->connection->fetchOne('SELECT pattern FROM icu_i18n_translates WHERE id = ?', [$translate->id->value]));
            $this->assertSame([], $this->storage->schema()->sql($this->connection), 'installed: nothing to change');
        } finally {
            $this->connection->executeStatement("ALTER DATABASE `{$database}` CHARACTER SET " . (is_string($old) ? $old : 'utf8mb4'));
        }
    }

    #[Test]
    public function tablesCanJoinASchemaOfYours(): void
    {
        $schema = (new TranslatorSchema(new Tables('app_i18n_')))->addTo(Schema::editor()->create());

        $this->assertSame(
            ['app_i18n_groups', 'app_i18n_translates', 'app_i18n_group_translates', 'app_i18n_paths'],
            array_map(static fn ($table): string => $table->getObjectName()->getUnqualifiedName()->getValue(), $schema->getTables()),
        );
    }
}
