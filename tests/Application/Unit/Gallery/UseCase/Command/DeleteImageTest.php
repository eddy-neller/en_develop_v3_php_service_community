<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Command;

use App\Application\Gallery\Port\GalleryImageStorageInterface;
use App\Application\Gallery\UseCase\Command\DeleteImage\DeleteImageCommand;
use App\Application\Gallery\UseCase\Command\DeleteImage\DeleteImageCommandHandler;
use App\Domain\Gallery\Event\ImageDeletedEvent;
use App\Domain\Gallery\Exception\GalleryImageEditDeniedException;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class DeleteImageTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    public function testTheOwnerDeletesTheImageAndItsFile(): void
    {
        $this->storeImage();
        $storage = $this->createMock(GalleryImageStorageInterface::class);
        $storage->expects($this->once())->method('remove')->with('old.jpg');

        $this->handler($storage)->handle(new DeleteImageCommand(GalleryIds::IMAGE, GalleryIds::MODERATOR, false));

        $this->assertSame([], $this->images->images);
        $this->assertSame([ImageDeletedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAnotherModeratorIsDeniedAndTheFileStays(): void
    {
        $this->storeImage();
        $storage = $this->createMock(GalleryImageStorageInterface::class);
        $storage->expects($this->never())->method('remove');

        $this->expectException(GalleryImageEditDeniedException::class);

        $this->handler($storage)->handle(new DeleteImageCommand(GalleryIds::IMAGE, GalleryIds::OTHER_MODERATOR, false));
    }

    public function testAnUnknownImageIsRefused(): void
    {
        $this->expectException(ImageNotFoundException::class);

        $this->handler($this->createStub(GalleryImageStorageInterface::class))->handle(new DeleteImageCommand(GalleryIds::IMAGE, null, true));
    }

    private function handler(GalleryImageStorageInterface $storage): DeleteImageCommandHandler
    {
        return new DeleteImageCommandHandler($this->images, $storage, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
