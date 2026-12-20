<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\DeletePost\DeletePostCommand;
use App\Application\Forum\UseCase\Command\DeletePost\DeletePostCommandHandler;
use App\Domain\Forum\Event\PostDeletedEvent;
use App\Domain\Forum\Exception\ForumEditDeniedException;
use App\Domain\Forum\Exception\InitialPostDeletionException;
use App\Domain\Forum\Exception\PostNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class DeletePostTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testTheAuthorDeletesTheirReply(): void
    {
        $this->storePost();

        $this->handler()->handle(new DeletePostCommand(ForumIds::REPLY, ForumIds::OTHER_MEMBER, false));

        $this->assertSame([], $this->posts->posts);
        $this->assertSame([PostDeletedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testTheInitialPostStaysEvenForAModerator(): void
    {
        $this->storeTopic();

        $this->expectException(InitialPostDeletionException::class);

        $this->handler()->handle(new DeletePostCommand(ForumIds::INITIAL_POST, null, true));
    }

    public function testAnotherMemberIsDenied(): void
    {
        $this->storePost();

        $this->expectException(ForumEditDeniedException::class);

        $this->handler()->handle(new DeletePostCommand(ForumIds::REPLY, ForumIds::MEMBER, false));
    }

    public function testAnUnknownPostIsRefused(): void
    {
        $this->expectException(PostNotFoundException::class);

        $this->handler()->handle(new DeletePostCommand(ForumIds::UNKNOWN, ForumIds::MEMBER, false));
    }

    private function handler(): DeletePostCommandHandler
    {
        return new DeletePostCommandHandler($this->posts, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
