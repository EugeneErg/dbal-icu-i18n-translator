<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

use function array_filter;
use function array_values;
use function in_array;

/**
 * The tables of the translator, as Doctrine schema objects.
 *
 * - tables() are for a schema of yours: Doctrine Migrations then create and change them with the rest;
 * - install() creates the missing tables and brings existing ones up to date by itself, without
 *   touching any other table; sql() shows what it would run.
 *
 * Long texts are found by their md5 hashes: messages, translations and keys of files can be longer than
 * an index takes.
 */
final readonly class TranslatorSchema
{
    /**
     * The options of the tables by default: utf8mb4 on MySQL and MariaDB whatever the database's own
     * default, in which a latin1 database would lose every text outside it. Other platforms ignore them.
     */
    public const OPTIONS = ['charset' => 'utf8mb4'];

    /**
     * @param array<string, mixed> $options DBAL table options: "charset", "collation", "engine"…
     */
    public function __construct(private Tables $tables = new Tables(), private array $options = self::OPTIONS)
    {
    }

    private static function id(): Column
    {
        return Column::editor()->setUnquotedName('id')->setTypeName(Types::BIGINT)->setUnsigned(true)->setAutoincrement(true)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function reference(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::BIGINT)->setUnsigned(true)->setNotNull(!$nullable)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function string(string $name, int $length, bool $fixed = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setFixed($fixed)->create();
    }

    /**
     * @param non-empty-string $name
     */
    private static function text(string $name, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull(!$nullable)->create();
    }

    private static function primary(): PrimaryKeyConstraint
    {
        return PrimaryKeyConstraint::editor()->addUnquotedColumnName('id')->create();
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string ...$columns
     */
    private static function index(string $name, IndexType $type, string ...$columns): Index
    {
        $editor = Index::editor()->setUnquotedName($name)->setType($type);

        foreach ($columns as $column) {
            $editor->addUnquotedColumnName($column);
        }

        return $editor->create();
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $column
     * @param non-empty-string $table
     */
    private static function foreign(string $name, string $column, string $table, ReferentialAction $onDelete): ForeignKeyConstraint
    {
        return ForeignKeyConstraint::editor()
            ->setUnquotedName($name)
            ->addUnquotedReferencingColumnName($column)
            ->setUnquotedReferencedTableName($table)
            ->addUnquotedReferencedColumnName('id')
            ->setOnDeleteAction($onDelete)
            ->create();
    }

    /**
     * @return list<Table>
     */
    public function tables(): array
    {
        $prefix = $this->tables->prefix;

        $groups = Table::editor()
            ->setUnquotedName($this->tables->groups())
            ->setColumns(
                self::id(),
                self::string('hash', 32, fixed: true),
                self::text('pattern'),
                self::string('locale', 35),
                self::text('original_pattern'),
                self::text('context', nullable: true),
            )
            ->addPrimaryKeyConstraint(self::primary())
            ->addIndex(self::index($prefix . 'groups_hash_locale_unique', IndexType::UNIQUE, 'hash', 'locale'))
            ->setOptions($this->options)
            ->create();

        $translates = Table::editor()
            ->setUnquotedName($this->tables->translates())
            ->setColumns(self::id(), self::string('hash', 32, fixed: true), self::text('pattern'), self::string('locale', 35))
            ->addPrimaryKeyConstraint(self::primary())
            ->addIndex(self::index($prefix . 'translates_hash_locale_unique', IndexType::UNIQUE, 'hash', 'locale'))
            ->setOptions($this->options)
            ->create();

        $links = Table::editor()
            ->setUnquotedName($this->tables->groupTranslates())
            ->setColumns(
                self::reference('group_id'),
                self::reference('translate_id'),
                self::reference('source_id', nullable: true),
                Column::editor()->setQuotedName('key')->setTypeName(Types::STRING)->setLength(255)->create(), // a reserved word in MySQL
            )
            ->addIndex(Index::editor()->setUnquotedName($prefix . 'group_translates_group_key_index')->addUnquotedColumnName('group_id')->addQuotedColumnName('key')->create())
            ->addIndex(self::index($prefix . 'group_translates_translate_index', IndexType::REGULAR, 'translate_id'))
            ->addIndex(self::index($prefix . 'group_translates_source_index', IndexType::REGULAR, 'source_id'))
            ->addForeignKeyConstraint(self::foreign($prefix . 'group_translates_group_fk', 'group_id', $this->tables->groups(), ReferentialAction::CASCADE))
            ->addForeignKeyConstraint(self::foreign($prefix . 'group_translates_translate_fk', 'translate_id', $this->tables->translates(), ReferentialAction::CASCADE))
            ->addForeignKeyConstraint(self::foreign($prefix . 'group_translates_source_fk', 'source_id', $this->tables->translates(), ReferentialAction::SET_NULL))
            ->setOptions($this->options)
            ->create();

        // a key of a file can be a whole sentence (Laravel's lang/*.json): it is found by its hash
        $paths = Table::editor()
            ->setUnquotedName($this->tables->paths())
            ->setColumns(
                self::id(),
                self::text('value'),
                self::string('value_hash', 32, fixed: true),
                self::reference('parent_id', nullable: true),
                self::reference('group_id', nullable: true),
                self::text('note', nullable: true),
                // of a file only: a unique index takes NULL, the parent of a file, for different values
                Column::editor()->setUnquotedName('root_hash')->setTypeName(Types::STRING)->setLength(32)->setFixed(true)->setNotNull(false)->create(),
            )
            ->addPrimaryKeyConstraint(self::primary())
            ->addIndex(self::index($prefix . 'paths_parent_value_unique', IndexType::UNIQUE, 'parent_id', 'value_hash'))
            ->addIndex(self::index($prefix . 'paths_root_unique', IndexType::UNIQUE, 'root_hash'))
            ->addIndex(self::index($prefix . 'paths_value_index', IndexType::REGULAR, 'value_hash'))
            ->addIndex(self::index($prefix . 'paths_group_index', IndexType::REGULAR, 'group_id'))
            ->addForeignKeyConstraint(self::foreign($prefix . 'paths_parent_fk', 'parent_id', $this->tables->paths(), ReferentialAction::CASCADE))
            ->addForeignKeyConstraint(self::foreign($prefix . 'paths_group_fk', 'group_id', $this->tables->groups(), ReferentialAction::SET_NULL))
            ->setOptions($this->options)
            ->create();

        return [$groups, $translates, $links, $paths];
    }

    /**
     * $schema with the translator's tables.
     */
    public function addTo(Schema $schema): Schema
    {
        $editor = $schema->edit();

        foreach ($this->tables() as $table) {
            $editor->addTable($table);
        }

        return $editor->create();
    }

    /**
     * The statements that bring the database to the translator's tables: CREATE for missing ones, ALTER
     * for ones that differ. Other tables are not looked at.
     *
     * @return list<string>
     *
     * @throws Exception
     */
    public function sql(Connection $connection): array
    {
        $manager = $connection->createSchemaManager();
        $names = $this->tables->all();
        $current = Schema::editor();

        foreach ($manager->introspectTables() as $table) {
            if (in_array($table->getObjectName()->getUnqualifiedName()->getValue(), $names, true)) {
                $current->addTable($table);
            }
        }

        $target = Schema::editor();

        foreach ($this->tables() as $table) {
            $target->addTable($table);
        }

        $diff = $manager->createComparator()->compareSchemas($current->create(), $target->create());

        return array_values(array_filter($connection->getDatabasePlatform()->getAlterSchemaSQL($diff), static fn (string $sql): bool => $sql !== ''));
    }

    /**
     * Runs sql(): creates the missing tables, changes the ones that differ.
     *
     * @return list<string> the statements run
     *
     * @throws Exception
     */
    public function install(Connection $connection): array
    {
        $statements = $this->sql($connection);

        foreach ($statements as $statement) {
            $connection->executeStatement($statement);
        }

        return $statements;
    }
}
