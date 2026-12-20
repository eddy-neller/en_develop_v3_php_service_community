<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\Model;

use App\Domain\Forum\Event\PostAuthorForgottenEvent;
use App\Domain\Forum\Event\PostDeletedEvent;
use App\Domain\Forum\Event\PostEditedEvent;
use App\Domain\Forum\Event\PostWrittenEvent;
use App\Domain\Forum\Exception\ForumEditDeniedException;
use App\Domain\Forum\Exception\InitialPostDeletionException;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class PostTest extends TestCase
{
    private const string POST_ID = '550e8400-e29b-41d4-a716-446655440501';

    private const string TOPIC_ID = '550e8400-e29b-41d4-a716-446655440502';

    private const string AUTHOR_ID = '550e8400-e29b-41d4-a716-446655440503';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440504';

    public function testWriteInitialBuildsTheFirstPostOfATopic(): void
    {
        $now = new DateTimeImmutable('2026-12-20 10:00:00');

        $post = Post::writeInitial(
            id: PostId::fromString(self::POST_ID),
            topicId: TopicId::fromString(self::TOPIC_ID),
            authorId: AuthorId::fromString(self::AUTHOR_ID),
            content: PostContent::fromString('Bonjour à tous !'),
            now: $now,
        );

        $this->assertSame(self::POST_ID, $post->getId()->toString());
        $this->assertSame(self::TOPIC_ID, $post->getTopicId()->toString());
        $this->assertSame(self::AUTHOR_ID, $post->getAuthorId()?->toString());
        $this->assertSame('Bonjour à tous !', $post->getContent()->toString());
        $this->assertTrue($post->isInitial());
        $this->assertSame($now, $post->getCreatedAt());
        $this->assertSame($now, $post->getUpdatedAt());

        $events = $post->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(PostWrittenEvent::class, $events[0]);
        $this->assertSame(self::POST_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
    }

    public function testReplyBuildsAReply(): void
    {
        $post = $this->reply();

        $this->assertFalse($post->isInitial());
        $this->assertInstanceOf(PostWrittenEvent::class, $post->getDomainEvents()[0]);
    }

    public function testReconstituteRestoresTheStateWithoutEvents(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2025-06-01 10:00:00');

        $post = Post::reconstitute(
            id: PostId::fromString(self::POST_ID),
            topicId: TopicId::fromString(self::TOPIC_ID),
            authorId: null,
            content: PostContent::fromString('Bonjour à tous !'),
            initial: true,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );

        $this->assertNull($post->getAuthorId());
        $this->assertTrue($post->isInitial());
        $this->assertSame($createdAt, $post->getCreatedAt());
        $this->assertSame($updatedAt, $post->getUpdatedAt());
        $this->assertSame([], $post->getDomainEvents());
    }

    public function testAssertEditableByAcceptsTheAuthorAndAModerator(): void
    {
        $this->expectNotToPerformAssertions();

        $post = $this->reply();
        $post->assertEditableBy(AuthorId::fromString(self::AUTHOR_ID), false);
        $post->assertEditableBy(null, true);
    }

    public function testAssertEditableByRefusesAnotherMember(): void
    {
        $this->expectException(ForumEditDeniedException::class);
        $this->expectExceptionMessage('Only a moderator or the author of this post can change it.');

        $this->reply()->assertEditableBy(AuthorId::fromString(self::OTHER_ID), false);
    }

    public function testAssertEditableByRefusesAMemberOnceTheAuthorIsGone(): void
    {
        $post = $this->reply();
        $post->forgetAuthor(new DateTimeImmutable());

        $this->expectException(ForumEditDeniedException::class);

        $post->assertEditableBy(AuthorId::fromString(self::AUTHOR_ID), false);
    }

    public function testEditChangesTheContent(): void
    {
        $post = $this->reply();
        $post->clearDomainEvents();

        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $post->edit(PostContent::fromString('Merci pour la réponse.'), $now);

        $this->assertSame('Merci pour la réponse.', $post->getContent()->toString());
        $this->assertSame($now, $post->getUpdatedAt());
        $this->assertInstanceOf(PostEditedEvent::class, $post->getDomainEvents()[0]);
    }

    public function testEditWithoutChangeRecordsNothing(): void
    {
        $post = $this->reply();
        $post->clearDomainEvents();

        $post->edit(PostContent::fromString('Bonjour à tous !'), new DateTimeImmutable());

        $this->assertSame([], $post->getDomainEvents());
    }

    public function testForgetAuthorAnonymizesThePostOnce(): void
    {
        $post = $this->reply();
        $post->clearDomainEvents();

        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $post->forgetAuthor($now);
        $post->forgetAuthor(new DateTimeImmutable('2026-12-22 10:00:00'));

        $this->assertNull($post->getAuthorId());
        $this->assertSame($now, $post->getUpdatedAt());
        $this->assertCount(1, $post->getDomainEvents());
        $this->assertInstanceOf(PostAuthorForgottenEvent::class, $post->getDomainEvents()[0]);
    }

    public function testDeleteRecordsTheFactForAReply(): void
    {
        $post = $this->reply();
        $post->clearDomainEvents();

        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $post->delete($now);

        $event = $post->getDomainEvents()[0];
        $this->assertInstanceOf(PostDeletedEvent::class, $event);
        $this->assertSame($now, $event->occurredOn());
    }

    public function testDeleteRefusesTheInitialPost(): void
    {
        $post = Post::writeInitial(
            id: PostId::fromString(self::POST_ID),
            topicId: TopicId::fromString(self::TOPIC_ID),
            authorId: AuthorId::fromString(self::AUTHOR_ID),
            content: PostContent::fromString('Bonjour à tous !'),
            now: new DateTimeImmutable(),
        );

        $this->expectException(InitialPostDeletionException::class);
        $this->expectExceptionMessage('The initial post of a topic cannot be deleted on its own: delete the topic instead.');

        $post->delete(new DateTimeImmutable());
    }

    private function reply(): Post
    {
        return Post::reply(
            id: PostId::fromString(self::POST_ID),
            topicId: TopicId::fromString(self::TOPIC_ID),
            authorId: AuthorId::fromString(self::AUTHOR_ID),
            content: PostContent::fromString('Bonjour à tous !'),
            now: new DateTimeImmutable('2026-12-20 10:00:00'),
        );
    }
}
