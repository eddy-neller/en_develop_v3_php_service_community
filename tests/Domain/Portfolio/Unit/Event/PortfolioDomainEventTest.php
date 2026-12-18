<?php

declare(strict_types=1);

namespace App\Tests\Domain\Portfolio\Unit\Event;

use App\Domain\Portfolio\Event\PortfolioDomainEventInterface;
use App\Domain\Portfolio\Event\SiteClickedEvent;
use App\Domain\Portfolio\Event\SiteCreatedEvent;
use App\Domain\Portfolio\Event\SiteDeletedEvent;
use App\Domain\Portfolio\Event\SiteImageReplacedEvent;
use App\Domain\Portfolio\Event\SitePublishedEvent;
use App\Domain\Portfolio\Event\SiteRevisedEvent;
use App\Domain\Portfolio\Event\SiteUnpublishedEvent;
use App\Domain\Portfolio\ValueObject\SiteId;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun des événements du portfolio : chacun désigne le site qui l'a émis, porte
 * l'instant du fait et garde son nom — l'outbox et les tags de cache s'appuient dessus.
 *
 * Les événements sont construits dans le test, pas dans le fournisseur : PHPUnit ne mesure pas
 * la couverture pendant un `#[DataProvider]` (docs/coverage.md).
 */
final class PortfolioDomainEventTest extends TestCase
{
    private const string AGGREGATE_ID = '550e8400-e29b-41d4-a716-446655440043';

    /**
     * @param Closure(SiteId, DateTimeImmutable): PortfolioDomainEventInterface $factory
     */
    #[DataProvider('events')]
    public function testEventDescribesTheFactOfItsAggregate(Closure $factory, string $expectedName): void
    {
        $siteId = SiteId::fromString(self::AGGREGATE_ID);
        $occurredOn = new DateTimeImmutable('2026-12-15 10:00:00');

        $event = $factory($siteId, $occurredOn);

        $this->assertSame($siteId, $event->getSiteId());
        $this->assertSame(self::AGGREGATE_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(SiteId, DateTimeImmutable): PortfolioDomainEventInterface, string}>
     */
    public static function events(): iterable
    {
        yield 'clicked' => [static fn (SiteId $id, DateTimeImmutable $at): PortfolioDomainEventInterface => new SiteClickedEvent($id, $at), 'community.portfolio.site.clicked'];
        yield 'created' => [static fn (SiteId $id, DateTimeImmutable $at): PortfolioDomainEventInterface => new SiteCreatedEvent($id, $at), 'community.portfolio.site.created'];
        yield 'deleted' => [static fn (SiteId $id, DateTimeImmutable $at): PortfolioDomainEventInterface => new SiteDeletedEvent($id, $at), 'community.portfolio.site.deleted'];
        yield 'image replaced' => [static fn (SiteId $id, DateTimeImmutable $at): PortfolioDomainEventInterface => new SiteImageReplacedEvent($id, $at), 'community.portfolio.site.image_replaced'];
        yield 'published' => [static fn (SiteId $id, DateTimeImmutable $at): PortfolioDomainEventInterface => new SitePublishedEvent($id, $at), 'community.portfolio.site.published'];
        yield 'revised' => [static fn (SiteId $id, DateTimeImmutable $at): PortfolioDomainEventInterface => new SiteRevisedEvent($id, $at), 'community.portfolio.site.revised'];
        yield 'unpublished' => [static fn (SiteId $id, DateTimeImmutable $at): PortfolioDomainEventInterface => new SiteUnpublishedEvent($id, $at), 'community.portfolio.site.unpublished'];
    }
}
