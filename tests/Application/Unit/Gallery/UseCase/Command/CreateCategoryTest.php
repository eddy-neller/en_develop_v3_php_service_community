<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Command;

use App\Application\Gallery\UseCase\Command\CreateCategory\CreateCategoryCommand;
use App\Application\Gallery\UseCase\Command\CreateCategory\CreateCategoryCommandHandler;
use App\Domain\Gallery\Event\CategoryCreatedEvent;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Exception\CategoryTitleAlreadyUsedException;
use App\Domain\Gallery\Exception\InvalidCategoryTitleException;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class CreateCategoryTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    public function testHandleCreatesASubcategoryPlacedInTheTree(): void
    {
        $item = $this->handler()->handle(new CreateCategoryCommand('Watercolour', 'Paintings made with water.', GalleryIds::PAINTING));

        $this->assertSame($this->categories->nextId, $item->id);
        $this->assertSame('watercolour', $item->slug);
        $this->assertSame('Paintings made with water.', $item->description);
        $this->assertSame(GalleryIds::PAINTING, $item->parentId);
        $this->assertSame(2, $item->level);
        $this->assertSame(0, $item->totalImageCount);
        $this->assertSame(['Art', 'Painting'], array_map(static fn ($ref): string => $ref->title, $item->ancestors));
        $this->assertArrayHasKey($item->id, $this->categories->categories);
        $this->assertSame([CategoryCreatedEvent::class], $this->eventBus->publishedClasses());
        $this->assertSame(['lockTree', 'findAll'], $this->categories->calls, 'the tree is locked before it is read');
    }

    public function testHandleCreatesARootCategory(): void
    {
        $item = $this->handler()->handle(new CreateCategoryCommand('Music'));

        $this->assertNull($item->parentId);
        $this->assertNull($item->description);
        $this->assertSame(0, $item->level);
        $this->assertSame([], $item->ancestors);
    }

    public function testHandleRefusesAnUnknownParent(): void
    {
        $this->expectException(CategoryNotFoundException::class);
        $this->expectExceptionMessage('The parent category does not exist.');

        $this->handler()->handle(new CreateCategoryCommand('Music', null, GalleryIds::UNKNOWN));
    }

    public function testHandleRefusesATakenTitle(): void
    {
        $this->expectException(CategoryTitleAlreadyUsedException::class);

        $this->handler()->handle(new CreateCategoryCommand('Nature'));
    }

    public function testHandleValidatesBeforeReadingAnything(): void
    {
        try {
            $this->handler()->handle(new CreateCategoryCommand('A'));
            $this->fail('A one-letter title must be refused.');
        } catch (InvalidCategoryTitleException) {
            $this->assertSame([], $this->categories->calls);
            $this->assertSame([], $this->eventBus->published);
        }
    }

    private function handler(): CreateCategoryCommandHandler
    {
        return new CreateCategoryCommandHandler($this->categories, $this->slugGenerator(), $this->clock(), $this->transactional(), $this->eventBus);
    }
}
