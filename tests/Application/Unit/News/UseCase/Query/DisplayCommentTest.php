<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Query;

use App\Application\News\UseCase\Query\DisplayComment\DisplayCommentQuery;
use App\Application\News\UseCase\Query\DisplayComment\DisplayCommentQueryHandler;
use App\Application\Shared\CQRS\Query\CacheableQueryInterface;
use App\Domain\News\Exception\CommentEditDeniedException;
use App\Domain\News\Exception\CommentNotFoundException;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayCommentTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testItsAuthorOpensItToEditIt(): void
    {
        $this->storeComment();

        $item = $this->handler()->handle(new DisplayCommentQuery(NewsIds::COMMENT, NewsIds::MEMBER, false));

        $this->assertSame('Great article!', $item->content);
        $this->assertSame('member', $item->author?->username);
    }

    public function testAModeratorOpensAnyComment(): void
    {
        $this->storeComment(null);

        $item = $this->handler()->handle(new DisplayCommentQuery(NewsIds::COMMENT, NewsIds::MODERATOR, true));

        $this->assertNull($item->author);
        $this->assertSame([], $this->authors->calls);
    }

    public function testAnotherMemberIsDenied(): void
    {
        $this->storeComment();

        $this->expectException(CommentEditDeniedException::class);

        $this->handler()->handle(new DisplayCommentQuery(NewsIds::COMMENT, NewsIds::OTHER_MEMBER, false));
    }

    public function testAnUnknownCommentIsNotFound(): void
    {
        $this->expectException(CommentNotFoundException::class);

        $this->handler()->handle(new DisplayCommentQuery(NewsIds::UNKNOWN, null, true));
    }

    /**
     * La réponse dépend de qui la demande : elle ne passe pas par le cache.
     */
    public function testTheQueryIsNotCached(): void
    {
        $this->assertNotContains(CacheableQueryInterface::class, class_implements(DisplayCommentQuery::class));
    }

    private function handler(): DisplayCommentQueryHandler
    {
        return new DisplayCommentQueryHandler($this->comments, $this->authors);
    }
}
