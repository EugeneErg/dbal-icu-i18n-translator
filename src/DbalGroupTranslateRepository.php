<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;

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
    public function create(GroupId $groupId, TranslateId $translateId, string $key, TranslateId|null $sourceId = null): GroupTranslate
    {
        $this->connection->insert($this->tables->groupTranslates(), [
            'group_id' => $groupId->value,
            'translate_id' => $translateId->value,
            $this->connection->quoteSingleIdentifier('key') => $key,
            'source_id' => $sourceId?->value,
        ]);

        return new GroupTranslate($groupId, $translateId, $key, $sourceId);
    }

    /**
     * @throws Exception
     */
    public function deleteByGroupId(GroupId $groupId, string|null $key = null, string|null $locale = null): void
    {
        $query = $this->connection->createQueryBuilder()
            ->delete($this->tables->groupTranslates())
            ->where('group_id = :group')
            ->setParameter('group', $groupId->value);

        if ($key !== null) {
            $query->andWhere($this->connection->quoteSingleIdentifier('key') . ' = :key')->setParameter('key', $key);
        }

        if ($locale !== null) {
            // a subquery: DELETE with a join is not portable
            $query->andWhere('translate_id IN (SELECT id FROM ' . $this->tables->translates() . ' WHERE locale = :locale)')
                ->setParameter('locale', $locale);
        }

        $query->executeStatement();
    }
}
