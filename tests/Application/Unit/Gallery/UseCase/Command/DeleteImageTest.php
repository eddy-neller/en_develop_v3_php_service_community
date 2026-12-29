<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Command;

use App\Application\Gallery\Port\GalleryImageStorageInterface;
use App\Application\Gallery\UseCase\Command\DeleteImage\DeleteImageCommand;
use App\Application\Gallery\UseCase\Command\DeleteImage\DeleteImageCommandHandler;
use App\Domain\Gallery\Event\ImageDeletedEvent;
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

    public function testHandleDeletesTheImageAndItsFile(): void
    {
        $this->storeImage();
        $storage = $this->createMock(GalleryImageStorageInterface::class);
        $storage->expects($this->once())->method('remove')->with('old.jpg');

        $this->handler($storage)->handle(new DeleteImageCommand(GalleryIds::IMAGE));

        $this->assertSame([], $this->images->images);
        $this->assertSame([ImageDeletedEvent::class], $this->eventBus->publishedClasses());
        $this->assertSame([GalleryIds::IMAGE], $this->images->readForUpdate, "L'image est relue verrouillée : un envoi simultané laisserait un fichier orphelin.");
    }

    public function testAnUnknownImageIsRefused(): void
    {
        $this->expectException(ImageNotFoundException::class);

        $this->handler($this->createStub(GalleryImageStorageInterface::class))->handle(new DeleteImageCommand(GalleryIds::IMAGE));
    }

    private function handler(GalleryImageStorageInterface $storage): DeleteImageCommandHandler
    {
        return new DeleteImageCommandHandler($this->images, $storage, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
