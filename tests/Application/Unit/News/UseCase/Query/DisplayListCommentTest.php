<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Query;

use App\Application\News\UseCase\Query\DisplayListComment\DisplayListCommentQuery;
use App\Application\News\UseCase\Query\DisplayListComment\DisplayListCommentQueryHandler;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListCommentTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testTheCommentsOfAPublishedArticleAreReadWithTheirAuthorsInOneCall(): void
    {
        $this->storeArticle();
        $this->storeComment();
        $this->storeComment(null, NewsIds::OTHER_COMMENT);
        $this->storeComment(NewsIds::MODERATOR, NewsIds::UNKNOWN, NewsIds::OTHER_ARTICLE);

        $list = $this->handler()->handle(new DisplayListCommentQuery(NewsIds::ARTICLE, '2', '5'));

        $this->assertSame(['articleId' => NewsIds::ARTICLE, 'page' => 2, 'itemsPerPage' => 5], $this->comments->lastListArguments);
        $this->assertSame([NewsIds::COMMENT, NewsIds::OTHER_COMMENT], array_map(static fn ($item): string => $item->id, $list->items));
        $this->assertSame(['member', null], array_map(static fn ($item): ?string => $item->author?->username, $list->items));
        $this->assertSame(2, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
        $this->assertSame([[NewsIds::MEMBER]], $this->authors->calls);
    }

    public function testTheAuthorOfAPendingArticleReadsItsComments(): void
    {
        $this->storeArticle(published: false);

        $this->assertSame(0, $this->handler()->handle(new DisplayListCommentQuery(NewsIds::ARTICLE, viewerId: NewsIds::MODERATOR))->totalItems);
    }

    public function testUnderAPendingArticleThereIsNothingForOthers(): void
    {
        $this->storeArticle(published: false);

        $this->expectException(ArticleNotFoundException::class);

        $this->handler()->handle(new DisplayListCommentQuery(NewsIds::ARTICLE, viewerId: NewsIds::MEMBER));
    }

    public function testUnderAnUnknownArticleThereIsNothing(): void
    {
        $this->expectException(ArticleNotFoundException::class);

        $this->handler()->handle(new DisplayListCommentQuery(NewsIds::UNKNOWN, includeUnpublished: true));
    }

    public function testCacheKeySeparatesArticlesPagesAndReaders(): void
    {
        $keys = [
            new DisplayListCommentQuery(NewsIds::ARTICLE)->cacheKey(),
            new DisplayListCommentQuery(NewsIds::OTHER_ARTICLE)->cacheKey(),
            new DisplayListCommentQuery(NewsIds::ARTICLE, '2')->cacheKey(),
            new DisplayListCommentQuery(NewsIds::ARTICLE, viewerId: NewsIds::MODERATOR)->cacheKey(),
            new DisplayListCommentQuery(NewsIds::ARTICLE, includeUnpublished: true)->cacheKey(),
        ];

        $this->assertCount(5, array_unique($keys));
    }

    public function testCacheMetadata(): void
    {
        $query = new DisplayListCommentQuery(NewsIds::ARTICLE);

        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['news'], $query->cacheTags());
    }

    private function handler(): DisplayListCommentQueryHandler
    {
        return new DisplayListCommentQueryHandler($this->articles, $this->comments, $this->authors);
    }
}
