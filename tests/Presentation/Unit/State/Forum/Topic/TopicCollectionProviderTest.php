<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Topic;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\TopicList;
use App\Application\Forum\UseCase\Query\DisplayListTopic\DisplayListTopicQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Forum\State\Topic\TopicCollectionProvider;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class TopicCollectionProviderTest extends TestCase
{
    use ForumStateTestTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public function testProvideDispatchesTheFiltersAndExposesTotals(): void
    {
        $request = new Request();

        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): TopicList {
                $this->assertInstanceOf(DisplayListTopicQuery::class, $query);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);
                $this->assertSame(self::CATEGORY_ID, $query->categoryId);
                $this->assertTrue($query->pinned);
                $this->assertFalse($query->closed);
                $this->assertTrue($query->includeSubcategories);
                $this->assertSame('café', $query->search);

                return new TopicList(items: [$this->createTopicItem(lastPost: $this->lastPost())], totalItems: 6, totalPages: 2);
            });

        $resources = new TopicCollectionProvider($this->queryBus, $this->presenter())->provide($this->operation, [], [
            'filters' => ['page' => '2', 'itemsPerPage' => '5', 'category' => self::CATEGORY_ID, 'pinned' => 'true', 'closed' => '0', 'includeSubcategories' => 'true', 'q' => 'café'],
            'request' => $request,
        ]);

        $this->assertCount(1, $resources);
        $topic = $resources[0];
        $this->assertSame(['userAccountId' => self::AUTHOR_ID, 'username' => 'member'], $topic->member);
        $this->assertSame(self::POST_ID, $topic->lastPost['id'] ?? null);
        $this->assertSame(['userAccountId' => self::OTHER_ID, 'username' => 'other'], $topic->lastPost['member'] ?? null);
        $this->assertNull($topic->initialPost);
        $this->assertSame(5, $topic->nbView);
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public static function provideNoFilter(): iterable
    {
        yield 'absent' => [[]];
        yield 'filters not an array' => ['invalid'];
        yield 'empty category, unreadable flags and search' => [['category' => '', 'pinned' => 'maybe', 'closed' => ['1'], 'includeSubcategories' => 'maybe', 'q' => ['café']]];
    }

    #[DataProvider('provideNoFilter')]
    public function testProvideListsTheWholeForumWithoutFilter(mixed $filters): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): TopicList {
                $this->assertInstanceOf(DisplayListTopicQuery::class, $query);
                $this->assertNull($query->categoryId);
                $this->assertNull($query->pinned);
                $this->assertNull($query->closed);
                $this->assertFalse($query->includeSubcategories);
                $this->assertNull($query->search);

                return new TopicList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], new TopicCollectionProvider($this->queryBus, $this->presenter())->provide($this->operation, [], ['filters' => $filters]));
    }
}
