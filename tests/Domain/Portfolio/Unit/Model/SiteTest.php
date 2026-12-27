<?php

declare(strict_types=1);

namespace App\Tests\Domain\Portfolio\Unit\Model;

use App\Domain\Portfolio\Event\SiteClickedEvent;
use App\Domain\Portfolio\Event\SiteCreatedEvent;
use App\Domain\Portfolio\Event\SiteDeletedEvent;
use App\Domain\Portfolio\Event\SiteImageReplacedEvent;
use App\Domain\Portfolio\Event\SitePublishedEvent;
use App\Domain\Portfolio\Event\SiteRevisedEvent;
use App\Domain\Portfolio\Event\SiteUnpublishedEvent;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteDate;
use App\Domain\Portfolio\ValueObject\SiteDescription;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\Portfolio\ValueObject\SiteRole;
use App\Domain\Portfolio\ValueObject\SiteTechnology;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use App\Domain\Portfolio\ValueObject\SiteUrl;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;

final class SiteTest extends TestCase
{
    private const string SITE_ID = '550e8400-e29b-41d4-a716-446655440000';

    public function testCreateBuildsAnUnpublishedSite(): void
    {
        $now = new DateTimeImmutable('2025-01-01 10:00:00');

        $site = $this->createSite($now);

        $this->assertTrue($site->getId()->equals(SiteId::fromString(self::SITE_ID)));
        $this->assertSame('Concours Outremer', $site->getTitle()->toString());
        $this->assertSame('concours-outremer', $site->getSlug()->toString());
        $this->assertSame('http://www.concours-outremer.org', $site->getUrl()->toString());
        $this->assertSame('2011-03-31', $site->getDate()->toString());
        $this->assertSame(['en' => 'Developer', 'fr' => 'Développeur'], $site->getRole()->toArray());
        $this->assertSame('PHP, SQL', $site->getTechnology()->toString());
        $this->assertSame(['en' => 'A contest.', 'fr' => 'Un concours.'], $site->getDescription()->toArray());
        $this->assertFalse($site->isPublished());
        $this->assertSame(0, $site->getClickCount());
        $this->assertNull($site->getImageName());
        $this->assertSame($now, $site->getCreatedAt());
        $this->assertSame($now, $site->getUpdatedAt());
    }

    public function testCreateRecordsSiteCreatedEvent(): void
    {
        $now = new DateTimeImmutable('2025-01-01 10:00:00');

        $events = $this->createSite($now)->getDomainEvents();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(SiteCreatedEvent::class, $events[0]);
        $this->assertTrue($events[0]->getSiteId()->equals(SiteId::fromString(self::SITE_ID)));
        $this->assertSame(self::SITE_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame('community.portfolio.site.created', $events[0]->eventName());
    }

    public function testReconstituteRestoresTheStateWithoutEvents(): void
    {
        $createdAt = new DateTimeImmutable('2024-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2024-06-01 10:00:00');

        $site = Site::reconstitute(
            id: SiteId::fromString(self::SITE_ID),
            title: SiteTitle::fromString('Concours Outremer'),
            slug: Slug::fromString('concours-outremer'),
            url: SiteUrl::fromString('http://www.concours-outremer.org'),
            date: SiteDate::fromString('2011-03-31'),
            role: SiteRole::fromTranslations(['en' => 'Developer']),
            technology: SiteTechnology::fromString('PHP, SQL'),
            description: SiteDescription::fromTranslations(['en' => 'A contest.']),
            published: true,
            clickCount: 1234,
            imageName: 'xmkth4zqg70oic5zqtfr7okyv5aeljmd.jpg',
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );

        $this->assertTrue($site->isPublished());
        $this->assertSame(1234, $site->getClickCount());
        $this->assertSame('xmkth4zqg70oic5zqtfr7okyv5aeljmd.jpg', $site->getImageName());
        $this->assertSame($createdAt, $site->getCreatedAt());
        $this->assertSame($updatedAt, $site->getUpdatedAt());
        $this->assertSame([], $site->getDomainEvents());
    }

    public function testReviseChangesTheGivenFieldsOnly(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $now = new DateTimeImmutable('2025-02-01 10:00:00');
        $site = $this->createSite($createdAt);
        $site->clearDomainEvents();

        $site->revise(
            title: SiteTitle::fromString('Concours Outre-mer'),
            slug: Slug::fromString('concours-outre-mer'),
            url: null,
            date: null,
            role: SiteRole::fromTranslations(['en' => 'Lead developer']),
            technology: null,
            description: null,
            now: $now,
        );

        $this->assertSame('Concours Outre-mer', $site->getTitle()->toString());
        $this->assertSame('concours-outre-mer', $site->getSlug()->toString());
        $this->assertSame(['en' => 'Lead developer'], $site->getRole()->toArray());
        $this->assertSame('http://www.concours-outremer.org', $site->getUrl()->toString());
        $this->assertSame('PHP, SQL', $site->getTechnology()->toString());
        $this->assertSame(['en' => 'A contest.', 'fr' => 'Un concours.'], $site->getDescription()->toArray());
        $this->assertSame($createdAt, $site->getCreatedAt());
        $this->assertSame($now, $site->getUpdatedAt());
    }

    public function testReviseRecordsSiteRevisedEvent(): void
    {
        $now = new DateTimeImmutable('2025-02-01 10:00:00');
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));
        $site->clearDomainEvents();

