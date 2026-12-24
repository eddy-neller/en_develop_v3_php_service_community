<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Jukebox\Song;

use App\Application\Jukebox\ReadModel\SongList;
use App\Application\Jukebox\UseCase\Query\DisplayListSong\DisplayListSongQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Jukebox\State\Song\SongCollectionProvider;
use App\Tests\Presentation\Unit\State\Jukebox\JukeboxStateTestTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class SongCollectionProviderTest extends TestCase
{
    use JukeboxStateTestTrait;

    public function testProvidePassesTheFiltersAndTheTotals(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())->method('dispatch')
            ->with(new DisplayListSongQuery('2', '10', ['category.title' => 'ASC'], self::CATEGORY_ID, true, 'law'))
            ->willReturn(new SongList([$this->songItem()], 11, 2));
        $request = new Request();

        $resources = new SongCollectionProvider($queryBus, $this->presenter())->provide($this->operation(), [], [
            'filters' => ['page' => '2', 'itemsPerPage' => '10', 'order' => ['category.title' => 'asc'], 'category' => self::CATEGORY_ID, 'includeSubcategories' => 'true', 'q' => 'law'],
            'request' => $request,
        ]);

        $this->assertCount(1, $resources);
        $this->assertSame(11, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public function testProvideIgnoresMalformedFilters(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->exactly(2))->method('dispatch')
            ->with(new DisplayListSongQuery())
            ->willReturn(new SongList([], 0, 0));
        $provider = new SongCollectionProvider($queryBus, $this->presenter());

        $this->assertSame([], $provider->provide($this->operation(), [], ['filters' => ['category' => '', 'includeSubcategories' => 'maybe', 'q' => ['law']]]));
        $this->assertSame([], $provider->provide($this->operation(), [], ['filters' => 'not-an-array']));
    }
}
