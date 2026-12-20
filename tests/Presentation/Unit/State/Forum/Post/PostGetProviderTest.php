<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Post;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Forum\UseCase\Query\DisplayPost\DisplayPostQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Forum\State\Post\PostGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class PostGetProviderTest extends TestCase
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

    public function testProvideShowsThePostWithTheAuthorsProfile(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): PostItem {
                $this->assertInstanceOf(DisplayPostQuery::class, $query);
                $this->assertSame(self::POST_ID, $query->postId);

                return $this->createPostItem();
            });

        $post = new PostGetProvider($this->queryBus, $this->presenter())->provide($this->operation, ['id' => self::POST_ID]);

        $this->assertSame(self::TOPIC_ID, $post->topicId);
        $this->assertSame('Hello everyone!', $post->content);
        $this->assertFalse($post->initial);
        $this->assertSame('/uploads/images/community/userbar/bar.png', $post->member['userbarUrl'] ?? null);
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProvideThrowsOnInvalidId(array $uriVariables): void
    {
        $this->queryBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        new PostGetProvider($this->queryBus, $this->presenter())->provide($this->operation, $uriVariables);
    }
}
