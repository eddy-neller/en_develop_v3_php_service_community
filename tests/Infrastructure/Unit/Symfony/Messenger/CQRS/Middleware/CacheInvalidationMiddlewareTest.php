<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Symfony\Messenger\CQRS\Middleware;

use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Infrastructure\Adapter\Cache\DomainEventCacheTags;
use App\Infrastructure\Adapter\Cache\QueryCacheInterface;
use App\Infrastructure\Symfony\Messenger\CQRS\Middleware\CacheInvalidationMiddleware;
use App\Infrastructure\Symfony\Messenger\Event\PublishedDomainEventCollector;
use App\Tests\Domain\SharedKernel\Unit\Event\FakeDomainEvent;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

/**
 * Aucun bounded context n'est encore branche dans `DomainEventCacheTags` : ces cas couvrent ce qui
 * ne depend d'aucun tag. Le premier contexte qui rend une query cachable ajoute ici les cas
 * « purge apres le handler » et « deduplication des tags », sur le modele de service_identity.
 */
final class CacheInvalidationMiddlewareTest extends TestCase
{
    private PublishedDomainEventCollector $collector;

    private QueryCacheInterface&MockObject $cache;

    protected function setUp(): void
    {
        $this->collector = new PublishedDomainEventCollector();
        $this->cache = $this->createMock(QueryCacheInterface::class);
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
        $this->collector->record(new FakeDomainEvent());

        $this->cache->expects($this->never())->method('invalidateTags');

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
