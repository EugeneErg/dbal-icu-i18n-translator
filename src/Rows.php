<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;
use UnexpectedValueException;

use function is_int;
use function is_string;

/**
 * Entities from database rows: ids come back as strings or integers depending on the driver.
 *
 * @internal
 */
final readonly class Rows
{
    /**
     * @param array<string, mixed> $row
     */
    public static function group(array $row): Group
    {
        return new Group(
            id: new GroupId(self::id($row['id'])),
            originalPattern: self::text($row['original_pattern']),
            pattern: self::text($row['pattern']),
            locale: self::text($row['locale']),
            context: self::nullableText($row['context']),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function translate(array $row): Translate
    {
        return new Translate(new TranslateId(self::id($row['id'])), self::text($row['pattern']), self::text($row['locale']));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function link(array $row): GroupTranslate
    {
        return new GroupTranslate(
            groupId: new GroupId(self::id($row['group_id'])),
            translateId: new TranslateId(self::id($row['translate_id'])),
            key: self::text($row['key']),
            sourceId: $row['source_id'] === null ? null : new TranslateId(self::id($row['source_id'])),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function path(array $row): Path
    {
        return new Path(
            id: new PathId(self::id($row['id'])),
            value: self::text($row['value']),
            parentId: $row['parent_id'] === null ? null : new PathId(self::id($row['parent_id'])),
            groupId: $row['group_id'] === null ? null : new GroupId(self::id($row['group_id'])),
            note: self::nullableText($row['note']),
        );
    }

    public static function id(mixed $value): string
    {
        return is_int($value) ? (string) $value : self::text($value);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : throw new UnexpectedValueException('A text column holds ' . get_debug_type($value) . '.');
    }

    private static function nullableText(mixed $value): string|null
    {
        return $value === null ? null : self::text($value);
    }
}
