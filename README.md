# dbal-icu-i18n-translator

Storage for [eugene-erg/icu-i18n-translator](https://github.com/EugeneErg/icu-i18n-translator) on
[Doctrine DBAL](https://www.doctrine-project.org/projects/dbal.html): the translation memory in MySQL, MariaDB,
PostgreSQL or SQLite, in any PHP project. The Symfony bundle uses it; Laravel has its own Eloquent storage.

```bash
composer require eugene-erg/dbal-icu-i18n-translator
```

```php
use Doctrine\DBAL\DriverManager;
use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use EugeneErg\JsonFormatterIcuI18nTranslator\JsonFormatter;

$connection = DriverManager::getConnection(['driver' => 'pdo_pgsql', 'host' => 'localhost', 'dbname' => 'app', /* … */]);
$storage = new DbalStorage($connection);
$storage->schema()->install($connection);   // creates the tables, once

$translator = $storage->translator(
    providers: [$claude, $google],               // tried in order
    formatters: ['json' => new JsonFormatter()],
);

$translator->translateMessage('{count, plural, one {# file} other {# files}}', ['count' => 5], 'ru', 'en');
// "5 файлов": translated once, then read from the database
```

A [glossary](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/providers.md#glossary) of the project goes there too: `glossary: new Glossary(keep: ['Acme Pay'])`.

With a PSR-3 logger, `logger: $logger`, a provider that fails (an expired key, a service that is down) is told of though the
next one translates.

Requires PHP 8.2+, `doctrine/dbal` 4.5+.

## Tables

| Table | Holds |
|---|---|
| `icu_i18n_groups` | messages: one row per text, context and language |
| `icu_i18n_translates` | translations: one row per text and language, shared by every message that has it |
| `icu_i18n_group_translates` | which translation a message has for each variant and plural form, and whether a provider made it (`source_id`) |
| `icu_i18n_paths` | the key trees of files: a root per file, keys under it, messages at the leaves |

Long texts — messages, translations and keys of files, which can be whole sentences — are found by their md5
hashes, so no index limit is hit. `new Tables('app_i18n_')` puts the tables under another prefix; pass it to
`DbalStorage`.

## Creating the tables

- **By itself:** `$storage->schema()->install($connection)` creates the missing tables and brings existing ones up to
  date; other tables are not looked at. `sql($connection)` returns the statements without running them.
- **With your migrations:** `$storage->schema()->tables()` are DBAL `Table` objects and `addTo($schema)` returns your
  schema with them, for Doctrine Migrations or `doctrine:schema:update`.

Run it again after an update of the package that changes the tables (see [Upgrading](#upgrading-to-23)).

On MySQL and MariaDB the tables are `utf8mb4` whatever the database's default: a `latin1` database would refuse or
mangle every text outside it. `$storage->schema(['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])`
gives other DBAL table options; other platforms ignore them.

## Long lists

The translator reads and writes in lists, a file at a time. Lists longer than a database takes in one statement are
split into several of up to 900 parameters. A message, translation or key that another process has created meanwhile
is taken as it is instead of failing on the unique index.

## Transactions

What belongs together is written in one transaction: the old translations of a message go only when the new ones are in,
and a file changes whole. The message or the file is locked for that time (`SELECT … FOR UPDATE`; SQLite locks the
database), so a translation that a person saves while a provider is still answering is not lost. Providers are asked
outside of transactions. After a deadlock the work is run again, up to three times.

Within a transaction of yours (`$connection->transactional(…)`) it is a savepoint.

## Deleting

Deletes clean up after themselves in code, not only through foreign keys (which SQLite enforces only when told
to): a deleted translation leaves no links, and messages translated from it keep no source; a deleted message
leaves its file keys without a message. The translator itself never
deletes messages: they are memory shared by every file.

## Development

```bash
composer check                                                      # pint, phpstan, phpunit on SQLite
DBAL_TEST_URL=pdo-pgsql://user:password@localhost/db vendor/bin/phpunit   # the same tests on a server
```

CI runs them on SQLite, PostgreSQL 16, MySQL 8.4 and MariaDB 11.

## Upgrading to 2.3

The table of paths has a new column with a unique index, so that two processes that add the same new file at once make
one. Bring the tables up to date, before or after the update: `$storage->schema()->install($connection)`, the install
command of your framework's package (`icu-i18n:install`), or a migration of yours. Nothing stored is changed. Until then
the files already stored work, and a new one throws `OutdatedTablesException`.

## Upgrading to 2.x

For `eugene-erg/icu-i18n-translator` 5. The use of `DbalStorage` stays as it is. The methods
of the repositories are those of the new interfaces (`createMany()`, `findMany()`, `links()`…), see
[Upgrading to 5.x](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/upgrading.md#upgrading-to-5x) of the translator.

## Supported versions

| Version | Since | Bug fixes | Security fixes |
|---|---|---|---|
| 2.x — LTS | 2026-12-22 | until 3.0 | until 2028-12-22 |
| 1.x | 2026-12-02 | — | until 2027-12-02 |

What the rows promise, and how to report a vulnerability: the [support policy](https://github.com/EugeneErg/.github/blob/main/SUPPORT.md) and the [security policy](https://github.com/EugeneErg/.github/blob/main/SECURITY.md).

What changed in each version: [releases](https://github.com/EugeneErg/dbal-icu-i18n-translator/releases).

## License

MIT
