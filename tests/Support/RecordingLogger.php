<?php

declare(strict_types=1);

namespace Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

use function is_string;

/**
 * Remembers the messages with their values.
 */
final class RecordingLogger extends AbstractLogger
{
    /**
     * @var list<string>
     */
    public array $records = [];

    /**
     * @param array<mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        foreach ($context as $name => $value) {
            $message = str_replace('{' . $name . '}', is_string($value) ? $value : get_debug_type($value), (string) $message);
        }

        $this->records[] = (string) $message;
    }
}
