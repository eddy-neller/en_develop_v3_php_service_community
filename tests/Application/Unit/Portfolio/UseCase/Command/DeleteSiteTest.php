<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Portfolio\UseCase\Command;

use App\Application\Portfolio\Port\SiteImageStorageInterface;
use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\UseCase\Command\DeleteSite\DeleteSiteCommand;
use App\Application\Portfolio\UseCase\Command\DeleteSite\DeleteSiteCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Portfolio\Event\SiteDeletedEvent;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Tests\Application\Unit\Portfolio\SiteFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class DeleteSiteTest extends TestCase
{
    use SiteFactoryTrait;

    private const string SITE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private DomainEventBusInterface&Stub $eventBus;

    protected function setUp(): void
    {
        $this->eventBus = $this->createStub(DomainEventBusInterface::class);
    }

    public function testHandleDeletesTheSiteThenItsImage(): void
    {
        $site = $this->createSite(imageName: 'abc.png');
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->method('findByIdForUpdate')->willReturn($site);
        $repository->expects($this->once())->method('delete')->with($site);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof SiteDeletedEvent));
        $imageStorage = $this->createMock(SiteImageStorageInterface::class);
        $imageStorage->expects($this->once())->method('remove')->with('abc.png');

        $this->handler($repository, $imageStorage)->handle(new DeleteSiteCommand(self::SITE_ID));
    }

    public function testHandleDeletesASiteWithoutImage(): void
    {
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->method('findByIdForUpdate')->willReturn($this->createSite());
        $repository->expects($this->once())->method('delete');
        $imageStorage = $this->createMock(SiteImageStorageInterface::class);
        $imageStorage->expects($this->never())->method('remove');

        $this->handler($repository, $imageStorage)->handle(new DeleteSiteCommand(self::SITE_ID));
    }

    public function testHandleThrowsWhenSiteNotFound(): void
    {
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->method('findByIdForUpdate')->willReturn(null);
        $repository->expects($this->never())->method('delete');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->never())->method('publishAll');
        $imageStorage = $this->createMock(SiteImageStorageInterface::class);
        $imageStorage->expects($this->never())->method('remove');

        $this->expectException(SiteNotFoundException::class);

        $this->handler($repository, $imageStorage)->handle(new DeleteSiteCommand(self::SITE_ID));
    }

    private function handler(SiteRepositoryInterface $repository, SiteImageStorageInterface $imageStorage): DeleteSiteCommandHandler
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2025-02-01 10:00:00'));
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());

        return new DeleteSiteCommandHandler($repository, $imageStorage, $clock, $transactional, $this->eventBus);
    }
}
