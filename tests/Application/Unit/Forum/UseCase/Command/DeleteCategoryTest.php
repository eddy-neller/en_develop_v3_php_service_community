<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\DeleteCategory\DeleteCategoryCommand;
use App\Application\Forum\UseCase\Command\DeleteCategory\DeleteCategoryCommandHandler;
use App\Domain\Forum\Event\CategoryDeletedEvent;
use App\Domain\Forum\Exception\CategoryNotEmptyException;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class DeleteCategoryTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testAnEmptyCategoryIsDeleted(): void
    {
        $this->handler()->handle(new DeleteCategoryCommand(ForumIds::PC));

        $this->assertNull($this->categories->findById(CategoryId::fromString(ForumIds::PC)));
        $this->assertSame(1, $this->categories->layoutLocks);
        $this->assertSame([CategoryDeletedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testARootWithSubcategoriesStays(): void
    {
        $this->expectException(CategoryNotEmptyException::class);

        $this->handler()->handle(new DeleteCategoryCommand(ForumIds::GAMES));
    }

    public function testACategoryWithTopicsStays(): void
    {
        $this->storeCategory(ForumIds::MISC, 'Misc', null, 2, topicCount: 1);

        $this->expectException(CategoryNotEmptyException::class);

        $this->handler()->handle(new DeleteCategoryCommand(ForumIds::MISC));
    }

    public function testAnUnknownCategoryIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new DeleteCategoryCommand(ForumIds::UNKNOWN));
    }

    private function handler(): DeleteCategoryCommandHandler
    {
        return new DeleteCategoryCommandHandler($this->categories, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
