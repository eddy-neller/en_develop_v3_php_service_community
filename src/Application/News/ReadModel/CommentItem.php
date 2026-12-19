<?php

declare(strict_types=1);

namespace App\Application\News\ReadModel;

use App\Domain\News\Model\Comment;
use DateTimeImmutable;

/**
 * Le commentaire et son auteur, lu dans le module Member au moment de la query
 * (`NewsAuthorDirectoryInterface`).
 */
final readonly class CommentItem
{
    /**
     * @param string|null     $authorId compte de l'auteur, `null` s'il a été supprimé
     * @param NewsAuthor|null $author   `null` si l'auteur a été supprimé ou n'est pas encore connu ici
     */
    public function __construct(
        public string $id,
        public string $articleId,
        public ?string $authorId,
        public ?NewsAuthor $author,
        public string $content,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * @param array<string, NewsAuthor> $authors les auteurs de la page, indexés par compte
     */
    public static function fromComment(Comment $comment, array $authors): self
    {
        $authorId = $comment->getAuthorId()?->toString();

        return new self(
            id: $comment->getId()->toString(),
            articleId: $comment->getArticleId()->toString(),
            authorId: $authorId,
            author: null !== $authorId ? $authors[$authorId] ?? null : null,
            content: $comment->getContent()->toString(),
            createdAt: $comment->getCreatedAt(),
            updatedAt: $comment->getUpdatedAt(),
        );
    }
}
