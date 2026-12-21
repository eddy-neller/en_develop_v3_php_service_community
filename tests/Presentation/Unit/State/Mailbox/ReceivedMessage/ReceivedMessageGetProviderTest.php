<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Mailbox\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use App\Application\Mailbox\ReadModel\ReceivedMessageItem;
use App\Application\Mailbox\UseCase\Query\DisplayReceivedMessage\DisplayReceivedMessageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessageGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Mailbox\MailboxStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ReceivedMessageGetProviderTest extends TestCase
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

    public function testProvideDispatchesTheIdAndItsViewer(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): ReceivedMessageItem {
                $this->assertInstanceOf(DisplayReceivedMessageQuery::class, $query);
                $this->assertSame(self::COPY_ID, $query->receivedMessageId);
                $this->assertSame(self::RECIPIENT_ID, $query->viewerId);

                return $this->createReceivedItem();
            });

        $resource = $this->provider()->provide($this->operation, ['id' => self::COPY_ID]);

        $this->assertSame('unread', $resource->state);
    }

    public static function provideInvalidUriVariables(): iterable
    {
        yield 'missing id' => [[]];
        yield 'empty id' => [['id' => '']];
        yield 'non string id' => [['id' => 123]];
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

        $this->provider()->provide($this->operation, $uriVariables);
    }

    private function provider(): ReceivedMessageGetProvider
    {
        return new ReceivedMessageGetProvider($this->queryBus, new MailboxResourcePresenter(), $this->currentMember(self::RECIPIENT_ID));
    }
}
