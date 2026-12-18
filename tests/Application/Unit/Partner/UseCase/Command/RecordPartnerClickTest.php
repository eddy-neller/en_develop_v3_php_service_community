<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Partner\UseCase\Command;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\UseCase\Command\RecordPartnerClick\RecordPartnerClickCommand;
use App\Application\Partner\UseCase\Command\RecordPartnerClick\RecordPartnerClickCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Event\PartnerClickedEvent;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use App\Tests\Application\Unit\Partner\PartnerFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RecordPartnerClickTest extends TestCase
{
    use PartnerFactoryTrait;

    private const string PARTNER_ID = '550e8400-e29b-41d4-a716-446655440000';

    private bool $inTransaction = false;

    /**
     * Le fait part dans la même transaction que l'incrément : l'outbox ne garde un clic que s'il a
     * été compté, et le `CacheInvalidationMiddleware` purge la fiche et les listes.
     */
    public function testHandleCountsTheClickAndPublishesItsFactInTheTransaction(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $partner = $this->createPartner(published: true);
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->method('findById')->willReturn($partner);
        $repository->expects($this->once())
            ->method('incrementClickCount')
            ->with($this->callback(static fn (PartnerId $id): bool => $id->equals(PartnerId::fromString(self::PARTNER_ID))))
            ->willReturn(true);
        $repository->expects($this->never())->method('save');
        $eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(function (array $events) use ($now): bool {
                $this->assertTrue($this->inTransaction, 'Le fait doit être publié dans la transaction.');

                return 1 === count($events)
                    && $events[0] instanceof PartnerClickedEvent
                    && self::PARTNER_ID === $events[0]->aggregateId()
                    && $now === $events[0]->occurredOn();
            }));

        $this->handler($repository, $eventBus, $now)->handle(new RecordPartnerClickCommand(self::PARTNER_ID));

        $this->assertSame([], $partner->getDomainEvents());
    }

    public function testHandleThrowsWhenThePartnerDoesNotExist(): void
    {
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->method('findById')->willReturn(null);
        $repository->expects($this->never())->method('incrementClickCount');

        $this->expectException(PartnerNotFoundException::class);

        $this->handler($repository, $this->silentEventBus())->handle(new RecordPartnerClickCommand(self::PARTNER_ID));
    }

    public function testHandleThrowsForAPendingPartnerWithoutCountingIt(): void
    {
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->method('findById')->willReturn($this->createPartner(published: false));
        $repository->expects($this->never())->method('incrementClickCount');

        $this->expectException(PartnerNotFoundException::class);

        $this->handler($repository, $this->silentEventBus())->handle(new RecordPartnerClickCommand(self::PARTNER_ID));
    }

    /**
     * Dépublié entre la lecture et l'UPDATE : rien n'est compté, et le fait ne part pas.
     */
    public function testHandleThrowsWhenThePartnerIsUnpublishedMeanwhile(): void
    {
        $repository = $this->createStub(PartnerRepositoryInterface::class);
        $repository->method('findById')->willReturn($this->createPartner(published: true));
        $repository->method('incrementClickCount')->willReturn(false);

        $this->expectException(PartnerNotFoundException::class);

        $this->handler($repository, $this->silentEventBus())->handle(new RecordPartnerClickCommand(self::PARTNER_ID));
    }

    public function testHandleRejectsAnInvalidIdentifier(): void
    {
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->expects($this->never())->method('findById');
        $repository->expects($this->never())->method('incrementClickCount');

        $this->expectException(InvalidUuidException::class);

        $this->handler($repository, $this->silentEventBus())->handle(new RecordPartnerClickCommand('not-a-uuid'));
    }

    private function silentEventBus(): DomainEventBusInterface
    {
        $eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus->expects($this->never())->method('publishAll');

        return $eventBus;
    }

    private function handler(
        PartnerRepositoryInterface $repository,
        DomainEventBusInterface $eventBus,
        DateTimeImmutable $now = new DateTimeImmutable('2026-02-01 10:00:00'),
    ): RecordPartnerClickCommandHandler {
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

        return new RecordPartnerClickCommandHandler($repository, $clock, $transactional, $eventBus);
    }
}
