<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Jukebox\Song;

use App\Application\Jukebox\UseCase\Query\DisplayCategorySongs\DisplayCategorySongsQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Jukebox\State\Song\CategorySongsProvider;
use App\Tests\Presentation\Unit\State\Jukebox\JukeboxStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategorySongsProviderTest extends TestCase
{
    use JukeboxStateTestTrait;

    public function testProvideListsTheSongsOfTheCategory(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())->method('dispatch')
            ->with(new DisplayCategorySongsQuery(self::CATEGORY_ID))
            ->willReturn([$this->songItem()]);

        $resources = new CategorySongsProvider($queryBus, $this->presenter())->provide($this->operation(), ['id' => self::CATEGORY_ID]);

        $this->assertCount(1, $resources);
        $this->assertSame(self::SONG_ID, $resources[0]->id);
        $this->assertSame('/uploads/audio/community/jukebox/abc.mp3', $resources[0]->songUrl);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProvideRefusesAnInvalidId(array $uriVariables): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->never())->method('dispatch');

        $this->assertInvalidInput(fn () => new CategorySongsProvider($queryBus, $this->presenter())->provide($this->operation(), $uriVariables));
    }
}
