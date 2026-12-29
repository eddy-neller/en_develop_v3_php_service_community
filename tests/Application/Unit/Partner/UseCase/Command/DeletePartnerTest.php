<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Partner\UseCase\Command;

use App\Application\Partner\Port\PartnerImageStorageInterface;
use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\UseCase\Command\DeletePartner\DeletePartnerCommand;
use App\Application\Partner\UseCase\Command\DeletePartner\DeletePartnerCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Event\PartnerDeletedEvent;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Tests\Application\Unit\Partner\PartnerFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class DeletePartnerTest extends TestCase
{
    use PartnerFactoryTrait;

    private const string PARTNER_ID = '550e8400-e29b-41d4-a716-446655440000';

    private DomainEventBusInterface&Stub $eventBus;

    protected function setUp(): void
    {
        $this->eventBus = $this->createStub(DomainEventBusInterface::class);
    }

    public function testHandleDeletesThePartnerThenItsImage(): void
    {
        $partner = $this->createPartner(imageName: 'abc.png');
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->method('findByIdForUpdate')->willReturn($partner);
        $repository->expects($this->once())->method('delete')->with($partner);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof PartnerDeletedEvent));
        $imageStorage = $this->createMock(PartnerImageStorageInterface::class);
        $imageStorage->expects($this->once())->method('remove')->with('abc.png');

        $this->handler($repository, $imageStorage)->handle(new DeletePartnerCommand(self::PARTNER_ID));
    }

    public function testHandleDeletesAPartnerWithoutImage(): void
    {
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->method('findByIdForUpdate')->willReturn($this->createPartner());
        $repository->expects($this->once())->method('delete');
        $imageStorage = $this->createMock(PartnerImageStorageInterface::class);
        $imageStorage->expects($this->never())->method('remove');

        $this->handler($repository, $imageStorage)->handle(new DeletePartnerCommand(self::PARTNER_ID));
    }

    public function testHandleThrowsWhenPartnerNotFound(): void
    {
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->method('findByIdForUpdate')->willReturn(null);
        $repository->expects($this->never())->method('delete');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->never())->method('publishAll');
        $imageStorage = $this->createMock(PartnerImageStorageInterface::class);
        $imageStorage->expects($this->never())->method('remove');

        $this->expectException(PartnerNotFoundException::class);

        $this->handler($repository, $imageStorage)->handle(new DeletePartnerCommand(self::PARTNER_ID));
    }

    private function handler(PartnerRepositoryInterface $repository, PartnerImageStorageInterface $imageStorage): DeletePartnerCommandHandler
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-02-01 10:00:00'));
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());

        return new DeletePartnerCommandHandler($repository, $imageStorage, $clock, $transactional, $this->eventBus);
    }
}
