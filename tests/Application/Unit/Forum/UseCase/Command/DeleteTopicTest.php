<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\DeleteTopic\DeleteTopicCommand;
use App\Application\Forum\UseCase\Command\DeleteTopic\DeleteTopicCommandHandler;
use App\Domain\Forum\Event\TopicDeletedEvent;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class DeleteTopicTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testATopicIsDeleted(): void
    {
        $this->storeTopic();

        $this->handler()->handle(new DeleteTopicCommand(ForumIds::TOPIC));

        $this->assertSame([], $this->topics->topics);
        $this->assertSame([TopicDeletedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAnUnknownTopicIsRefused(): void
    {
        $this->expectException(TopicNotFoundException::class);

        $this->handler()->handle(new DeleteTopicCommand(ForumIds::UNKNOWN));
    }

    private function handler(): DeleteTopicCommandHandler
    {
        return new DeleteTopicCommandHandler($this->topics, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
