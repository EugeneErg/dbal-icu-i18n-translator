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
    public function findByPattern(string $pattern): Translate|null
    {
        $row = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->translates())
            ->where('hash = :hash')
            ->setParameter('hash', Hashes::text($pattern))
            ->orderBy('id')
            ->setMaxResults(1)
            ->fetchAssociative();

        return $row === false ? null : Rows::translate($row);
    }

    /**
     * @throws Exception
     */
    public function findMany(array $patterns, string $locale): array
    {
        return array_map(Rows::translate(...), $this->batches()->select(
            array_map(Hashes::text(...), $patterns),
            fn (QueryBuilder $query): QueryBuilder => $query->select('*')
                ->from($this->tables->translates())
                ->where('hash IN (:values)')
                ->andWhere('locale = :locale')
                ->setParameter('locale', $locale),
        ));
    }

    /**
     * @throws Exception
     */
    public function links(array $groupIds, array $locales): array
    {
        return array_map(Rows::link(...), $this->batches()->select(
            array_map(static fn (GroupId $id): string => $id->value, $groupIds),
            fn (QueryBuilder $query): QueryBuilder => $this->linked($query)
                ->where('l.group_id IN (:values)')
                ->andWhere('t.locale IN (:locales)')
                ->setParameter('locales', $locales, ArrayParameterType::STRING),
        ));
    }

    /**
     * @throws Exception
     */
    public function linksTo(array $translateIds): array
    {
        return array_map(Rows::link(...), $this->batches()->select(
            array_map(static fn (TranslateId $id): string => $id->value, $translateIds),
            fn (QueryBuilder $query): QueryBuilder => $this->linked($query)->where('l.translate_id IN (:values)'),
        ));
    }

    /**
     * @throws Exception
     */
    public function createMany(array $patterns, string $locale): array
    {
        $this->batches()->insert($this->tables->translates(), ['hash', 'pattern', 'locale'], array_map(
            static fn (string $pattern): array => [Hashes::text($pattern), $pattern, $locale],
            $patterns,
        ), unique: true);
        $created = [];

        foreach ($this->findMany($patterns, $locale) as $translate) {
            $created["\0" . $translate->pattern] = $translate;
        }

        return array_map(static fn (string $pattern): Translate => $created["\0" . $pattern], $patterns);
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

    private function batches(): Batches
    {
        return new Batches($this->connection);
    }

    /**
     * The links with their translates.
     */
    private function linked(QueryBuilder $query): QueryBuilder
    {
        return $query
            ->select('l.group_id', 'l.source_id', 'l.' . $this->connection->quoteSingleIdentifier('key') . ' AS link_key', 't.id', 't.pattern', 't.locale')
            ->from($this->tables->groupTranslates(), 'l')
            ->innerJoin('l', $this->tables->translates(), 't', 't.id = l.translate_id')
            ->orderBy('l.group_id')
            ->addOrderBy('t.id');
    }
}
