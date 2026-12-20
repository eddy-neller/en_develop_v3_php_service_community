<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\Event;

use App\Domain\Forum\Event\CategoryCreatedEvent;
use App\Domain\Forum\Event\CategoryDeletedEvent;
use App\Domain\Forum\Event\CategoryDomainEventInterface;
use App\Domain\Forum\Event\CategoryMovedEvent;
use App\Domain\Forum\Event\CategoryRepositionedEvent;
use App\Domain\Forum\Event\CategoryRevisedEvent;
use App\Domain\Forum\Event\PostAuthorForgottenEvent;
use App\Domain\Forum\Event\PostDeletedEvent;
use App\Domain\Forum\Event\PostDomainEventInterface;
use App\Domain\Forum\Event\PostEditedEvent;
use App\Domain\Forum\Event\PostWrittenEvent;
use App\Domain\Forum\Event\TopicAuthorForgottenEvent;
use App\Domain\Forum\Event\TopicDeletedEvent;
use App\Domain\Forum\Event\TopicDomainEventInterface;
use App\Domain\Forum\Event\TopicModeratedEvent;
use App\Domain\Forum\Event\TopicMovedEvent;
use App\Domain\Forum\Event\TopicOpenedEvent;
use App\Domain\Forum\Event\TopicRetitledEvent;
use App\Domain\Forum\Event\TopicViewedEvent;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicModeration;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun des événements du forum : chacun désigne l'agrégat qui l'a émis, porte
 * l'instant du fait et garde son nom — l'outbox s'appuie dessus.
 *
 * Les événements sont construits dans le test, pas dans le fournisseur : PHPUnit ne mesure pas
 * la couverture pendant un `#[DataProvider]` (docs/coverage.md).
 */
final class ForumDomainEventTest extends TestCase
{
    private const string CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440601';

    private const string OTHER_CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440602';

    private const string TOPIC_ID = '550e8400-e29b-41d4-a716-446655440603';

    private const string POST_ID = '550e8400-e29b-41d4-a716-446655440604';

