<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery\Image;

use App\Application\Gallery\ReadModel\ImageList;
use App\Application\Gallery\UseCase\Query\DisplayListImage\DisplayListImageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Gallery\State\Image\ImageCollectionProvider;
use App\Tests\Presentation\Unit\State\Gallery\GalleryStateTestTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ImageCollectionProviderTest extends TestCase
{
    use GalleryStateTestTrait;

    public function testProvidePassesTheFiltersAndTheTotals(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())->method('dispatch')
            ->with(new DisplayListImageQuery('2', '10', ['category.title' => 'ASC'], self::CATEGORY_ID, true))
            ->willReturn(new ImageList([$this->imageItem()], 11, 2));
        $request = new Request();

        $resources = new ImageCollectionProvider($queryBus, $this->presenter())->provide($this->operation(), [], [
            'filters' => ['page' => '2', 'itemsPerPage' => '10', 'order' => ['category.title' => 'asc'], 'category' => self::CATEGORY_ID, 'includeSubcategories' => 'true'],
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
            ->with(new DisplayListImageQuery())
            ->willReturn(new ImageList([], 0, 0));
        $provider = new ImageCollectionProvider($queryBus, $this->presenter());

        $this->assertSame([], $provider->provide($this->operation(), [], ['filters' => ['category' => '', 'includeSubcategories' => 'maybe']]));
        $this->assertSame([], $provider->provide($this->operation(), [], ['filters' => 'not-an-array']));
    }
}
