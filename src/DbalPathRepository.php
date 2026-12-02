<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;

use function array_map;
use function array_values;

/**
 * The key trees of files: a root per file, keys under it, messages at the leaves.
 */
final readonly class DbalPathRepository implements ReadPathRepositoryInterface, WritePathRepositoryInterface
{
    public function __construct(private Connection $connection, private Tables $tables = new Tables())
    {
    }

    /**
     * @throws Exception
     */
    public function findRoot(string $value): Path|null
    {
        $row = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->paths())
            ->where('value_hash = :hash')
            ->andWhere('parent_id IS NULL')
            ->setParameter('hash', Hashes::text($value))
            ->orderBy('id')
            ->setMaxResults(1)
            ->fetchAssociative();

        return $row === false ? null : Rows::path($row);
    }

    /**
     * @throws Exception
     */
    public function listRoot(int $offset, int $limit): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->paths())
            ->where('parent_id IS NULL')
            ->orderBy('id')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->fetchAllAssociative();

        return array_values(array_map(Rows::path(...), $rows));
    }

    /**
     * @throws Exception
     */
    public function listByParentId(PathId $parentId): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->paths())
            ->where('parent_id = :parent')
            ->setParameter('parent', $parentId->value)
            ->orderBy('id')
            ->fetchAllAssociative();

        return array_values(array_map(Rows::path(...), $rows));
    }

    /**
     * @throws Exception
     */
    public function findChild(string $value, PathId $parentId): Path|null
    {
        $row = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->paths())
            ->where('value_hash = :hash')
            ->andWhere('parent_id = :parent')
            ->setParameter('hash', Hashes::text($value))
            ->setParameter('parent', $parentId->value)
            ->fetchAssociative();

        return $row === false ? null : Rows::path($row);
    }

    /**
     * @throws Exception
     */
    public function findById(PathId $id): Path|null
    {
        $row = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->paths())
            ->where('id = :id')
            ->setParameter('id', $id->value)
            ->fetchAssociative();

        return $row === false ? null : Rows::path($row);
    }

    /**
     * @throws Exception
     */
    public function create(string $value, PathId|null $parentId = null, GroupId|null $groupId = null, string|null $note = null): Path
    {
        $this->connection->insert($this->tables->paths(), [
            'value' => $value,
            'value_hash' => Hashes::text($value),
            'parent_id' => $parentId?->value,
            'group_id' => $groupId?->value,
            'note' => $note,
        ]);

        return new Path(new PathId(Rows::id($this->connection->lastInsertId())), $value, $parentId, $groupId, $note);
    }

    /**
     * The path with everything under it. Done here rather than by foreign keys, which SQLite does not
     * enforce unless told to.
     *
     * @throws Exception
     */
    public function delete(PathId $id): void
    {
        $this->connection->transactional(function (Connection $connection) use ($id): void {
            $ids = [$id->value];
            $level = $ids;

            while ($level !== []) {
                /** @var list<int|string> $level */
                $level = $connection->createQueryBuilder()
                    ->select('id')
                    ->from($this->tables->paths())
                    ->where('parent_id IN (:parents)')
                    ->setParameter('parents', $level, ArrayParameterType::STRING)
                    ->fetchFirstColumn();
                $ids = [...$ids, ...array_map(Rows::id(...), $level)];
            }

            // children first, so a foreign key never sees a missing parent
            foreach (array_reverse($ids) as $path) {
                $connection->delete($this->tables->paths(), ['id' => $path]);
            }
        });
    }
}
