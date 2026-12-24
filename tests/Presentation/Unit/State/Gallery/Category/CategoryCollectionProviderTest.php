<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery\Category;

use App\Application\Gallery\ReadModel\CategoryList;
use App\Application\Gallery\UseCase\Query\DisplayListCategory\DisplayListCategoryQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Gallery\State\Category\CategoryCollectionProvider;
use App\Tests\Presentation\Unit\State\Gallery\GalleryStateTestTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class CategoryCollectionProviderTest extends TestCase
{
    use GalleryStateTestTrait;

    public function testProvidePassesTheFiltersAndTheTotals(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())->method('dispatch')
            ->with(new DisplayListCategoryQuery('2', '10', ['nbImageTotal' => 'DESC'], 0, self::PARENT_ID, 'art'))
            ->willReturn(new CategoryList([$this->categoryItem()], 11, 2));
        $request = new Request();

        $resources = new CategoryCollectionProvider($queryBus, $this->presenter())->provide($this->operation(), [], [
            'filters' => ['page' => '2', 'itemsPerPage' => '10', 'order' => ['nbImageTotal' => 'desc', 'unknown' => 'asc'], 'level' => '0', 'parent' => self::PARENT_ID, 'q' => 'art'],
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
            ->with(new DisplayListCategoryQuery())
            ->willReturn(new CategoryList([], 0, 0));
        $provider = new CategoryCollectionProvider($queryBus, $this->presenter());

        $this->assertSame([], $provider->provide($this->operation(), [], ['filters' => ['level' => '-1', 'parent' => '', 'q' => ['art']]]));
        $this->assertSame([], $provider->provide($this->operation(), [], ['filters' => 'not-an-array']));
    }
}
