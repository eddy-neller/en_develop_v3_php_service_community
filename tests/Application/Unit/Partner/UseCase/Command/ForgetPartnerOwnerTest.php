<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Partner\UseCase\Command;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\UseCase\Command\ForgetPartnerOwner\ForgetPartnerOwnerCommand;
use App\Application\Partner\UseCase\Command\ForgetPartnerOwner\ForgetPartnerOwnerCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Event\PartnerOwnerForgottenEvent;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Tests\Application\Unit\Partner\PartnerFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ForgetPartnerOwnerTest extends TestCase
{
    use PartnerFactoryTrait;

    private const string OWNER_ID = '550e8400-e29b-41d4-a716-446655440011';

    private PartnerRepositoryInterface&MockObject $repository;

    private DomainEventBusInterface&MockObject $eventBus;

    private ForgetPartnerOwnerCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-12-17 10:00:00'));
        $transactional = $this->createMock(TransactionalInterface::class);
        $transactional->expects($this->once())
            ->method('transactional')
            ->willReturnCallback(static fn (callable $callback) => $callback());

        $this->handler = new ForgetPartnerOwnerCommandHandler($this->repository, $clock, $transactional, $this->eventBus);
    }

    public function testHandleKeepsThePartnersButForgetsTheirOwner(): void
    {
        $published = $this->createPartner();
        $pending = $this->createPartner(id: '550e8400-e29b-41d4-a716-446655440001', published: false);

        $this->repository->expects($this->once())
            ->method('findByOwner')
            ->with($this->callback(static fn (PartnerOwnerId $ownerId): bool => self::OWNER_ID === $ownerId->toString()))
            ->willReturn([$published, $pending]);
        $this->repository->expects($this->exactly(2))->method('save');
        $this->repository->expects($this->never())->method('delete');
        $this->eventBus->expects($this->exactly(2))
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof PartnerOwnerForgottenEvent));

        $this->handler->handle(new ForgetPartnerOwnerCommand(self::OWNER_ID));

        $this->assertNull($published->getOwnerId());
        $this->assertTrue($published->isPublished());
        $this->assertNull($pending->getOwnerId());
        $this->assertFalse($pending->isPublished());
    }

    /**
     * Compte sans partenaire, ou message rejoué : le lien est déjà effacé, il n'y a rien à faire.
     */
    public function testHandleDoesNothingWithoutPartner(): void
    {
        $this->repository->expects($this->once())->method('findByOwner')->willReturn([]);
        $this->repository->expects($this->never())->method('save');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->handler->handle(new ForgetPartnerOwnerCommand(self::OWNER_ID));
    }
}
