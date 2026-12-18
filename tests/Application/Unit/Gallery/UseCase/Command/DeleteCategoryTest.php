<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Command;

use App\Application\Gallery\UseCase\Command\DeleteCategory\DeleteCategoryCommand;
use App\Application\Gallery\UseCase\Command\DeleteCategory\DeleteCategoryCommandHandler;
use App\Domain\Gallery\Event\CategoryDeletedEvent;
use App\Domain\Gallery\Exception\CategoryNotEmptyException;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class DeleteCategoryTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    public function testHandleDeletesAnEmptyCategory(): void
    {
        $this->handler()->handle(new DeleteCategoryCommand(GalleryIds::NATURE));

        $this->assertArrayNotHasKey(GalleryIds::NATURE, $this->categories->categories);
        $this->assertSame([CategoryDeletedEvent::class], $this->eventBus->publishedClasses());
        $this->assertSame('lockTree', $this->categories->calls[0], 'the tree is locked before it is read');
    }

    public function testHandleRefusesACategoryWithSubcategories(): void
    {
        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('A category with subcategories cannot be deleted.');

        $this->handler()->handle(new DeleteCategoryCommand(GalleryIds::PAINTING));
    }

    public function testHandleRefusesACategoryWithImages(): void
    {
        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('A category with images cannot be deleted.');

        $this->handler()->handle(new DeleteCategoryCommand(GalleryIds::OIL));
    }

    public function testHandleRefusesAnUnknownCategory(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new DeleteCategoryCommand(GalleryIds::UNKNOWN));
    }

    private function handler(): DeleteCategoryCommandHandler
    {
        return new DeleteCategoryCommandHandler($this->categories, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
