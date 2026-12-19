<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Query;

use App\Application\News\UseCase\Query\DisplayArticle\DisplayArticleQuery;
use App\Application\News\UseCase\Query\DisplayArticle\DisplayArticleQueryHandler;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DisplayArticleTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testAnyoneReadsAPublishedArticleWithItsAuthor(): void
    {
        $this->storeArticle(imageName: 'abc.png');

        $item = $this->handler()->handle(new DisplayArticleQuery(NewsIds::ARTICLE));

        $this->assertSame(NewsIds::ARTICLE, $item->id);
        $this->assertSame(['en' => 'Site launch', 'fr' => 'Lancement du site'], $item->title);
        $this->assertSame('abc.png', $item->imageName);
        $this->assertSame(2, $item->commentCount);
        $this->assertSame('mod', $item->author?->username);
        $this->assertSame('userbar.png', $item->author->userbarName);
    }

    public function testAnArticleWithoutAuthorDoesNotAskTheDirectory(): void
    {
        $this->storeArticle(authorId: null);

        $item = $this->handler()->handle(new DisplayArticleQuery(NewsIds::ARTICLE));

        $this->assertNull($item->authorId);
        $this->assertNull($item->author);
        $this->assertSame([], $this->authors->calls);
    }

    /**
     * @return iterable<string, array{string|null, bool}>
     */
    public static function provideReadersOfAPendingArticle(): iterable
    {
        yield 'its author' => [NewsIds::MODERATOR, false];
        yield 'an administrator' => [NewsIds::OTHER_MODERATOR, true];
    }

    #[DataProvider('provideReadersOfAPendingArticle')]
    public function testAPendingArticleIsReadByItsAuthorAndTheAdministrator(?string $viewerId, bool $includeUnpublished): void
    {
        $this->storeArticle(published: false);

        $this->assertFalse($this->handler()->handle(new DisplayArticleQuery(NewsIds::ARTICLE, $viewerId, $includeUnpublished))->published);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function provideOtherReaders(): iterable
    {
        yield 'a visitor' => [null];
        yield 'another moderator' => [NewsIds::OTHER_MODERATOR];
    }

    #[DataProvider('provideOtherReaders')]
    public function testAPendingArticleDoesNotExistForOthers(?string $viewerId): void
    {
        $this->storeArticle(published: false);

        $this->expectException(ArticleNotFoundException::class);

        $this->handler()->handle(new DisplayArticleQuery(NewsIds::ARTICLE, $viewerId));
    }

    public function testAnUnknownArticleIsNotFound(): void
    {
        $this->expectException(ArticleNotFoundException::class);

        $this->handler()->handle(new DisplayArticleQuery(NewsIds::UNKNOWN, null, true));
    }

    /**
     * Une clé commune à deux lecteurs servirait à l'un l'article que seul l'autre a le droit de voir.
     */
    public function testCacheKeySeparatesReadersWhoDoNotSeeTheSameThing(): void
    {
        $keys = [
            new DisplayArticleQuery(NewsIds::ARTICLE)->cacheKey(),
            new DisplayArticleQuery(NewsIds::ARTICLE, NewsIds::MODERATOR)->cacheKey(),
            new DisplayArticleQuery(NewsIds::ARTICLE, NewsIds::OTHER_MODERATOR)->cacheKey(),
            new DisplayArticleQuery(NewsIds::ARTICLE, null, true)->cacheKey(),
            new DisplayArticleQuery(NewsIds::OTHER_ARTICLE)->cacheKey(),
        ];

        $this->assertCount(5, array_unique($keys));
        $this->assertSame(
            new DisplayArticleQuery(NewsIds::ARTICLE, NewsIds::MODERATOR, true)->cacheKey(),
            new DisplayArticleQuery(NewsIds::ARTICLE, NewsIds::OTHER_MODERATOR, true)->cacheKey(),
            'Les administrateurs voient le même article.',
        );
    }

    public function testCacheMetadata(): void
    {
        $query = new DisplayArticleQuery(NewsIds::ARTICLE);

        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['news'], $query->cacheTags());
    }

    private function handler(): DisplayArticleQueryHandler
    {
        return new DisplayArticleQueryHandler($this->articles, $this->authors);
    }
}
