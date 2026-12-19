<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Command;

use App\Application\News\UseCase\Command\ForgetCommentAuthor\ForgetCommentAuthorCommand;
use App\Application\News\UseCase\Command\ForgetCommentAuthor\ForgetCommentAuthorCommandHandler;
use App\Domain\News\Event\CommentAuthorForgottenEvent;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class ForgetCommentAuthorTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testHisCommentsStayButWithoutAuthor(): void
    {
        $this->storeComment();
        $this->storeComment(id: NewsIds::OTHER_COMMENT, articleId: NewsIds::OTHER_ARTICLE);

        $this->handler()->handle(new ForgetCommentAuthorCommand(NewsIds::MEMBER));

        $this->assertCount(2, $this->comments->comments);
        $this->assertNull($this->comments->comments[NewsIds::COMMENT]->getAuthorId());
        $this->assertNull($this->comments->comments[NewsIds::OTHER_COMMENT]->getAuthorId());
        $this->assertSame([CommentAuthorForgottenEvent::class, CommentAuthorForgottenEvent::class], $this->eventBus->publishedClasses());
    }

    public function testTheCommentsOfOthersAreLeftAlone(): void
    {
        $this->storeComment(NewsIds::OTHER_MEMBER);

        $this->handler()->handle(new ForgetCommentAuthorCommand(NewsIds::MEMBER));

        $this->assertSame(NewsIds::OTHER_MEMBER, $this->comments->comments[NewsIds::COMMENT]->getAuthorId()?->toString());
        $this->assertSame([], $this->eventBus->published);
    }

    public function testReplayedItChangesNothing(): void
    {
        $this->storeComment();

        $this->handler()->handle(new ForgetCommentAuthorCommand(NewsIds::MEMBER));
        $this->handler()->handle(new ForgetCommentAuthorCommand(NewsIds::MEMBER));

        $this->assertSame([CommentAuthorForgottenEvent::class], $this->eventBus->publishedClasses());
    }

    private function handler(): ForgetCommentAuthorCommandHandler
    {
        return new ForgetCommentAuthorCommandHandler($this->comments, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
