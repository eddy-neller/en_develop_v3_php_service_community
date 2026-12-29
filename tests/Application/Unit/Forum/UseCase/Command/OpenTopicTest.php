<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\OpenTopic\OpenTopicCommand;
use App\Application\Forum\UseCase\Command\OpenTopic\OpenTopicCommandHandler;
use App\Domain\Forum\Event\PostWrittenEvent;
use App\Domain\Forum\Event\TopicOpenedEvent;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Exception\DeletedAuthorException;
use App\Domain\Forum\Exception\InvalidPostContentException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class OpenTopicTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testAMemberOpensATopicWithItsInitialPost(): void
    {
        $this->activity->topics[$this->topics->nextId] = $this->lastPost($this->posts->nextId, $this->topics->nextId, ForumIds::MEMBER, '2026-02-01 10:00:00');

        $item = $this->handler()->handle(new OpenTopicCommand(ForumIds::GAMES, ForumIds::MEMBER, '  Best games of the year ', 'What did you play?'));

        $this->assertSame($this->topics->nextId, $item->id);
        $this->assertSame(ForumIds::GAMES, $item->categoryId, 'a root holds topics too');
        $this->assertSame('Best games of the year', $item->title);
        $this->assertSame('best-games-of-the-year', $item->slug);
        $this->assertSame('member', $item->author?->username);
        $this->assertSame(3, $item->author->postCount);
        $this->assertFalse($item->closed);
        $this->assertSame($this->posts->nextId, $item->initialPost?->id);
        $this->assertTrue($item->initialPost->initial);
        $this->assertSame('What did you play?', $item->initialPost->content);
        $this->assertSame('member', $item->lastPost?->author?->username);
        $this->assertArrayHasKey($this->posts->nextId, $this->posts->posts);
        $this->assertSame([TopicOpenedEvent::class, PostWrittenEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAnUnknownCategoryIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new OpenTopicCommand(ForumIds::UNKNOWN, ForumIds::MEMBER, 'Best games of the year', 'What did you play?'));
    }

    public function testATooShortInitialPostIsRefusedBeforeAnyLookup(): void
    {
        try {
            $this->handler()->handle(new OpenTopicCommand(ForumIds::GAMES, ForumIds::MEMBER, 'Best games of the year', 'Hi'));
            $this->fail('A too short initial post must be refused.');
        } catch (InvalidPostContentException) {
            $this->assertSame([], $this->topics->topics);
        }
    }

    public function testADeletedMemberMayNotOpenATopic(): void
    {
        $this->authors->deleted = [ForumIds::MEMBER];

        $this->expectException(DeletedAuthorException::class);
        $this->expectExceptionMessage('This account has been deleted.');

        try {
            $this->handler()->handle(new OpenTopicCommand(ForumIds::GAMES, ForumIds::MEMBER, 'Best games of the year', 'What did you play?'));
        } finally {
            $this->assertSame([], $this->topics->topics);
            $this->assertSame([], $this->eventBus->published);
        }
    }

    private function handler(): OpenTopicCommandHandler
    {
        return new OpenTopicCommandHandler(
            $this->categories,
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
