<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Guestbook\UseCase\Command;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Guestbook\UseCase\Command\DeleteSignature\DeleteSignatureCommand;
use App\Application\Guestbook\UseCase\Command\DeleteSignature\DeleteSignatureCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Guestbook\Event\SignatureDeletedEvent;
use App\Domain\Guestbook\Exception\SignatureNotFoundException;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\Guestbook\ValueObject\SignatureMessage;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class DeleteSignatureTest extends TestCase
{
    private const string SIGNATURE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private SignatureRepositoryInterface&MockObject $repository;

    private ClockInterface&MockObject $clock;

    private TransactionalInterface&MockObject $transactional;

    private DomainEventBusInterface&MockObject $eventBus;

    private DeleteSignatureCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(SignatureRepositoryInterface::class);
        $this->clock = $this->createMock(ClockInterface::class);
        $this->transactional = $this->createMock(TransactionalInterface::class);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);

        $this->handler = new DeleteSignatureCommandHandler(
            $this->repository,
            $this->clock,
            $this->transactional,
            $this->eventBus,
        );
    }

    public function testHandleDeletesTheSignatureAndPublishesTheEvent(): void
    {
        $signature = Signature::reconstitute(
            id: SignatureId::fromString(self::SIGNATURE_ID),
            author: SignatureAuthor::fromString('Eddy'),
            message: SignatureMessage::fromString('Bravo pour le site'),
            createdAt: new DateTimeImmutable('2025-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2025-01-01 10:00:00'),
        );

        $this->transactional->expects($this->once())
            ->method('transactional')
            ->willReturnCallback(static fn (callable $callback) => $callback());
        $this->repository->expects($this->once())->method('findById')->willReturn($signature);
        $this->clock->expects($this->once())->method('now')->willReturn(new DateTimeImmutable('2025-02-01 10:00:00'));
        $this->repository->expects($this->once())->method('delete')->with($signature);
        $this->eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof SignatureDeletedEvent));

        $this->handler->handle(new DeleteSignatureCommand(self::SIGNATURE_ID));
    }

    public function testHandleThrowsWhenSignatureNotFound(): void
    {
        $this->transactional->expects($this->once())
            ->method('transactional')
            ->willReturnCallback(static fn (callable $callback) => $callback());
        $this->repository->expects($this->once())->method('findById')->willReturn(null);
        $this->clock->expects($this->never())->method('now');
        $this->repository->expects($this->never())->method('delete');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(SignatureNotFoundException::class);
        $this->expectExceptionMessage('Signature not found.');

        $this->handler->handle(new DeleteSignatureCommand(self::SIGNATURE_ID));
    }
}
