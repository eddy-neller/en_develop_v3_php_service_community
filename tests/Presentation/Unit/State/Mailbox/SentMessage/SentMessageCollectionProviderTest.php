<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Mailbox\SentMessage;

use ApiPlatform\Metadata\Operation;
use App\Application\Mailbox\ReadModel\SentMessageList;
use App\Application\Mailbox\UseCase\Query\DisplayListSentMessage\DisplayListSentMessageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\State\SentMessage\SentMessageCollectionProvider;
use App\Tests\Presentation\Unit\State\Mailbox\MailboxStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class SentMessageCollectionProviderTest extends TestCase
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

    public function testProvideDispatchesThePageAndExposesTotals(): void
    {
        $request = new Request();

        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): SentMessageList {
                $this->assertInstanceOf(DisplayListSentMessageQuery::class, $query);
                $this->assertSame(self::SENDER_ID, $query->memberId);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);

                return new SentMessageList(items: [$this->createSentItem()], totalItems: 6, totalPages: 2);
            });

        $resources = $this->provider()->provide($this->operation, [], [
            'filters' => ['page' => '2', 'itemsPerPage' => '5'],
            'request' => $request,
        ]);

        $this->assertCount(1, $resources);
        $this->assertSame(self::MESSAGE_ID, $resources[0]->id);
        $this->assertSame('Saturday', $resources[0]->subject);
        $this->assertSame('See you on Saturday?', $resources[0]->body);
        $this->assertSame([['userAccountId' => self::RECIPIENT_ID, 'username' => null]], $resources[0]->recipients);
        $this->assertSame('2026-01-01 10:00:00', $resources[0]->createdAt->format('Y-m-d H:i:s'));
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public static function provideMissingFilters(): iterable
    {
        yield 'absent' => [[]];
        yield 'filters not an array' => ['invalid'];
    }

    #[DataProvider('provideMissingFilters')]
    public function testProvideLeavesMissingFiltersToTheUseCase(mixed $filters): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): SentMessageList {
                $this->assertInstanceOf(DisplayListSentMessageQuery::class, $query);
                $this->assertNull($query->page);
                $this->assertNull($query->itemsPerPage);

                return new SentMessageList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider()->provide($this->operation, [], ['filters' => $filters]));
    }

    private function provider(): SentMessageCollectionProvider
    {
        return new SentMessageCollectionProvider($this->queryBus, new MailboxResourcePresenter(), $this->currentMember(self::SENDER_ID));
    }
}
