<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Symfony\Messenger\Event\Domain\Handler;

use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use App\Domain\SharedKernel\Event\DomainEventInterface;
use App\Infrastructure\Symfony\Messenger\Event\Domain\Handler\LogDomainEventHandler;
use App\Tests\Domain\SharedKernel\Unit\Event\FakeDomainEvent;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class LogDomainEventHandlerTest extends TestCase
{
    public function testItLogsNameIdentityAggregateAndDate(): void
    {
        $event = new FakeDomainEvent();

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('info')
            ->with('Domain event handled', [
                'event' => 'shared_kernel.fake',
                'event_id' => $event->eventId(),
                'aggregate_id' => 'shared-kernel-fake-aggregate',
                'occurred_on' => '2026-08-06 12:00:00',
            ]);

        (new LogDomainEventHandler($logger))($event);
    }

    /**
     * Une donnée personnelle portée par un événement ne doit jamais atterrir dans le contexte du
     * journal : `aggregate_id` suffit à corréler, sans écrire de donnée personnelle.
     */
    public function testItKeepsPersonalDataOutOfTheLogContext(): void
    {
        $event = new readonly class implements DomainEventInterface {
            use DomainEventIdentityTrait;

            public string $email;

            public function __construct()
            {
                $this->email = 'john@example.com';
                $this->eventId = self::generateEventId();
            }

            public function aggregateId(): string
            {
                return '550e8400-e29b-41d4-a716-446655440000';
            }

            public function occurredOn(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-08-06 12:00:00');
            }

            public function eventName(): string
            {
                return 'shared_kernel.fake_with_personal_data';
            }
        };

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('info')
            ->with(
                $this->anything(),
                $this->callback(static fn (array $context): bool => !in_array('john@example.com', $context, true)),
            );

        (new LogDomainEventHandler($logger))($event);
    }
}
