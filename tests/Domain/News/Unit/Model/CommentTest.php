<?php

declare(strict_types=1);

namespace App\Tests\Domain\News\Unit\Model;

use App\Domain\News\Event\CommentAuthorForgottenEvent;
use App\Domain\News\Event\CommentDeletedEvent;
use App\Domain\News\Event\CommentEditedEvent;
use App\Domain\News\Event\CommentPostedEvent;
use App\Domain\News\Exception\CommentEditDeniedException;
use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentContent;
use App\Domain\News\ValueObject\CommentId;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CommentTest extends TestCase
{
    private const string COMMENT_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string ARTICLE_ID = '550e8400-e29b-41d4-a716-446655440001';

    private const string AUTHOR_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440022';

    public function testPostBuildsACommentUnderItsArticle(): void
    {
        $now = new DateTimeImmutable('2026-01-01 10:00:00');

        $comment = $this->postComment($now);

        $this->assertTrue($comment->getId()->equals(CommentId::fromString(self::COMMENT_ID)));
        $this->assertTrue($comment->getArticleId()->equals(ArticleId::fromString(self::ARTICLE_ID)));
        $this->assertSame(self::AUTHOR_ID, $comment->getAuthorId()?->toString());
        $this->assertSame('Great article!', $comment->getContent()->toString());
        $this->assertSame($now, $comment->getCreatedAt());
        $this->assertSame($now, $comment->getUpdatedAt());

        $events = $comment->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(CommentPostedEvent::class, $events[0]);
        $this->assertSame(self::COMMENT_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
    }

    public function testReconstituteRestoresTheStateWithoutEvents(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2025-06-01 10:00:00');

        $comment = $this->reconstituteComment(authorId: null, createdAt: $createdAt, updatedAt: $updatedAt);

        $this->assertNull($comment->getAuthorId());
        $this->assertSame('Great article!', $comment->getContent()->toString());
        $this->assertSame($createdAt, $comment->getCreatedAt());
        $this->assertSame($updatedAt, $comment->getUpdatedAt());
        $this->assertSame([], $comment->getDomainEvents());
    }

    public function testEditChangesTheContent(): void
    {
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $comment = $this->postComment($createdAt);
        $comment->clearDomainEvents();

        $comment->edit(CommentContent::fromString('Nice reading.'), $now);

        $this->assertSame('Nice reading.', $comment->getContent()->toString());
        $this->assertSame($createdAt, $comment->getCreatedAt());
        $this->assertSame($now, $comment->getUpdatedAt());
        $this->assertCount(1, $comment->getDomainEvents());
        $this->assertInstanceOf(CommentEditedEvent::class, $comment->getDomainEvents()[0]);
    }

    public function testEditWithoutChangeRecordsNothing(): void
    {
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $comment = $this->postComment($createdAt);
        $comment->clearDomainEvents();

        $comment->edit(CommentContent::fromString('Great article!'), new DateTimeImmutable('2026-02-01'));

        $this->assertSame([], $comment->getDomainEvents());
        $this->assertSame($createdAt, $comment->getUpdatedAt());
    }

    public function testForgetAuthorKeepsAnAnonymousComment(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $comment = $this->reconstituteComment();

        $comment->forgetAuthor($now);

        $this->assertNull($comment->getAuthorId());
        $this->assertSame('Great article!', $comment->getContent()->toString());
        $this->assertSame($now, $comment->getUpdatedAt());
        $this->assertCount(1, $comment->getDomainEvents());
        $this->assertInstanceOf(CommentAuthorForgottenEvent::class, $comment->getDomainEvents()[0]);
    }

    public function testForgetAuthorTwiceRecordsNothingMore(): void
    {
        $first = new DateTimeImmutable('2026-02-01 10:00:00');
        $comment = $this->reconstituteComment();
        $comment->forgetAuthor($first);

        $comment->forgetAuthor(new DateTimeImmutable('2026-03-01 10:00:00'));

        $this->assertCount(1, $comment->getDomainEvents());
        $this->assertSame($first, $comment->getUpdatedAt());
    }

    public function testDeleteRecordsCommentDeletedEvent(): void
    {
        $comment = $this->reconstituteComment();

        $comment->delete(new DateTimeImmutable('2026-02-01 10:00:00'));

        $this->assertCount(1, $comment->getDomainEvents());
        $this->assertInstanceOf(CommentDeletedEvent::class, $comment->getDomainEvents()[0]);
    }

    public function testAssertEditableByAcceptsAModeratorAndTheAuthor(): void
    {
        $comment = $this->reconstituteComment();

        $comment->assertEditableBy(AuthorId::fromString(self::OTHER_ID), true);
        $comment->assertEditableBy(AuthorId::fromString(self::AUTHOR_ID), false);

        $this->addToAssertionCount(2);
    }

    public function testAssertEditableByRefusesAnotherMember(): void
    {
        $comment = $this->reconstituteComment();

        $this->expectException(CommentEditDeniedException::class);
        $this->expectExceptionMessage('Only a moderator or the author of this comment can change it.');

        $comment->assertEditableBy(AuthorId::fromString(self::OTHER_ID), false);
    }

    public function testAssertEditableByRefusesEveryMemberOnceTheAuthorIsForgotten(): void
    {
        $comment = $this->reconstituteComment(authorId: null);

        $this->expectException(CommentEditDeniedException::class);

        $comment->assertEditableBy(AuthorId::fromString(self::AUTHOR_ID), false);
    }

    public function testAssertEditableByRefusesAnAnonymousEditor(): void
    {
        $comment = $this->reconstituteComment();

        $this->expectException(CommentEditDeniedException::class);

        $comment->assertEditableBy(null, false);
    }

    private function postComment(DateTimeImmutable $now): Comment
    {
        return Comment::post(
            id: CommentId::fromString(self::COMMENT_ID),
            articleId: ArticleId::fromString(self::ARTICLE_ID),
            authorId: AuthorId::fromString(self::AUTHOR_ID),
            content: CommentContent::fromString('Great article!'),
            now: $now,
        );
    }

    private function reconstituteComment(
        ?string $authorId = self::AUTHOR_ID,
        DateTimeImmutable $createdAt = new DateTimeImmutable('2026-01-01 10:00:00'),
        DateTimeImmutable $updatedAt = new DateTimeImmutable('2026-01-01 10:00:00'),
    ): Comment {
        return Comment::reconstitute(
            id: CommentId::fromString(self::COMMENT_ID),
            articleId: ArticleId::fromString(self::ARTICLE_ID),
            authorId: null !== $authorId ? AuthorId::fromString($authorId) : null,
            content: CommentContent::fromString('Great article!'),
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }
}
