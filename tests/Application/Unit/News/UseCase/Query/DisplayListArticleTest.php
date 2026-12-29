<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Query;

use App\Application\News\UseCase\Query\DisplayListArticle\DisplayListArticleQuery;
use App\Application\News\UseCase\Query\DisplayListArticle\DisplayListArticleQueryHandler;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListArticleTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testTheNewestComeFirstByDefault(): void
    {
        $this->storeArticle();

        $list = $this->handler()->handle(new DisplayListArticleQuery());

        $this->assertSame(
            ['viewer' => null, 'canSeeUnpublished' => false, 'published' => null, 'search' => null, 'orderBy' => ['createdAt' => 'DESC'], 'page' => 1, 'itemsPerPage' => 30],
            $this->articles->lastListArguments,
        );
        $this->assertCount(1, $list->items);
        $this->assertSame(1, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
    }

    public function testTheReaderTheFilterTheSortAndThePageArePassedOn(): void
    {
        $this->handler()->handle(new DisplayListArticleQuery(
            page: '2',
            itemsPerPage: '5',
            orderBy: ['title' => 'ASC'],
            published: false,
            viewerId: NewsIds::MODERATOR,
            includeUnpublished: true,
            search: ' Sale ',
        ));

        $this->assertSame(
            ['viewer' => NewsIds::MODERATOR, 'canSeeUnpublished' => true, 'published' => false, 'search' => 'Sale', 'orderBy' => ['title' => 'ASC'], 'page' => 2, 'itemsPerPage' => 5],
            $this->articles->lastListArguments,
        );
    }

    public function testABlankSearchIsIgnored(): void
    {
        $this->handler()->handle(new DisplayListArticleQuery(search: '  '));

        $this->assertNull($this->articles->lastListArguments['search'] ?? null);
    }

    /**
     * Un appel à l'annuaire pour toute la page, jamais un par article.
     */
    public function testTheAuthorsOfAPageAreReadInOneCall(): void
    {
        $this->storeArticle();
        $this->storeArticle(id: NewsIds::OTHER_ARTICLE, title: 'Summer sale');
        $this->storeArticle(authorId: null, id: NewsIds::UNKNOWN, title: 'Orphan');

        $list = $this->handler()->handle(new DisplayListArticleQuery());

        $this->assertSame([[NewsIds::MODERATOR, NewsIds::MODERATOR]], $this->authors->calls);
        $this->assertSame(['mod', 'mod', null], array_map(static fn ($item): ?string => $item->author?->username, $list->items));
    }

    /**
     * Les mêmes champs dans un autre ordre donnent une autre liste : une clé commune servirait l'une
     * pour l'autre.
     */
    public function testCacheKeyDependsOnTheOrderOfSortFields(): void
    {
        $this->assertNotSame(
            new DisplayListArticleQuery(orderBy: ['title' => 'ASC', 'nbComment' => 'DESC'])->cacheKey(),
            new DisplayListArticleQuery(orderBy: ['nbComment' => 'DESC', 'title' => 'ASC'])->cacheKey(),
        );
    }

    /**
     * Une clé commune à deux lecteurs servirait à l'un la liste que seul l'autre a le droit de voir.
     */
    public function testCacheKeySeparatesReadersWhoDoNotSeeTheSameThing(): void
    {
        $keys = [
            new DisplayListArticleQuery()->cacheKey(),
            new DisplayListArticleQuery(viewerId: NewsIds::MODERATOR)->cacheKey(),
            new DisplayListArticleQuery(viewerId: NewsIds::OTHER_MODERATOR)->cacheKey(),
            new DisplayListArticleQuery(includeUnpublished: true)->cacheKey(),
            new DisplayListArticleQuery(published: true)->cacheKey(),
            new DisplayListArticleQuery(search: 'sale')->cacheKey(),
        ];

        $this->assertCount(6, array_unique($keys));
        $this->assertSame(
            new DisplayListArticleQuery(viewerId: NewsIds::MODERATOR, includeUnpublished: true)->cacheKey(),
            new DisplayListArticleQuery(viewerId: NewsIds::OTHER_MODERATOR, includeUnpublished: true)->cacheKey(),
            'Les administrateurs voient la même liste.',
        );
    }

    public function testCacheMetadata(): void
    {
        $query = new DisplayListArticleQuery();

        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['news'], $query->cacheTags());
    }

    private function handler(): DisplayListArticleQueryHandler
    {
        return new DisplayListArticleQueryHandler($this->articles, $this->authors);
    }
}
