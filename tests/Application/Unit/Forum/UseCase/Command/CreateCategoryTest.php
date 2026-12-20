<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\CreateCategory\CreateCategoryCommand;
use App\Application\Forum\UseCase\Command\CreateCategory\CreateCategoryCommandHandler;
use App\Domain\Forum\Event\CategoryCreatedEvent;
use App\Domain\Forum\Exception\CategoryDepthException;
use App\Domain\Forum\Exception\CategoryNameAlreadyUsedException;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Exception\InvalidCategoryPositionException;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class CreateCategoryTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testARootTakesTheLastPlaceByDefault(): void
    {
        $item = $this->handler()->handle(new CreateCategoryCommand('  Announcements ', 'Read me first.'));

        $this->assertSame($this->categories->nextId, $item->id);
        $this->assertNull($item->parentId);
        $this->assertSame('Announcements', $item->name);
        $this->assertSame('announcements', $item->slug);
        $this->assertSame('Read me first.', $item->description);
        $this->assertSame(3, $item->position);
        $this->assertSame(0, $item->totalTopicCount);
        $this->assertNull($item->lastPost);
        $this->assertSame([], $item->children);
        $this->assertSame(1, $this->categories->layoutLocks);
        $this->assertSame([CategoryCreatedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testASubcategoryTakesTheRequestedRankWithinTheSiblings(): void
    {
        $item = $this->handler()->handle(new CreateCategoryCommand('Retro', parentId: ForumIds::GAMES, position: 1));

        $this->assertSame(ForumIds::GAMES, $item->parentId);
        $this->assertSame(1, $item->position);
    }

    public function testARankBeyondTheSiblingsBecomesTheLastPlace(): void
    {
        $item = $this->handler()->handle(new CreateCategoryCommand('Retro', parentId: ForumIds::GAMES, position: 9));

        $this->assertSame(3, $item->position);
    }

    public function testAnUnknownParentIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);
        $this->expectExceptionMessage('The parent forum category does not exist.');

        $this->handler()->handle(new CreateCategoryCommand('Retro', parentId: ForumIds::UNKNOWN));
    }

    public function testASubcategoryCannotHoldSubcategories(): void
    {
        $this->expectException(CategoryDepthException::class);

        $this->handler()->handle(new CreateCategoryCommand('Retro', parentId: ForumIds::PC));
    }

    public function testASiblingNameIsRefusedButNotAnotherFamilysOne(): void
    {
        $this->handler()->handle(new CreateCategoryCommand('PC', parentId: ForumIds::MISC));

        $this->expectException(CategoryNameAlreadyUsedException::class);

        $this->categories->nextId = ForumIds::UNKNOWN;
        $this->handler()->handle(new CreateCategoryCommand('PC', parentId: ForumIds::GAMES));
    }

    public function testAZeroRankIsRefusedBeforeAnyLookup(): void
    {
        try {
            $this->handler()->handle(new CreateCategoryCommand('Retro', position: 0));
            $this->fail('A zero rank must be refused.');
        } catch (InvalidCategoryPositionException) {
            $this->assertSame(0, $this->categories->layoutLocks);
            $this->assertNull($this->categories->findById(CategoryId::fromString($this->categories->nextId)));
        }
    }

    private function handler(): CreateCategoryCommandHandler
    {
        return new CreateCategoryCommandHandler(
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
