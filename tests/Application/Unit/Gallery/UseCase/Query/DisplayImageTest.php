<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Query;

use App\Application\Gallery\UseCase\Query\DisplayImage\DisplayImageQuery;
use App\Application\Gallery\UseCase\Query\DisplayImage\DisplayImageQueryHandler;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayImageTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    public function testHandleDescribesTheImage(): void
    {
        $this->storeImage();

        $item = new DisplayImageQueryHandler($this->images)->handle(new DisplayImageQuery(GalleryIds::IMAGE));

        $this->assertSame(GalleryIds::IMAGE, $item->id);
        $this->assertSame('old.jpg', $item->imageName);
        $this->assertSame(7, $item->viewCount);
    }

    public function testHandleRefusesAnUnknownImage(): void
    {
        $this->expectException(ImageNotFoundException::class);

        new DisplayImageQueryHandler($this->images)->handle(new DisplayImageQuery(GalleryIds::IMAGE));
    }

    public function testCacheMetadata(): void
    {
        $query = new DisplayImageQuery(GalleryIds::IMAGE);

        $this->assertSame('gallery-image-item-' . GalleryIds::IMAGE, $query->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['gallery-images'], $query->cacheTags());
    }
}
