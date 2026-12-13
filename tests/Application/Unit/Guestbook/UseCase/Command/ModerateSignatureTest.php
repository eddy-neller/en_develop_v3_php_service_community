<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Guestbook\UseCase\Command;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Guestbook\UseCase\Command\ModerateSignature\ModerateSignatureCommand;
use App\Application\Guestbook\UseCase\Command\ModerateSignature\ModerateSignatureCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Guestbook\Event\SignatureModeratedEvent;
use App\Domain\Guestbook\Exception\InvalidSignatureMessageException;
use App\Domain\Guestbook\Exception\SignatureNotFoundException;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\Guestbook\ValueObject\SignatureMessage;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ModerateSignatureTest extends TestCase
{
    private const string SIGNATURE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private SignatureRepositoryInterface&MockObject $repository;

    private ClockInterface&MockObject $clock;

    private TransactionalInterface&MockObject $transactional;

    private DomainEventBusInterface&MockObject $eventBus;

    private ModerateSignatureCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(SignatureRepositoryInterface::class);
        $this->clock = $this->createMock(ClockInterface::class);
        $this->transactional = $this->createMock(TransactionalInterface::class);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);

        $this->handler = new ModerateSignatureCommandHandler(
            $this->repository,
            $this->clock,
            $this->transactional,
            $this->eventBus,
        );
    }

    public function testHandleModeratesTheSignature(): void
    {
        $now = new DateTimeImmutable('2025-02-01 10:00:00');
        $signature = $this->createSignature();

        $this->transactional->expects($this->once())
            ->method('transactional')
            ->willReturnCallback(static fn (callable $callback) => $callback());
        $this->repository->expects($this->once())
            ->method('findById')
            ->with($this->callback(static fn (SignatureId $id): bool => $id->equals(SignatureId::fromString(self::SIGNATURE_ID))))
            ->willReturn($signature);
        $this->clock->expects($this->once())->method('now')->willReturn($now);
        $this->repository->expects($this->once())->method('save')->with($signature);
        $this->eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof SignatureModeratedEvent));

        $item = $this->handler->handle(new ModerateSignatureCommand(
            signatureId: self::SIGNATURE_ID,
            author: null,
            message: 'Message corrigé',
        ));

        $this->assertSame('Eddy', $item->author);
        $this->assertSame('Message corrigé', $item->message);
        $this->assertSame($now, $item->updatedAt);
    }

    public function testHandleThrowsWhenSignatureNotFound(): void
    {
        $this->transactional->expects($this->once())
            ->method('transactional')
            ->willReturnCallback(static fn (callable $callback) => $callback());
        $this->repository->expects($this->once())->method('findById')->willReturn(null);
        $this->clock->expects($this->never())->method('now');
        $this->repository->expects($this->never())->method('save');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(SignatureNotFoundException::class);
        $this->expectExceptionMessage('Signature not found.');

        $this->handler->handle(new ModerateSignatureCommand(self::SIGNATURE_ID, 'Edouard', null));
    }

    public function testHandleRejectsAnInvalidMessageBeforeTheTransaction(): void
    {
        $this->transactional->expects($this->never())->method('transactional');
        $this->clock->expects($this->never())->method('now');
        $this->repository->expects($this->never())->method('findById');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(InvalidSignatureMessageException::class);
        $this->expectExceptionMessage('The message must be at least 4 characters long.');

        $this->handler->handle(new ModerateSignatureCommand(self::SIGNATURE_ID, null, 'abc'));
    }

    private function createSignature(): Signature
    {
        return Signature::reconstitute(
            id: SignatureId::fromString(self::SIGNATURE_ID),
            author: SignatureAuthor::fromString('Eddy'),
            message: SignatureMessage::fromString('Bravo pour le site'),
            createdAt: new DateTimeImmutable('2025-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2025-01-01 10:00:00'),
        );
    }
}
