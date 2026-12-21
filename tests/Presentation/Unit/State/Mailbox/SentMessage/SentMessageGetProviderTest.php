<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Mailbox\SentMessage;

use ApiPlatform\Metadata\Operation;
use App\Application\Mailbox\ReadModel\SentMessageItem;
use App\Application\Mailbox\UseCase\Query\DisplaySentMessage\DisplaySentMessageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\State\SentMessage\SentMessageGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Mailbox\MailboxStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class SentMessageGetProviderTest extends TestCase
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
            ->willReturnCallback(function ($query): SentMessageItem {
                $this->assertInstanceOf(DisplaySentMessageQuery::class, $query);
                $this->assertSame(self::MESSAGE_ID, $query->messageId);
                $this->assertSame(self::SENDER_ID, $query->viewerId);

                return $this->createSentItem();
            });

        $resource = $this->provider()->provide($this->operation, ['id' => self::MESSAGE_ID]);

        $this->assertSame('Saturday', $resource->subject);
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

    private function provider(): SentMessageGetProvider
    {
        return new SentMessageGetProvider($this->queryBus, new MailboxResourcePresenter(), $this->currentMember(self::SENDER_ID));
    }
}
