<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News\Article;

use ApiPlatform\Metadata\Operation;
use App\Application\News\ReadModel\ArticleList;
use App\Application\News\UseCase\Query\DisplayListArticle\DisplayListArticleQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\News\State\Article\ArticleCollectionProvider;
use App\Tests\Presentation\Unit\State\News\NewsStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ArticleCollectionProviderTest extends TestCase
{
    use NewsStateTestTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public function testProvideDispatchesPaginationOrderAndFilterAndExposesTotals(): void
    {
        $request = $this->requestIn('fr');

        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): ArticleList {
                $this->assertInstanceOf(DisplayListArticleQuery::class, $query);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);
                $this->assertSame(['title' => 'ASC', 'nbComment' => 'DESC'], $query->orderBy);
                $this->assertFalse($query->published);
                $this->assertSame('site', $query->search);
                $this->assertSame(self::OTHER_ID, $query->viewerId);
                $this->assertTrue($query->includeUnpublished);

                return new ArticleList(items: [$this->createArticleItem(published: false)], totalItems: 6, totalPages: 2);
            });

        $resources = $this->provider($this->reader(self::OTHER_ID, true))->provide($this->operation, [], [
            'filters' => [
                'page' => '2',
                'itemsPerPage' => '5',
                'order' => ['title' => 'asc', 'nbComment' => 'desc', 'slug' => 'asc'],
                'published' => 'false',
                'q' => 'site',
            ],
            'request' => $request,
        ]);

        $this->assertCount(1, $resources);
        $this->assertSame('Lancement du site', $resources[0]->title);
        $this->assertFalse($resources[0]->published);
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public static function provideIgnoredFilters(): iterable
    {
        yield 'absent' => [[]];
        yield 'not a boolean' => [['published' => 'maybe']];
        yield 'not a string' => [['published' => ['true'], 'q' => ['site']]];
    }

    /**
     * @param array<string, mixed> $filters
     */
    #[DataProvider('provideIgnoredFilters')]
    public function testProvideIgnoresInvalidFilters(array $filters): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): ArticleList {
                $this->assertInstanceOf(DisplayListArticleQuery::class, $query);
                $this->assertNull($query->published);
                $this->assertNull($query->search);
                $this->assertNull($query->viewerId);
                $this->assertFalse($query->includeUnpublished);

                return new ArticleList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider($this->reader())->provide($this->operation, [], ['filters' => $filters]));
    }

    public function testProvideIgnoresFiltersThatAreNotAnArray(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): ArticleList {
                $this->assertInstanceOf(DisplayListArticleQuery::class, $query);
                $this->assertNull($query->page);
                $this->assertSame([], $query->orderBy);

                return new ArticleList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider($this->reader())->provide($this->operation, [], ['filters' => 'invalid']));
    }

    private function provider(NewsReader $reader): ArticleCollectionProvider
    {
        return new ArticleCollectionProvider($this->queryBus, $this->presenter($reader), $reader);
    }
}
