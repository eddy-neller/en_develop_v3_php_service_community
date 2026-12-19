<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\Double;

use App\Application\News\Port\CommentRepositoryInterface;
use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentId;

/**
 * Commentaires en mémoire, pour les cas d'usage. Le compteur de l'article et l'ordre de la liste
 * appartiennent à la persistance, testée contre PostgreSQL.
 */
final class InMemoryCommentRepository implements CommentRepositoryInterface
{
    /** @var array<string, Comment> */
    public array $comments = [];

    /** @var array<string, mixed>|null */
    public ?array $lastListArguments = null;

    public string $nextId = '880e8400-e29b-41d4-a716-446655440999';

    public function nextIdentity(): CommentId
    {
        return CommentId::fromString($this->nextId);
    }

    public function listByArticle(ArticleId $articleId, int $page, int $itemsPerPage): array
    {
        $this->lastListArguments = ['articleId' => $articleId->toString(), 'page' => $page, 'itemsPerPage' => $itemsPerPage];

        $items = array_values(array_filter(
            $this->comments,
            static fn (Comment $comment): bool => $comment->getArticleId()->equals($articleId),
        ));

        return ['items' => $items, 'totalItems' => count($items), 'totalPages' => 1];
    }

    public function add(Comment $comment): void
    {
        $this->comments[$comment->getId()->toString()] = $comment;
    }

    public function save(Comment $comment): void
    {
        $this->comments[$comment->getId()->toString()] = $comment;
    }

    public function delete(Comment $comment): void
    {
        unset($this->comments[$comment->getId()->toString()]);
    }

    public function findById(CommentId $id): ?Comment
    {
        return $this->comments[$id->toString()] ?? null;
    }

    public function findByAuthor(AuthorId $authorId): array
    {
        return array_values(array_filter(
            $this->comments,
            static fn (Comment $comment): bool => $comment->getAuthorId()?->equals($authorId) ?? false,
        ));
    }
}
