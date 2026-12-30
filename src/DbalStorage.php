<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

use Doctrine\DBAL\Connection;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\ICUMessageFormatParser\Parser;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The seven repositories of the translator and its transactions over one DBAL connection.
 */
final readonly class DbalStorage
{
    public DbalGroupRepository $groups;

    public DbalTranslateRepository $translates;

    public DbalGroupTranslateRepository $links;

    public DbalPathRepository $paths;

    public DbalTransaction $transaction;

    public function __construct(public Connection $connection, public Tables $tables = new Tables())
    {
        $this->groups = new DbalGroupRepository($connection, $tables);
        $this->translates = new DbalTranslateRepository($connection, $tables);
        $this->links = new DbalGroupTranslateRepository($connection, $tables);
        $this->paths = new DbalPathRepository($connection, $tables);
        $this->transaction = new DbalTransaction($connection, $tables);
    }

    /**
     * A translator that keeps everything in this database.
     *
     * @param array<MessageTranslatorInterface|TranslatorInterface> $providers tried in order
     * @param array<string, FormatterInterface> $formatters by name
     * @param Glossary $glossary names that stay as they are, and terms with a translation of their own
     */
    public function translator(
        array $providers = [],
        array $formatters = [],
        Parser $parser = new Parser(),
        LocaleVariator $localeVariator = new LocaleVariator(),
        Glossary $glossary = new Glossary(),
        LoggerInterface $logger = new NullLogger(),
    ): Translator {
        return new Translator(
            readGroupRepository: $this->groups,
            writeGroupRepository: $this->groups,
            readTranslateRepository: $this->translates,
            writeTranslateRepository: $this->translates,
            writeGroupTranslateRepository: $this->links,
            readPathRepository: $this->paths,
            writePathRepository: $this->paths,
            parser: $parser,
            translators: $providers,
            formatters: $formatters,
            localeVariator: $localeVariator,
            glossary: $glossary,
            transaction: $this->transaction,
            logger: $logger,
        );
    }

    /**
     * @param array<string, mixed> $options DBAL table options, utf8mb4 by default
     */
    public function schema(array $options = TranslatorSchema::OPTIONS): TranslatorSchema
    {
        return new TranslatorSchema($this->tables, $options);
    }
}
