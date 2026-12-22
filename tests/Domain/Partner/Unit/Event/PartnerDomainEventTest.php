<?php

declare(strict_types=1);

namespace App\Tests\Domain\Partner\Unit\Event;

use App\Domain\Partner\Event\PartnerClickedEvent;
use App\Domain\Partner\Event\PartnerCreatedEvent;
use App\Domain\Partner\Event\PartnerDeletedEvent;
use App\Domain\Partner\Event\PartnerDomainEventInterface;
use App\Domain\Partner\Event\PartnerImageReplacedEvent;
use App\Domain\Partner\Event\PartnerOwnerChangedEvent;
use App\Domain\Partner\Event\PartnerOwnerForgottenEvent;
use App\Domain\Partner\Event\PartnerPublishedEvent;
use App\Domain\Partner\Event\PartnerRevisedEvent;
use App\Domain\Partner\Event\PartnerUnpublishedEvent;
use App\Domain\Partner\ValueObject\PartnerId;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun des événements du module Partner : chacun désigne le partenaire qui l'a émis, porte
 * l'instant du fait et garde son nom — l'outbox et les tags de cache s'appuient dessus.
 *
 * Les événements sont construits dans le test, pas dans le fournisseur : PHPUnit ne mesure pas
 * la couverture pendant un `#[DataProvider]` (docs/coverage.md).
 */
final class PartnerDomainEventTest extends TestCase
{
    private const string AGGREGATE_ID = '550e8400-e29b-41d4-a716-446655440043';

    /**
     * @param Closure(PartnerId, DateTimeImmutable): PartnerDomainEventInterface $factory
     */
    #[DataProvider('events')]
    public function testEventDescribesTheFactOfItsAggregate(Closure $factory, string $expectedName): void
    {
        $partnerId = PartnerId::fromString(self::AGGREGATE_ID);
        $occurredOn = new DateTimeImmutable('2026-12-15 10:00:00');

        $event = $factory($partnerId, $occurredOn);

        $this->assertSame($partnerId, $event->getPartnerId());
        $this->assertSame(self::AGGREGATE_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(PartnerId, DateTimeImmutable): PartnerDomainEventInterface, string}>
     */
    public static function events(): iterable
    {
        yield 'clicked' => [static fn (PartnerId $id, DateTimeImmutable $at): PartnerDomainEventInterface => new PartnerClickedEvent($id, $at), 'community.partner.clicked'];
        yield 'created' => [static fn (PartnerId $id, DateTimeImmutable $at): PartnerDomainEventInterface => new PartnerCreatedEvent($id, $at), 'community.partner.created'];
        yield 'deleted' => [static fn (PartnerId $id, DateTimeImmutable $at): PartnerDomainEventInterface => new PartnerDeletedEvent($id, $at), 'community.partner.deleted'];
        yield 'image replaced' => [static fn (PartnerId $id, DateTimeImmutable $at): PartnerDomainEventInterface => new PartnerImageReplacedEvent($id, $at), 'community.partner.image_replaced'];
        yield 'owner changed' => [static fn (PartnerId $id, DateTimeImmutable $at): PartnerDomainEventInterface => new PartnerOwnerChangedEvent($id, $at), 'community.partner.owner_changed'];
        yield 'owner forgotten' => [static fn (PartnerId $id, DateTimeImmutable $at): PartnerDomainEventInterface => new PartnerOwnerForgottenEvent($id, $at), 'community.partner.owner_forgotten'];
        yield 'published' => [static fn (PartnerId $id, DateTimeImmutable $at): PartnerDomainEventInterface => new PartnerPublishedEvent($id, $at), 'community.partner.published'];
        yield 'revised' => [static fn (PartnerId $id, DateTimeImmutable $at): PartnerDomainEventInterface => new PartnerRevisedEvent($id, $at), 'community.partner.revised'];
        yield 'unpublished' => [static fn (PartnerId $id, DateTimeImmutable $at): PartnerDomainEventInterface => new PartnerUnpublishedEvent($id, $at), 'community.partner.unpublished'];
    }
}
