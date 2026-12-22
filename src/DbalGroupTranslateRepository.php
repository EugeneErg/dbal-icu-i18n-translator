<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;

/**
 * Links of messages to their translations, by the key of a variant or a plural form.
 */
final readonly class DbalGroupTranslateRepository implements WriteGroupTranslateRepositoryInterface
{
    public function __construct(private Connection $connection, private Tables $tables = new Tables())
    {
    }

    /**
     * @throws Exception
     */
    public function createMany(array $links): void
    {
        (new Batches($this->connection))->insert(
            $this->tables->groupTranslates(),
            ['group_id', 'translate_id', $this->connection->quoteSingleIdentifier('key'), 'source_id'],
            array_map(static fn (GroupTranslate $link): array => [
                $link->groupId->value,
                $link->translate->id->value,
                $link->key,
                $link->sourceId?->value,
            ], $links),
        );
    }

    /**
     * @throws Exception
     */
    public function deleteMany(array $links): void
    {
        (new Batches($this->connection))->delete(
            $this->tables->groupTranslates(),
            ['group_id', 'translate_id', $this->connection->quoteSingleIdentifier('key')],
            array_map(static fn (GroupTranslate $link): array => [$link->groupId->value, $link->translate->id->value, $link->key], $links),
        );
    }
}
