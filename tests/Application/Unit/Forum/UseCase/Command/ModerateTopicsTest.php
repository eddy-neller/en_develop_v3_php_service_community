<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Forum\UseCase\Command\ModerateTopics\ModerateTopicsCommand;
use App\Application\Forum\UseCase\Command\ModerateTopics\ModerateTopicsCommandHandler;
use App\Domain\Forum\Event\TopicModeratedEvent;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class ModerateTopicsTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    /**
     * Un sujet déjà fermé compte, sans fait publié ; un identifiant répété ne compte qu'une fois,
     * même écrit en majuscules.
     */
    public function testClosingSeveralTopicsAtOnce(): void
    {
        $this->storeTopic();
        $this->storeTopic(ForumIds::OTHER_TOPIC, closed: true, initialPostId: ForumIds::OTHER_INITIAL_POST);

        $result = $this->handler()->handle(new ModerateTopicsCommand('close', [ForumIds::OTHER_TOPIC, ForumIds::TOPIC, ForumIds::TOPIC, strtoupper(ForumIds::TOPIC)]));

        $this->assertSame(2, $result->count);
        $this->assertSame([ForumIds::OTHER_TOPIC, ForumIds::TOPIC], array_map(static fn (TopicItem $topic): string => $topic->id, $result->topics));
        $this->assertTrue($result->topics[1]->closed);
        $this->assertSame('member', $result->topics[1]->author?->username);
        $this->assertSame([TopicModeratedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testOneUnknownTopicChangesNone(): void
    {
        $this->storeTopic();

        try {
            $this->handler()->handle(new ModerateTopicsCommand('pin', [ForumIds::TOPIC, ForumIds::UNKNOWN]));
            $this->fail('An unknown topic must stop the whole batch.');
        } catch (TopicNotFoundException) {
            $this->assertFalse($this->topics->topics[ForumIds::TOPIC]->isPinned());
            $this->assertSame([], $this->eventBus->published);
        }
    }

    private function handler(): ModerateTopicsCommandHandler
    {
        return new ModerateTopicsCommandHandler(
            $this->topics,
            $this->activity,
            $this->authors,
            $this->clock(),
            $this->transactional(),
            $this->eventBus,
        );
    }
}
