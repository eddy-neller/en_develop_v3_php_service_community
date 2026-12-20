<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\UpdateCategory\UpdateCategoryCommand;
use App\Application\Forum\UseCase\Command\UpdateCategory\UpdateCategoryCommandHandler;
use App\Domain\Forum\Event\CategoryMovedEvent;
use App\Domain\Forum\Event\CategoryRepositionedEvent;
use App\Domain\Forum\Event\CategoryRevisedEvent;
use App\Domain\Forum\Exception\CategoryDepthException;
use App\Domain\Forum\Exception\CategoryNameAlreadyUsedException;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class UpdateCategoryTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testRenamingAndDescribing(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(ForumIds::PC, name: 'Computers', changeDescription: true, description: 'Desktops and laptops.'));

        $this->assertSame('Computers', $item->name);
        $this->assertSame('computers', $item->slug);
        $this->assertSame('Desktops and laptops.', $item->description);
        $this->assertSame(ForumIds::GAMES, $item->parentId, 'the parent stays when it is not part of the PATCH');
        $this->assertSame([CategoryRevisedEvent::class, CategoryRevisedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testRemovingTheDescription(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(ForumIds::PC, changeDescription: true));

        $this->assertNull($item->description);
    }

    public function testMovingUnderAnotherRootTakesTheLastPlaceByDefault(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(ForumIds::PC, changeParent: true, parentId: ForumIds::MISC));

        $this->assertSame(ForumIds::MISC, $item->parentId);
        $this->assertSame(1, $item->position);
        $this->assertSame([CategoryMovedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testMovingUpToTheRootAtARequestedRank(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(ForumIds::PC, changeParent: true, position: 1));

        $this->assertNull($item->parentId);
        $this->assertSame(1, $item->position);
    }

    public function testRepositioningWithinTheSiblingsIsBroughtBackIntoThem(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(ForumIds::PC, position: 9));

        $this->assertSame(2, $item->position);
        $this->assertSame([CategoryRepositionedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testNamingTheCurrentParentAgainOnlyRepositions(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(ForumIds::CONSOLES, changeParent: true, parentId: ForumIds::GAMES, position: 1));

        $this->assertSame(ForumIds::GAMES, $item->parentId);
        $this->assertSame(1, $item->position);
        $this->assertSame([CategoryRepositionedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAnUnknownCategoryIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new UpdateCategoryCommand(ForumIds::UNKNOWN, name: 'Computers'));
    }

    public function testAnUnknownParentIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);
        $this->expectExceptionMessage('The parent forum category does not exist.');

        $this->handler()->handle(new UpdateCategoryCommand(ForumIds::MISC, changeParent: true, parentId: ForumIds::UNKNOWN));
    }

    public function testARootWithSubcategoriesCannotGoUnderAnother(): void
    {
        $this->expectException(CategoryDepthException::class);

        $this->handler()->handle(new UpdateCategoryCommand(ForumIds::GAMES, changeParent: true, parentId: ForumIds::MISC));
    }

    public function testASiblingNameIsRefused(): void
    {
        $this->expectException(CategoryNameAlreadyUsedException::class);

        $this->handler()->handle(new UpdateCategoryCommand(ForumIds::PC, name: 'Consoles'));
    }

    /**
     * Le nom reste, mais la fratrie change : il se vérifie dans celle d'arrivée.
     */
    public function testMovingNextToASiblingWithTheSameNameIsRefused(): void
    {
        $this->storeCategory(ForumIds::UNKNOWN, 'PC', ForumIds::MISC, 1);

        $this->expectException(CategoryNameAlreadyUsedException::class);

        $this->handler()->handle(new UpdateCategoryCommand(ForumIds::PC, changeParent: true, parentId: ForumIds::MISC));
    }

    private function handler(): UpdateCategoryCommandHandler
    {
        return new UpdateCategoryCommandHandler(
            $this->categories,
            $this->activity,
            $this->authors,
            $this->slugGenerator(),
            $this->clock(),
            $this->transactional(),
            $this->eventBus,
        );
    }
}
