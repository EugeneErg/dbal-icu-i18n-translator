<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use RuntimeException;
use Throwable;

/**
 * The tables are of an older version of the package.
 */
final class OutdatedTablesException extends RuntimeException
{
    public function __construct(string $table, Throwable $previous)
    {
        parent::__construct("The table {$table} is of an older version: bring the tables up to date with TranslatorSchema::install(), the icu-i18n:install command or a migration.", previous: $previous);
    }
}
