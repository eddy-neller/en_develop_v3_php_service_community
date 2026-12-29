<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Command;

use App\Application\News\UseCase\Command\PostComment\PostCommentCommand;
use App\Application\News\UseCase\Command\PostComment\PostCommentCommandHandler;
use App\Domain\News\Event\CommentPostedEvent;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Exception\DeletedAuthorException;
use App\Domain\News\Exception\InvalidCommentContentException;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class PostCommentTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testAMemberCommentsAPublishedArticle(): void
    {
        $this->storeArticle();

        $item = $this->handler()->handle(new PostCommentCommand(NewsIds::ARTICLE, NewsIds::MEMBER, '  Great article!  '));

        $this->assertSame($this->comments->nextId, $item->id);
        $this->assertSame(NewsIds::ARTICLE, $item->articleId);
        $this->assertSame('Great article!', $item->content);
        $this->assertSame(NewsIds::MEMBER, $item->authorId);
        $this->assertSame('member', $item->author?->username);
        $this->assertSame('Carpe diem', $item->author->quote);
        $this->assertArrayHasKey($this->comments->nextId, $this->comments->comments);
        $this->assertSame([CommentPostedEvent::class], $this->eventBus->publishedClasses());
    }

    /**
     * Sous un article en attente, il n'y a rien à commenter : même réponse qu'un article inconnu.
     */
    public function testAPendingArticleIsClosedForComments(): void
    {
        $this->storeArticle(published: false);

        try {
            $this->handler()->handle(new PostCommentCommand(NewsIds::ARTICLE, NewsIds::MODERATOR, 'Great article!'));
            $this->fail('A pending article must be closed for comments.');
        } catch (ArticleNotFoundException) {
            $this->assertSame([], $this->comments->comments);
        }
    }

    public function testAnUnknownArticleIsRefused(): void
    {
        $this->expectException(ArticleNotFoundException::class);

        $this->handler()->handle(new PostCommentCommand(NewsIds::UNKNOWN, NewsIds::MEMBER, 'Great article!'));
    }

    public function testATooShortCommentIsRefusedBeforeAnyLookup(): void
    {
        $this->expectException(InvalidCommentContentException::class);

        $this->handler()->handle(new PostCommentCommand(NewsIds::UNKNOWN, NewsIds::MEMBER, 'Ok'));
    }

    public function testADeletedMemberMayNotComment(): void
    {
        $this->storeArticle();
        $this->authors->deleted = [NewsIds::MEMBER];

        $this->expectException(DeletedAuthorException::class);
        $this->expectExceptionMessage('This account has been deleted.');

        try {
            $this->handler()->handle(new PostCommentCommand(NewsIds::ARTICLE, NewsIds::MEMBER, 'Great article!'));
        } finally {
            $this->assertSame([], $this->comments->comments);
            $this->assertSame([], $this->eventBus->published);
        }
    }

    private function handler(): PostCommentCommandHandler
    {
        return new PostCommentCommandHandler(
            $this->articles,
            $this->comments,
            $this->authors,
            $this->clock(),
            $this->transactional(),
            $this->eventBus,
        );
    }
}
