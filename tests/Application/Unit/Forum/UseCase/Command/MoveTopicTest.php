<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\MoveTopic\MoveTopicCommand;
use App\Application\Forum\UseCase\Command\MoveTopic\MoveTopicCommandHandler;
use App\Domain\Forum\Event\TopicMovedEvent;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class MoveTopicTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testATopicMovesToAnotherCategory(): void
    {
        $this->storeTopic();
        $this->activity->topics[ForumIds::TOPIC] = $this->lastPost(ForumIds::REPLY, ForumIds::TOPIC, ForumIds::OTHER_MEMBER, '2026-01-03 10:00:00');

        $item = $this->handler()->handle(new MoveTopicCommand(ForumIds::TOPIC, ForumIds::MISC));

        $this->assertSame(ForumIds::MISC, $item->categoryId);
        $this->assertNull($item->initialPost);
        $this->assertSame('other', $item->lastPost?->author?->username);
        $this->assertSame([TopicMovedEvent::class], $this->eventBus->publishedClasses());
        $this->assertSame([ForumIds::TOPIC], $this->topics->lockedForUpdate, 'the topic is read locked');
    }

    public function testMovingToItsCurrentCategoryChangesNothing(): void
    {
        $this->storeTopic();

        $this->handler()->handle(new MoveTopicCommand(ForumIds::TOPIC, ForumIds::PC));

        $this->assertSame([], $this->eventBus->published);
    }

    public function testAnUnknownCategoryIsRefused(): void
    {
        $this->storeTopic();

        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new MoveTopicCommand(ForumIds::TOPIC, ForumIds::UNKNOWN));
    }

    public function testAnUnknownTopicIsRefused(): void
    {
        $this->expectException(TopicNotFoundException::class);

        $this->handler()->handle(new MoveTopicCommand(ForumIds::UNKNOWN, ForumIds::MISC));
    }

    private function handler(): MoveTopicCommandHandler
    {
        return new MoveTopicCommandHandler(
            $this->categories,
            $this->topics,
            $this->activity,
            $this->authors,
            $this->clock(),
            $this->transactional(),
            $this->eventBus,
        );
    }
}
