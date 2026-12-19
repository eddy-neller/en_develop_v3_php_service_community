<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News\Comment;

use ApiPlatform\Metadata\Operation;
use App\Application\News\ReadModel\CommentList;
use App\Application\News\UseCase\Query\DisplayListComment\DisplayListCommentQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\News\State\Comment\CommentCollectionProvider;
use App\Tests\Presentation\Unit\State\News\NewsStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class CommentCollectionProviderTest extends TestCase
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

    public function testProvideDispatchesTheArticleThePageAndTheReaderAndExposesTotals(): void
    {
        $request = $this->requestIn('fr');

        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): CommentList {
                $this->assertInstanceOf(DisplayListCommentQuery::class, $query);
                $this->assertSame(self::ARTICLE_ID, $query->articleId);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);
                $this->assertSame(self::OTHER_ID, $query->viewerId);
                $this->assertTrue($query->includeUnpublished);

                return new CommentList(items: [$this->createCommentItem()], totalItems: 6, totalPages: 2);
            });

        $resources = $this->provider($this->reader(self::OTHER_ID, true))->provide($this->operation, [], [
            'filters' => ['article' => self::ARTICLE_ID, 'page' => '2', 'itemsPerPage' => '5'],
            'request' => $request,
        ]);

        $this->assertCount(1, $resources);
        $this->assertSame('member', $resources[0]->member['username'] ?? null);
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public static function provideMissingArticles(): iterable
    {
        yield 'absent' => [[]];
        yield 'not a string' => [['article' => [self::ARTICLE_ID]]];
        yield 'filters not an array' => ['invalid'];
    }

    /**
     * Sans article, l'identifiant vide part au cas d'usage, qui le refuse (422).
     */
    #[DataProvider('provideMissingArticles')]
    public function testProvidePassesAMissingArticleOnAsEmpty(mixed $filters): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): CommentList {
                $this->assertInstanceOf(DisplayListCommentQuery::class, $query);
                $this->assertSame('', $query->articleId);
                $this->assertNull($query->viewerId);
                $this->assertFalse($query->includeUnpublished);

                return new CommentList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider($this->reader())->provide($this->operation, [], ['filters' => $filters]));
    }

    private function provider(NewsReader $reader): CommentCollectionProvider
    {
        return new CommentCollectionProvider($this->queryBus, $this->presenter($reader), $reader);
    }
}
