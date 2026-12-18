<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Command;

use App\Application\Gallery\UseCase\Command\ForgetGalleryImageOwner\ForgetGalleryImageOwnerCommand;
use App\Application\Gallery\UseCase\Command\ForgetGalleryImageOwner\ForgetGalleryImageOwnerCommandHandler;
use App\Domain\Gallery\Event\ImageOwnerForgottenEvent;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class ForgetGalleryImageOwnerTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    public function testTheImagesStayWithoutOwnerAndAReplayChangesNothing(): void
    {
        $image = $this->storeImage();
        $handler = new ForgetGalleryImageOwnerCommandHandler($this->images, $this->clock(), $this->transactional(), $this->eventBus);

        $handler->handle(new ForgetGalleryImageOwnerCommand(GalleryIds::MODERATOR));
        $handler->handle(new ForgetGalleryImageOwnerCommand(GalleryIds::MODERATOR));

        $this->assertNull($image->getOwnerId());
        $this->assertArrayHasKey(GalleryIds::IMAGE, $this->images->images);
        $this->assertSame([ImageOwnerForgottenEvent::class], $this->eventBus->publishedClasses());
    }
}
