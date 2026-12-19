<?php

declare(strict_types=1);

namespace App\Domain\News\Model;

use App\Domain\News\Event\CommentAuthorForgottenEvent;
use App\Domain\News\Event\CommentDeletedEvent;
use App\Domain\News\Event\CommentEditedEvent;
use App\Domain\News\Event\CommentPostedEvent;
use App\Domain\News\Exception\CommentEditDeniedException;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentContent;
use App\Domain\News\ValueObject\CommentId;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use DateTimeImmutable;

/**
 * Commentaire d'un membre sous un article.
 *
 * Agrégat à part de l'article, qu'il désigne par son identifiant : un article peut en porter des
 * centaines, qu'aucune écriture de l'article n'a besoin de charger. Son article ne change jamais.
 *
 * Si le compte de l'auteur disparaît, le commentaire reste, anonyme (`forgetAuthor()`) ; il n'est
 * plus alors qu'aux modérateurs.
 */
final class Comment
{
    use DomainEventTrait;

    private function __construct(
        private readonly CommentId $id,
        private readonly ArticleId $articleId,
        private ?AuthorId $authorId,
        private CommentContent $content,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * L'article a été trouvé publié avant : le cas d'usage le relit
     * (`Article::assertOpenForComments()`).
     */
    public static function post(
        CommentId $id,
        ArticleId $articleId,
        AuthorId $authorId,
        CommentContent $content,
        DateTimeImmutable $now,
    ): self {
        $comment = new self(
            id: $id,
            articleId: $articleId,
            authorId: $authorId,
            content: $content,
            createdAt: $now,
            updatedAt: $now,
        );

        $comment->recordEvent(new CommentPostedEvent($id, $now));

        return $comment;
    }

    public static function reconstitute(
        CommentId $id,
        ArticleId $articleId,
        ?AuthorId $authorId,
        CommentContent $content,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        return new self(
            id: $id,
            articleId: $articleId,
            authorId: $authorId,
            content: $content,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * Un modérateur ouvre, corrige et supprime tous les commentaires ; un membre, seulement les
     * siens. L'authentification est vérifiée avant, par la Presentation.
     *
     * @throws CommentEditDeniedException
     */
    public function assertEditableBy(?AuthorId $editor, bool $isModerator): void
    {
        if ($isModerator) {
            return;
        }

        if ($editor instanceof AuthorId && $this->authorId instanceof AuthorId && $this->authorId->equals($editor)) {
            return;
        }

        throw CommentEditDeniedException::create();
    }

    /**
     * Une correction qui ne change rien n'enregistre aucun fait.
     */
    public function edit(CommentContent $content, DateTimeImmutable $now): void
    {
        if ($content->equals($this->content)) {
            return;
        }

        $this->content = $content;
        $this->touch($now);
        $this->recordEvent(new CommentEditedEvent($this->id, $now));
    }

    /**
     * Le compte de l'auteur a été supprimé chez `service_identity` : le commentaire reste, anonyme.
     * Rejoué, il ne fait rien.
     */
    public function forgetAuthor(DateTimeImmutable $now): void
    {
        if (!$this->authorId instanceof AuthorId) {
            return;
        }

        $this->authorId = null;
        $this->touch($now);
        $this->recordEvent(new CommentAuthorForgottenEvent($this->id, $now));
    }

    public function delete(DateTimeImmutable $now): void
    {
        $this->recordEvent(new CommentDeletedEvent($this->id, $now));
    }

    public function getId(): CommentId
    {
        return $this->id;
    }

    public function getArticleId(): ArticleId
    {
        return $this->articleId;
    }

    public function getAuthorId(): ?AuthorId
    {
        return $this->authorId;
    }

    public function getContent(): CommentContent
    {
        return $this->content;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
