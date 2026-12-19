<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Command;

use App\Application\News\UseCase\Command\DeleteComment\DeleteCommentCommand;
use App\Application\News\UseCase\Command\DeleteComment\DeleteCommentCommandHandler;
use App\Domain\News\Event\CommentDeletedEvent;
use App\Domain\News\Exception\CommentEditDeniedException;
use App\Domain\News\Exception\CommentNotFoundException;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class DeleteCommentTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testItsAuthorDeletesIt(): void
    {
        $this->storeComment();

        $this->handler()->handle(new DeleteCommentCommand(NewsIds::COMMENT, NewsIds::MEMBER, false));

        $this->assertSame([], $this->comments->comments);
        $this->assertSame([CommentDeletedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAModeratorDeletesAnyComment(): void
    {
        $this->storeComment(null);

        $this->handler()->handle(new DeleteCommentCommand(NewsIds::COMMENT, NewsIds::MODERATOR, true));

        $this->assertSame([], $this->comments->comments);
    }

    public function testAnotherMemberIsDenied(): void
    {
        $this->storeComment();

        $this->expectException(CommentEditDeniedException::class);

        $this->handler()->handle(new DeleteCommentCommand(NewsIds::COMMENT, NewsIds::OTHER_MEMBER, false));
    }

    public function testAnUnknownCommentIsRefused(): void
    {
        $this->expectException(CommentNotFoundException::class);

        $this->handler()->handle(new DeleteCommentCommand(NewsIds::UNKNOWN, null, true));
    }

    private function handler(): DeleteCommentCommandHandler
    {
        return new DeleteCommentCommandHandler($this->comments, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