        $site->revise(null, null, SiteUrl::fromString('https://concours-outremer.org'), null, null, null, null, $now);

        $events = $site->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(SiteRevisedEvent::class, $events[0]);
        $this->assertSame(self::SITE_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame('community.portfolio.site.revised', $events[0]->eventName());
    }

    public function testReviseChangesTheDate(): void
    {
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));
        $site->clearDomainEvents();

        $site->revise(null, null, null, SiteDate::fromString('2012-04-01'), null, null, null, new DateTimeImmutable('2025-02-01'));

        $this->assertSame('2012-04-01', $site->getDate()->toString());
        $this->assertCount(1, $site->getDomainEvents());
    }

    public function testReviseWithoutChangeRecordsNothing(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $site = $this->createSite($createdAt);
        $site->clearDomainEvents();

        $site->revise(
            title: SiteTitle::fromString('Concours Outremer'),
            slug: Slug::fromString('concours-outremer'),
            url: SiteUrl::fromString('http://www.concours-outremer.org'),
            date: SiteDate::fromString('2011-03-31'),
            role: SiteRole::fromTranslations(['fr' => 'Développeur', 'en' => 'Developer']),
            technology: SiteTechnology::fromString('PHP, SQL'),
            description: SiteDescription::fromTranslations(['en' => 'A contest.', 'fr' => 'Un concours.']),
            now: new DateTimeImmutable('2025-02-01 10:00:00'),
        );

        $this->assertSame([], $site->getDomainEvents());
        $this->assertSame($createdAt, $site->getUpdatedAt());
    }

    public function testReviseRefusesATitleWithoutItsSlug(): void
    {
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));

        $this->expectException(LogicException::class);

        $site->revise(SiteTitle::fromString('Autre titre'), null, null, null, null, null, null, new DateTimeImmutable('2025-02-01'));
    }

    public function testPublishMakesTheSiteVisibleAndRecordsAnEvent(): void
    {
        $now = new DateTimeImmutable('2025-02-01 10:00:00');
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));
        $site->clearDomainEvents();

        $site->publish($now);

        $this->assertTrue($site->isPublished());
        $this->assertSame($now, $site->getUpdatedAt());
        $events = $site->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(SitePublishedEvent::class, $events[0]);
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame('community.portfolio.site.published', $events[0]->eventName());
    }

    public function testPublishAnAlreadyPublishedSiteRecordsNothing(): void
    {
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));
        $site->publish(new DateTimeImmutable('2025-02-01'));
        $site->clearDomainEvents();

        $site->publish(new DateTimeImmutable('2025-03-01'));

        $this->assertSame([], $site->getDomainEvents());
        $this->assertSame('2025-02-01', $site->getUpdatedAt()->format('Y-m-d'));
    }

    public function testUnpublishHidesTheSiteAndRecordsAnEvent(): void
    {
        $now = new DateTimeImmutable('2025-03-01 10:00:00');
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));
        $site->publish(new DateTimeImmutable('2025-02-01'));
        $site->clearDomainEvents();

        $site->unpublish($now);

        $this->assertFalse($site->isPublished());
        $this->assertSame($now, $site->getUpdatedAt());
        $events = $site->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(SiteUnpublishedEvent::class, $events[0]);
        $this->assertSame('community.portfolio.site.unpublished', $events[0]->eventName());
    }

    public function testUnpublishAnUnpublishedSiteRecordsNothing(): void
    {
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));
        $site->clearDomainEvents();

        $site->unpublish(new DateTimeImmutable('2025-02-01'));

        $this->assertSame([], $site->getDomainEvents());
    }

    public function testReplaceImageStoresTheNameAndRecordsAnEvent(): void
    {
        $now = new DateTimeImmutable('2025-02-01 10:00:00');
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));
        $site->clearDomainEvents();

        $site->replaceImage('0123456789abcdef0123456789abcdef.png', $now);

        $this->assertSame('0123456789abcdef0123456789abcdef.png', $site->getImageName());
        $this->assertSame($now, $site->getUpdatedAt());
        $events = $site->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(SiteImageReplacedEvent::class, $events[0]);
        $this->assertSame('community.portfolio.site.image_replaced', $events[0]->eventName());
    }

    public function testRecordClickRecordsTheFactWithoutRevisingTheSite(): void
    {
        $publishedAt = new DateTimeImmutable('2025-02-01 10:00:00');
        $now = new DateTimeImmutable('2025-03-01 10:00:00');
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));
        $site->publish($publishedAt);
        $site->clearDomainEvents();

        $site->recordClick($now);

        $events = $site->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(SiteClickedEvent::class, $events[0]);
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame(0, $site->getClickCount(), 'Le compteur est écrit par le repository.');
        $this->assertSame($publishedAt, $site->getUpdatedAt());
    }

    public function testRecordClickRefusesAnUnpublishedSite(): void
    {
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));
        $site->clearDomainEvents();

        try {
            $site->recordClick(new DateTimeImmutable('2025-02-01 10:00:00'));
            self::fail('An unpublished site should not be visited.');
        } catch (SiteNotFoundException) {
            $this->assertSame([], $site->getDomainEvents());
        }
    }

    public function testDeleteRecordsSiteDeletedEvent(): void
    {
        $now = new DateTimeImmutable('2025-02-01 10:00:00');
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));
        $site->clearDomainEvents();

        $site->delete($now);

        $events = $site->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(SiteDeletedEvent::class, $events[0]);
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame('community.portfolio.site.deleted', $events[0]->eventName());
    }

    public function testAnUnpublishedSiteIsVisibleOnlyToWhoCanSeeUnpublishedSites(): void
    {
        $site = $this->createSite(new DateTimeImmutable('2025-01-01 10:00:00'));

        $this->assertFalse($site->isVisibleTo(false));
        $this->assertTrue($site->isVisibleTo(true));

        $site->publish(new DateTimeImmutable('2025-02-01'));

        $this->assertTrue($site->isVisibleTo(false));
    }

    public function testReconstituteRefusesNegativeClicks(): void
    {
        $now = new DateTimeImmutable('2025-01-01 10:00:00');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A site cannot have -1 clicks.');

        Site::reconstitute(
            id: SiteId::fromString(self::SITE_ID),
            title: SiteTitle::fromString('Concours Outremer'),
            slug: Slug::fromString('concours-outremer'),
            url: SiteUrl::fromString('http://www.concours-outremer.org'),
            date: SiteDate::fromString('2011-03-31'),
            role: SiteRole::fromTranslations(['en' => 'Developer']),
            technology: SiteTechnology::fromString('PHP, SQL'),
            description: SiteDescription::fromTranslations(['en' => 'A contest.']),
            published: false,
            clickCount: -1,
            imageName: null,
            createdAt: $now,
            updatedAt: $now,
        );
    }

    private function createSite(DateTimeImmutable $now): Site
    {
        return Site::create(
            id: SiteId::fromString(self::SITE_ID),
            title: SiteTitle::fromString('Concours Outremer'),
            slug: Slug::fromString('concours-outremer'),
            url: SiteUrl::fromString('http://www.concours-outremer.org'),
            date: SiteDate::fromString('2011-03-31'),
            role: SiteRole::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur']),
            technology: SiteTechnology::fromString('PHP, SQL'),
            description: SiteDescription::fromTranslations(['en' => 'A contest.', 'fr' => 'Un concours.']),
            now: $now,
        );
    }
}
