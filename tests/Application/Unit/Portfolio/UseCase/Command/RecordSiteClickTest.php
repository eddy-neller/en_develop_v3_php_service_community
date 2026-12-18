<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Portfolio\UseCase\Command;

use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\UseCase\Command\RecordSiteClick\RecordSiteClickCommand;
use App\Application\Portfolio\UseCase\Command\RecordSiteClick\RecordSiteClickCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Portfolio\Event\SiteClickedEvent;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use App\Tests\Application\Unit\Portfolio\SiteFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RecordSiteClickTest extends TestCase
{
    use SiteFactoryTrait;

    private const string SITE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private bool $inTransaction = false;

    /**
     * Le fait part dans la même transaction que l'incrément : l'outbox ne garde un clic que s'il a
     * été compté, et le `CacheInvalidationMiddleware` purge la fiche et les listes.
     */
    public function testHandleCountsTheClickAndPublishesItsFactInTheTransaction(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $site = $this->createSite(published: true);
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->method('findById')->willReturn($site);
        $repository->expects($this->once())
            ->method('incrementClickCount')
            ->with($this->callback(static fn (SiteId $id): bool => $id->equals(SiteId::fromString(self::SITE_ID))))
            ->willReturn(true);
        $repository->expects($this->never())->method('save');
        $eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(function (array $events) use ($now): bool {
                $this->assertTrue($this->inTransaction, 'Le fait doit être publié dans la transaction.');

                return 1 === count($events)
                    && $events[0] instanceof SiteClickedEvent
                    && self::SITE_ID === $events[0]->aggregateId()
                    && $now === $events[0]->occurredOn();
            }));

        $this->handler($repository, $eventBus, $now)->handle(new RecordSiteClickCommand(self::SITE_ID));

        $this->assertSame([], $site->getDomainEvents());
    }

    public function testHandleThrowsWhenTheSiteDoesNotExist(): void
    {
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->method('findById')->willReturn(null);
        $repository->expects($this->never())->method('incrementClickCount');

        $this->expectException(SiteNotFoundException::class);

        $this->handler($repository, $this->silentEventBus())->handle(new RecordSiteClickCommand(self::SITE_ID));
    }

    public function testHandleThrowsForAnUnpublishedSiteWithoutCountingIt(): void
    {
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->method('findById')->willReturn($this->createSite(published: false));
        $repository->expects($this->never())->method('incrementClickCount');

        $this->expectException(SiteNotFoundException::class);

        $this->handler($repository, $this->silentEventBus())->handle(new RecordSiteClickCommand(self::SITE_ID));
    }

    /**
     * Dépublié entre la lecture et l'UPDATE : rien n'est compté, et le fait ne part pas.
     */
    public function testHandleThrowsWhenTheSiteIsUnpublishedMeanwhile(): void
    {
        $repository = $this->createStub(SiteRepositoryInterface::class);
        $repository->method('findById')->willReturn($this->createSite(published: true));
        $repository->method('incrementClickCount')->willReturn(false);

        $this->expectException(SiteNotFoundException::class);

        $this->handler($repository, $this->silentEventBus())->handle(new RecordSiteClickCommand(self::SITE_ID));
    }

    public function testHandleRejectsAnInvalidIdentifier(): void
    {
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->expects($this->never())->method('findById');
        $repository->expects($this->never())->method('incrementClickCount');

        $this->expectException(InvalidUuidException::class);

        $this->handler($repository, $this->silentEventBus())->handle(new RecordSiteClickCommand('not-a-uuid'));
    }

    private function silentEventBus(): DomainEventBusInterface
    {
        $eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus->expects($this->never())->method('publishAll');

        return $eventBus;
    }

    private function handler(
        SiteRepositoryInterface $repository,
        DomainEventBusInterface $eventBus,
        DateTimeImmutable $now = new DateTimeImmutable('2026-02-01 10:00:00'),
    ): RecordSiteClickCommandHandler {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($now);
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(function (callable $callback): mixed {
            $this->inTransaction = true;

            try {
                return $callback();
            } finally {
                $this->inTransaction = false;
            }
        });

        return new RecordSiteClickCommandHandler($repository, $clock, $transactional, $eventBus);
    }
}
