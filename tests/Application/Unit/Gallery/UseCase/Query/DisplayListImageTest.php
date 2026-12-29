<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Query;

use App\Application\Gallery\UseCase\Query\DisplayListImage\DisplayListImageQuery;
use App\Application\Gallery\UseCase\Query\DisplayListImage\DisplayListImageQueryHandler;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListImageTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    public function testHandleListsTheNewestFirstByDefault(): void
    {
        $this->storeImage();

        $list = $this->handler()->handle(new DisplayListImageQuery());

        $this->assertSame(1, $list->totalItems);
        $this->assertSame(GalleryIds::IMAGE, $list->items[0]->id);
        $this->assertSame(
            ['category' => null, 'includeSubcategories' => false, 'orderBy' => ['createdAt' => 'DESC'], 'page' => 1, 'itemsPerPage' => 30],
            $this->images->lastListArguments,
        );
    }

    public function testHandlePassesTheBranchFilterAndThePage(): void
    {
        $this->handler()->handle(new DisplayListImageQuery('2', '10', ['nbView' => 'DESC'], GalleryIds::ART, true));

        $this->assertSame(
            ['category' => GalleryIds::ART, 'includeSubcategories' => true, 'orderBy' => ['nbView' => 'DESC'], 'page' => 2, 'itemsPerPage' => 10],
            $this->images->lastListArguments,
        );
    }

    public function testCacheKeyDependsOnTheFiltersAndTheOrderOfSortFields(): void
    {
        $first = new DisplayListImageQuery(orderBy: ['nbView' => 'DESC', 'createdAt' => 'ASC'], categoryId: GalleryIds::ART);
        $second = new DisplayListImageQuery(orderBy: ['createdAt' => 'ASC', 'nbView' => 'DESC'], categoryId: GalleryIds::ART);

        $this->assertNotSame($first->cacheKey(), $second->cacheKey());
        $this->assertNotSame(
            new DisplayListImageQuery(categoryId: GalleryIds::ART)->cacheKey(),
            new DisplayListImageQuery(categoryId: GalleryIds::ART, includeSubcategories: true)->cacheKey(),
        );
        $this->assertStringStartsWith('gallery-image-list-', $first->cacheKey());
        $this->assertSame(3600, $first->cacheTtl());
        $this->assertSame(['gallery-images'], $first->cacheTags());
    }

    private function handler(): DisplayListImageQueryHandler
    {
        return new DisplayListImageQueryHandler($this->images);
    }
}