    /**
     * @param Closure(CategoryId, DateTimeImmutable): CategoryDomainEventInterface $factory
     */
    #[DataProvider('categoryEvents')]
    public function testCategoryEventDescribesTheFactOfItsCategory(Closure $factory, string $expectedName): void
    {
        $categoryId = CategoryId::fromString(self::CATEGORY_ID);
        $occurredOn = new DateTimeImmutable('2026-12-20 10:00:00');

        $event = $factory($categoryId, $occurredOn);

        $this->assertSame($categoryId, $event->getCategoryId());
        $this->assertSame(self::CATEGORY_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(CategoryId, DateTimeImmutable): CategoryDomainEventInterface, string}>
     */
    public static function categoryEvents(): iterable
    {
        yield 'created' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryCreatedEvent($id, $at), 'community.forum.category.created'];
        yield 'revised' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryRevisedEvent($id, $at), 'community.forum.category.revised'];
        yield 'moved' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryMovedEvent($id, null, null, $at), 'community.forum.category.moved'];
        yield 'repositioned' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryRepositionedEvent($id, $at), 'community.forum.category.repositioned'];
        yield 'deleted' => [static fn (CategoryId $id, DateTimeImmutable $at): CategoryDomainEventInterface => new CategoryDeletedEvent($id, $at), 'community.forum.category.deleted'];
    }

    /**
     * @param Closure(TopicId, DateTimeImmutable): TopicDomainEventInterface $factory
     */
    #[DataProvider('topicEvents')]
    public function testTopicEventDescribesTheFactOfItsTopic(Closure $factory, string $expectedName): void
    {
        $topicId = TopicId::fromString(self::TOPIC_ID);
        $occurredOn = new DateTimeImmutable('2026-12-20 10:00:00');

        $event = $factory($topicId, $occurredOn);

        $this->assertSame($topicId, $event->getTopicId());
        $this->assertSame(self::TOPIC_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(TopicId, DateTimeImmutable): TopicDomainEventInterface, string}>
     */
    public static function topicEvents(): iterable
    {
        yield 'opened' => [static fn (TopicId $id, DateTimeImmutable $at): TopicDomainEventInterface => new TopicOpenedEvent($id, $at), 'community.forum.topic.opened'];
        yield 'retitled' => [static fn (TopicId $id, DateTimeImmutable $at): TopicDomainEventInterface => new TopicRetitledEvent($id, $at), 'community.forum.topic.retitled'];
        yield 'moved' => [static fn (TopicId $id, DateTimeImmutable $at): TopicDomainEventInterface => new TopicMovedEvent($id, CategoryId::fromString(self::CATEGORY_ID), CategoryId::fromString(self::OTHER_CATEGORY_ID), $at), 'community.forum.topic.moved'];
        yield 'moderated' => [static fn (TopicId $id, DateTimeImmutable $at): TopicDomainEventInterface => new TopicModeratedEvent($id, TopicModeration::Pin, $at), 'community.forum.topic.moderated'];
        yield 'viewed' => [static fn (TopicId $id, DateTimeImmutable $at): TopicDomainEventInterface => new TopicViewedEvent($id, $at), 'community.forum.topic.viewed'];
        yield 'author forgotten' => [static fn (TopicId $id, DateTimeImmutable $at): TopicDomainEventInterface => new TopicAuthorForgottenEvent($id, $at), 'community.forum.topic.author_forgotten'];
        yield 'deleted' => [static fn (TopicId $id, DateTimeImmutable $at): TopicDomainEventInterface => new TopicDeletedEvent($id, $at), 'community.forum.topic.deleted'];
    }

    /**
     * @param Closure(PostId, DateTimeImmutable): PostDomainEventInterface $factory
     */
    #[DataProvider('postEvents')]
    public function testPostEventDescribesTheFactOfItsPost(Closure $factory, string $expectedName): void
    {
        $postId = PostId::fromString(self::POST_ID);
        $occurredOn = new DateTimeImmutable('2026-12-20 10:00:00');

        $event = $factory($postId, $occurredOn);

        $this->assertSame($postId, $event->getPostId());
        $this->assertSame(self::POST_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(PostId, DateTimeImmutable): PostDomainEventInterface, string}>
     */
    public static function postEvents(): iterable
    {
        yield 'written' => [static fn (PostId $id, DateTimeImmutable $at): PostDomainEventInterface => new PostWrittenEvent($id, $at), 'community.forum.post.written'];
        yield 'edited' => [static fn (PostId $id, DateTimeImmutable $at): PostDomainEventInterface => new PostEditedEvent($id, $at), 'community.forum.post.edited'];
        yield 'author forgotten' => [static fn (PostId $id, DateTimeImmutable $at): PostDomainEventInterface => new PostAuthorForgottenEvent($id, $at), 'community.forum.post.author_forgotten'];
        yield 'deleted' => [static fn (PostId $id, DateTimeImmutable $at): PostDomainEventInterface => new PostDeletedEvent($id, $at), 'community.forum.post.deleted'];
    }

    public function testCategoryMovedEventCarriesBothParents(): void
    {
        $parentId = CategoryId::fromString(self::OTHER_CATEGORY_ID);

        $event = new CategoryMovedEvent(CategoryId::fromString(self::CATEGORY_ID), $parentId, null, new DateTimeImmutable());

        $this->assertSame($parentId, $event->getPreviousParentId());
        $this->assertNull($event->getParentId());
    }

    public function testTopicMovedEventCarriesBothCategories(): void
    {
        $from = CategoryId::fromString(self::CATEGORY_ID);
        $to = CategoryId::fromString(self::OTHER_CATEGORY_ID);

        $event = new TopicMovedEvent(TopicId::fromString(self::TOPIC_ID), $from, $to, new DateTimeImmutable());

        $this->assertSame($from, $event->getPreviousCategoryId());
        $this->assertSame($to, $event->getCategoryId());
    }

    public function testTopicModeratedEventCarriesTheAction(): void
    {
        $event = new TopicModeratedEvent(TopicId::fromString(self::TOPIC_ID), TopicModeration::Close, new DateTimeImmutable());

        $this->assertSame(TopicModeration::Close, $event->getModeration());
    }
}
