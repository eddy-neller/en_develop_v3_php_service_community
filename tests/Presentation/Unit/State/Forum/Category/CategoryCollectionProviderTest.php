<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Category;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\CategoryList;
use App\Application\Forum\UseCase\Query\DisplayListCategory\DisplayListCategoryQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Forum\State\Category\CategoryCollectionProvider;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class CategoryCollectionProviderTest extends TestCase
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

    public function testProvideShowsTheRootsWithTheirChildrenAndLastPost(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->with(new DisplayListCategoryQuery())
            ->willReturn(new CategoryList([$this->createCategoryItem($this->lastPost())]));

        $resources = new CategoryCollectionProvider($this->queryBus, $this->presenter())->provide($this->operation);

        $this->assertCount(1, $resources);
        $games = $resources[0];
        $this->assertSame('Games', $games->name);
        $this->assertSame(0, $games->nbTopic);
        $this->assertSame(1, $games->nbTopicTotal);
        $this->assertSame(2, $games->nbPostTotal);
        $this->assertSame([
            'id' => self::POST_ID,
            'topicId' => self::TOPIC_ID,
            'topicTitle' => 'Welcome',
            'createdAt' => $games->lastPost['createdAt'] ?? null,
            'member' => ['userAccountId' => self::OTHER_ID, 'username' => 'other'],
        ], $games->lastPost);
        $this->assertSame('PC', $games->children[0]['name']);
        $this->assertSame(1, $games->children[0]['nbTopic']);
        $this->assertSame(self::POST_ID, $games->children[0]['lastPost']['id'] ?? null);
    }

    /**
     * @param array<string, mixed> $context
     */
    #[DataProvider('provideSearches')]
    public function testProvideSearchesOnlyAText(array $context, ?string $search): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->with(new DisplayListCategoryQuery($search))
            ->willReturn(new CategoryList([]));

        $this->assertSame([], new CategoryCollectionProvider($this->queryBus, $this->presenter())->provide($this->operation, [], $context));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string|null}>
     */
    public static function provideSearches(): iterable
    {
        yield 'text' => [['filters' => ['q' => 'pc']], 'pc'];
        yield 'not a text' => [['filters' => ['q' => ['pc']]], null];
        yield 'unreadable filters' => [['filters' => 'pc'], null];
    }

    public function testProvideLeavesAnEmptyCategoryWithoutLastPost(): void
    {
        $this->queryBus->expects($this->once())->method('dispatch')->willReturn(new CategoryList([$this->createCategoryItem()]));

        $games = new CategoryCollectionProvider($this->queryBus, $this->presenter())->provide($this->operation)[0];

        $this->assertNull($games->lastPost);
        $this->assertNull($games->children[0]['lastPost']);
    }

    public function testProvideShowsNoMemberForADeletedAccount(): void
    {
        $this->queryBus->expects($this->once())->method('dispatch')->willReturn(new CategoryList([$this->createCategoryItem($this->lastPost(null))]));

        $games = new CategoryCollectionProvider($this->queryBus, $this->presenter())->provide($this->operation)[0];

        $this->assertNull($games->lastPost['member'] ?? null);
    }
}
