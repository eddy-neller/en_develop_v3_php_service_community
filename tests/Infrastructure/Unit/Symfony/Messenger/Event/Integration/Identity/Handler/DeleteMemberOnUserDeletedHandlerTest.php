<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Symfony\Messenger\Event\Integration\Identity\Handler;

use App\Application\Member\UseCase\Command\DeleteMember\DeleteMemberCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Infrastructure\Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Handler\DeleteMemberOnUserDeletedHandler;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserDeletedIntegrationEvent;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DeleteMemberOnUserDeletedHandlerTest extends TestCase
{
    private const string EVENT_ID = '0123456789abcdef0123456789abcdef';

    private const string ACCOUNT_ID = '550e8400-e29b-41d4-a716-446655440011';

    private CommandBusInterface&MockObject $commandBus;

    private ProcessedEventLedgerInterface&MockObject $ledger;

    private bool $dispatched = false;

    private DeleteMemberOnUserDeletedHandler $handler;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->ledger = $this->createMock(ProcessedEventLedgerInterface::class);
        $this->dispatched = false;

        $this->handler = new DeleteMemberOnUserDeletedHandler($this->commandBus, $this->ledger);
    }

    public function testItTranslatesTheEventIntoACommandThenMarksTheInbox(): void
    {
        $this->ledger->method('hasProcessed')->willReturn(false);
        $this->commandBus->expects($this->once())->method('dispatch')
            ->willReturnCallback(function (CommandInterface $command): null {
                self::assertInstanceOf(DeleteMemberCommand::class, $command);
                self::assertSame(self::ACCOUNT_ID, $command->userAccountId);
                $this->dispatched = true;

                return null;
            });
        $this->ledger->expects($this->once())->method('markProcessed')
            ->with(self::EVENT_ID, DeleteMemberOnUserDeletedHandler::class)
            ->willReturnCallback(function (): void {
                self::assertTrue($this->dispatched, "L'inbox doit etre marquee apres le dispatch.");
            });

        ($this->handler)($this->anEvent());
    }

    public function testItSkipsAnEventItHasAlreadyProcessed(): void
    {
        $this->ledger->expects($this->once())->method('hasProcessed')
            ->with(self::EVENT_ID, DeleteMemberOnUserDeletedHandler::class)
            ->willReturn(true);
        $this->commandBus->expects($this->never())->method('dispatch');
        $this->ledger->expects($this->never())->method('markProcessed');

        ($this->handler)($this->anEvent());
    }

    public function testItMarksNothingWhenTheCommandFails(): void
    {
        $this->ledger->method('hasProcessed')->willReturn(false);
        $this->commandBus->expects($this->once())->method('dispatch')
            ->willThrowException(new RuntimeException('postgres indisponible'));
        $this->ledger->expects($this->never())->method('markProcessed');

        $this->expectException(RuntimeException::class);

        ($this->handler)($this->anEvent());
    }

    private function anEvent(): UserDeletedIntegrationEvent
    {
        return new UserDeletedIntegrationEvent(
            self::EVENT_ID,
            self::ACCOUNT_ID,
            new DateTimeImmutable('2026-09-15T12:00:00+00:00'),
        );
    }
}
