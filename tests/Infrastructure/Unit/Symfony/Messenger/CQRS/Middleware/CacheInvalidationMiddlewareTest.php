<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Symfony\Messenger\CQRS\Middleware;

use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Domain\Guestbook\Event\SignatureModeratedEvent;
use App\Domain\Guestbook\Event\SignaturePostedEvent;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Infrastructure\Adapter\Cache\DomainEventCacheTags;
use App\Infrastructure\Adapter\Cache\QueryCacheInterface;
use App\Infrastructure\Symfony\Messenger\CQRS\Middleware\CacheInvalidationMiddleware;
use App\Infrastructure\Symfony\Messenger\Event\Domain\PublishedDomainEventCollector;
use App\Tests\Domain\SharedKernel\Unit\Event\FakeDomainEvent;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

final class CacheInvalidationMiddlewareTest extends TestCase
{
    private const string SIGNATURE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private PublishedDomainEventCollector $collector;

    private QueryCacheInterface&MockObject $cache;

    protected function setUp(): void
    {
        $this->collector = new PublishedDomainEventCollector();
        $this->cache = $this->createMock(QueryCacheInterface::class);
    }

    public function testHandleInvalidatesTheTagsOfTheEventsPublishedByTheCommand(): void
    {
        $this->cache->expects($this->once())
            ->method('invalidateTags')
            ->with(['guestbook-signatures']);

        $this->handle(fn () => $this->collector->record($this->postedEvent()));
    }

    /**
     * L'invalidation doit intervenir *après* le handler : celui-ci ouvre et committe sa
     * transaction, purger avant le commit laisserait un lecteur concurrent recacher
     * l'état d'avant l'écriture.
     */
    public function testHandleInvalidatesAfterTheHandlerHasRun(): void
    {
        $sequence = [];

        $this->cache->expects($this->once())
            ->method('invalidateTags')
            ->willReturnCallback(static function () use (&$sequence): void {
                $sequence[] = 'invalidate';
            });

        $this->handle(function () use (&$sequence): void {
            $sequence[] = 'handler';
            $this->collector->record($this->postedEvent());
        });

        self::assertSame(['handler', 'invalidate'], $sequence);
    }

    public function testHandleDeduplicatesTagsAcrossEvents(): void
    {
        $this->cache->expects($this->once())
            ->method('invalidateTags')
            ->with(['guestbook-signatures']);

        $this->handle(function (): void {
            $this->collector->record($this->postedEvent());
            $this->collector->record(new SignatureModeratedEvent(
                SignatureId::fromString(self::SIGNATURE_ID),
                new DateTimeImmutable('2026-12-13 12:00:00'),
            ));
        });
    }

    public function testHandleDoesNotTouchTheCacheWithoutEvents(): void
    {
        $this->cache->expects($this->never())->method('invalidateTags');

        $this->handle(static function (): void {
        });
    }

    public function testHandleDoesNotTouchTheCacheForAnEventWithoutTags(): void
    {
        $this->cache->expects($this->never())->method('invalidateTags');

        $this->handle(fn () => $this->collector->record(new FakeDomainEvent()));
    }

    /**
     * Un worker traite les messages en série : le collecteur doit être vidé même quand la
     * commande lève, sinon les événements fuient vers le message suivant.
     */
    public function testHandleDrainsTheCollectorWhenTheCommandFails(): void
    {
        $exception = new RuntimeException('Handler failure');
        $this->collector->record($this->postedEvent());

        $this->cache->expects($this->once())->method('invalidateTags');

        try {
            $this->handle(static function () use ($exception): void {
                throw $exception;
            });
            self::fail('The command failure should have been propagated.');
        } catch (RuntimeException $caught) {
            self::assertSame($exception, $caught);
        }

        self::assertSame([], $this->collector->release());
    }

    private function postedEvent(): SignaturePostedEvent
    {
        return new SignaturePostedEvent(
            SignatureId::fromString(self::SIGNATURE_ID),
            new DateTimeImmutable('2026-12-13 12:00:00'),
        );
    }

    private function handle(callable $handler): Envelope
    {
        $envelope = new Envelope(new class implements CommandInterface {
        });

        $next = $this->createMock(MiddlewareInterface::class);
        $next->expects($this->once())
            ->method('handle')
            ->willReturnCallback(static function (Envelope $envelope) use ($handler): Envelope {
                $handler();

                return $envelope;
            });

        $stack = $this->createMock(StackInterface::class);
        $stack->expects($this->once())->method('next')->willReturn($next);

        return (new CacheInvalidationMiddleware($this->collector, new DomainEventCacheTags(), $this->cache))
            ->handle($envelope, $stack);
    }
}
