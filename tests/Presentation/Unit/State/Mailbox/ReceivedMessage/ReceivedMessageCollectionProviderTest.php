<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Mailbox\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use App\Application\Mailbox\ReadModel\ReceivedMessageList;
use App\Application\Mailbox\UseCase\Query\DisplayListReceivedMessage\DisplayListReceivedMessageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessageCollectionProvider;
use App\Tests\Presentation\Unit\State\Mailbox\MailboxStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ReceivedMessageCollectionProviderTest extends TestCase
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

    public function testProvideDispatchesTheStateAndThePageAndExposesTotals(): void
    {
        $request = new Request();

        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): ReceivedMessageList {
                $this->assertInstanceOf(DisplayListReceivedMessageQuery::class, $query);
                $this->assertSame(self::RECIPIENT_ID, $query->memberId);
                $this->assertSame('unread', $query->state);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);

                return new ReceivedMessageList(items: [$this->createReceivedItem(), $this->createReceivedItem('read', false)], totalItems: 6, totalPages: 2);
            });

        $resources = $this->provider()->provide($this->operation, [], [
            'filters' => ['state' => 'unread', 'page' => '2', 'itemsPerPage' => '5'],
            'request' => $request,
        ]);

        $this->assertCount(2, $resources);
        $this->assertSame(self::COPY_ID, $resources[0]->id);
        $this->assertSame('unread', $resources[0]->state);
        $this->assertSame('Saturday', $resources[0]->subject);
        $this->assertSame('See you on Saturday?', $resources[0]->body);
        $this->assertSame(['userAccountId' => self::SENDER_ID, 'username' => 'alice'], $resources[0]->sender);
        $this->assertSame('2026-01-01 10:00:00', $resources[0]->createdAt->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-02 10:00:00', $resources[0]->updatedAt->format('Y-m-d H:i:s'));
        $this->assertNull($resources[1]->sender);
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public static function provideMissingFilters(): iterable
    {
        yield 'absent' => [[]];
        yield 'not strings' => [['state' => ['unread'], 'page' => 2]];
        yield 'filters not an array' => ['invalid'];
    }

    #[DataProvider('provideMissingFilters')]
    public function testProvideLeavesMissingFiltersToTheUseCase(mixed $filters): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): ReceivedMessageList {
                $this->assertInstanceOf(DisplayListReceivedMessageQuery::class, $query);
                $this->assertNull($query->state);
                $this->assertNull($query->page);
                $this->assertNull($query->itemsPerPage);

                return new ReceivedMessageList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider()->provide($this->operation, [], ['filters' => $filters]));
    }

    private function provider(): ReceivedMessageCollectionProvider
    {
        return new ReceivedMessageCollectionProvider($this->queryBus, new MailboxResourcePresenter(), $this->currentMember());
    }
}
