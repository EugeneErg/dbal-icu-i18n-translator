<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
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
    public function findByPattern(string $originalPattern, string|null $context, string|null $locale = null): Group|null
    {
        $query = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->groups())
            ->where('hash = :hash')
            ->setParameter('hash', Hashes::group($originalPattern, $context))
            ->orderBy('id')
            ->setMaxResults(1);

        if ($locale !== null) {
            $query->andWhere('locale = :locale')->setParameter('locale', $locale);
        }

        $row = $query->fetchAssociative();

        return $row === false ? null : Rows::group($row);
    }

    /**
     * @throws Exception
     */
    public function find(GroupId $id): Group|null
    {
        $row = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->groups())
            ->where('id = :id')
            ->setParameter('id', $id->value)
            ->fetchAssociative();

        return $row === false ? null : Rows::group($row);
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
    public function create(string $originalPattern, string $pattern, string|null $context, string $locale): Group
    {
        $this->connection->insert($this->tables->groups(), [
            'hash' => Hashes::group($originalPattern, $context),
            'pattern' => $pattern,
            'locale' => $locale,
            'original_pattern' => $originalPattern,
            'context' => $context,
        ]);

        return new Group(new GroupId(Rows::id($this->connection->lastInsertId())), $originalPattern, $pattern, $locale, $context);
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
}
