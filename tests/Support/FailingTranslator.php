<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use RuntimeException;

/**
 * A provider with a wrong key: the service refuses to say its languages.
 */
final class FailingTranslator implements TranslatorInterface
{
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        throw new RuntimeException('wrong key');
    }

    public function translate(TranslationRequest $request): TranslationResult
    {
        throw new RuntimeException('never asked');
    }
}
