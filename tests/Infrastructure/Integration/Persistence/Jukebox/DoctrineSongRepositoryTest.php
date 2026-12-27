<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Jukebox;

use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\SongFile;
use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\Jukebox\ValueObject\SongTitle;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineSongRepositoryTest extends KernelTestCase
{
    use JukeboxRepositoryTestTrait;

    private const string SONG_ID = '77777777-7777-4777-8777-777777777777';

    private const string UNKNOWN = '88888888-8888-4888-8888-888888888888';

    protected function setUp(): void
    {
        $this->bootRepositories();
        $this->seedTree();
    }

    public function testAddedSongIsReadBackAndCounted(): void
    {
        $this->songs->add($this->song(self::HEAVY, id: self::SONG_ID));
        $this->em->clear();

        $song = $this->songs->findById(SongId::fromString(self::SONG_ID));

        $this->assertInstanceOf(Song::class, $song);
        $this->assertSame(self::HEAVY, $song->getCategoryId()->toString());
        $this->assertSame('Get Wild', $song->getTitle()->toString());
        $this->assertTrue($song->getFile()->equals(SongFile::of('abc.mp3', 245000, 4738643)));
        $this->assertSame(0, $song->getListenCount());
        $this->assertSame(1, $this->songCount(self::HEAVY));
        $this->assertNull($this->songs->findById(SongId::fromString(self::UNKNOWN)));
        $this->assertSongCountsMatchTheSongs();
    }

    public function testASongInADeletedCategoryIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->songs->add($this->song(self::UNKNOWN));
    }

    public function testMovingASongMovesOneUnitBetweenTheCounters(): void
    {
        $this->songs->add($this->song(self::HEAVY, id: self::SONG_ID));
        $song = $this->songs->findById(SongId::fromString(self::SONG_ID));
        $this->assertInstanceOf(Song::class, $song);

        $song->moveTo(CategoryId::fromString(self::JAZZ), new DateTimeImmutable());
        $this->songs->save($song);

        $this->assertSame(0, $this->songCount(self::HEAVY));
        $this->assertSame(1, $this->songCount(self::JAZZ));
        $this->assertSongCountsMatchTheSongs();
    }

    /**
     * Deux morceaux échangés entre deux catégories s'interbloqueraient si chaque déplacement corrigeait
     * d'abord la catégorie qu'il quitte : l'ordre est donc le même dans les deux sens. `cmin` est le
     * rang, dans la transaction, de la commande qui a écrit la ligne.
     */
    #[DataProvider('provideMoves')]
    public function testTheCountersAreCorrectedInTheSameOrderBothWays(string $from, string $to): void
    {
        $this->songs->add($this->song($from, id: self::SONG_ID));
        $song = $this->songs->findById(SongId::fromString(self::SONG_ID));
        $this->assertInstanceOf(Song::class, $song);

        $song->moveTo(CategoryId::fromString($to), new DateTimeImmutable());
        $this->songs->save($song);

        $expected = [$from, $to];
        sort($expected);

        $this->assertSame($expected, $this->em->getConnection()->fetchFirstColumn(
            'SELECT id FROM jukebox_category WHERE id IN (:from, :to) ORDER BY cmin::text::bigint',
            ['from' => $from, 'to' => $to],
        ));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMoves(): iterable
    {
        yield 'one way' => [self::ROCK, self::JAZZ];
        yield 'the other way' => [self::JAZZ, self::ROCK];
    }

    public function testSavingWithoutMovingLeavesTheCountersAlone(): void
    {
        $this->songs->add($this->song(self::HEAVY, id: self::SONG_ID));
        $song = $this->songs->findById(SongId::fromString(self::SONG_ID));
        $this->assertInstanceOf(Song::class, $song);

        $song->rename(SongTitle::fromString('Get Wild (Second Version)'), new DateTimeImmutable());
        $song->replaceFile(SongFile::of('def.mp3', 180000, 1934944), new DateTimeImmutable());

        $this->songs->save($song);
        $this->em->clear();

        $saved = $this->songs->findById(SongId::fromString(self::SONG_ID));
        $this->assertInstanceOf(Song::class, $saved);
        $this->assertSame('Get Wild (Second Version)', $saved->getTitle()->toString());
        $this->assertTrue($saved->getFile()->equals(SongFile::of('def.mp3', 180000, 1934944)));
        $this->assertSame(1, $this->songCount(self::HEAVY));
        $this->assertSongCountsMatchTheSongs();
    }

    /**
     * Un autre déplacement a eu lieu entre la lecture du morceau et sa sauvegarde : le compteur
     * corrigé est celui de la catégorie où le morceau se trouve **en base**, pas celle de la lecture.
     */
    public function testAConcurrentMoveIsTakenFromTheDatabase(): void
    {
        $this->songs->add($this->song(self::HEAVY, id: self::SONG_ID));
        $song = $this->songs->findById(SongId::fromString(self::SONG_ID));
        $this->assertInstanceOf(Song::class, $song);
        $this->em->clear();

        $concurrent = $this->songs->findById(SongId::fromString(self::SONG_ID));
        $this->assertInstanceOf(Song::class, $concurrent);
        $concurrent->moveTo(CategoryId::fromString(self::ROCK), new DateTimeImmutable());
        $this->songs->save($concurrent);
        $this->em->clear();

        $song->moveTo(CategoryId::fromString(self::JAZZ), new DateTimeImmutable());
        $this->songs->save($song);

        $this->assertSame(0, $this->songCount(self::HEAVY));
        $this->assertSame(0, $this->songCount(self::ROCK));
        $this->assertSame(1, $this->songCount(self::JAZZ));
        $this->assertSongCountsMatchTheSongs();
    }

    public function testSavingAnUnknownSongIsRefused(): void
    {
        $this->expectException(SongNotFoundException::class);

        $this->songs->save($this->song(self::HEAVY, id: self::UNKNOWN));
    }

    public function testMovingIntoADeletedCategoryIsRefused(): void
    {
        $this->songs->add($this->song(self::HEAVY, id: self::SONG_ID));
        $song = $this->songs->findById(SongId::fromString(self::SONG_ID));
        $this->assertInstanceOf(Song::class, $song);
        $song->moveTo(CategoryId::fromString(self::UNKNOWN), new DateTimeImmutable());

        $this->expectException(CategoryNotFoundException::class);

        $this->songs->save($song);
    }

    public function testDeleteRemovesTheSongAndUncountsIt(): void
    {
        $this->songs->add($this->song(self::HEAVY, id: self::SONG_ID));
        $this->songs->add($this->song(self::HEAVY));

        $song = $this->songs->findById(SongId::fromString(self::SONG_ID));
        $this->assertInstanceOf(Song::class, $song);

        $this->songs->delete($song);
        $this->songs->delete($song);

        $this->em->clear();

        $this->assertNull($this->songs->findById(SongId::fromString(self::SONG_ID)));
        $this->assertSame(1, $this->songCount(self::HEAVY));
        $this->assertSongCountsMatchTheSongs();
    }

    public function testListFiltersOnTheCategoryOrOnItsWholeBranch(): void
    {
        $this->songs->add($this->song(self::ROCK, 'Rock song'));
        $this->songs->add($this->song(self::HEAVY, 'Heavy song'));
        $this->songs->add($this->song(self::NWOBHM, 'Nwobhm song'));
        $this->songs->add($this->song(self::JAZZ, 'Jazz song'));

        $this->em->clear();
        $order = ['title' => 'ASC'];

        $all = $this->songs->list(null, false, null, $order, 1, 30);
        $direct = $this->songs->list(CategoryId::fromString(self::METAL), false, null, $order, 1, 30);
        $branch = $this->songs->list(CategoryId::fromString(self::METAL), true, null, $order, 1, 30);
        $deep = $this->songs->list(CategoryId::fromString(self::ROCK), true, null, $order, 1, 30);

        $this->assertSame(['Heavy song', 'Jazz song', 'Nwobhm song', 'Rock song'], $this->titles($all['items']));
        $this->assertSame(4, $all['totalItems']);
        $this->assertSame([], $direct['items']);
        $this->assertSame(['Heavy song', 'Nwobhm song'], $this->titles($branch['items']));
        $this->assertSame(['Heavy song', 'Nwobhm song', 'Rock song'], $this->titles($deep['items']));
        $this->assertSame(3, $deep['totalItems']);
    }

    /**
     * @param list<string> $titles
     */
    #[DataProvider('provideSearches')]
    public function testListSearchesTheTitle(string $search, array $titles): void
    {
        $this->songs->add($this->song(self::HEAVY, 'Céline Dion - Encore'));
        $this->songs->add($this->song(self::ROCK, 'Celine - 100% Live'));
        $this->songs->add($this->song(self::JAZZ, 'Snake_Case'));

        $this->em->clear();

        $found = $this->songs->list(null, false, $search, ['title' => 'ASC'], 1, 30);

        $this->assertEqualsCanonicalizing($titles, $this->titles($found['items']));
        $this->assertSame(count($titles), $found['totalItems']);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideSearches(): iterable
    {
        yield 'without the accents' => ['CELINE', ['Celine - 100% Live', 'Céline Dion - Encore']];
        yield 'with an accent the title may lack' => ['célÎne', ['Celine - 100% Live', 'Céline Dion - Encore']];
        yield 'a percent sign is a character' => ['0% l', ['Celine - 100% Live']];
        yield 'so is an underscore' => ['_', ['Snake_Case']];
        yield 'nothing' => ['jazz', []];
    }

    public function testListSortsAndPaginates(): void
    {
        $this->songs->add($this->song(self::HEAVY, 'Song B'));
        $this->songs->add($this->song(self::ROCK, 'Song A'));
        $this->songs->add($this->song(self::JAZZ, 'Song C'));

        $this->em->clear();

        $byCategory = $this->songs->list(null, false, null, ['category.title' => 'DESC', 'unknown' => 'ASC'], 1, 30);
        $secondPage = $this->songs->list(null, false, null, ['title' => 'DESC'], 2, 2);

        $this->assertSame(['Song A', 'Song C', 'Song B'], $this->titles($byCategory['items']));
        $this->assertSame(['Song A'], $this->titles($secondPage['items']));
        $this->assertSame(3, $secondPage['totalItems']);
        $this->assertSame(2, $secondPage['totalPages']);
        $this->assertSame(1, $this->songs->list(null, false, null, [], 1, 0)['totalPages']);
    }

    public function testFindByCategoryReturnsEverySongTheMostPlayedFirst(): void
    {
        // Plus que le plafond d'une page (100), que cette lecture ne subit pas.
        for ($i = 0; $i < 101; ++$i) {
            $this->songs->add($this->song(self::HEAVY, 'Song ' . $i));
        }

        $this->songs->add($this->song(self::HEAVY, 'Most played', self::SONG_ID));
        $this->songs->add($this->song(self::NWOBHM, 'In a subcategory'));
        $this->songs->incrementListenCount(SongId::fromString(self::SONG_ID));

        $this->em->clear();

        $songs = $this->songs->findByCategory(CategoryId::fromString(self::HEAVY));

        $this->assertCount(102, $songs);
        $this->assertSame('Most played', $songs[0]->getTitle()->toString());
        $this->assertNotContains('In a subcategory', $this->titles($songs));
        $this->assertSame([], $this->songs->findByCategory(CategoryId::fromString(self::JAZZ)));
    }

    /**
     * Les écoutes s'ajoutent en base ; une sauvegarde d'un morceau lu avant ne les efface pas.
     */
    public function testListensAreCountedInTheDatabaseOnly(): void
    {
        $this->songs->add($this->song(self::HEAVY, id: self::SONG_ID));
        $song = $this->songs->findById(SongId::fromString(self::SONG_ID));
        $this->assertInstanceOf(Song::class, $song);

        $this->assertTrue($this->songs->incrementListenCount(SongId::fromString(self::SONG_ID)));
        $this->assertTrue($this->songs->incrementListenCount(SongId::fromString(self::SONG_ID)));
        $this->assertFalse($this->songs->incrementListenCount(SongId::fromString(self::UNKNOWN)));
        $song->replaceFile(SongFile::of('def.mp3', 180000, 1934944), new DateTimeImmutable());
        $this->songs->save($song);
        $this->em->clear();

        $saved = $this->songs->findById(SongId::fromString(self::SONG_ID));
        $this->assertInstanceOf(Song::class, $saved);
        $this->assertSame(2, $saved->getListenCount());
        $this->assertSame('def.mp3', $saved->getFile()->getName());
    }

    /**
     * @param list<Song> $songs
     *
     * @return list<string>
     */
    private function titles(array $songs): array
    {
        return array_map(static fn (Song $song): string => $song->getTitle()->toString(), $songs);
    }
}
