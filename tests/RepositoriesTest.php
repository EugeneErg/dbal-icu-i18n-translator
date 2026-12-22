<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\GroupKey;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use PHPUnit\Framework\Attributes\Test;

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
        [$menu, $status, $french, $plain] = $groups->createMany([
            new NewGroup('Open', '{0}', 'en', 'menu'),
            new NewGroup('Open', '{0}', 'en', 'status'),
            new NewGroup('Open', '{0}', 'fr', 'menu'),
            new NewGroup($long, '{0}', 'en'),
        ]);

        $this->assertSame([$long, null, 'en', '{0}'], [$plain->originalPattern, $plain->context, $plain->locale, $plain->pattern]);
        $this->assertEquals([$menu, $plain], $groups->findByKeys([new GroupKey($long), new GroupKey('Open', 'menu'), new GroupKey('open', 'menu')], 'en'));
        $this->assertEquals([$menu, $french], $groups->findByKeys([new GroupKey('Open', 'menu')]), 'any language');
        $this->assertSame([], $groups->findByKeys([new GroupKey('Open')]));
        $this->assertEquals([$plain], $groups->findMany([$plain->id, new GroupId('999')]));
        $this->assertEquals([$status, $french], $groups->list(1, 2));
    }

    #[Test]
    public function whatAnotherProcessCreatedMeanwhileIsTaken(): void
    {
        $file = $this->storage->paths->createMany([new NewPath('file')])[0];

        $create = fn (): array => [
            $this->storage->groups->createMany([new NewGroup('Hi', '{0}', 'en')]),
            $this->storage->translates->createMany(['Привет'], 'ru'),
            $this->storage->paths->createMany([new NewPath('hi', $file->id)]),
        ];

        $this->assertEquals($create(), $create());
        $this->assertCount(1, $this->storage->groups->list(0, 10));
    }

    #[Test]
    public function translatesAndTheirLinks(): void
    {
        [$group, $other] = $this->storage->groups->createMany([new NewGroup('{n, plural, one {# file} other {# files}}', '{n, plural, one {0} other {1}}', 'en'), new NewGroup('file', '{0}', 'en')]);
        $translates = $this->storage->translates;
        [$source] = $translates->createMany(['{n} files'], 'en');
        [$one, $few, $number] = $translates->createMany(['{n} файл', '{n} файла', '1'], 'ru');
        [$german] = $translates->createMany(['{n} Dateien'], 'de');
        $links = [
            new GroupTranslate($group->id, '1', $source),
            new GroupTranslate($group->id, '0', $one, $source->id),
            new GroupTranslate($group->id, '1@plural:n=few', $few),
            new GroupTranslate($group->id, '1', $german, $source->id),
            new GroupTranslate($other->id, '0', $one),
        ];
        $this->storage->links->createMany($links);

        $this->assertSame(['1', 'ru'], [$number->pattern, $number->locale]);
        $this->assertEquals($one, $translates->findByPattern('{n} файл'));
        $this->assertNull($translates->findByPattern('{N} файл'));
        $this->assertEquals([$one, $few], $this->sorted($translates->findMany(['{n} файла', '{n} файл', '{n} Dateien'], 'ru')));
        $this->assertEquals([$links[1], $links[2]], $translates->links([$group->id], ['ru']));
        $this->assertEquals([$links[1], $links[4]], $translates->linksTo([$one->id]));
        $this->assertCount(5, $translates->links([$group->id, $other->id], ['en', 'de', 'ru', 'fr']));
    }

    #[Test]
    public function deletingATranslateRemovesItsLinksAndClearsItAsASource(): void
    {
        [$group] = $this->storage->groups->createMany([new NewGroup('Hi', '{0}', 'en')]);
        [$source] = $this->storage->translates->createMany(['Hi'], 'en');
        [$russian] = $this->storage->translates->createMany(['Привет'], 'ru');
        $this->storage->links->createMany([new GroupTranslate($group->id, '0', $source), new GroupTranslate($group->id, '0', $russian, $source->id)]);

        $this->storage->translates->delete($source->id);

        $this->assertNull($this->storage->translates->findByPattern('Hi'));
        $this->assertEquals([new GroupTranslate($group->id, '0', $russian)], $this->storage->translates->links([$group->id], ['en', 'ru']));
    }

    #[Test]
    public function linksAreDeleted(): void
    {
        [$group] = $this->storage->groups->createMany([new NewGroup('Hi', '{0}', 'en')]);
        [$first, $second] = $this->storage->translates->createMany(['Привет', 'Здравствуй'], 'ru');
        $links = [
            new GroupTranslate($group->id, '0', $first),
            new GroupTranslate($group->id, '1', $first),
            new GroupTranslate($group->id, '0', $second),
            new GroupTranslate($group->id, '2', $second),
        ];
        $this->storage->links->createMany($links);

        $this->storage->links->deleteMany([$links[0], $links[3]]);
        $this->assertEquals([$links[1], $links[2]], $this->storage->translates->links([$group->id], ['ru']));

        $this->storage->links->deleteMany([]);
        $this->assertCount(2, $this->storage->translates->links([$group->id], ['ru']));
    }

    #[Test]
    public function pathsAreTreesOfFiles(): void
    {
        $paths = $this->storage->paths;
        [$group] = $this->storage->groups->createMany([new NewGroup('Hi', '{0}', 'en')]);
        $long = str_repeat('A whole sentence as a key. ', 30);
        [$file, $other] = $paths->createMany([new NewPath('lang/*.json'), new NewPath('lang/messages.php')]);
        [$key, $branch, $number] = $paths->createMany([
            new NewPath($long, $file->id, $group->id, 'a note'),
            new NewPath('admin', $other->id),
            new NewPath('1', $file->id, $group->id),
        ]);
        [$leaf] = $paths->createMany([new NewPath('title', $branch->id, $group->id)]);

        $this->assertEquals($file, $paths->findRoot('lang/*.json'));
        $this->assertNull($paths->findRoot($long), 'not a root');
        $this->assertEquals([$file, $other], $paths->listRoot(0, 10));
        $this->assertEquals([$other], $paths->listRoot(1, 10));
        $this->assertEquals([$key, $branch, $number], $paths->listByParentIds([$other->id, $file->id]));
        $this->assertEquals(new Path($key->id, $long, $file->id, $group->id, 'a note'), $paths->find($key->id));

        $paths->deleteMany([$leaf->id, $branch->id, $other->id]);

        $this->assertNull($paths->find($other->id));
        $this->assertNull($paths->find($leaf->id));
        $this->assertNotNull($paths->find($key->id));
    }

    #[Test]
    public function deletingAGroupRemovesItsLinksAndLeavesItsPathsWithoutAMessage(): void
    {
        [$group] = $this->storage->groups->createMany([new NewGroup('Hi', '{0}', 'en')]);
        [$translate] = $this->storage->translates->createMany(['Hi'], 'en');
        $this->storage->links->createMany([new GroupTranslate($group->id, '0', $translate)]);
        [$file] = $this->storage->paths->createMany([new NewPath('file')]);
        [$key] = $this->storage->paths->createMany([new NewPath('hi', $file->id, $group->id)]);

        $this->storage->groups->delete($group->id);

        $this->assertSame([], $this->storage->groups->findMany([$group->id]));
        $this->assertSame([], $this->storage->translates->links([$group->id], ['en']));
        $this->assertNull($this->storage->paths->find($key->id)?->groupId);
        $this->assertEquals($translate, $this->storage->translates->findByPattern('Hi'), 'translations are memory: they stay');
    }

    #[Test]
    public function listsLongerThanAStatementTakes(): void
    {
        $numbers = range(1, 2000);
        $groups = $this->storage->groups->createMany(array_map(static fn (int $number): NewGroup => new NewGroup('Text ' . $number, '{0}', 'en'), $numbers));
        $translates = $this->storage->translates->createMany(array_map(static fn (int $number): string => 'Текст ' . $number, $numbers), 'ru');
        $links = array_map(static fn (Group $group, Translate $translate): GroupTranslate => new GroupTranslate($group->id, '0', $translate), $groups, $translates);
        $this->storage->links->createMany($links);
        [$file] = $this->storage->paths->createMany([new NewPath('file')]);
        $paths = $this->storage->paths->createMany(array_map(static fn (Group $group): NewPath => new NewPath($group->originalPattern, $file->id, $group->id), $groups));

        $this->assertSame('Text 1234', $groups[1233]->originalPattern);
        $this->assertSame('Текст 1234', $translates[1233]->pattern);
        $this->assertEquals($paths, $this->storage->paths->listByParentIds([$file->id]), 'in the order of the file');
        $ids = array_map(static fn (Group $group): GroupId => $group->id, $groups);
        $this->assertCount(2000, $this->storage->translates->links($ids, ['ru']));

        $this->storage->links->deleteMany($links);
        $this->storage->paths->deleteMany(array_map(static fn (Path $path): PathId => $path->id, $paths));
        $this->assertSame([], $this->storage->translates->links($ids, ['ru']));
        $this->assertSame([], $this->storage->paths->listByParentIds([$file->id]));
    }

    /**
     * @param list<Translate> $translates
     *
     * @return list<Translate>
     */
    private function sorted(array $translates): array
    {
        usort($translates, static fn (Translate $a, Translate $b): int => (int) $a->id->value <=> (int) $b->id->value);

        return $translates;
    }
}
