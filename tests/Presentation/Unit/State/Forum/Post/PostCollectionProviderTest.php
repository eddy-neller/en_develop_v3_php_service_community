<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Post;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\PostList;
use App\Application\Forum\UseCase\Query\DisplayListPost\DisplayListPostQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Forum\State\Post\PostCollectionProvider;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class PostCollectionProviderTest extends TestCase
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

    public function testProvideDispatchesTheTopicAndThePageAndExposesTotals(): void
    {
        $request = new Request();

        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): PostList {
                $this->assertInstanceOf(DisplayListPostQuery::class, $query);
                $this->assertSame(self::TOPIC_ID, $query->topicId);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);

                return new PostList(items: [$this->createPostItem(initial: true), $this->createPostItem(null)], totalItems: 6, totalPages: 2);
            });

        $resources = new PostCollectionProvider($this->queryBus, $this->presenter())->provide($this->operation, [], [
            'filters' => ['topic' => self::TOPIC_ID, 'page' => '2', 'itemsPerPage' => '5'],
            'request' => $request,
        ]);

        $this->assertCount(2, $resources);
        $this->assertTrue($resources[0]->initial);
        $this->assertSame(12, $resources[0]->member['nbPost'] ?? null);
        $this->assertNull($resources[1]->member);
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public static function provideMissingTopics(): iterable
    {
        yield 'absent' => [[]];
        yield 'not a string' => [['topic' => [self::TOPIC_ID]]];
        yield 'filters not an array' => ['invalid'];
    }

    /**
     * Sans sujet, l'identifiant vide part au cas d'usage, qui le refuse (422).
     */
    #[DataProvider('provideMissingTopics')]
    public function testProvidePassesAMissingTopicOnAsEmpty(mixed $filters): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): PostList {
                $this->assertInstanceOf(DisplayListPostQuery::class, $query);
                $this->assertSame('', $query->topicId);

                return new PostList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], new PostCollectionProvider($this->queryBus, $this->presenter())->provide($this->operation, [], ['filters' => $filters]));
    }
}
