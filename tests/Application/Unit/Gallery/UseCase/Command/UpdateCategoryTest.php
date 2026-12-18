<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Command;

use App\Application\Gallery\UseCase\Command\UpdateCategory\UpdateCategoryCommand;
use App\Application\Gallery\UseCase\Command\UpdateCategory\UpdateCategoryCommandHandler;
use App\Domain\Gallery\Event\CategoryMovedEvent;
use App\Domain\Gallery\Event\CategoryRevisedEvent;
use App\Domain\Gallery\Exception\CategoryCycleException;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Exception\CategoryTitleAlreadyUsedException;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class UpdateCategoryTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    public function testHandleMovesABranchAndRecomputesItsPlace(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(GalleryIds::PAINTING, changeParent: true, parentId: GalleryIds::NATURE));

        $this->assertSame(GalleryIds::NATURE, $item->parentId);
        $this->assertSame(1, $item->level);
        $this->assertSame(6, $item->totalImageCount);
        $this->assertSame(['Nature'], array_map(static fn ($ref): string => $ref->title, $item->ancestors));
        $this->assertSame([CategoryMovedEvent::class], $this->eventBus->publishedClasses());
        $this->assertSame(['lockTree', 'findAll'], $this->categories->calls, 'the tree is locked before it is read');
    }

    public function testHandleMovesACategoryBackToTheRoot(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(GalleryIds::OIL, changeParent: true));

        $this->assertNull($item->parentId);
        $this->assertSame(0, $item->level);
    }

    public function testHandleRefusesAMoveUnderADescendant(): void
    {
        $this->expectException(CategoryCycleException::class);

        $this->handler()->handle(new UpdateCategoryCommand(GalleryIds::ART, changeParent: true, parentId: GalleryIds::OIL));
    }

    public function testHandleRefusesAnUnknownParent(): void
    {
        $this->expectException(CategoryNotFoundException::class);
        $this->expectExceptionMessage('The parent category does not exist.');

        $this->handler()->handle(new UpdateCategoryCommand(GalleryIds::OIL, changeParent: true, parentId: GalleryIds::UNKNOWN));
    }

    public function testHandleRetitlesAndDescribes(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(GalleryIds::OIL, 'Oil painting', true, 'Paintings made with oil.'));

        $this->assertSame('Oil painting', $item->title);
        $this->assertSame('oil-painting', $item->slug);
        $this->assertSame('Paintings made with oil.', $item->description);
        $this->assertSame(GalleryIds::PAINTING, $item->parentId, 'an absent parent does not move the category');
        $this->assertSame([CategoryRevisedEvent::class, CategoryRevisedEvent::class], $this->eventBus->publishedClasses());

        $item = $this->handler()->handle(new UpdateCategoryCommand(GalleryIds::OIL, changeDescription: true));

        $this->assertNull($item->description);
    }

    public function testHandleKeepsItsOwnTitle(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(GalleryIds::OIL, 'Oil'));

        $this->assertSame('Oil', $item->title);
        $this->assertSame([], $this->eventBus->published);
    }

    public function testHandleRefusesATitleTakenByAnotherCategory(): void
    {
        $this->expectException(CategoryTitleAlreadyUsedException::class);

        $this->handler()->handle(new UpdateCategoryCommand(GalleryIds::OIL, 'Nature'));
    }

    public function testHandleRefusesAnUnknownCategory(): void
    {
        $this->expectException(CategoryNotFoundException::class);
        $this->expectExceptionMessage('Gallery category not found.');

        $this->handler()->handle(new UpdateCategoryCommand(GalleryIds::UNKNOWN, 'Anything'));
    }

    private function handler(): UpdateCategoryCommandHandler
    {
        return new UpdateCategoryCommandHandler($this->categories, $this->slugGenerator(), $this->clock(), $this->transactional(), $this->eventBus);
    }
}
