<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\UpdateTopic\UpdateTopicCommand;
use App\Application\Forum\UseCase\Command\UpdateTopic\UpdateTopicCommandHandler;
use App\Domain\Forum\Event\PostEditedEvent;
use App\Domain\Forum\Event\TopicRetitledEvent;
use App\Domain\Forum\Exception\ForumEditDeniedException;
use App\Domain\Forum\Exception\PostNotFoundException;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\ValueObject\PostId;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class UpdateTopicTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testTheAuthorRetitlesAndCorrectsAClosedTopic(): void
    {
        $this->storeTopic(closed: true);

        $item = $this->handler()->handle(new UpdateTopicCommand(ForumIds::TOPIC, ForumIds::MEMBER, false, 'Rules of the forum', 'Please be kind.'));

        $this->assertSame('Rules of the forum', $item->title);
        $this->assertSame('rules-of-the-forum', $item->slug);
        $this->assertSame('Please be kind.', $item->initialPost?->content);
        $this->assertSame('Please be kind.', $this->posts->posts[ForumIds::INITIAL_POST]->getContent()->toString());
        $this->assertSame([TopicRetitledEvent::class, PostEditedEvent::class], $this->eventBus->publishedClasses());
        $this->assertSame([ForumIds::TOPIC], $this->topics->lockedForUpdate, 'the topic is read locked');
    }

    public function testAModeratorCorrectsAnotherMembersTopic(): void
    {
        $this->storeTopic();

        $item = $this->handler()->handle(new UpdateTopicCommand(ForumIds::TOPIC, ForumIds::OTHER_MEMBER, true, content: 'Please be kind.'));

        $this->assertSame('Welcome to the forum', $item->title, 'the title stays when it is not part of the PATCH');
        $this->assertSame([PostEditedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAnotherMemberIsDenied(): void
    {
        $this->storeTopic();

        $this->expectException(ForumEditDeniedException::class);

        $this->handler()->handle(new UpdateTopicCommand(ForumIds::TOPIC, ForumIds::OTHER_MEMBER, false, 'Rules of the forum'));
    }

    public function testAnUnknownTopicIsRefused(): void
    {
        $this->expectException(TopicNotFoundException::class);

        $this->handler()->handle(new UpdateTopicCommand(ForumIds::UNKNOWN, ForumIds::MEMBER, false, 'Rules of the forum'));
    }

    public function testATopicWithoutItsInitialPostIsRefused(): void
    {
        $this->storeTopic();
        unset($this->posts->posts[PostId::fromString(ForumIds::INITIAL_POST)->toString()]);

        $this->expectException(PostNotFoundException::class);

        $this->handler()->handle(new UpdateTopicCommand(ForumIds::TOPIC, ForumIds::MEMBER, false, 'Rules of the forum'));
    }

    private function handler(): UpdateTopicCommandHandler
    {
        return new UpdateTopicCommandHandler(
            $this->topics,
            $this->posts,
            $this->activity,
            $this->authors,
            $this->slugGenerator(),
            $this->clock(),
            $this->transactional(),
            $this->eventBus,
        );
    }
}
