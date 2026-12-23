<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Testing\Storage;
use EugeneErg\IcuI18nTranslator\Testing\StoragePromises;

/**
 * What every storage of the translator promises.
 *
 * @internal
 */
final class StoragePromisesTest extends DatabaseTestCase
{
    use StoragePromises;

    protected function storage(): Storage
    {
        $storage = $this->storage;

        return new Storage($storage->groups, $storage->groups, $storage->translates, $storage->translates, $storage->links, $storage->paths, $storage->paths, $storage->transaction);
    }
}
