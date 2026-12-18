<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Symfony\Messenger\Event\Integration\Identity\Handler;

use App\Application\Gallery\UseCase\Command\ForgetGalleryImageOwner\ForgetGalleryImageOwnerCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Infrastructure\Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Handler\ForgetGalleryImageOwnerOnUserDeletedHandler;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserDeletedIntegrationEvent;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ForgetGalleryImageOwnerOnUserDeletedHandlerTest extends TestCase
{
    private const string EVENT_ID = '0123456789abcdef0123456789abcdef';

    private const string ACCOUNT_ID = '550e8400-e29b-41d4-a716-446655440011';

    private CommandBusInterface&MockObject $commandBus;

    private ProcessedEventLedgerInterface&MockObject $ledger;

    private ForgetGalleryImageOwnerOnUserDeletedHandler $handler;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->ledger = $this->createMock(ProcessedEventLedgerInterface::class);

        $this->handler = new ForgetGalleryImageOwnerOnUserDeletedHandler($this->commandBus, $this->ledger);
    }

    public function testItTranslatesTheEventIntoACommand(): void
    {
        $this->theLedgerRunsTheEffect();
        $this->commandBus->expects($this->once())->method('dispatch')
            ->willReturnCallback(function (CommandInterface $command): null {
                self::assertInstanceOf(ForgetGalleryImageOwnerCommand::class, $command);
                self::assertSame(self::ACCOUNT_ID, $command->userAccountId);

                return null;
            });

        ($this->handler)($this->anEvent());
    }

    public function testItSkipsAnEventItHasAlreadyProcessed(): void
    {
        // `once()` n'execute pas l'effet : c'est ce que fait l'inbox sur un evenement deja traite.
        $this->ledger->expects($this->once())->method('once')
            ->with(self::EVENT_ID, ForgetGalleryImageOwnerOnUserDeletedHandler::class);
        $this->commandBus->expects($this->never())->method('dispatch');

        ($this->handler)($this->anEvent());
    }

    public function testItLetsACommandFailureThrough(): void
    {
        $this->theLedgerRunsTheEffect();
        $this->commandBus->expects($this->once())->method('dispatch')
            ->willThrowException(new RuntimeException('postgres indisponible'));

        $this->expectException(RuntimeException::class);

        ($this->handler)($this->anEvent());
    }

    /** L'inbox laisse passer l'evenement : elle execute l'effet qu'on lui confie. */
    private function theLedgerRunsTheEffect(): void
    {
        $this->ledger->expects($this->once())->method('once')
            ->with(self::EVENT_ID, ForgetGalleryImageOwnerOnUserDeletedHandler::class)
            ->willReturnCallback(static function (string $eventId, string $handler, callable $effect): void {
                $effect();
            });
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
