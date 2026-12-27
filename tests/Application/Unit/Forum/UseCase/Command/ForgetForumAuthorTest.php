<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\ForgetForumAuthor\ForgetForumAuthorCommand;
use App\Application\Forum\UseCase\Command\ForgetForumAuthor\ForgetForumAuthorCommandHandler;
use App\Domain\Forum\Event\PostAuthorForgottenEvent;
use App\Domain\Forum\Event\TopicAuthorForgottenEvent;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class ForgetForumAuthorTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testTheirTopicsAndPostsStayWithoutAnAuthor(): void
    {
        $this->storeTopic();
        $this->storePost(authorId: ForumIds::MEMBER);
        $this->storeTopic(ForumIds::OTHER_TOPIC, authorId: ForumIds::OTHER_MEMBER, initialPostId: ForumIds::OTHER_INITIAL_POST);

        $this->handler()->handle(new ForgetForumAuthorCommand(ForumIds::MEMBER));

        $this->assertNull($this->topics->topics[ForumIds::TOPIC]->getAuthorId());
        $this->assertNull($this->posts->posts[ForumIds::INITIAL_POST]->getAuthorId());
        $this->assertNull($this->posts->posts[ForumIds::REPLY]->getAuthorId());
        $this->assertSame(ForumIds::OTHER_MEMBER, $this->topics->topics[ForumIds::OTHER_TOPIC]->getAuthorId()?->toString());
        $this->assertSame([ForumIds::TOPIC], $this->topics->lockedForUpdate, 'the topics are read locked');
        $this->assertSame([ForumIds::MEMBER], $this->posts->forgottenStats);
        $this->assertSame(
            [TopicAuthorForgottenEvent::class, PostAuthorForgottenEvent::class, PostAuthorForgottenEvent::class],
            $this->eventBus->publishedClasses(),
        );
    }

    public function testReplayingChangesNothing(): void
    {
        $this->storeTopic();
        $this->handler()->handle(new ForgetForumAuthorCommand(ForumIds::MEMBER));
        $this->eventBus->published = [];

        $this->handler()->handle(new ForgetForumAuthorCommand(ForumIds::MEMBER));

        $this->assertSame([], $this->eventBus->published);
    }

    private function handler(): ForgetForumAuthorCommandHandler
    {
        return new ForgetForumAuthorCommandHandler($this->topics, $this->posts, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
