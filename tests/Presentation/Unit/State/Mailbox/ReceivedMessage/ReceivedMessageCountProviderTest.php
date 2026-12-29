<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Mailbox\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use App\Application\Mailbox\ReadModel\MessageCount;
use App\Application\Mailbox\UseCase\Query\DisplayReceivedMessageCount\DisplayReceivedMessageCountQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessageCountProvider;
use App\Tests\Presentation\Unit\State\Mailbox\MailboxStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ReceivedMessageCountProviderTest extends TestCase
{
    use MailboxStateTestTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    /**
     * @return iterable<string, array{mixed, list<string>}>
     */
    public static function provideFilters(): iterable
    {
        yield 'one state' => [['state' => 'unread'], ['unread']];
        yield 'no state' => [[], []];
        yield 'several states' => [['state' => ['unread', 'read']], ['unread', 'read']];
        yield 'not a string' => [['state' => [['unread']]], []];
        yield 'filters not an array' => ['invalid', []];
    }

    /**
     * @param list<string> $expectedStates
     */
    #[DataProvider('provideFilters')]
    public function testProvideCountsTheMailboxOfTheAuthenticatedMember(mixed $filters, array $expectedStates): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query) use ($expectedStates): MessageCount {
                $this->assertInstanceOf(DisplayReceivedMessageCountQuery::class, $query);
                $this->assertSame(self::RECIPIENT_ID, $query->memberId);
                $this->assertSame($expectedStates, $query->states);

                return new MessageCount(3);
            });

        $resource = new ReceivedMessageCountProvider($this->queryBus, new MailboxResourcePresenter(), $this->currentMember())
            ->provide($this->operation, [], ['filters' => $filters]);

        $this->assertSame(3, $resource->count);
    }
}
