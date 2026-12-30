<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\JsonFormatterIcuI18nTranslator\JsonFormatter;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FailingTranslator;
use Tests\Support\RecordingLogger;

use function json_decode;

/**
 * The whole translator on this storage: messages, files, review.
 *
 * @internal
 */
final class TranslatorTest extends DatabaseTestCase
{
    private DictionaryTranslator $machine;

    private Translator $translator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->machine = new DictionaryTranslator([' file' => ' файл', ' files' => ' файлов', 'Hello, ' => 'Привет, ', 'Save' => 'Сохранить']);
        $this->translator = $this->storage->translator([$this->machine], ['json' => new JsonFormatter()]);
    }

    #[Test]
    public function theGlossaryReachesTheTranslator(): void
    {
        $translator = $this->storage->translator([$this->machine], glossary: new Glossary(['Acme']));

        $translator->translateText('Acme', 'ru', 'en');
        $this->assertSame(['{0}'], $this->machine->requests, 'the name is a placeholder');
    }

    #[Test]
    public function theLoggerReachesTheTranslator(): void
    {
        $logger = new RecordingLogger();

        $this->assertSame('Привет', $this->storage->translator([new FailingTranslator(), new DictionaryTranslator(['Hello' => 'Привет'])], logger: $logger)->translateText('Hello', 'ru', 'en'));
        $this->assertSame(['Translation provider Tests\\Support\\FailingTranslator failed (en to ru): wrong key'], $logger->records);
    }

    #[Test]
    public function messagesAreTranslatedOnceAndRemembered(): void
    {
        $plural = '{count, plural, one {# file} other {# files}}';

        $this->assertSame('5 файлов', $this->translator->translateMessage($plural, ['count' => 5], 'ru', 'en'));
        $this->assertSame('1 файл', $this->translator->translateMessage($plural, ['count' => 1], 'ru', 'en'));
        $requests = $this->machine->requests;

        $fresh = $this->storage->translator([$this->machine]);
        $this->assertSame('21 файл', $fresh->translateMessage($plural, ['count' => 21], 'ru', 'en'));
        $this->assertSame($requests, $this->machine->requests, 'read from the database');
    }

    #[Test]
    public function filesGoThroughTheDatabase(): void
    {
        $this->translator->addFile('json', 'messages', '{"hi": "Hello, {name}!", "nested": {"save": "Save"}}', 'en');

        $this->assertSame(
            ['hi' => 'Привет, {name}!', 'nested' => ['save' => 'Сохранить']],
            json_decode($this->translator->getFile('json', 'messages', 'ru'), true),
        );

        $this->translator->importTranslations('json', 'messages', '{"nested": {"save": "Записать"}}', 'ru');
        $group = $this->translator->findFile('messages');
        $this->assertNotNull($group);
        $this->assertSame(1, $this->translator->approveMachineTranslations(null, 'ru'));
        $this->assertSame(0, $this->translator->deleteMachineTranslations(null, 'ru'), 'nothing machine-made is left');
        $this->assertSame(
            ['hi' => 'Привет, {name}!', 'nested' => ['save' => 'Записать']],
            json_decode($this->translator->getFile('json', 'messages', 'ru'), true),
        );
    }
}
