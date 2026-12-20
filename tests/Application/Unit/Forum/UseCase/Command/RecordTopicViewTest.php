<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\RecordTopicView\RecordTopicViewCommand;
use App\Application\Forum\UseCase\Command\RecordTopicView\RecordTopicViewCommandHandler;
use App\Domain\Forum\Event\TopicViewedEvent;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class RecordTopicViewTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testAViewIsCountedAndPublished(): void
    {
        $this->storeTopic();

        $this->handler()->handle(new RecordTopicViewCommand(ForumIds::TOPIC));

        $this->assertSame([ForumIds::TOPIC], $this->topics->viewed);
        $this->assertSame([TopicViewedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAnUnknownTopicIsRefused(): void
    {
        $this->expectException(TopicNotFoundException::class);

        $this->handler()->handle(new RecordTopicViewCommand(ForumIds::UNKNOWN));
    }

    public function testATopicDeletedMeanwhileIsRefusedAndNothingIsPublished(): void
    {
        $this->storeTopic();
        $this->topics->viewTarget = false;

        try {
            $this->handler()->handle(new RecordTopicViewCommand(ForumIds::TOPIC));
            $this->fail('A topic gone meanwhile must be refused.');
        } catch (TopicNotFoundException) {
            $this->assertSame([], $this->eventBus->published);
        }
    }

    private function handler(): RecordTopicViewCommandHandler
    {
        return new RecordTopicViewCommandHandler($this->topics, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
