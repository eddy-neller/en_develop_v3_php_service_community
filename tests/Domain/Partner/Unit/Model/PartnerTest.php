<?php

declare(strict_types=1);

namespace App\Tests\Domain\Partner\Unit\Model;

use App\Domain\Partner\Event\PartnerClickedEvent;
use App\Domain\Partner\Event\PartnerCreatedEvent;
use App\Domain\Partner\Event\PartnerDeletedEvent;
use App\Domain\Partner\Event\PartnerImageReplacedEvent;
use App\Domain\Partner\Event\PartnerOwnerChangedEvent;
use App\Domain\Partner\Event\PartnerOwnerForgottenEvent;
use App\Domain\Partner\Event\PartnerPublishedEvent;
use App\Domain\Partner\Event\PartnerRevisedEvent;
use App\Domain\Partner\Event\PartnerUnpublishedEvent;
use App\Domain\Partner\Exception\PartnerDomainException;
use App\Domain\Partner\Exception\PartnerImageEditDeniedException;
use App\Domain\Partner\Exception\PartnerImageRequiredException;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerDescription;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Domain\Partner\ValueObject\PartnerTitle;
use App\Domain\Partner\ValueObject\PartnerUrl;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PartnerTest extends TestCase
{
    private const string PARTNER_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OWNER_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440022';

    public function testCreateBuildsAnUnpublishedPartnerOwnedByItsProposer(): void
    {
        $now = new DateTimeImmutable('2026-01-01 10:00:00');

        $partner = $this->createPartner($now);

        $this->assertTrue($partner->getId()->equals(PartnerId::fromString(self::PARTNER_ID)));
        $this->assertSame(self::OWNER_ID, $partner->getOwnerId()?->toString());
        $this->assertSame('Café Crème', $partner->getTitle()->toString());
        $this->assertSame('cafe-creme', $partner->getSlug()->toString());
        $this->assertSame('https://www.cafe-creme.fr', $partner->getUrl()->toString());
        $this->assertSame(['en' => 'A coffee shop.', 'fr' => 'Un café.'], $partner->getDescription()->toArray());
        $this->assertFalse($partner->isPublished());
        $this->assertSame(0, $partner->getClickCount());
        $this->assertNull($partner->getImageName());
        $this->assertSame($now, $partner->getCreatedAt());
        $this->assertSame($now, $partner->getUpdatedAt());

        $events = $partner->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(PartnerCreatedEvent::class, $events[0]);
        $this->assertSame(self::PARTNER_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
    }

    public function testReconstituteRestoresTheStateWithoutEvents(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2025-06-01 10:00:00');

        $partner = $this->reconstitutePartner(ownerId: null, published: true, createdAt: $createdAt, updatedAt: $updatedAt);

        $this->assertNull($partner->getOwnerId());
        $this->assertTrue($partner->isPublished());
        $this->assertSame(1234, $partner->getClickCount());
        $this->assertSame('0123456789abcdef0123456789abcdef.png', $partner->getImageName());
        $this->assertSame($createdAt, $partner->getCreatedAt());
        $this->assertSame($updatedAt, $partner->getUpdatedAt());
        $this->assertSame([], $partner->getDomainEvents());
    }

    public function testReconstituteRefusesNegativeClicks(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A partner cannot have -1 clicks.');

        $this->reconstitutePartner(clickCount: -1);
    }

    public function testReviseChangesTheGivenFieldsOnly(): void
    {
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $partner = $this->createPartner($createdAt);
        $partner->clearDomainEvents();

        $partner->revise(PartnerTitle::fromString('Café Noir'), Slug::fromString('cafe-noir'), null, null, $now);

        $this->assertSame('Café Noir', $partner->getTitle()->toString());
        $this->assertSame('cafe-noir', $partner->getSlug()->toString());
        $this->assertSame('https://www.cafe-creme.fr', $partner->getUrl()->toString());
        $this->assertSame(['en' => 'A coffee shop.', 'fr' => 'Un café.'], $partner->getDescription()->toArray());
        $this->assertSame($createdAt, $partner->getCreatedAt());
        $this->assertSame($now, $partner->getUpdatedAt());

        $events = $partner->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(PartnerRevisedEvent::class, $events[0]);
        $this->assertSame($now, $events[0]->occurredOn());
    }

    public function testReviseChangesTheUrlAndTheDescription(): void
    {
        $partner = $this->createPartner(new DateTimeImmutable('2026-01-01 10:00:00'));
        $partner->clearDomainEvents();

        $partner->revise(
            null,
            null,
            PartnerUrl::fromString('https://www.cafe-noir.fr'),
            PartnerDescription::fromTranslations(['en' => 'Closed.']),
            new DateTimeImmutable('2026-02-01'),
        );

        $this->assertSame('https://www.cafe-noir.fr', $partner->getUrl()->toString());
        $this->assertSame(['en' => 'Closed.'], $partner->getDescription()->toArray());
        $this->assertCount(1, $partner->getDomainEvents(), 'Une correction est un seul fait, quel que soit le nombre de champs.');
    }

    public function testReviseWithoutChangeRecordsNothing(): void
    {
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $partner = $this->createPartner($createdAt);
        $partner->clearDomainEvents();

        $partner->revise(
            PartnerTitle::fromString('Café Crème'),
            Slug::fromString('cafe-creme'),
            PartnerUrl::fromString('https://www.cafe-creme.fr'),
            PartnerDescription::fromTranslations(['fr' => 'Un café.', 'en' => 'A coffee shop.']),
            new DateTimeImmutable('2026-02-01'),
        );

        $this->assertSame([], $partner->getDomainEvents());
        $this->assertSame($createdAt, $partner->getUpdatedAt());
    }

    public function testReviseRefusesATitleWithoutItsSlug(): void
    {
        $partner = $this->createPartner(new DateTimeImmutable('2026-01-01 10:00:00'));

        $this->expectException(LogicException::class);

        $partner->revise(PartnerTitle::fromString('Autre titre'), null, null, null, new DateTimeImmutable('2026-02-01'));
    }

    public function testPublishThenUnpublishRecordEachChangeOnce(): void
    {
        $publishedAt = new DateTimeImmutable('2026-02-01 10:00:00');
        $unpublishedAt = new DateTimeImmutable('2026-03-01 10:00:00');
        $partner = $this->createPartner(new DateTimeImmutable('2026-01-01 10:00:00'));
        $partner->replaceImage('0123456789abcdef0123456789abcdef.png', new DateTimeImmutable('2026-01-15 10:00:00'));
        $partner->clearDomainEvents();

        $partner->unpublish($publishedAt);
        $this->assertSame([], $partner->getDomainEvents(), 'Dépublier un partenaire en attente ne change rien.');

        $partner->publish($publishedAt);
        $partner->publish($unpublishedAt);
        $this->assertTrue($partner->isPublished());
        $this->assertSame($publishedAt, $partner->getUpdatedAt());

        $partner->unpublish($unpublishedAt);
        $this->assertFalse($partner->isPublished());
        $this->assertSame($unpublishedAt, $partner->getUpdatedAt());

        $events = $partner->getDomainEvents();
        $this->assertCount(2, $events);
        $this->assertInstanceOf(PartnerPublishedEvent::class, $events[0]);
        $this->assertInstanceOf(PartnerUnpublishedEvent::class, $events[1]);
    }

    public function testPublishRefusesAPartnerWithoutImage(): void
    {
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $partner = $this->createPartner($createdAt);
        $partner->clearDomainEvents();

        try {
            $partner->publish(new DateTimeImmutable('2026-02-01 10:00:00'));
            $this->fail('Un partenaire sans image ne se publie pas.');
        } catch (PartnerImageRequiredException $exception) {
            $this->assertSame('A partner cannot be published without an image.', $exception->getMessage());
        }

        $this->assertFalse($partner->isPublished());
        $this->assertSame($createdAt, $partner->getUpdatedAt());
        $this->assertSame([], $partner->getDomainEvents());
    }

    public function testReplaceImageStoresTheNameAndRecordsAnEvent(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $partner = $this->createPartner(new DateTimeImmutable('2026-01-01 10:00:00'));
        $partner->clearDomainEvents();

        $partner->replaceImage('0123456789abcdef0123456789abcdef.png', $now);

        $this->assertSame('0123456789abcdef0123456789abcdef.png', $partner->getImageName());
        $this->assertSame($now, $partner->getUpdatedAt());
        $this->assertCount(1, $partner->getDomainEvents());
        $this->assertInstanceOf(PartnerImageReplacedEvent::class, $partner->getDomainEvents()[0]);
    }

    public function testForgetOwnerKeepsThePartnerAsItIs(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $partner = $this->reconstitutePartner(published: true);

        $partner->forgetOwner($now);

        $this->assertNull($partner->getOwnerId());
        $this->assertTrue($partner->isPublished());
        $this->assertSame($now, $partner->getUpdatedAt());
        $this->assertCount(1, $partner->getDomainEvents());
        $this->assertInstanceOf(PartnerOwnerForgottenEvent::class, $partner->getDomainEvents()[0]);
    }

    public function testForgetOwnerTwiceRecordsNothingMore(): void
    {
        $first = new DateTimeImmutable('2026-02-01 10:00:00');
        $partner = $this->reconstitutePartner();
        $partner->forgetOwner($first);

        $partner->forgetOwner(new DateTimeImmutable('2026-03-01 10:00:00'));

        $this->assertCount(1, $partner->getDomainEvents());
        $this->assertSame($first, $partner->getUpdatedAt());
    }

    public function testChangeOwnerHandsThePartnerOverToAnotherAccount(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $partner = $this->reconstitutePartner(published: true);

        $partner->changeOwner(PartnerOwnerId::fromString(self::OTHER_ID), $now);

        $this->assertSame(self::OTHER_ID, $partner->getOwnerId()?->toString());
        $this->assertTrue($partner->isPublished());
        $this->assertSame($now, $partner->getUpdatedAt());
        $this->assertCount(1, $partner->getDomainEvents());
        $this->assertInstanceOf(PartnerOwnerChangedEvent::class, $partner->getDomainEvents()[0]);
        $this->assertSame($now, $partner->getDomainEvents()[0]->occurredOn());
    }

    public function testChangeOwnerGivesAnOwnerBackToAPartnerLeftWithoutOne(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $partner = $this->reconstitutePartner(ownerId: null);

        $partner->changeOwner(PartnerOwnerId::fromString(self::OTHER_ID), $now);

        $this->assertSame(self::OTHER_ID, $partner->getOwnerId()?->toString());
        $this->assertCount(1, $partner->getDomainEvents());
        $this->assertInstanceOf(PartnerOwnerChangedEvent::class, $partner->getDomainEvents()[0]);
    }

    public function testChangeOwnerToTheSameAccountRecordsNothing(): void
    {
        $updatedAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $partner = $this->reconstitutePartner(updatedAt: $updatedAt);

        $partner->changeOwner(PartnerOwnerId::fromString(self::OWNER_ID), new DateTimeImmutable('2026-02-01 10:00:00'));

        $this->assertSame(self::OWNER_ID, $partner->getOwnerId()?->toString());
        $this->assertSame($updatedAt, $partner->getUpdatedAt());
        $this->assertSame([], $partner->getDomainEvents());
    }

    public function testRecordClickRecordsTheFactWithoutRevisingThePartner(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $partner = $this->reconstitutePartner(published: true);

        $partner->recordClick($now);

        $events = $partner->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(PartnerClickedEvent::class, $events[0]);
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame(1234, $partner->getClickCount(), 'Le compteur est écrit par le repository.');
        $this->assertEquals(new DateTimeImmutable('2026-01-01 10:00:00'), $partner->getUpdatedAt());
    }

    public function testRecordClickRefusesAPendingPartner(): void
    {
        $partner = $this->reconstitutePartner(published: false);

        try {
            $partner->recordClick(new DateTimeImmutable('2026-02-01 10:00:00'));
            self::fail('A pending partner should not be visited.');
        } catch (PartnerNotFoundException) {
            $this->assertSame([], $partner->getDomainEvents());
        }
    }

    public function testDeleteRecordsPartnerDeletedEvent(): void
    {
        $partner = $this->createPartner(new DateTimeImmutable('2026-01-01 10:00:00'));
        $partner->clearDomainEvents();

        $partner->delete(new DateTimeImmutable('2026-02-01 10:00:00'));

        $this->assertCount(1, $partner->getDomainEvents());
        $this->assertInstanceOf(PartnerDeletedEvent::class, $partner->getDomainEvents()[0]);
    }

    public static function provideVisibility(): iterable
    {
        yield 'published, anonymous' => [true, self::OWNER_ID, null, false, true];
        yield 'published, another member' => [true, self::OWNER_ID, self::OTHER_ID, false, true];
        yield 'pending, anonymous' => [false, self::OWNER_ID, null, false, false];
        yield 'pending, another member' => [false, self::OWNER_ID, self::OTHER_ID, false, false];
        yield 'pending, its owner' => [false, self::OWNER_ID, self::OWNER_ID, false, true];
        yield 'pending, administrator' => [false, self::OWNER_ID, self::OTHER_ID, true, true];
        yield 'pending without owner, anonymous' => [false, null, null, false, false];
        yield 'pending without owner, former owner' => [false, null, self::OWNER_ID, false, false];
        yield 'pending without owner, administrator' => [false, null, self::OTHER_ID, true, true];
    }

    #[DataProvider('provideVisibility')]
    public function testAPendingPartnerIsVisibleOnlyToItsOwnerAndAdministrators(
        bool $published,
        ?string $ownerId,
        ?string $viewerId,
        bool $canSeeUnpublished,
        bool $expected,
    ): void {
        $partner = $this->reconstitutePartner(ownerId: $ownerId, published: $published);
        $viewer = null !== $viewerId ? PartnerOwnerId::fromString($viewerId) : null;

        $this->assertSame($expected, $partner->isVisibleTo($viewer, $canSeeUnpublished));
    }

    /**
     * @return iterable<string, array{bool, ?string, bool}>
     */
    public static function provideAllowedIllustrators(): iterable
    {
        yield 'pending, its owner' => [false, self::OWNER_ID, false];
        yield 'pending, administrator' => [false, self::OTHER_ID, true];
        yield 'published, administrator' => [true, self::OTHER_ID, true];
    }

    #[DataProvider('provideAllowedIllustrators')]
    public function testTheOwnerOfAPendingPartnerAndAdministratorsReplaceItsImage(bool $published, ?string $editorId, bool $isAdministrator): void
    {
        $this->expectNotToPerformAssertions();

        $this->reconstitutePartner(published: $published)->assertImageReplaceableBy($this->ownerId($editorId), $isAdministrator);
    }

    /**
     * @return iterable<string, array{bool, ?string, ?string, class-string<PartnerDomainException>}>
     */
    public static function provideRefusedIllustrators(): iterable
    {
        yield 'published, its owner' => [true, self::OWNER_ID, self::OWNER_ID, PartnerImageEditDeniedException::class];
        yield 'published, another member' => [true, self::OWNER_ID, self::OTHER_ID, PartnerImageEditDeniedException::class];
        yield 'pending, another member' => [false, self::OWNER_ID, self::OTHER_ID, PartnerNotFoundException::class];
        yield 'pending, anonymous' => [false, self::OWNER_ID, null, PartnerNotFoundException::class];
        yield 'pending without owner, former owner' => [false, null, self::OWNER_ID, PartnerNotFoundException::class];
    }

    /**
     * @param class-string<PartnerDomainException> $exception
     */
    #[DataProvider('provideRefusedIllustrators')]
    public function testTheOthersDoNotReplaceTheImage(bool $published, ?string $ownerId, ?string $editorId, string $exception): void
    {
        $partner = $this->reconstitutePartner(ownerId: $ownerId, published: $published);

        $this->expectException($exception);

        $partner->assertImageReplaceableBy($this->ownerId($editorId), false);
    }

    private function ownerId(?string $id): ?PartnerOwnerId
    {
        return null !== $id ? PartnerOwnerId::fromString($id) : null;
    }

    private function createPartner(DateTimeImmutable $now): Partner
    {
        return Partner::create(
            id: PartnerId::fromString(self::PARTNER_ID),
            ownerId: PartnerOwnerId::fromString(self::OWNER_ID),
            title: PartnerTitle::fromString('Café Crème'),
            slug: Slug::fromString('cafe-creme'),
            url: PartnerUrl::fromString('https://www.cafe-creme.fr'),
            description: PartnerDescription::fromTranslations(['en' => 'A coffee shop.', 'fr' => 'Un café.']),
            now: $now,
        );
    }

    private function reconstitutePartner(
        ?string $ownerId = self::OWNER_ID,
        bool $published = false,
        DateTimeImmutable $createdAt = new DateTimeImmutable('2026-01-01 10:00:00'),
        DateTimeImmutable $updatedAt = new DateTimeImmutable('2026-01-01 10:00:00'),
        int $clickCount = 1234,
    ): Partner {
        return Partner::reconstitute(
            id: PartnerId::fromString(self::PARTNER_ID),
            ownerId: null !== $ownerId ? PartnerOwnerId::fromString($ownerId) : null,
            title: PartnerTitle::fromString('Café Crème'),
            slug: Slug::fromString('cafe-creme'),
            url: PartnerUrl::fromString('https://www.cafe-creme.fr'),
            description: PartnerDescription::fromTranslations(['en' => 'A coffee shop.']),
            published: $published,
            clickCount: $clickCount,
            imageName: '0123456789abcdef0123456789abcdef.png',
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }
}
