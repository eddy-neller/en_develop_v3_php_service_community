<?php

declare(strict_types=1);

namespace App\Tests\Domain\News\Unit\Event;

use App\Domain\News\Event\ArticleAuthorForgottenEvent;
use App\Domain\News\Event\ArticleCreatedEvent;
use App\Domain\News\Event\ArticleDeletedEvent;
use App\Domain\News\Event\ArticleDomainEventInterface;
use App\Domain\News\Event\ArticleImageReplacedEvent;
use App\Domain\News\Event\ArticlePublishedEvent;
use App\Domain\News\Event\ArticleRevisedEvent;
use App\Domain\News\Event\ArticleUnpublishedEvent;
use App\Domain\News\Event\CommentAuthorForgottenEvent;
use App\Domain\News\Event\CommentDeletedEvent;
use App\Domain\News\Event\CommentDomainEventInterface;
use App\Domain\News\Event\CommentEditedEvent;
use App\Domain\News\Event\CommentPostedEvent;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\CommentId;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun des événements du module News : chacun désigne l'article ou le commentaire qui
 * l'a émis, porte l'instant du fait et garde son nom — l'outbox et les tags de cache s'appuient dessus.
 *
 * Les événements sont construits dans le test, pas dans le fournisseur : PHPUnit ne mesure pas
 * la couverture pendant un `#[DataProvider]` (docs/coverage.md).
 */
final class NewsDomainEventTest extends TestCase
{
    private const string AGGREGATE_ID = '550e8400-e29b-41d4-a716-446655440043';

    /**
     * @param Closure(ArticleId, DateTimeImmutable): ArticleDomainEventInterface $factory
     */
    #[DataProvider('articleEvents')]
    public function testArticleEventDescribesTheFactOfItsArticle(Closure $factory, string $expectedName): void
    {
        $articleId = ArticleId::fromString(self::AGGREGATE_ID);
        $occurredOn = new DateTimeImmutable('2026-12-19 10:00:00');

        $event = $factory($articleId, $occurredOn);

        $this->assertSame($articleId, $event->getArticleId());
        $this->assertSame(self::AGGREGATE_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @param Closure(CommentId, DateTimeImmutable): CommentDomainEventInterface $factory
     */
    #[DataProvider('commentEvents')]
    public function testCommentEventDescribesTheFactOfItsComment(Closure $factory, string $expectedName): void
    {
        $commentId = CommentId::fromString(self::AGGREGATE_ID);
        $occurredOn = new DateTimeImmutable('2026-12-19 10:00:00');

        $event = $factory($commentId, $occurredOn);

        $this->assertSame($commentId, $event->getCommentId());
        $this->assertSame(self::AGGREGATE_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(ArticleId, DateTimeImmutable): ArticleDomainEventInterface, string}>
     */
    public static function articleEvents(): iterable
    {
        yield 'author forgotten' => [static fn (ArticleId $id, DateTimeImmutable $at): ArticleDomainEventInterface => new ArticleAuthorForgottenEvent($id, $at), 'community.news.article.author_forgotten'];
        yield 'created' => [static fn (ArticleId $id, DateTimeImmutable $at): ArticleDomainEventInterface => new ArticleCreatedEvent($id, $at), 'community.news.article.created'];
        yield 'deleted' => [static fn (ArticleId $id, DateTimeImmutable $at): ArticleDomainEventInterface => new ArticleDeletedEvent($id, $at), 'community.news.article.deleted'];
        yield 'image replaced' => [static fn (ArticleId $id, DateTimeImmutable $at): ArticleDomainEventInterface => new ArticleImageReplacedEvent($id, $at), 'community.news.article.image_replaced'];
        yield 'published' => [static fn (ArticleId $id, DateTimeImmutable $at): ArticleDomainEventInterface => new ArticlePublishedEvent($id, $at), 'community.news.article.published'];
        yield 'revised' => [static fn (ArticleId $id, DateTimeImmutable $at): ArticleDomainEventInterface => new ArticleRevisedEvent($id, $at), 'community.news.article.revised'];
        yield 'unpublished' => [static fn (ArticleId $id, DateTimeImmutable $at): ArticleDomainEventInterface => new ArticleUnpublishedEvent($id, $at), 'community.news.article.unpublished'];
    }

    /**
     * @return iterable<string, array{Closure(CommentId, DateTimeImmutable): CommentDomainEventInterface, string}>
     */
    public static function commentEvents(): iterable
    {
        yield 'author forgotten' => [static fn (CommentId $id, DateTimeImmutable $at): CommentDomainEventInterface => new CommentAuthorForgottenEvent($id, $at), 'community.news.comment.author_forgotten'];
        yield 'deleted' => [static fn (CommentId $id, DateTimeImmutable $at): CommentDomainEventInterface => new CommentDeletedEvent($id, $at), 'community.news.comment.deleted'];
        yield 'edited' => [static fn (CommentId $id, DateTimeImmutable $at): CommentDomainEventInterface => new CommentEditedEvent($id, $at), 'community.news.comment.edited'];
        yield 'posted' => [static fn (CommentId $id, DateTimeImmutable $at): CommentDomainEventInterface => new CommentPostedEvent($id, $at), 'community.news.comment.posted'];
    }
}
