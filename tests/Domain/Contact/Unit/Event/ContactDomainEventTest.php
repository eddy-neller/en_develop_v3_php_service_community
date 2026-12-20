<?php

declare(strict_types=1);

namespace App\Tests\Domain\Contact\Unit\Event;

use App\Domain\Contact\Event\ContactAcceptedEvent;
use App\Domain\Contact\Event\ContactDeletedEvent;
use App\Domain\Contact\Event\ContactDomainEventInterface;
use App\Domain\Contact\Event\ContactIgnoredEvent;
use App\Domain\Contact\Event\ContactRequestedEvent;
use App\Domain\Contact\ValueObject\ContactId;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun des événements du module Contact : chacun désigne la demande qui l'a émis, porte
 * l'instant du fait et garde son nom — l'outbox s'appuie dessus. Aucun ne nomme les deux membres :
 * aucune réaction n'en a besoin.
 *
 * Les événements sont construits dans le test, pas dans le fournisseur : PHPUnit ne mesure pas
 * la couverture pendant un `#[DataProvider]` (docs/coverage.md).
 */
final class ContactDomainEventTest extends TestCase
{
    private const string AGGREGATE_ID = '550e8400-e29b-41d4-a716-446655440043';

    /**
     * @param Closure(ContactId, DateTimeImmutable): ContactDomainEventInterface $factory
     */
    #[DataProvider('events')]
    public function testEventDescribesTheFactOfItsContact(Closure $factory, string $expectedName): void
    {
        $contactId = ContactId::fromString(self::AGGREGATE_ID);
        $occurredOn = new DateTimeImmutable('2026-12-20 10:00:00');

        $event = $factory($contactId, $occurredOn);

        $this->assertSame($contactId, $event->getContactId());
        $this->assertSame(self::AGGREGATE_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(ContactId, DateTimeImmutable): ContactDomainEventInterface, string}>
     */
    public static function events(): iterable
    {
        yield 'accepted' => [static fn (ContactId $id, DateTimeImmutable $at): ContactDomainEventInterface => new ContactAcceptedEvent($id, $at), 'community.contact.accepted'];
        yield 'deleted' => [static fn (ContactId $id, DateTimeImmutable $at): ContactDomainEventInterface => new ContactDeletedEvent($id, $at), 'community.contact.deleted'];
        yield 'ignored' => [static fn (ContactId $id, DateTimeImmutable $at): ContactDomainEventInterface => new ContactIgnoredEvent($id, $at), 'community.contact.ignored'];
        yield 'requested' => [static fn (ContactId $id, DateTimeImmutable $at): ContactDomainEventInterface => new ContactRequestedEvent($id, $at), 'community.contact.requested'];
    }
}
