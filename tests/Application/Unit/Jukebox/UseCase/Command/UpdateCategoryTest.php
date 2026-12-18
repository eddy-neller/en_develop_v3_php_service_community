<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Command;

use App\Application\Jukebox\UseCase\Command\UpdateCategory\UpdateCategoryCommand;
use App\Application\Jukebox\UseCase\Command\UpdateCategory\UpdateCategoryCommandHandler;
use App\Domain\Jukebox\Event\CategoryMovedEvent;
use App\Domain\Jukebox\Event\CategoryRevisedEvent;
use App\Domain\Jukebox\Exception\CategoryCycleException;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Exception\CategoryTitleAlreadyUsedException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class UpdateCategoryTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    public function testHandleMovesABranchAndRecomputesItsPlace(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(JukeboxIds::METAL, changeParent: true, parentId: JukeboxIds::JAZZ));

        $this->assertSame(JukeboxIds::JAZZ, $item->parentId);
        $this->assertSame(1, $item->level);
        $this->assertSame(6, $item->totalSongCount);
        $this->assertSame(['Jazz'], array_map(static fn ($ref): string => $ref->title, $item->ancestors));
        $this->assertSame([CategoryMovedEvent::class], $this->eventBus->publishedClasses());
        $this->assertSame(['lockTree', 'findAll'], $this->categories->calls, 'the tree is locked before it is read');
    }

    public function testHandleMovesACategoryBackToTheRoot(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(JukeboxIds::HEAVY, changeParent: true));

        $this->assertNull($item->parentId);
        $this->assertSame(0, $item->level);
    }

    public function testHandleRefusesAMoveUnderADescendant(): void
    {
        $this->expectException(CategoryCycleException::class);

        $this->handler()->handle(new UpdateCategoryCommand(JukeboxIds::ROCK, changeParent: true, parentId: JukeboxIds::HEAVY));
    }

    public function testHandleRefusesAnUnknownParent(): void
    {
        $this->expectException(CategoryNotFoundException::class);
        $this->expectExceptionMessage('The parent category does not exist.');

        $this->handler()->handle(new UpdateCategoryCommand(JukeboxIds::HEAVY, changeParent: true, parentId: JukeboxIds::UNKNOWN));
    }

    public function testHandleRetitlesAndDescribes(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(JukeboxIds::HEAVY, 'Oil painting', true, 'Paintings made with oil.'));

        $this->assertSame('Oil painting', $item->title);
        $this->assertSame('oil-painting', $item->slug);
        $this->assertSame('Paintings made with oil.', $item->description);
        $this->assertSame(JukeboxIds::METAL, $item->parentId, 'an absent parent does not move the category');
        $this->assertSame([CategoryRevisedEvent::class, CategoryRevisedEvent::class], $this->eventBus->publishedClasses());

        $item = $this->handler()->handle(new UpdateCategoryCommand(JukeboxIds::HEAVY, changeDescription: true));

        $this->assertNull($item->description);
    }

    public function testHandleKeepsItsOwnTitle(): void
    {
        $item = $this->handler()->handle(new UpdateCategoryCommand(JukeboxIds::HEAVY, 'Heavy'));

        $this->assertSame('Heavy', $item->title);
        $this->assertSame([], $this->eventBus->published);
    }

    public function testHandleRefusesATitleTakenByAnotherCategory(): void
    {
        $this->expectException(CategoryTitleAlreadyUsedException::class);

        $this->handler()->handle(new UpdateCategoryCommand(JukeboxIds::HEAVY, 'Jazz'));
    }

    public function testHandleRefusesAnUnknownCategory(): void
    {
        $this->expectException(CategoryNotFoundException::class);
        $this->expectExceptionMessage('Jukebox category not found.');

        $this->handler()->handle(new UpdateCategoryCommand(JukeboxIds::UNKNOWN, 'Anything'));
    }

    private function handler(): UpdateCategoryCommandHandler
    {
        return new UpdateCategoryCommandHandler($this->categories, $this->slugGenerator(), $this->clock(), $this->transactional(), $this->eventBus);
    }
}
