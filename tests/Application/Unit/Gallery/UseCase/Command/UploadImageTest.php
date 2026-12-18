<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Command;

use App\Application\Gallery\Port\GalleryImageStorageInterface;
use App\Application\Gallery\Port\GalleryImageValidatorInterface;
use App\Application\Gallery\UseCase\Command\UploadImage\UploadImageCommand;
use App\Application\Gallery\UseCase\Command\UploadImage\UploadImageCommandHandler;
use App\Application\Shared\Port\FileInterface;
use App\Domain\Gallery\Event\ImageUploadedEvent;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Exception\InvalidGalleryImageException;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use LogicException;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class UploadImageTest extends TestCase
{
    use GalleryTestTrait;

    private GalleryImageValidatorInterface&Stub $validator;

    private FileInterface&Stub $file;

    protected function setUp(): void
    {
        $this->setUpGallery();
        $this->validator = $this->createStub(GalleryImageValidatorInterface::class);
        $this->validator->method('validate')->willReturn(['width' => 2560, 'height' => 1920]);
        $this->file = $this->createStub(FileInterface::class);
        $this->file->method('getSize')->willReturn(4194304);
    }

    public function testHandleStoresTheFileAndRecordsTheImage(): void
    {
        $storage = $this->createMock(GalleryImageStorageInterface::class);
        $storage->expects($this->once())->method('store')->with($this->file)->willReturn('new.jpg');
        $storage->expects($this->never())->method('remove');

        $item = $this->handler($storage)->handle(new UploadImageCommand(GalleryIds::MODERATOR, GalleryIds::OIL, $this->file));

        $this->assertSame($this->images->nextId, $item->id);
        $this->assertSame(GalleryIds::OIL, $item->categoryId);
        $this->assertSame(GalleryIds::MODERATOR, $item->ownerId);
        $this->assertSame('new.jpg', $item->imageName);
        $this->assertSame([2560, 1920, 4194304, 0], [$item->width, $item->height, $item->weight, $item->viewCount]);
        $this->assertArrayHasKey($item->id, $this->images->images);
        $this->assertSame([ImageUploadedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testHandleRemovesTheStoredFileWhenTheCategoryIsUnknown(): void
    {
        $storage = $this->createMock(GalleryImageStorageInterface::class);
        $storage->method('store')->willReturn('new.jpg');
        $storage->expects($this->once())->method('remove')->with('new.jpg');

        $this->expectException(CategoryNotFoundException::class);
        $this->expectExceptionMessage('The category does not exist.');

        $this->handler($storage)->handle(new UploadImageCommand(GalleryIds::MODERATOR, GalleryIds::UNKNOWN, $this->file));
    }

    public function testHandleRejectsAnInvalidFileBeforeStoringIt(): void
    {
        $this->validator = $this->createStub(GalleryImageValidatorInterface::class);
        $this->validator->method('validate')->willThrowException(InvalidGalleryImageException::missing());
        $storage = $this->createMock(GalleryImageStorageInterface::class);
        $storage->expects($this->never())->method('store');

        $this->expectException(InvalidGalleryImageException::class);

        $this->handler($storage)->handle(new UploadImageCommand(GalleryIds::MODERATOR, GalleryIds::OIL, $this->file));
    }

    public function testHandleNeedsAnOwner(): void
    {
        $storage = $this->createMock(GalleryImageStorageInterface::class);
        $storage->expects($this->never())->method('store');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('An image needs an owner.');

        $this->handler($storage)->handle(new UploadImageCommand(null, GalleryIds::OIL, $this->file));
    }

    private function handler(GalleryImageStorageInterface $storage): UploadImageCommandHandler
    {
        return new UploadImageCommandHandler(
            $this->images,
            $this->categories,
            $this->validator,
            $storage,
            $this->clock(),
            $this->transactional(),
            $this->eventBus,
        );
    }
}
