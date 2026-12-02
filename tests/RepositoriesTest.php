<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use PHPUnit\Framework\Attributes\Test;

use function array_keys;
use function array_map;
use function str_repeat;

/**
 * The repositories against a real database.
 *
 * @internal
 */
final class RepositoriesTest extends DatabaseTestCase
{
    #[Test]
    public function groupsAreFoundByTextContextAndLanguage(): void
    {
        $groups = $this->storage->groups;
        $long = str_repeat('Long message. ', 100);
        $menu = $groups->create('Open', '{0}', 'menu', 'en');
        $status = $groups->create('Open', '{0}', 'status', 'en');
        $french = $groups->create('Open', '{0}', 'menu', 'fr');
        $plain = $groups->create($long, '{0}', null, 'en');

        $this->assertEquals($menu, $groups->findByPattern('Open', 'menu', 'en'));
        $this->assertEquals($status, $groups->findByPattern('Open', 'status'));
        $this->assertEquals($french, $groups->findByPattern('Open', 'menu', 'fr'));
        $this->assertEquals($menu, $groups->findByPattern('Open', 'menu'), 'any language: the first');
        $this->assertEquals($plain, $groups->findByPattern($long, null));
        $this->assertNull($groups->findByPattern('Open', null));
        $this->assertEquals($plain, $groups->find($plain->id));
        $this->assertNull($groups->find(new GroupId('999')));
        $this->assertEquals([$status, $french], $groups->list(1, 2));
    }

    #[Test]
    public function translatesAndTheirLinks(): void
    {
        $group = $this->storage->groups->create('{n, plural, one {# file} other {# files}}', '{n, plural, one {0} other {1}}', null, 'en');
        $translates = $this->storage->translates;
        $source = $translates->create('{n} files', 'en');
        $one = $translates->create('{n} файл', 'ru');
        $few = $translates->create('{n} файла', 'ru');
        $german = $translates->create('{n} Dateien', 'de');
        $this->storage->links->create($group->id, $source->id, '1');
        $this->storage->links->create($group->id, $one->id, '0', $source->id);
        $this->storage->links->create($group->id, $few->id, '1@plural:n=few');
        $this->storage->links->create($group->id, $german->id, '1', $source->id);

        $this->assertEquals($one, $translates->find('{n} файл', 'ru'));
        $this->assertEquals($one, $translates->find('{n} файл'));
        $this->assertNull($translates->find('{n} файл', 'de'));
        $this->assertEquals($few, $translates->findByGroup($group->id, '1@plural:n=few', 'ru'));
        $this->assertNull($translates->findByGroup($group->id, '1', 'ru'));
        $this->assertEquals(['0' => $one, '1@plural:n=few' => $few], $translates->groupListByKey($group->id, 'ru'));
        $this->assertEquals(['1@plural:n=few' => $few], $translates->keysListByKey($group->id, 'ru', ['1@plural:n=few', '1']));
        $this->assertSame([], $translates->keysListByKey($group->id, 'ru', []));
        $this->assertEquals(
            ['0' => new GroupTranslate($group->id, $one->id, '0', $source->id), '1@plural:n=few' => new GroupTranslate($group->id, $few->id, '1@plural:n=few', null)],
            $translates->groupLinksByKey($group->id, 'ru'),
        );
    }

    #[Test]
    public function deletingATranslateRemovesItsLinksAndClearsItAsASource(): void
    {
        $group = $this->storage->groups->create('Hi', '{0}', null, 'en');
        $source = $this->storage->translates->create('Hi', 'en');
        $russian = $this->storage->translates->create('Привет', 'ru');
        $this->storage->links->create($group->id, $source->id, '0');
        $this->storage->links->create($group->id, $russian->id, '0', $source->id);

        $this->storage->translates->delete($source->id);

        $this->assertNull($this->storage->translates->find('Hi'));
        $this->assertSame([], $this->storage->translates->groupLinksByKey($group->id, 'en'));
        $this->assertEquals(['0' => new GroupTranslate($group->id, $russian->id, '0', null)], $this->storage->translates->groupLinksByKey($group->id, 'ru'));
    }

    #[Test]
    public function linksAreDeletedByKeyAndLanguage(): void
    {
        $group = $this->storage->groups->create('Hi', '{0}', null, 'en');
        $translates = array_map(fn (array $t): Translate => $this->storage->translates->create($t[0], $t[1]), [['Hi', 'en'], ['Привет', 'ru'], ['Hallo', 'de'], ['Здравствуй', 'ru']]);

        foreach ($translates as $index => $translate) {
            $this->storage->links->create($group->id, $translate->id, $index === 3 ? '1' : '0');
        }

        $this->storage->links->deleteByGroupId($group->id, '0', 'ru');
        $this->assertEquals(['1'], array_keys($this->storage->translates->groupLinksByKey($group->id, 'ru')));
        $this->assertEquals(['0'], array_keys($this->storage->translates->groupLinksByKey($group->id, 'de')));

        $this->storage->links->deleteByGroupId($group->id, locale: 'ru');
        $this->assertSame([], $this->storage->translates->groupLinksByKey($group->id, 'ru'));

        $this->storage->links->deleteByGroupId($group->id);
        $this->assertSame([], $this->storage->translates->groupLinksByKey($group->id, 'en'));
        $this->assertSame([], $this->storage->translates->groupLinksByKey($group->id, 'de'));
    }

    #[Test]
    public function pathsAreTreesOfFiles(): void
    {
        $paths = $this->storage->paths;
        $group = $this->storage->groups->create('Hi', '{0}', null, 'en');
        $long = str_repeat('A whole sentence as a key. ', 30);
        $file = $paths->create('lang/*.json');
        $other = $paths->create('lang/messages.php');
        $key = $paths->create($long, $file->id, $group->id, 'a note');
        $branch = $paths->create('admin', $other->id);
        $leaf = $paths->create('title', $branch->id, $group->id);

        $this->assertEquals($file, $paths->findRoot('lang/*.json'));
        $this->assertNull($paths->findRoot($long), 'not a root');
        $this->assertEquals([$file, $other], $paths->listRoot(0, 10));
        $this->assertEquals([$other], $paths->listRoot(1, 10));
        $this->assertEquals([$key], $paths->listByParentId($file->id));
        $this->assertEquals($key, $paths->findChild($long, $file->id));
        $this->assertNull($paths->findChild($long, $other->id));
        $this->assertEquals(new Path($key->id, $long, $file->id, $group->id, 'a note'), $paths->findById($key->id));

        $paths->delete($other->id);

        $this->assertNull($paths->findById($other->id));
        $this->assertNull($paths->findById($branch->id));
        $this->assertNull($paths->findById($leaf->id));
        $this->assertNotNull($paths->findById($key->id));
        $this->assertNull($paths->findById(new PathId('999')));
    }

    #[Test]
    public function deletingAGroupRemovesItsLinksAndLeavesItsPathsWithoutAMessage(): void
    {
        $group = $this->storage->groups->create('Hi', '{0}', null, 'en');
        $translate = $this->storage->translates->create('Hi', 'en');
        $this->storage->links->create($group->id, $translate->id, '0');
        $file = $this->storage->paths->create('file');
        $key = $this->storage->paths->create('hi', $file->id, $group->id);

        $this->storage->groups->delete($group->id);

        $this->assertNull($this->storage->groups->find($group->id));
        $this->assertSame([], $this->storage->translates->groupLinksByKey($group->id, 'en'));
        $this->assertNull($this->storage->paths->findById($key->id)?->groupId);
        $this->assertEquals($translate, $this->storage->translates->find('Hi'), 'translations are memory: they stay');
    }
}
