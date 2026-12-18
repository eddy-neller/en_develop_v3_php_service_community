<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Command;

use App\Application\Jukebox\UseCase\Command\CreateCategory\CreateCategoryCommand;
use App\Application\Jukebox\UseCase\Command\CreateCategory\CreateCategoryCommandHandler;
use App\Domain\Jukebox\Event\CategoryCreatedEvent;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Exception\CategoryTitleAlreadyUsedException;
use App\Domain\Jukebox\Exception\InvalidCategoryTitleException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class CreateCategoryTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    public function testHandleCreatesASubcategoryPlacedInTheTree(): void
    {
        $item = $this->handler()->handle(new CreateCategoryCommand('Watercolour', 'Paintings made with water.', JukeboxIds::METAL));

        $this->assertSame($this->categories->nextId, $item->id);
        $this->assertSame('watercolour', $item->slug);
        $this->assertSame('Paintings made with water.', $item->description);
        $this->assertSame(JukeboxIds::METAL, $item->parentId);
        $this->assertSame(2, $item->level);
        $this->assertSame(0, $item->totalSongCount);
        $this->assertSame(['Rock', 'Metal'], array_map(static fn ($ref): string => $ref->title, $item->ancestors));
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

        $this->handler()->handle(new CreateCategoryCommand('Music', null, JukeboxIds::UNKNOWN));
    }

    public function testHandleRefusesATakenTitle(): void
    {
        $this->expectException(CategoryTitleAlreadyUsedException::class);

        $this->handler()->handle(new CreateCategoryCommand('Jazz'));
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
