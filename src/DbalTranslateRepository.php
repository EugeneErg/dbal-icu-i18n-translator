<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Query\QueryBuilder;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;

use function is_string;

/**
 * Translations: one row per text and language, shared by every message that has it, and the links of
 * messages to them.
 */
final readonly class DbalTranslateRepository implements ReadTranslateRepositoryInterface, WriteTranslateRepositoryInterface
{
    public function __construct(private Connection $connection, private Tables $tables = new Tables())
    {
    }

    /**
     * @throws Exception
     */
    public function find(string $pattern, string|null $locale = null): Translate|null
    {
        $query = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->translates())
            ->where('hash = :hash')
            ->setParameter('hash', Hashes::text($pattern))
            ->orderBy('id')
            ->setMaxResults(1);

        if ($locale !== null) {
            $query->andWhere('locale = :locale')->setParameter('locale', $locale);
        }

        $row = $query->fetchAssociative();

        return $row === false ? null : Rows::translate($row);
    }

    /**
     * @throws Exception
     */
    public function findByGroup(GroupId $groupId, string $key, string $locale): Translate|null
    {
        $row = $this->linked($groupId, $locale)
            ->andWhere('l.' . $this->key() . ' = :key')
            ->setParameter('key', $key)
            ->setMaxResults(1)
            ->fetchAssociative();

        return $row === false ? null : Rows::translate($row);
    }

    /**
     * @throws Exception
     */
    public function groupListByKey(GroupId $groupId, string $locale): array
    {
        return $this->byKey($this->linked($groupId, $locale));
    }

    /**
     * @throws Exception
     */
    public function groupLinksByKey(GroupId $groupId, string $locale): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('l.group_id', 'l.translate_id', 'l.source_id', 'l.' . $this->key() . ' AS link_key')
            ->from($this->tables->groupTranslates(), 'l')
            ->innerJoin('l', $this->tables->translates(), 't', 't.id = l.translate_id')
            ->where('l.group_id = :group')
            ->andWhere('t.locale = :locale')
            ->setParameter('group', $groupId->value)
            ->setParameter('locale', $locale)
            ->fetchAllAssociative();
        $links = [];

        foreach ($rows as $row) {
            $link = Rows::link([...$row, 'key' => $row['link_key']]);
            $links[$link->key] = $link;
        }

        return $links;
    }

    /**
     * @throws Exception
     */
    public function keysListByKey(GroupId $groupId, string $locale, array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        return $this->byKey(
            $this->linked($groupId, $locale)
                ->andWhere('l.' . $this->key() . ' IN (:keys)')
                ->setParameter('keys', $keys, ArrayParameterType::STRING),
        );
    }

    /**
     * @throws Exception
     */
    public function create(string $pattern, string $locale): Translate
    {
        $this->connection->insert($this->tables->translates(), ['hash' => Hashes::text($pattern), 'pattern' => $pattern, 'locale' => $locale]);

        return new Translate(new TranslateId(Rows::id($this->connection->lastInsertId())), $pattern, $locale);
    }

    /**
     * The translate with the links to it; links that use it as their source keep no source. Done here
     * rather than by foreign keys, which SQLite does not enforce unless told to.
     *
     * @throws Exception
     */
    public function delete(TranslateId $translateId): void
    {
        $this->connection->transactional(function (Connection $connection) use ($translateId): void {
            $connection->delete($this->tables->groupTranslates(), ['translate_id' => $translateId->value]);
            $connection->update($this->tables->groupTranslates(), ['source_id' => null], ['source_id' => $translateId->value]);
            $connection->delete($this->tables->translates(), ['id' => $translateId->value]);
        });
    }

    private function key(): string
    {
        return $this->connection->quoteSingleIdentifier('key');
    }

    /**
     * Translates in $locale linked to the group, with the key of the link.
     */
    private function linked(GroupId $groupId, string $locale): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('t.id', 't.pattern', 't.locale', 'l.' . $this->key() . ' AS link_key')
            ->from($this->tables->translates(), 't')
            ->innerJoin('t', $this->tables->groupTranslates(), 'l', 'l.translate_id = t.id')
            ->where('l.group_id = :group')
            ->andWhere('t.locale = :locale')
            ->setParameter('group', $groupId->value)
            ->setParameter('locale', $locale)
            ->orderBy('t.id');
    }

    /**
     * @return array<string, Translate>
     *
     * @throws Exception
     */
    private function byKey(QueryBuilder $query): array
    {
        $result = [];

        foreach ($query->fetchAllAssociative() as $row) {
            $key = $row['link_key'];

            if (is_string($key)) {
                $result[$key] = Rows::translate($row);
            }
        }

        return $result;
    }
}
