<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Query;

use App\Application\Gallery\ReadModel\CategoryRef;
use App\Application\Gallery\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Gallery\UseCase\Query\DisplayCategory\DisplayCategoryQueryHandler;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayCategoryTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    /**
     * Le total d'une catégorie est la somme des compteurs stockés de toute sa branche : Art (1),
     * Painting (2) et Oil (4).
     */
    public function testHandleDescribesTheCategoryInItsTree(): void
    {
        $art = $this->handler()->handle(new DisplayCategoryQuery(GalleryIds::ART));

        $this->assertSame(0, $art->level);
        $this->assertSame(1, $art->imageCount);
        $this->assertSame(7, $art->totalImageCount);
        $this->assertSame([], $art->ancestors);
        $this->assertEquals([new CategoryRef(GalleryIds::PAINTING, 'Painting', 'painting')], $art->children);
    }

    public function testHandleGivesTheBreadcrumbFromTheRoot(): void
    {
        $oil = $this->handler()->handle(new DisplayCategoryQuery(GalleryIds::OIL));

        $this->assertSame(2, $oil->level);
        $this->assertSame(4, $oil->totalImageCount);
        $this->assertEquals(
            [new CategoryRef(GalleryIds::ART, 'Art', 'art'), new CategoryRef(GalleryIds::PAINTING, 'Painting', 'painting')],
            $oil->ancestors,
        );
        $this->assertSame([], $oil->children);
        $this->assertSame(GalleryIds::PAINTING, $oil->parentId);
    }

    public function testHandleRefusesAnUnknownCategory(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new DisplayCategoryQuery(GalleryIds::UNKNOWN));
    }

    public function testCacheMetadata(): void
    {
        $query = new DisplayCategoryQuery(GalleryIds::OIL);

        $this->assertSame('gallery-category-item-' . GalleryIds::OIL, $query->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['gallery'], $query->cacheTags());
    }

    private function handler(): DisplayCategoryQueryHandler
    {
        return new DisplayCategoryQueryHandler($this->categories);
    }
}
