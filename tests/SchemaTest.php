<?php

declare(strict_types=1);

namespace Tests;

use Doctrine\DBAL\Schema\Schema;
use EugeneErg\DbalIcuI18nTranslator\Tables;
use EugeneErg\DbalIcuI18nTranslator\TranslatorSchema;
use PHPUnit\Framework\Attributes\Test;

use function array_map;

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
    public function tablesCanJoinASchemaOfYours(): void
    {
        $schema = (new TranslatorSchema(new Tables('app_i18n_')))->addTo(Schema::editor()->create());

        $this->assertSame(
            ['app_i18n_groups', 'app_i18n_translates', 'app_i18n_group_translates', 'app_i18n_paths'],
            array_map(static fn ($table): string => $table->getObjectName()->getUnqualifiedName()->getValue(), $schema->getTables()),
        );
    }
}
