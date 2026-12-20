<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Forum\Topic;

use ApiPlatform\Metadata\Operation;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Forum\UseCase\Query\DisplayTopic\DisplayTopicQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Forum\State\Topic\TopicGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Forum\ForumStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class TopicGetProviderTest extends TestCase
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

    public function testProvideShowsTheInitialPostWithTheAuthorsProfile(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): TopicItem {
                $this->assertInstanceOf(DisplayTopicQuery::class, $query);
                $this->assertSame(self::TOPIC_ID, $query->topicId);

                return $this->createTopicItem(withInitialPost: true);
            });

        $topic = new TopicGetProvider($this->queryBus, $this->presenter())->provide($this->operation, ['id' => self::TOPIC_ID]);

        $this->assertSame('Hello everyone!', $topic->initialPost['content'] ?? null);
        $this->assertSame([
            'userAccountId' => self::AUTHOR_ID,
            'username' => 'member',
            'quote' => 'Carpe diem',
            'signature' => 'Member signature',
            'userbarUrl' => '/uploads/images/community/userbar/bar.png',
            'nbPost' => 12,
        ], $topic->initialPost['member'] ?? null);
        $this->assertNull($topic->lastPost);
    }

    public function testProvideShowsNoMemberForADeletedAccount(): void
    {
        $this->queryBus->expects($this->once())->method('dispatch')->willReturn($this->createTopicItem(null, true));

        $topic = new TopicGetProvider($this->queryBus, $this->presenter())->provide($this->operation, ['id' => self::TOPIC_ID]);

        $this->assertNull($topic->member);
        $this->assertNull($topic->initialPost['member'] ?? null);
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

        new TopicGetProvider($this->queryBus, $this->presenter())->provide($this->operation, $uriVariables);
    }
}
