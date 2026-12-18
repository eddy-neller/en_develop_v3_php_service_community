<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Jukebox;

use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\SongFile;
use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\Jukebox\ValueObject\SongOwnerId;
use App\Domain\Jukebox\ValueObject\SongTitle;
use DateTimeImmutable;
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
        $this->assertSame(self::OWNER, $song->getOwnerId()?->toString());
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

        $all = $this->songs->list(null, false, $order, 1, 30);
        $direct = $this->songs->list(CategoryId::fromString(self::METAL), false, $order, 1, 30);
        $branch = $this->songs->list(CategoryId::fromString(self::METAL), true, $order, 1, 30);
        $deep = $this->songs->list(CategoryId::fromString(self::ROCK), true, $order, 1, 30);

        $this->assertSame(['Heavy song', 'Jazz song', 'Nwobhm song', 'Rock song'], $this->titles($all['items']));
        $this->assertSame(4, $all['totalItems']);
        $this->assertSame([], $direct['items']);
        $this->assertSame(['Heavy song', 'Nwobhm song'], $this->titles($branch['items']));
        $this->assertSame(['Heavy song', 'Nwobhm song', 'Rock song'], $this->titles($deep['items']));
        $this->assertSame(3, $deep['totalItems']);
    }

    public function testListSortsAndPaginates(): void
    {
        $this->songs->add($this->song(self::HEAVY, 'Song B'));
        $this->songs->add($this->song(self::ROCK, 'Song A'));
        $this->songs->add($this->song(self::JAZZ, 'Song C'));

        $this->em->clear();

        $byCategory = $this->songs->list(null, false, ['category.title' => 'DESC', 'unknown' => 'ASC'], 1, 30);
        $secondPage = $this->songs->list(null, false, ['title' => 'DESC'], 2, 2);

        $this->assertSame(['Song A', 'Song C', 'Song B'], $this->titles($byCategory['items']));
        $this->assertSame(['Song A'], $this->titles($secondPage['items']));
        $this->assertSame(3, $secondPage['totalItems']);
        $this->assertSame(2, $secondPage['totalPages']);
        $this->assertSame(1, $this->songs->list(null, false, [], 1, 0)['totalPages']);
    }

    public function testFindByOwner(): void
    {
        $this->songs->add($this->song(self::HEAVY, id: self::SONG_ID));

        $this->assertCount(1, $this->songs->findByOwner(SongOwnerId::fromString(self::OWNER)));
        $this->assertSame([], $this->songs->findByOwner(SongOwnerId::fromString(self::UNKNOWN)));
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
        $song->forgetOwner(new DateTimeImmutable());
        $this->songs->save($song);
        $this->em->clear();

        $saved = $this->songs->findById(SongId::fromString(self::SONG_ID));
        $this->assertInstanceOf(Song::class, $saved);
        $this->assertSame(2, $saved->getListenCount());
        $this->assertNull($saved->getOwnerId());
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
