<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Command;

use App\Application\Jukebox\UseCase\Command\DeleteCategory\DeleteCategoryCommand;
use App\Application\Jukebox\UseCase\Command\DeleteCategory\DeleteCategoryCommandHandler;
use App\Domain\Jukebox\Event\CategoryDeletedEvent;
use App\Domain\Jukebox\Exception\CategoryNotEmptyException;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DeleteCategoryTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    public function testHandleDeletesAnEmptyCategory(): void
    {
        $this->handler()->handle(new DeleteCategoryCommand(JukeboxIds::JAZZ));

        $this->assertArrayNotHasKey(JukeboxIds::JAZZ, $this->categories->categories);
        $this->assertSame([CategoryDeletedEvent::class], $this->eventBus->publishedClasses());
        $this->assertSame('lockTree', $this->categories->calls[0], 'the tree is locked before it is read');
    }

    public function testHandleRefusesACategoryWithSubcategories(): void
    {
        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('A category with subcategories cannot be deleted.');

        $this->handler()->handle(new DeleteCategoryCommand(JukeboxIds::METAL));
    }

    public function testHandleRefusesACategoryWithSongs(): void
    {
        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('A category with songs cannot be deleted.');

        $this->handler()->handle(new DeleteCategoryCommand(JukeboxIds::HEAVY));
    }

    public function testHandleRefusesAnUnknownCategory(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new DeleteCategoryCommand(JukeboxIds::UNKNOWN));
    }

    private function handler(): DeleteCategoryCommandHandler
    {
        return new DeleteCategoryCommandHandler($this->categories, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
