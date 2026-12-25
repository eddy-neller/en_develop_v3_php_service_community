<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Cache;

use App\Application\Forum\UseCase\Query\DisplayCategory\DisplayCategoryQuery as ForumDisplayCategoryQuery;
use App\Application\Forum\UseCase\Query\DisplayTopic\DisplayTopicQuery;
use App\Application\Gallery\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Gallery\UseCase\Query\DisplayImage\DisplayImageQuery;
use App\Application\Jukebox\UseCase\Query\DisplayCategory\DisplayCategoryQuery as JukeboxDisplayCategoryQuery;
use App\Application\Jukebox\UseCase\Query\DisplaySong\DisplaySongQuery;
use App\Application\Member\UseCase\Query\DisplayListMember\DisplayListMemberQuery;
use App\Application\Member\UseCase\Query\DisplayMember\DisplayMemberQuery;
use App\Application\News\UseCase\Query\DisplayArticle\DisplayArticleQuery;
use App\Application\Partner\UseCase\Query\DisplayPartner\DisplayPartnerQuery;
use App\Domain\Contact\Event\ContactAcceptedEvent;
use App\Domain\Contact\Event\ContactDeletedEvent;
use App\Domain\Contact\Event\ContactIgnoredEvent;
use App\Domain\Contact\Event\ContactRequestedEvent;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;
use App\Domain\ContactForm\ValueObject\ContactFormMessageId;
use App\Domain\ContactForm\ValueObject\MessageBody;
use App\Domain\ContactForm\ValueObject\SenderEmail;
use App\Domain\ContactForm\ValueObject\SenderName;
use App\Domain\ContactForm\ValueObject\Subject;
use App\Domain\Forum\Event\CategoryCreatedEvent as ForumCategoryCreatedEvent;
use App\Domain\Forum\Event\CategoryDeletedEvent as ForumCategoryDeletedEvent;
use App\Domain\Forum\Event\CategoryMovedEvent as ForumCategoryMovedEvent;
use App\Domain\Forum\Event\CategoryRepositionedEvent;
use App\Domain\Forum\Event\CategoryRevisedEvent as ForumCategoryRevisedEvent;
use App\Domain\Forum\Event\PostAuthorForgottenEvent;
use App\Domain\Forum\Event\PostDeletedEvent;
use App\Domain\Forum\Event\PostEditedEvent;
use App\Domain\Forum\Event\PostWrittenEvent;
use App\Domain\Forum\Event\TopicAuthorForgottenEvent;
use App\Domain\Forum\Event\TopicDeletedEvent;
use App\Domain\Forum\Event\TopicModeratedEvent;
use App\Domain\Forum\Event\TopicMovedEvent;
use App\Domain\Forum\Event\TopicOpenedEvent;
use App\Domain\Forum\Event\TopicRetitledEvent;
use App\Domain\Forum\Event\TopicViewedEvent;
use App\Domain\Forum\ValueObject\CategoryId as ForumCategoryId;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicModeration;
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
use App\Domain\Mailbox\Event\MessageDeliveredEvent;
use App\Domain\Mailbox\Event\MessageSentEvent;
use App\Domain\Mailbox\Event\ReceivedMessageDeletedEvent;
use App\Domain\Mailbox\Event\ReceivedMessageStateChangedEvent;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Member\Event\MemberDeletedEvent;
use App\Domain\Member\Event\MemberDomainEventInterface;
use App\Domain\Member\Event\MemberProfileUpdatedEvent;
use App\Domain\Member\Event\MemberProvisionedEvent;
use App\Domain\Member\Event\MemberRenamedEvent;
use App\Domain\Member\Event\MemberUserbarReplacedEvent;
use App\Domain\Member\ValueObject\UserAccountId;
use App\Domain\News\Event\ArticleAuthorForgottenEvent;
use App\Domain\News\Event\ArticleCreatedEvent;
use App\Domain\News\Event\ArticleDeletedEvent;
use App\Domain\News\Event\ArticleImageReplacedEvent;
use App\Domain\News\Event\ArticlePublishedEvent;
use App\Domain\News\Event\ArticleRevisedEvent;
use App\Domain\News\Event\ArticleUnpublishedEvent;
use App\Domain\News\Event\CommentAuthorForgottenEvent;
use App\Domain\News\Event\CommentDeletedEvent;
use App\Domain\News\Event\CommentEditedEvent;
use App\Domain\News\Event\CommentPostedEvent;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\CommentId;
use App\Domain\Partner\Event\PartnerClickedEvent;
use App\Domain\Partner\Event\PartnerCreatedEvent;
use App\Domain\Partner\Event\PartnerDeletedEvent;
use App\Domain\Partner\Event\PartnerImageReplacedEvent;
use App\Domain\Partner\Event\PartnerOwnerChangedEvent;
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
    }

    /**
     * Les tags doivent rester ceux que posent les queries de la galerie
     * (`DisplayCategoryQuery::CACHE_TAG`, `DisplayImageQuery::CACHE_TAG`) : une image déposée change
     * le total de toute sa branche.
     */
    #[DataProvider('provideGalleryEvents')]
    public function testEveryGalleryEventPurgesTheWholeGallery(DomainEventInterface $event): void
    {
        $this->assertSame(
            [DisplayCategoryQuery::CACHE_TAG, DisplayImageQuery::CACHE_TAG],
            new DomainEventCacheTags()->forEvent($event),
        );
    }

    public function testAnImageViewOnlyPurgesTheImages(): void
    {
        $event = new ImageViewedEvent(ImageId::fromString('550e8400-e29b-41d4-a716-446655440002'), new DateTimeImmutable('2026-12-18 12:00:00'));

        $this->assertSame([DisplayImageQuery::CACHE_TAG], new DomainEventCacheTags()->forEvent($event), 'a view leaves the category menu in cache');
    }

    public static function provideForumEvents(): iterable
    {
        $category = ForumCategoryId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $other = ForumCategoryId::fromString('550e8400-e29b-41d4-a716-446655440001');
        $topic = TopicId::fromString('550e8400-e29b-41d4-a716-446655440002');
        $post = PostId::fromString('550e8400-e29b-41d4-a716-446655440003');
        $now = new DateTimeImmutable('2026-12-20 12:00:00');

        yield 'category created' => [new ForumCategoryCreatedEvent($category, $now)];
        yield 'category revised' => [new ForumCategoryRevisedEvent($category, $now)];
        yield 'category moved' => [new ForumCategoryMovedEvent($category, null, $other, $now)];
        yield 'category repositioned' => [new CategoryRepositionedEvent($category, $now)];
        yield 'category deleted' => [new ForumCategoryDeletedEvent($category, $now)];
        yield 'topic opened' => [new TopicOpenedEvent($topic, $now)];
        yield 'topic retitled' => [new TopicRetitledEvent($topic, $now)];
        yield 'topic moved' => [new TopicMovedEvent($topic, $category, $other, $now)];
        yield 'topic moderated' => [new TopicModeratedEvent($topic, TopicModeration::Close, $now)];
        yield 'topic author forgotten' => [new TopicAuthorForgottenEvent($topic, $now)];
        yield 'topic deleted' => [new TopicDeletedEvent($topic, $now)];
        yield 'post written' => [new PostWrittenEvent($post, $now)];
        yield 'post edited' => [new PostEditedEvent($post, $now)];
        yield 'post author forgotten' => [new PostAuthorForgottenEvent($post, $now)];
        yield 'post deleted' => [new PostDeletedEvent($post, $now)];
    }

    /**
     * Les tags doivent rester ceux que posent les queries du forum
     * (`DisplayCategoryQuery::CACHE_TAG`, `DisplayTopicQuery::CACHE_TAG`) : un message change les
     * totaux et le dernier message de sa catégorie et de sa racine. Et celui que posent toutes les
     * fiches des membres (`DisplayMemberQuery::FORUM_POST_COUNT_CACHE_TAG`), qui affichent leur
     * nombre de messages.
     */
    #[DataProvider('provideForumEvents')]
    public function testEveryForumEventPurgesTheWholeForumAndTheMembersPostCounts(DomainEventInterface $event): void
    {
        $this->assertSame(
            [ForumDisplayCategoryQuery::CACHE_TAG, DisplayTopicQuery::CACHE_TAG, DisplayMemberQuery::FORUM_POST_COUNT_CACHE_TAG],
            new DomainEventCacheTags()->forEvent($event),
        );
    }

    public function testATopicViewOnlyPurgesTheTopics(): void
    {
        $event = new TopicViewedEvent(TopicId::fromString('550e8400-e29b-41d4-a716-446655440002'), new DateTimeImmutable('2026-12-20 12:00:00'));

        $this->assertSame([DisplayTopicQuery::CACHE_TAG], new DomainEventCacheTags()->forEvent($event), 'a view leaves the category menu in cache');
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
    }

    /**
     * Même règle que la galerie, sous ses propres tags : un fait du jukebox ne vide pas le cache de
     * la galerie, ni l'inverse.
     */
    #[DataProvider('provideJukeboxEvents')]
    public function testEveryJukeboxEventPurgesTheWholeJukebox(DomainEventInterface $event): void
    {
        $this->assertSame(
            [JukeboxDisplayCategoryQuery::CACHE_TAG, DisplaySongQuery::CACHE_TAG],
            new DomainEventCacheTags()->forEvent($event),
        );
    }

    public function testASongListenOnlyPurgesTheSongs(): void
    {
        $event = new SongListenedEvent(SongId::fromString('550e8400-e29b-41d4-a716-446655440002'), new DateTimeImmutable('2026-12-18 12:00:00'));

        $this->assertSame([DisplaySongQuery::CACHE_TAG], new DomainEventCacheTags()->forEvent($event), 'a listen leaves the category menu in cache');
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
        yield 'owner changed' => [new PartnerOwnerChangedEvent($id, $now)];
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

    public static function provideNewsEvents(): iterable
    {
        $article = ArticleId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $comment = CommentId::fromString('550e8400-e29b-41d4-a716-446655440001');
        $now = new DateTimeImmutable('2026-12-19 12:00:00');

        yield 'article created' => [new ArticleCreatedEvent($article, $now)];
        yield 'article revised' => [new ArticleRevisedEvent($article, $now)];
        yield 'article published' => [new ArticlePublishedEvent($article, $now)];
        yield 'article unpublished' => [new ArticleUnpublishedEvent($article, $now)];
        yield 'article image replaced' => [new ArticleImageReplacedEvent($article, $now)];
        yield 'article author forgotten' => [new ArticleAuthorForgottenEvent($article, $now)];
        yield 'article deleted' => [new ArticleDeletedEvent($article, $now)];
        yield 'comment posted' => [new CommentPostedEvent($comment, $now)];
        yield 'comment edited' => [new CommentEditedEvent($comment, $now)];
        yield 'comment author forgotten' => [new CommentAuthorForgottenEvent($comment, $now)];
        yield 'comment deleted' => [new CommentDeletedEvent($comment, $now)];
    }

    /**
     * Le tag doit rester celui que posent les trois queries cachées des actualités
     * (`DisplayArticleQuery::CACHE_TAG`) : un commentaire change le compteur de son article dans
     * toutes les listes.
     */
    #[DataProvider('provideNewsEvents')]
    public function testEveryNewsEventPurgesAllTheNews(DomainEventInterface $event): void
    {
        $this->assertSame([DisplayArticleQuery::CACHE_TAG], new DomainEventCacheTags()->forEvent($event));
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
     * Les tags doivent rester celui que pose la fiche de **ce** membre (`DisplayMemberQuery`), celui
     * de la liste des membres (`DisplayListMemberQuery`), et ceux des actualités et du forum, qui affichent son pseudo et son profil sous ce qu'il a écrit, et
     * celui des partenaires, cherchés par le pseudo de leur propriétaire. Recopiés
     * dans `DomainEventCacheTags` faute de pouvoir les importer : ce test est ce qui les tient
     * ensemble.
     */
    #[DataProvider('provideMemberEvents')]
    public function testEveryMemberEventPurgesThatMembersQueryAndWhatTheyWrote(MemberDomainEventInterface $event): void
    {
        $this->assertSame(
            [
                DisplayMemberQuery::cacheTagFor('550e8400-e29b-41d4-a716-446655440000'),
                DisplayListMemberQuery::CACHE_TAG,
                DisplayArticleQuery::CACHE_TAG,
                ForumDisplayCategoryQuery::CACHE_TAG,
                DisplayTopicQuery::CACHE_TAG,
                DisplayPartnerQuery::CACHE_TAG,
            ],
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

    public static function provideContactEvents(): iterable
    {
        $id = ContactId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $now = new DateTimeImmutable('2026-12-20 12:00:00');

        yield 'requested' => [new ContactRequestedEvent($id, $now)];
        yield 'accepted' => [new ContactAcceptedEvent($id, $now)];
        yield 'ignored' => [new ContactIgnoredEvent($id, $now)];
        yield 'deleted' => [new ContactDeletedEvent($id, $now)];
    }

    /**
     * Aucune lecture du carnet de contacts n'est en cache (`DisplayContactQuery`).
     */
    #[DataProvider('provideContactEvents')]
    public function testContactEventsPurgeNothing(DomainEventInterface $event): void
    {
        $this->assertSame([], new DomainEventCacheTags()->forEvent($event));
    }

    public static function provideMailboxEvents(): iterable
    {
        $message = MessageId::fromString('550e8400-e29b-41d4-a716-446655440000');
        $copy = ReceivedMessageId::fromString('550e8400-e29b-41d4-a716-446655440001');
        $now = new DateTimeImmutable('2026-12-21 12:00:00');

        yield 'sent' => [new MessageSentEvent($message, $now)];
        yield 'delivered' => [new MessageDeliveredEvent($copy, $now)];
        yield 'state changed' => [new ReceivedMessageStateChangedEvent($copy, $now)];
        yield 'deleted' => [new ReceivedMessageDeletedEvent($copy, $now)];
    }

    /**
     * Aucune lecture de la messagerie n'est en cache (`DisplayListReceivedMessageQuery`).
     */
    #[DataProvider('provideMailboxEvents')]
    public function testMailboxEventsPurgeNothing(DomainEventInterface $event): void
    {
        $this->assertSame([], new DomainEventCacheTags()->forEvent($event));
    }

    /**
     * Le formulaire de contact n'a aucune lecture : son message n'est pas conservé.
     */
    public function testContactFormEventsPurgeNothing(): void
    {
        $event = new ContactFormSubmittedEvent(
            ContactFormMessageId::fromString('550e8400-e29b-41d4-a716-446655440000'),
            SenderName::fromString('Ada Lovelace'),
            SenderEmail::fromString('ada@example.com'),
            Subject::fromString('Une question'),
            MessageBody::fromString('Bonjour, une question sur le site.'),
            new DateTimeImmutable('2026-12-22 10:00:00'),
        );

        $this->assertSame([], new DomainEventCacheTags()->forEvent($event));
    }

    public function testAnEventOutsideAnyContextPurgesNothing(): void
    {
        $this->assertSame([], new DomainEventCacheTags()->forEvent(new FakeDomainEvent()));
    }
}
