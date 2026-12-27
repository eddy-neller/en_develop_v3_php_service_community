<?php

declare(strict_types=1);

namespace App\Domain\Forum\Model;

use App\Domain\Forum\Event\PostAuthorForgottenEvent;
use App\Domain\Forum\Event\PostDeletedEvent;
use App\Domain\Forum\Event\PostEditedEvent;
use App\Domain\Forum\Event\PostWrittenEvent;
use App\Domain\Forum\Exception\ForumEditDeniedException;
use App\Domain\Forum\Exception\InitialPostDeletionException;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use DateTimeImmutable;

/**
 * Message du forum : le message **initial** d'un sujet, écrit avec lui, ou une **réponse**.
 *
 * Agrégat à part de son sujet, qu'il désigne par son identifiant ; son sujet ne change jamais. Le
 * message initial ne se supprime pas seul : il part avec le sujet.
 *
 * Si le compte de l'auteur disparaît, le message reste, anonyme (`forgetAuthor()`), et n'est plus
 * qu'aux modérateurs.
 */
final class Post
{
    use DomainEventTrait;

    private function __construct(
        private readonly PostId $id,
        private readonly TopicId $topicId,
        private ?AuthorId $authorId,
        private PostContent $content,
        private readonly bool $initial,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * Le message qui ouvre le sujet, écrit dans la même transaction (`Topic::open()`).
     */
    public static function writeInitial(
        PostId $id,
        TopicId $topicId,
        AuthorId $authorId,
        PostContent $content,
        DateTimeImmutable $now,
    ): self {
        return self::write($id, $topicId, $authorId, $content, true, $now);
    }

    /**
     * Le sujet a été trouvé ouvert avant : le cas d'usage le relit (`Topic::assertOpenForReplies()`).
     */
    public static function reply(
        PostId $id,
        TopicId $topicId,
        AuthorId $authorId,
        PostContent $content,
        DateTimeImmutable $now,
    ): self {
        return self::write($id, $topicId, $authorId, $content, false, $now);
    }

    public static function reconstitute(
        PostId $id,
        TopicId $topicId,
        ?AuthorId $authorId,
        PostContent $content,
        bool $initial,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        return new self(
            id: $id,
            topicId: $topicId,
            authorId: $authorId,
            content: $content,
            initial: $initial,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * Un modérateur corrige et supprime tous les messages ; un membre, seulement les siens.
     * L'authentification est vérifiée avant, par la Presentation.
     *
     * @throws ForumEditDeniedException
     */
    public function assertEditableBy(?AuthorId $editor, bool $isModerator): void
    {
        if ($isModerator) {
            return;
        }

        if ($editor instanceof AuthorId && $this->authorId instanceof AuthorId && $this->authorId->equals($editor)) {
            return;
        }

        throw ForumEditDeniedException::post();
    }

    /**
     * Une correction qui ne change rien n'enregistre aucun fait. Un sujet fermé n'empêche pas de
     * corriger : il n'empêche que de répondre.
     */
    public function edit(PostContent $content, DateTimeImmutable $now): void
    {
        if ($content->equals($this->content)) {
            return;
        }

        $this->content = $content;
        $this->touch($now);
        $this->recordEvent(new PostEditedEvent($this->id, $now));
    }

    /**
     * Le compte de l'auteur a été supprimé chez `service_identity` : le message reste, anonyme.
     * Rejoué, il ne fait rien.
     */
    public function forgetAuthor(DateTimeImmutable $now): void
    {
        if (!$this->authorId instanceof AuthorId) {
            return;
        }

        $this->authorId = null;
        $this->touch($now);
        $this->recordEvent(new PostAuthorForgottenEvent($this->id, $now));
    }

    /**
     * @throws InitialPostDeletionException pour le message initial, qui part avec son sujet
     */
    public function delete(DateTimeImmutable $now): void
    {
        $this->assertNotInitial();

        $this->recordEvent(new PostDeletedEvent($this->id, $now));
    }

    public function getId(): PostId
    {
        return $this->id;
    }

    public function getTopicId(): TopicId
    {
        return $this->topicId;
    }

    public function getAuthorId(): ?AuthorId
    {
        return $this->authorId;
    }

    public function getContent(): PostContent
    {
        return $this->content;
    }

    public function isInitial(): bool
    {
        return $this->initial;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function write(
        PostId $id,
        TopicId $topicId,
        AuthorId $authorId,
        PostContent $content,
        bool $initial,
        DateTimeImmutable $now,
    ): self {
        $post = new self(
            id: $id,
            topicId: $topicId,
            authorId: $authorId,
            content: $content,
            initial: $initial,
            createdAt: $now,
            updatedAt: $now,
        );

        $post->recordEvent(new PostWrittenEvent($id, $now));

        return $post;
    }

    private function assertNotInitial(): void
    {
        if ($this->initial) {
            throw InitialPostDeletionException::create();
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
