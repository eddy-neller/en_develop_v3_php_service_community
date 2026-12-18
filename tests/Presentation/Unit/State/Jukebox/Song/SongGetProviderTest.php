<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Jukebox\Song;

use App\Application\Jukebox\ReadModel\SongItem;
use App\Application\Jukebox\UseCase\Query\DisplaySong\DisplaySongQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Jukebox\State\Song\SongGetProvider;
use App\Tests\Presentation\Unit\State\Jukebox\JukeboxStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SongGetProviderTest extends TestCase
{
    use JukeboxStateTestTrait;

    public function testProvideDescribesTheSongAndShowsTheAuthorToTheAdministratorOnly(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->exactly(2))->method('dispatch')
            ->with(new DisplaySongQuery(self::SONG_ID))
            ->willReturn($this->songItem());

        $visitor = new SongGetProvider($queryBus, $this->presenter())->provide($this->operation(), ['id' => self::SONG_ID]);
        $admin = new SongGetProvider($queryBus, $this->presenter($this->reader(self::USER_ID, true)))->provide($this->operation(), ['id' => self::SONG_ID]);

        $this->assertSame('/uploads/audio/community/jukebox/abc.mp3', $visitor->songUrl);
        $this->assertSame('TM Network - Get Wild', $visitor->title);
        // 238,837 s : les secondes sont tronquées, comme dans l'ancienne API.
        $this->assertSame(['03:58', 238837, 3821446, 7], [$visitor->duration, $visitor->msDuration, $visitor->weight, $visitor->nbListen]);
        $this->assertNull($visitor->userAccountId);
        $this->assertSame(self::USER_ID, $admin->userAccountId);
    }

    /**
     * Les minutes ne s'arrêtent pas à 59 : un morceau d'une heure et cinq secondes dure « 60:05 ».
     */
    public function testProvideFormatsADurationOfAnHourOrMore(): void
    {
        $song = $this->songItem();
        $long = new SongItem($song->id, $song->categoryId, $song->ownerId, $song->title, $song->fileName, 3605999, $song->weight, $song->listenCount, $song->createdAt, $song->updatedAt);
        $queryBus = $this->createStub(QueryBusInterface::class);
        $queryBus->method('dispatch')->willReturn($long);

        $this->assertSame('60:05', new SongGetProvider($queryBus, $this->presenter())->provide($this->operation(), ['id' => self::SONG_ID])->duration);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProvideRefusesAnInvalidId(array $uriVariables): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new SongGetProvider($queryBus, $this->presenter())->provide($this->operation(), $uriVariables));
    }
}
