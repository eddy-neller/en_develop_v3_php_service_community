<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Command;

use App\Application\Gallery\Port\GalleryImageStorageInterface;
use App\Application\Gallery\Port\GalleryImageValidatorInterface;
use App\Application\Gallery\UseCase\Command\ReplaceImageFile\ReplaceImageFileCommand;
use App\Application\Gallery\UseCase\Command\ReplaceImageFile\ReplaceImageFileCommandHandler;
use App\Application\Shared\Port\FileInterface;
use App\Domain\Gallery\Event\ImageFileReplacedEvent;
use App\Domain\Gallery\Exception\GalleryImageEditDeniedException;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class ReplaceImageFileTest extends TestCase
{
    use GalleryTestTrait;

    private FileInterface $file;

    protected function setUp(): void
    {
        $this->setUpGallery();
        $file = $this->createStub(FileInterface::class);
        $file->method('getSize')->willReturn(1024);
        $this->file = $file;
    }

    public function testTheOwnerReplacesTheFileAndTheOldOneIsRemovedAfterwards(): void
    {
        $this->storeImage();
        $storage = $this->createMock(GalleryImageStorageInterface::class);
        $storage->method('store')->willReturn('new.png');
        $storage->expects($this->once())->method('remove')->with('old.jpg');

        $item = $this->handler($storage)->handle(new ReplaceImageFileCommand(GalleryIds::IMAGE, GalleryIds::MODERATOR, false, $this->file));

        $this->assertSame('new.png', $item->imageName);
        $this->assertSame([640, 480, 1024], [$item->width, $item->height, $item->weight]);
        $this->assertSame(7, $item->viewCount);
        $this->assertSame([ImageFileReplacedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testTheAdministratorReplacesAnyFile(): void
    {
        $this->storeImage(null);
        $storage = $this->createStub(GalleryImageStorageInterface::class);
        $storage->method('store')->willReturn('new.png');

        $item = $this->handler($storage)->handle(new ReplaceImageFileCommand(GalleryIds::IMAGE, null, true, $this->file));

        $this->assertSame('new.png', $item->imageName);
    }

    public function testAnotherModeratorIsDeniedAndTheNewFileIsRemoved(): void
    {
        $this->storeImage();
        $storage = $this->createMock(GalleryImageStorageInterface::class);
        $storage->method('store')->willReturn('new.png');
        $storage->expects($this->once())->method('remove')->with('new.png');

        $this->expectException(GalleryImageEditDeniedException::class);

        $this->handler($storage)->handle(new ReplaceImageFileCommand(GalleryIds::IMAGE, GalleryIds::OTHER_MODERATOR, false, $this->file));
    }

    public function testAnUnknownImageRemovesTheNewFile(): void
    {
        $storage = $this->createMock(GalleryImageStorageInterface::class);
        $storage->method('store')->willReturn('new.png');
        $storage->expects($this->once())->method('remove')->with('new.png');

        $this->expectException(ImageNotFoundException::class);

        $this->handler($storage)->handle(new ReplaceImageFileCommand(GalleryIds::IMAGE, GalleryIds::MODERATOR, false, $this->file));
    }

    private function handler(GalleryImageStorageInterface $storage): ReplaceImageFileCommandHandler
    {
        $validator = $this->createStub(GalleryImageValidatorInterface::class);
        $validator->method('validate')->willReturn(['width' => 640, 'height' => 480]);

        return new ReplaceImageFileCommandHandler($this->images, $validator, $storage, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
