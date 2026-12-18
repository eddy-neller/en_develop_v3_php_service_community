<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Command;

use App\Application\Gallery\UseCase\Command\MoveImage\MoveImageCommand;
use App\Application\Gallery\UseCase\Command\MoveImage\MoveImageCommandHandler;
use App\Domain\Gallery\Event\ImageMovedEvent;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Exception\GalleryImageEditDeniedException;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class MoveImageTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    public function testTheOwnerMovesTheImage(): void
    {
        $this->storeImage();

        $item = $this->handler()->handle(new MoveImageCommand(GalleryIds::IMAGE, GalleryIds::MODERATOR, false, GalleryIds::NATURE));

        $this->assertSame(GalleryIds::NATURE, $item->categoryId);
        $this->assertSame([ImageMovedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAnotherModeratorIsDenied(): void
    {
        $this->storeImage();

        $this->expectException(GalleryImageEditDeniedException::class);

        $this->handler()->handle(new MoveImageCommand(GalleryIds::IMAGE, GalleryIds::OTHER_MODERATOR, false, GalleryIds::NATURE));
    }

    public function testAnUnknownCategoryIsRefused(): void
    {
        $this->storeImage();

        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new MoveImageCommand(GalleryIds::IMAGE, null, true, GalleryIds::UNKNOWN));
    }

    public function testAnUnknownImageIsRefused(): void
    {
        $this->expectException(ImageNotFoundException::class);

        $this->handler()->handle(new MoveImageCommand(GalleryIds::IMAGE, null, true, GalleryIds::NATURE));
    }

    private function handler(): MoveImageCommandHandler
    {
        return new MoveImageCommandHandler($this->images, $this->categories, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
