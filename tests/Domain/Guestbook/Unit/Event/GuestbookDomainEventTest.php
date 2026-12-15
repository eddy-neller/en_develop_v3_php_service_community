<?php

declare(strict_types=1);

namespace App\Tests\Domain\Guestbook\Unit\Event;

use App\Domain\Guestbook\Event\GuestbookDomainEventInterface;
use App\Domain\Guestbook\Event\SignatureDeletedEvent;
use App\Domain\Guestbook\Event\SignatureModeratedEvent;
use App\Domain\Guestbook\Event\SignaturePostedEvent;
use App\Domain\Guestbook\ValueObject\SignatureId;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun des événements du livre d'or : chacun désigne la signature qui l'a émis,
 * porte l'instant du fait et garde son nom — l'outbox et les tags de cache s'appuient dessus.
 *
 * Les événements sont construits dans le test, pas dans le fournisseur : PHPUnit ne mesure pas
 * la couverture pendant un `#[DataProvider]` (docs/coverage.md).
 */
final class GuestbookDomainEventTest extends TestCase
{
    private const string AGGREGATE_ID = '550e8400-e29b-41d4-a716-446655440041';

    /**
     * @param Closure(SignatureId, DateTimeImmutable): GuestbookDomainEventInterface $factory
     */
    #[DataProvider('events')]
    public function testEventDescribesTheFactOfItsAggregate(Closure $factory, string $expectedName): void
    {
        $signatureId = SignatureId::fromString(self::AGGREGATE_ID);
        $occurredOn = new DateTimeImmutable('2026-12-15 10:00:00');

        $event = $factory($signatureId, $occurredOn);

        $this->assertSame($signatureId, $event->getSignatureId());
        $this->assertSame(self::AGGREGATE_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(SignatureId, DateTimeImmutable): GuestbookDomainEventInterface, string}>
     */
    public static function events(): iterable
    {
        yield 'deleted' => [static fn (SignatureId $id, DateTimeImmutable $at): GuestbookDomainEventInterface => new SignatureDeletedEvent($id, $at), 'community.guestbook.signature.deleted'];
        yield 'moderated' => [static fn (SignatureId $id, DateTimeImmutable $at): GuestbookDomainEventInterface => new SignatureModeratedEvent($id, $at), 'community.guestbook.signature.moderated'];
        yield 'posted' => [static fn (SignatureId $id, DateTimeImmutable $at): GuestbookDomainEventInterface => new SignaturePostedEvent($id, $at), 'community.guestbook.signature.posted'];
    }
}
