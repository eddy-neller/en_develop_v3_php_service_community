<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\Model;

use App\Domain\Forum\Event\TopicAuthorForgottenEvent;
use App\Domain\Forum\Event\TopicDeletedEvent;
use App\Domain\Forum\Event\TopicModeratedEvent;
use App\Domain\Forum\Event\TopicMovedEvent;
use App\Domain\Forum\Event\TopicOpenedEvent;
use App\Domain\Forum\Event\TopicRetitledEvent;
use App\Domain\Forum\Event\TopicViewedEvent;
use App\Domain\Forum\Exception\ForumEditDeniedException;
use App\Domain\Forum\Exception\TopicClosedException;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicModeration;
use App\Domain\Forum\ValueObject\TopicTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TopicTest extends TestCase
{
    private const string TOPIC_ID = '550e8400-e29b-41d4-a716-446655440401';

    private const string CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440402';

    private const string OTHER_CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440403';

    private const string POST_ID = '550e8400-e29b-41d4-a716-446655440404';

    private const string AUTHOR_ID = '550e8400-e29b-41d4-a716-446655440405';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440406';

    public function testOpenBuildsAnOpenUnpinnedTopic(): void
    {
        $now = new DateTimeImmutable('2026-12-20 10:00:00');

        $topic = $this->openTopic($now);

        $this->assertSame(self::TOPIC_ID, $topic->getId()->toString());
        $this->assertSame(self::CATEGORY_ID, $topic->getCategoryId()->toString());
        $this->assertSame(self::AUTHOR_ID, $topic->getAuthorId()?->toString());
        $this->assertSame('Bienvenue sur le forum', $topic->getTitle()->toString());
        $this->assertSame('bienvenue-sur-le-forum', $topic->getSlug()->toString());
        $this->assertSame(self::POST_ID, $topic->getInitialPostId()->toString());
        $this->assertFalse($topic->isPinned());
        $this->assertFalse($topic->isClosed());
        $this->assertSame(0, $topic->getPostCount());
        $this->assertSame(0, $topic->getViewCount());
        $this->assertSame($now, $topic->getCreatedAt());
        $this->assertSame($now, $topic->getUpdatedAt());

        $events = $topic->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(TopicOpenedEvent::class, $events[0]);
        $this->assertSame(self::TOPIC_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
    }

    public function testReconstituteRestoresTheStateWithoutEvents(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2025-06-01 10:00:00');

        $topic = $this->reconstitute(closed: true, pinned: true, authorId: null, createdAt: $createdAt, updatedAt: $updatedAt);

        $this->assertNull($topic->getAuthorId());
        $this->assertTrue($topic->isPinned());
        $this->assertTrue($topic->isClosed());
        $this->assertSame(7, $topic->getPostCount());
        $this->assertSame(42, $topic->getViewCount());
        $this->assertSame($createdAt, $topic->getCreatedAt());
        $this->assertSame($updatedAt, $topic->getUpdatedAt());
        $this->assertSame([], $topic->getDomainEvents());
    }

    public function testReconstituteRefusesNegativeCounters(): void
    {
        $this->expectException(LogicException::class);

        Topic::reconstitute(
            id: TopicId::fromString(self::TOPIC_ID),
            categoryId: CategoryId::fromString(self::CATEGORY_ID),
            authorId: null,
            title: TopicTitle::fromString('Bienvenue sur le forum'),
            slug: Slug::fromString('bienvenue-sur-le-forum'),
            initialPostId: PostId::fromString(self::POST_ID),
            pinned: false,
            closed: false,
            postCount: -1,
            viewCount: 0,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
        );
    }

    public function testAssertEditableByAcceptsAModerator(): void
    {
        $this->expectNotToPerformAssertions();

        $this->reconstitute(authorId: null)->assertEditableBy(null, true);
    }

    public function testAssertEditableByAcceptsTheAuthor(): void
    {
        $this->expectNotToPerformAssertions();

        $this->openTopic()->assertEditableBy(AuthorId::fromString(self::AUTHOR_ID), false);
    }

    public function testAssertEditableByRefusesAnotherMember(): void
    {
        $this->expectException(ForumEditDeniedException::class);
        $this->expectExceptionMessage('Only a moderator or the author of this topic can change it.');

        $this->openTopic()->assertEditableBy(AuthorId::fromString(self::OTHER_ID), false);
    }

    public function testAssertEditableByRefusesAMemberOnceTheAuthorIsGone(): void
    {
        $this->expectException(ForumEditDeniedException::class);

        $this->reconstitute(authorId: null)->assertEditableBy(AuthorId::fromString(self::AUTHOR_ID), false);
    }

    public function testAssertOpenForRepliesAcceptsAnOpenTopic(): void
    {
        $this->expectNotToPerformAssertions();

        $this->openTopic()->assertOpenForReplies();
    }

    public function testAssertOpenForRepliesRefusesAClosedTopic(): void
    {
        $this->expectException(TopicClosedException::class);
        $this->expectExceptionMessage('This topic is closed: it accepts no reply until it is reopened.');

        $this->reconstitute(closed: true)->assertOpenForReplies();
    }

    public function testRetitleChangesTitleAndSlug(): void
    {
        $topic = $this->openTopic();
        $topic->clearDomainEvents();

        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $topic->retitle(TopicTitle::fromString('Règles de vie'), Slug::fromString('regles-de-vie'), $now);

        $this->assertSame('Règles de vie', $topic->getTitle()->toString());
        $this->assertSame('regles-de-vie', $topic->getSlug()->toString());
        $this->assertSame($now, $topic->getUpdatedAt());
        $this->assertInstanceOf(TopicRetitledEvent::class, $topic->getDomainEvents()[0]);
    }

    public function testRetitleWithoutChangeRecordsNothing(): void
    {
        $topic = $this->openTopic();
        $topic->clearDomainEvents();

        $topic->retitle(TopicTitle::fromString('Bienvenue sur le forum'), Slug::fromString('bienvenue-sur-le-forum'), new DateTimeImmutable());

        $this->assertSame([], $topic->getDomainEvents());
    }

    public function testMoveToChangesTheCategory(): void
    {
        $topic = $this->openTopic();
        $topic->clearDomainEvents();

        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $topic->moveTo(CategoryId::fromString(self::OTHER_CATEGORY_ID), $now);

        $this->assertSame(self::OTHER_CATEGORY_ID, $topic->getCategoryId()->toString());
        $this->assertSame($now, $topic->getUpdatedAt());

        $event = $topic->getDomainEvents()[0];
        $this->assertInstanceOf(TopicMovedEvent::class, $event);
        $this->assertSame(self::CATEGORY_ID, $event->getPreviousCategoryId()->toString());
        $this->assertSame(self::OTHER_CATEGORY_ID, $event->getCategoryId()->toString());
    }

    public function testMoveToTheSameCategoryChangesNothing(): void
    {
        $topic = $this->openTopic();
        $topic->clearDomainEvents();

        $topic->moveTo(CategoryId::fromString(self::CATEGORY_ID), new DateTimeImmutable());

        $this->assertSame([], $topic->getDomainEvents());
    }

    /**
     * @return iterable<string, array{TopicModeration, bool, bool, bool, bool}>
     */
    public static function moderations(): iterable
    {
        yield 'close an open topic' => [TopicModeration::Close, false, false, true, false];
        yield 'reopen a closed topic' => [TopicModeration::Open, true, true, false, true];
        yield 'pin' => [TopicModeration::Pin, false, false, false, true];
        yield 'unpin' => [TopicModeration::Unpin, true, true, true, false];
    }

    #[DataProvider('moderations')]
    public function testModerateAppliesTheAction(TopicModeration $moderation, bool $closed, bool $pinned, bool $expectedClosed, bool $expectedPinned): void
    {
        $topic = $this->reconstitute(closed: $closed, pinned: $pinned);
        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $topic->moderate($moderation, $now);

        $this->assertSame($expectedClosed, $topic->isClosed());
        $this->assertSame($expectedPinned, $topic->isPinned());
        $this->assertSame($now, $topic->getUpdatedAt());

        $event = $topic->getDomainEvents()[0];
        $this->assertInstanceOf(TopicModeratedEvent::class, $event);
        $this->assertSame($moderation, $event->getModeration());
    }

    public function testModerateAnActionAlreadyDoneRecordsNothing(): void
    {
        $topic = $this->reconstitute(closed: true);
        $updatedAt = $topic->getUpdatedAt();

        $topic->moderate(TopicModeration::Close, new DateTimeImmutable('2026-12-21'));

        $this->assertSame($updatedAt, $topic->getUpdatedAt());
        $this->assertSame([], $topic->getDomainEvents());
    }

    public function testRecordViewRecordsTheFactWithoutRevisingTheTopic(): void
    {
        $topic = $this->reconstitute();
        $updatedAt = $topic->getUpdatedAt();
        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $topic->recordView($now);

        $this->assertSame($updatedAt, $topic->getUpdatedAt());
        $this->assertSame(42, $topic->getViewCount());
        $event = $topic->getDomainEvents()[0];
        $this->assertInstanceOf(TopicViewedEvent::class, $event);
        $this->assertSame($now, $event->occurredOn());
    }

    public function testForgetAuthorAnonymizesTheTopicOnce(): void
    {
        $topic = $this->openTopic();
        $topic->clearDomainEvents();

        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $topic->forgetAuthor($now);
        $topic->forgetAuthor(new DateTimeImmutable('2026-12-22 10:00:00'));

        $this->assertNull($topic->getAuthorId());
        $this->assertSame($now, $topic->getUpdatedAt());
        $this->assertCount(1, $topic->getDomainEvents());
        $this->assertInstanceOf(TopicAuthorForgottenEvent::class, $topic->getDomainEvents()[0]);
    }

    public function testDeleteRecordsTheFact(): void
    {
        $topic = $this->reconstitute();
        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $topic->delete($now);

        $event = $topic->getDomainEvents()[0];
        $this->assertInstanceOf(TopicDeletedEvent::class, $event);
        $this->assertSame($now, $event->occurredOn());
    }

    private function openTopic(DateTimeImmutable $now = new DateTimeImmutable('2026-12-20 10:00:00')): Topic
    {
        return Topic::open(
            id: TopicId::fromString(self::TOPIC_ID),
            categoryId: CategoryId::fromString(self::CATEGORY_ID),
            authorId: AuthorId::fromString(self::AUTHOR_ID),
            title: TopicTitle::fromString('Bienvenue sur le forum'),
            slug: Slug::fromString('bienvenue-sur-le-forum'),
            initialPostId: PostId::fromString(self::POST_ID),
            now: $now,
        );
    }

    private function reconstitute(
        bool $closed = false,
        bool $pinned = false,
        ?string $authorId = self::AUTHOR_ID,
        DateTimeImmutable $createdAt = new DateTimeImmutable('2026-01-01 10:00:00'),
        DateTimeImmutable $updatedAt = new DateTimeImmutable('2026-01-01 10:00:00'),
    ): Topic {
        return Topic::reconstitute(
            id: TopicId::fromString(self::TOPIC_ID),
            categoryId: CategoryId::fromString(self::CATEGORY_ID),
            authorId: null !== $authorId ? AuthorId::fromString($authorId) : null,
            title: TopicTitle::fromString('Bienvenue sur le forum'),
            slug: Slug::fromString('bienvenue-sur-le-forum'),
            initialPostId: PostId::fromString(self::POST_ID),
            pinned: $pinned,
            closed: $closed,
            postCount: 7,
            viewCount: 42,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }
}
