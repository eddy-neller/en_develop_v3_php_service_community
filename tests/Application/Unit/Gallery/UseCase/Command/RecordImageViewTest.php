<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Command;

use App\Application\Gallery\UseCase\Command\RecordImageView\RecordImageViewCommand;
use App\Application\Gallery\UseCase\Command\RecordImageView\RecordImageViewCommandHandler;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class RecordImageViewTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    public function testAViewOfAKnownImageIsRecordedWithoutAnyEvent(): void
    {
        $this->storeImage();

        new RecordImageViewCommandHandler($this->images)->handle(new RecordImageViewCommand(GalleryIds::IMAGE));

        $this->assertSame([], $this->eventBus->published);
    }

    public function testAViewOfAnUnknownImageIsRefused(): void
    {
        $this->expectException(ImageNotFoundException::class);

        new RecordImageViewCommandHandler($this->images)->handle(new RecordImageViewCommand(GalleryIds::IMAGE));
    }
}
