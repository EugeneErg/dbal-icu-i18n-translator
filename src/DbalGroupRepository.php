<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Query\QueryBuilder;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\GroupKey;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;

use function array_map;
use function array_values;

/**
 * Messages: one row per text, context and language.
 */
final readonly class DbalGroupRepository implements ReadGroupRepositoryInterface, WriteGroupRepositoryInterface
{
    public function __construct(private Connection $connection, private Tables $tables = new Tables())
    {
    }

    /**
     * @throws Exception
     */
    public function findMany(array $ids): array
    {
        return array_map(Rows::group(...), $this->batches()->select(
            array_map(static fn (GroupId $id): string => $id->value, $ids),
            fn (QueryBuilder $query): QueryBuilder => $query->select('*')->from($this->tables->groups())->where('id IN (:values)'),
        ));
    }

    /**
     * @throws Exception
     */
    public function findByKeys(array $keys, string|null $locale = null): array
    {
        $groups = array_map(Rows::group(...), $this->batches()->select(
            array_map(static fn (GroupKey $key): string => Hashes::group($key->originalPattern, $key->context), $keys),
            function (QueryBuilder $query) use ($locale): QueryBuilder {
                $query->select('*')->from($this->tables->groups())->where('hash IN (:values)');

                return $locale === null ? $query : $query->andWhere('locale = :locale')->setParameter('locale', $locale);
            },
        ));
        usort($groups, static fn (Group $a, Group $b): int => (int) $a->id->value <=> (int) $b->id->value);

        return $groups;
    }

    /**
     * @throws Exception
     */
    public function list(int $offset, int $limit): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->groups())
            ->orderBy('id')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->fetchAllAssociative();

        return array_values(array_map(Rows::group(...), $rows));
    }

    /**
     * @throws Exception
     */
    public function createMany(array $groups): array
    {
        $this->batches()->insert($this->tables->groups(), ['hash', 'pattern', 'locale', 'original_pattern', 'context'], array_map(
            static fn (NewGroup $group): array => [
                Hashes::group($group->originalPattern, $group->context),
                $group->pattern,
                $group->locale,
                $group->originalPattern,
                $group->context,
            ],
            $groups,
        ), unique: true);
        $created = [];

        foreach ($this->findByKeys(array_map(static fn (NewGroup $group): GroupKey => new GroupKey($group->originalPattern, $group->context), $groups)) as $group) {
            $created[$group->locale][Hashes::group($group->originalPattern, $group->context)] = $group;
        }

        return array_map(static fn (NewGroup $group): Group => $created[$group->locale][Hashes::group($group->originalPattern, $group->context)], $groups);
    }

    /**
     * The group with its links; paths that pointed to it keep no message. Done here rather than by
     * foreign keys, which SQLite does not enforce unless told to.
     *
     * @throws Exception
     */
    public function delete(GroupId $id): void
    {
        $this->connection->transactional(function (Connection $connection) use ($id): void {
            $connection->delete($this->tables->groupTranslates(), ['group_id' => $id->value]);
            $connection->update($this->tables->paths(), ['group_id' => null], ['group_id' => $id->value]);
            $connection->delete($this->tables->groups(), ['id' => $id->value]);
        });
    }

    private function batches(): Batches
    {
        return new Batches($this->connection);
    }
}
