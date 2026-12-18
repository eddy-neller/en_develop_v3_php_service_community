<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Cache;

use App\Application\Gallery\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Jukebox\UseCase\Query\DisplayCategory\DisplayCategoryQuery as JukeboxDisplayCategoryQuery;
use App\Application\Member\UseCase\Query\DisplayMember\DisplayMemberQuery;
use App\Application\Partner\UseCase\Query\DisplayPartner\DisplayPartnerQuery;
use App\Domain\Gallery\Event\CategoryCreatedEvent;
use App\Domain\Gallery\Event\CategoryDeletedEvent;
use App\Domain\Gallery\Event\CategoryMovedEvent;
use App\Domain\Gallery\Event\CategoryRevisedEvent;
use App\Domain\Gallery\Event\ImageDeletedEvent;
use App\Domain\Gallery\Event\ImageFileReplacedEvent;
use App\Domain\Gallery\Event\ImageMovedEvent;
use App\Domain\Gallery\Event\ImageOwnerForgottenEvent;
use App\Domain\Gallery\Event\ImageUploadedEvent;
use App\Domain\Gallery\Event\ImageViewedEvent;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\Guestbook\Event\SignatureDeletedEvent;
use App\Domain\Guestbook\Event\SignatureModeratedEvent;
use App\Domain\Guestbook\Event\SignaturePostedEvent;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\Jukebox\Event\CategoryCreatedEvent as JukeboxCategoryCreatedEvent;
use App\Domain\Jukebox\Event\CategoryDeletedEvent as JukeboxCategoryDeletedEvent;
use App\Domain\Jukebox\Event\CategoryMovedEvent as JukeboxCategoryMovedEvent;
use App\Domain\Jukebox\Event\CategoryRevisedEvent as JukeboxCategoryRevisedEvent;
use App\Domain\Jukebox\Event\SongDeletedEvent;
use App\Domain\Jukebox\Event\SongFileReplacedEvent;
use App\Domain\Jukebox\Event\SongListenedEvent;
use App\Domain\Jukebox\Event\SongMovedEvent;
use App\Domain\Jukebox\Event\SongOwnerForgottenEvent;
use App\Domain\Jukebox\Event\SongRenamedEvent;
use App\Domain\Jukebox\Event\SongUploadedEvent;
use App\Domain\Jukebox\ValueObject\CategoryId as JukeboxCategoryId;
use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\Member\Event\MemberDeletedEvent;
use App\Domain\Member\Event\MemberDomainEventInterface;
use App\Domain\Member\Event\MemberProfileUpdatedEvent;
use App\Domain\Member\Event\MemberProvisionedEvent;
use App\Domain\Member\Event\MemberRenamedEvent;
use App\Domain\Member\Event\MemberUserbarReplacedEvent;
use App\Domain\Member\ValueObject\UserAccountId;
use App\Domain\Partner\Event\PartnerClickedEvent;
use App\Domain\Partner\Event\PartnerCreatedEvent;
use App\Domain\Partner\Event\PartnerDeletedEvent;
use App\Domain\Partner\Event\PartnerImageReplacedEvent;
use App\Domain\Partner\Event\PartnerOwnerForgottenEvent;
use App\Domain\Partner\Event\PartnerPublishedEvent;
use App\Domain\Partner\Event\PartnerRevisedEvent;
use App\Domain\Partner\Event\PartnerUnpublishedEvent;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Portfolio\Event\SiteClickedEvent;
use App\Domain\Portfolio\Event\SiteCreatedEvent;
use App\Domain\Portfolio\Event\SiteDeletedEvent;
use App\Domain\Portfolio\Event\SiteImageReplacedEvent;
use App\Domain\Portfolio\Event\SitePublishedEvent;
use App\Domain\Portfolio\Event\SiteRevisedEvent;
use App\Domain\Portfolio\Event\SiteUnpublishedEvent;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\SharedKernel\Event\DomainEventInterface;
use App\Domain\Survey\Event\QuestionCreatedEvent;
use App\Domain\Survey\Event\QuestionDeletedEvent;
use App\Domain\Survey\Event\QuestionPublishedEvent;
use App\Domain\Survey\Event\QuestionRevisedEvent;
use App\Domain\Survey\Event\QuestionUnpublishedEvent;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Infrastructure\Adapter\Cache\DomainEventCacheTags;
use App\Tests\Domain\SharedKernel\Unit\Event\FakeDomainEvent;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DomainEventCacheTagsTest extends TestCase
{
    public static function provideGuestbookEvents(): iterable
    {
        $id = SignatureId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $now = new DateTimeImmutable('2026-12-13 12:00:00');

        yield 'posted' => [new SignaturePostedEvent($id, $now)];
        yield 'moderated' => [new SignatureModeratedEvent($id, $now)];
        yield 'deleted' => [new SignatureDeletedEvent($id, $now)];
    }

    /**
     * Le tag doit rester celui que posent les deux queries du livre d'or
     * (`DisplaySignatureQuery::CACHE_TAG`) : sans quoi une signature modifiée resterait servie
     * périmée jusqu'à l'expiration du cache.
     */
    #[DataProvider('provideGuestbookEvents')]
    public function testEveryGuestbookEventPurgesTheSignatureQueries(DomainEventInterface $event): void
    {
        $this->assertSame(['guestbook-signatures'], new DomainEventCacheTags()->forEvent($event));
    }

    public static function provideGalleryEvents(): iterable
    {
        $category = CategoryId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $other = CategoryId::fromString('550e8400-e29b-41d4-a716-446655440001');
        $image = ImageId::fromString('550e8400-e29b-41d4-a716-446655440002');
        $now = new DateTimeImmutable('2026-12-18 12:00:00');

        yield 'category created' => [new CategoryCreatedEvent($category, $now)];
        yield 'category revised' => [new CategoryRevisedEvent($category, $now)];
        yield 'category moved' => [new CategoryMovedEvent($category, null, $other, $now)];
        yield 'category deleted' => [new CategoryDeletedEvent($category, $now)];
        yield 'image uploaded' => [new ImageUploadedEvent($image, $now)];
        yield 'image file replaced' => [new ImageFileReplacedEvent($image, $now)];
        yield 'image moved' => [new ImageMovedEvent($image, $category, $other, $now)];
        yield 'image owner forgotten' => [new ImageOwnerForgottenEvent($image, $now)];
        yield 'image deleted' => [new ImageDeletedEvent($image, $now)];
        yield 'image viewed' => [new ImageViewedEvent($image, $now)];
    }

    /**
     * Le tag doit rester celui que posent les quatre queries de la galerie
     * (`DisplayCategoryQuery::CACHE_TAG`) : une image déposée change le total de toute sa branche.
     */
    #[DataProvider('provideGalleryEvents')]
    public function testEveryGalleryEventPurgesTheWholeGallery(DomainEventInterface $event): void
    {
        $this->assertSame([DisplayCategoryQuery::CACHE_TAG], new DomainEventCacheTags()->forEvent($event));
    }

    public static function provideJukeboxEvents(): iterable
    {
        $category = JukeboxCategoryId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $other = JukeboxCategoryId::fromString('550e8400-e29b-41d4-a716-446655440001');
        $song = SongId::fromString('550e8400-e29b-41d4-a716-446655440002');
        $now = new DateTimeImmutable('2026-12-18 12:00:00');

        yield 'category created' => [new JukeboxCategoryCreatedEvent($category, $now)];
        yield 'category revised' => [new JukeboxCategoryRevisedEvent($category, $now)];
        yield 'category moved' => [new JukeboxCategoryMovedEvent($category, null, $other, $now)];
        yield 'category deleted' => [new JukeboxCategoryDeletedEvent($category, $now)];
        yield 'song uploaded' => [new SongUploadedEvent($song, $now)];
        yield 'song renamed' => [new SongRenamedEvent($song, $now)];
        yield 'song file replaced' => [new SongFileReplacedEvent($song, $now)];
        yield 'song moved' => [new SongMovedEvent($song, $category, $other, $now)];
        yield 'song owner forgotten' => [new SongOwnerForgottenEvent($song, $now)];
        yield 'song deleted' => [new SongDeletedEvent($song, $now)];
        yield 'song listened' => [new SongListenedEvent($song, $now)];
    }

    /**
     * Même règle que la galerie, sous son propre tag : un fait du jukebox ne vide pas le cache de la
     * galerie, ni l'inverse.
     */
    #[DataProvider('provideJukeboxEvents')]
    public function testEveryJukeboxEventPurgesTheWholeJukebox(DomainEventInterface $event): void
    {
        $this->assertSame([JukeboxDisplayCategoryQuery::CACHE_TAG], new DomainEventCacheTags()->forEvent($event));
    }

    public static function providePortfolioEvents(): iterable
    {
        $id = SiteId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $now = new DateTimeImmutable('2026-12-14 12:00:00');

        yield 'clicked' => [new SiteClickedEvent($id, $now)];
        yield 'created' => [new SiteCreatedEvent($id, $now)];
        yield 'revised' => [new SiteRevisedEvent($id, $now)];
        yield 'published' => [new SitePublishedEvent($id, $now)];
        yield 'unpublished' => [new SiteUnpublishedEvent($id, $now)];
        yield 'image replaced' => [new SiteImageReplacedEvent($id, $now)];
        yield 'deleted' => [new SiteDeletedEvent($id, $now)];
    }

    /**
     * Le tag doit rester celui que posent les deux queries du portfolio
     * (`DisplaySiteQuery::CACHE_TAG`).
     */
    #[DataProvider('providePortfolioEvents')]
    public function testEveryPortfolioEventPurgesTheSiteQueries(DomainEventInterface $event): void
    {
        $this->assertSame(['portfolio-sites'], new DomainEventCacheTags()->forEvent($event));
    }

    public static function providePartnerEvents(): iterable
    {
        $id = PartnerId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $now = new DateTimeImmutable('2026-12-17 12:00:00');

        yield 'clicked' => [new PartnerClickedEvent($id, $now)];
        yield 'created' => [new PartnerCreatedEvent($id, $now)];
        yield 'revised' => [new PartnerRevisedEvent($id, $now)];
        yield 'published' => [new PartnerPublishedEvent($id, $now)];
        yield 'unpublished' => [new PartnerUnpublishedEvent($id, $now)];
        yield 'image replaced' => [new PartnerImageReplacedEvent($id, $now)];
        yield 'owner forgotten' => [new PartnerOwnerForgottenEvent($id, $now)];
        yield 'deleted' => [new PartnerDeletedEvent($id, $now)];
    }

    /**
     * Le tag doit rester celui que posent les deux queries des partenaires.
     */
    #[DataProvider('providePartnerEvents')]
    public function testEveryPartnerEventPurgesThePartnerQueries(DomainEventInterface $event): void
    {
        $this->assertSame([DisplayPartnerQuery::CACHE_TAG], new DomainEventCacheTags()->forEvent($event));
    }

    public static function provideMemberEvents(): iterable
    {
        $id = UserAccountId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $now = new DateTimeImmutable('2026-12-15 12:00:00');

        yield 'provisioned' => [new MemberProvisionedEvent($id, $now)];
        yield 'renamed' => [new MemberRenamedEvent($id, $now)];
        yield 'profile updated' => [new MemberProfileUpdatedEvent($id, $now)];
        yield 'userbar replaced' => [new MemberUserbarReplacedEvent($id, $now)];
        yield 'deleted' => [new MemberDeletedEvent($id, $now)];
    }

    /**
     * Le tag doit rester celui que pose la fiche de **ce** membre (`DisplayMemberQuery`), recopié
     * dans `DomainEventCacheTags` faute de pouvoir l'importer : ce test est ce qui les tient
     * ensemble.
     */
    #[DataProvider('provideMemberEvents')]
    public function testEveryMemberEventPurgesOnlyThatMembersQuery(MemberDomainEventInterface $event): void
    {
        $this->assertSame(
            [DisplayMemberQuery::cacheTagFor('550e8400-e29b-41d4-a716-446655440000')],
            new DomainEventCacheTags()->forEvent($event),
        );
    }

    public static function provideSurveyEvents(): iterable
    {
        $id = QuestionId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $now = new DateTimeImmutable('2026-12-18 12:00:00');

        yield 'created' => [new QuestionCreatedEvent($id, $now)];
        yield 'revised' => [new QuestionRevisedEvent($id, $now)];
        yield 'published' => [new QuestionPublishedEvent($id, $now)];
        yield 'unpublished' => [new QuestionUnpublishedEvent($id, $now)];
        yield 'deleted' => [new QuestionDeletedEvent($id, $now)];
    }

    /**
     * Aucune query des sondages n'est en cache (`DisplayQuestionQuery`) : un tag ici purgerait une
     * entrée qui n'existe pas, et ferait croire le contraire au lecteur suivant.
     */
    #[DataProvider('provideSurveyEvents')]
    public function testSurveyEventsPurgeNothing(DomainEventInterface $event): void
    {
        $this->assertSame([], new DomainEventCacheTags()->forEvent($event));
    }

    public function testAnEventOutsideAnyContextPurgesNothing(): void
    {
        $this->assertSame([], new DomainEventCacheTags()->forEvent(new FakeDomainEvent()));
    }
}
