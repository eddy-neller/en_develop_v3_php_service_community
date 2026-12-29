<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\ReplyToTopic\ReplyToTopicCommand;
use App\Application\Forum\UseCase\Command\ReplyToTopic\ReplyToTopicCommandHandler;
use App\Domain\Forum\Event\PostWrittenEvent;
use App\Domain\Forum\Exception\DeletedAuthorException;
use App\Domain\Forum\Exception\InvalidPostContentException;
use App\Domain\Forum\Exception\TopicClosedException;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class ReplyToTopicTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testAMemberRepliesToAnOpenTopic(): void
    {
        $this->storeTopic();

        $item = $this->handler()->handle(new ReplyToTopicCommand(ForumIds::TOPIC, ForumIds::OTHER_MEMBER, ' Thanks for the welcome. '));

        $this->assertSame($this->posts->nextId, $item->id);
        $this->assertSame(ForumIds::TOPIC, $item->topicId);
        $this->assertSame('Thanks for the welcome.', $item->content);
        $this->assertFalse($item->initial);
        $this->assertSame('other', $item->author?->username);
        $this->assertSame([ForumIds::TOPIC], $this->topics->lockedForUpdate, 'the topic is read locked');
        $this->assertSame([PostWrittenEvent::class], $this->eventBus->publishedClasses());
    }

    /**
     * Fermé pour tout le monde : la commande ne dit même pas qui répond.
     */
    public function testAClosedTopicRefusesEveryReply(): void
    {
        $this->storeTopic(closed: true);

        try {
            $this->handler()->handle(new ReplyToTopicCommand(ForumIds::TOPIC, ForumIds::MEMBER, 'Thanks for the welcome.'));
            $this->fail('A closed topic must refuse replies.');
        } catch (TopicClosedException) {
            $this->assertCount(1, $this->posts->posts);
        }
    }

    public function testAnUnknownTopicIsRefused(): void
    {
        $this->expectException(TopicNotFoundException::class);

        $this->handler()->handle(new ReplyToTopicCommand(ForumIds::UNKNOWN, ForumIds::MEMBER, 'Thanks for the welcome.'));
    }

    public function testATooShortReplyIsRefusedBeforeAnyLookup(): void
    {
        try {
            $this->handler()->handle(new ReplyToTopicCommand(ForumIds::UNKNOWN, ForumIds::MEMBER, 'Ok'));
            $this->fail('A too short reply must be refused.');
        } catch (InvalidPostContentException) {
            $this->assertSame([], $this->topics->lockedForUpdate);
        }
    }

    public function testADeletedMemberMayNotReply(): void
    {
        $this->storeTopic();
        $this->authors->deleted = [ForumIds::MEMBER];

        $this->expectException(DeletedAuthorException::class);
        $this->expectExceptionMessage('This account has been deleted.');

        try {
            $this->handler()->handle(new ReplyToTopicCommand(ForumIds::TOPIC, ForumIds::MEMBER, 'Thanks for the welcome.'));
        } finally {
            $this->assertCount(1, $this->posts->posts);
            $this->assertSame([], $this->eventBus->published);
        }
    }

    private function handler(): ReplyToTopicCommandHandler
    {
        return new ReplyToTopicCommandHandler($this->topics, $this->posts, $this->authors, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
