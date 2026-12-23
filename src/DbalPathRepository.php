<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Doctrine\DBAL\Query\QueryBuilder;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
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
    public function listByParentIds(array $parentIds): array
    {
        return array_map(Rows::path(...), (new Batches($this->connection))->select(
            array_map(static fn (PathId $id): string => $id->value, $parentIds),
            fn (QueryBuilder $query): QueryBuilder => $query->select('*')->from($this->tables->paths())->where('parent_id IN (:values)')->orderBy('id'),
        ));
    }

    /**
     * @throws Exception
     */
    public function find(PathId $id): Path|null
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
     * @throws OutdatedTablesException
     */
    public function createMany(array $paths): array
    {
        $keys = [];
        $files = [];

        foreach ($paths as $path) {
            $row = [$path->value, Hashes::text($path->value), $path->parentId?->value, $path->groupId?->value, $path->note];

            if ($path->parentId !== null) {
                $keys[] = $row;
            } elseif ($this->findRoot($path->value) === null) { // those of older versions have no root_hash
                $files[] = [...$row, Hashes::text($path->value)];
            }
        }

        $columns = ['value', 'value_hash', 'parent_id', 'group_id', 'note'];
        $batches = new Batches($this->connection);
        $batches->insert($this->tables->paths(), $columns, $keys, unique: true);

        try {
            $batches->insert($this->tables->paths(), [...$columns, 'root_hash'], $files, unique: true);
        } catch (InvalidFieldNameException $exception) {
            throw new OutdatedTablesException($this->tables->paths(), $exception);
        }

        $parents = [];
        $roots = [];

        foreach ($paths as $path) {
            if ($path->parentId === null) {
                $roots[] = $path->value;
            } else {
                $parents[$path->parentId->value] = $path->parentId;
            }
        }

        $created = [];

        foreach ([...array_filter(array_map($this->findRoot(...), $roots)), ...$this->listByParentIds(array_values($parents))] as $path) {
            $created[(string) $path->parentId?->value]["\0" . $path->value] = $path;
        }

        return array_map(static fn (NewPath $path): Path => $created[(string) $path->parentId?->value]["\0" . $path->value], $paths);
    }

    /**
     * @throws Exception
     */
    public function deleteMany(array $ids): void
    {
        (new Batches($this->connection))->delete($this->tables->paths(), ['id'], array_map(static fn (PathId $id): array => [$id->value], $ids));
    }
}
