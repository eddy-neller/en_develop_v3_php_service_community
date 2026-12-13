<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Guestbook\UseCase\Command;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Guestbook\UseCase\Command\PostSignature\PostSignatureCommand;
use App\Application\Guestbook\UseCase\Command\PostSignature\PostSignatureCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Guestbook\Event\SignaturePostedEvent;
use App\Domain\Guestbook\Exception\InvalidSignatureAuthorException;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureId;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class PostSignatureTest extends TestCase
{
    private const string SIGNATURE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private SignatureRepositoryInterface&MockObject $repository;

    private ClockInterface&MockObject $clock;

    private TransactionalInterface&MockObject $transactional;

    private DomainEventBusInterface&MockObject $eventBus;

    private PostSignatureCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(SignatureRepositoryInterface::class);
        $this->clock = $this->createMock(ClockInterface::class);
        $this->transactional = $this->createMock(TransactionalInterface::class);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);

        $this->handler = new PostSignatureCommandHandler(
            $this->repository,
            $this->clock,
            $this->transactional,
            $this->eventBus,
        );
    }

    public function testHandlePostsTheSignatureAndPublishesTheEvent(): void
    {
        $now = new DateTimeImmutable('2025-01-01 10:00:00');

        $this->repository->expects($this->once())
            ->method('nextIdentity')
            ->willReturn(SignatureId::fromString(self::SIGNATURE_ID));
        $this->clock->expects($this->once())
            ->method('now')
            ->willReturn($now);
        $this->transactional->expects($this->once())
            ->method('transactional')
            ->willReturnCallback(static fn (callable $callback) => $callback());
        $this->repository->expects($this->once())
            ->method('add')
            ->with($this->callback(static fn (Signature $signature): bool => 'Eddy' === $signature->getAuthor()->toString()
                && 'Bravo pour le site' === $signature->getMessage()->toString()));
        $this->eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof SignaturePostedEvent));

        $item = $this->handler->handle(new PostSignatureCommand(author: '  Eddy ', message: 'Bravo pour le site'));

        $this->assertSame(self::SIGNATURE_ID, $item->id);
        $this->assertSame('Eddy', $item->author);
        $this->assertSame('Bravo pour le site', $item->message);
        $this->assertSame($now, $item->createdAt);
        $this->assertSame($now, $item->updatedAt);
    }

    public function testHandleRejectsAnInvalidAuthorBeforeTheTransaction(): void
    {
        $this->repository->method('nextIdentity')->willReturn(SignatureId::fromString(self::SIGNATURE_ID));
        $this->transactional->expects($this->never())->method('transactional');
        $this->clock->expects($this->never())->method('now');
        $this->repository->expects($this->never())->method('add');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(InvalidSignatureAuthorException::class);
        $this->expectExceptionMessage('The author must be at least 2 characters long.');

        $this->handler->handle(new PostSignatureCommand(author: 'E', message: 'Bravo pour le site'));
    }
}
