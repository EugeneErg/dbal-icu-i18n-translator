<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use function json_encode;
use function md5;

use const JSON_THROW_ON_ERROR;

/**
 * Lookup keys of long texts: indexes take them where they cannot take the texts. Messages and
 * translations are hashed as the Laravel package hashes them.
 *
 * @internal
 */
final readonly class Hashes
{
    public static function group(string $originalPattern, string|null $context): string
    {
        return md5(json_encode(['pattern' => $originalPattern, 'context' => $context], JSON_THROW_ON_ERROR));
    }

    public static function text(string $text): string
    {
        return md5($text);
    }
}
