<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\Double;

use App\Application\News\Port\ArticleRepositoryInterface;
use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\SharedKernel\ValueObject\Slug;

/**
 * Articles en mémoire, pour les cas d'usage. La visibilité et le tri appartiennent à la persistance,
 * testée contre PostgreSQL : ici, `list()` rend les arguments reçus pour qu'on les vérifie.
 */
final class InMemoryArticleRepository implements ArticleRepositoryInterface
{
    /** @var list<string> les articles relus verrouillés */
    public array $readForUpdate = [];

    /** @var array<string, Article> */
    public array $articles = [];

    /** @var array<string, mixed>|null */
    public ?array $lastListArguments = null;

    public string $nextId = '770e8400-e29b-41d4-a716-446655440999';

    public function nextIdentity(): ArticleId
    {
        return ArticleId::fromString($this->nextId);
    }

    public function list(?AuthorId $viewer, bool $canSeeUnpublished, ?bool $published, ?string $search, array $orderBy, int $page, int $itemsPerPage): array
    {
        $this->lastListArguments = [
            'viewer' => $viewer?->toString(),
            'canSeeUnpublished' => $canSeeUnpublished,
            'published' => $published,
            'search' => $search,
            'orderBy' => $orderBy,
            'page' => $page,
            'itemsPerPage' => $itemsPerPage,
        ];

        return ['items' => array_values($this->articles), 'totalItems' => count($this->articles), 'totalPages' => 1];
    }

    public function add(Article $article): void
    {
        $this->articles[$article->getId()->toString()] = $article;
    }

    public function save(Article $article): void
    {
        $this->articles[$article->getId()->toString()] = $article;
    }

    public function delete(Article $article): void
    {
        unset($this->articles[$article->getId()->toString()]);
    }

    public function findById(ArticleId $id): ?Article
    {
        return $this->articles[$id->toString()] ?? null;
    }

    public function findByIdForUpdate(ArticleId $id): ?Article
    {
        $this->readForUpdate[] = $id->toString();

        return $this->findById($id);
    }

    public function findByAuthor(AuthorId $authorId): array
    {
        return array_values(array_filter(
            $this->articles,
            static fn (Article $article): bool => $article->getAuthorId()?->equals($authorId) ?? false,
        ));
    }

    public function isTitleOrSlugTaken(ArticleTitle $title, Slug $slug, ?ArticleId $except = null): bool
    {
        foreach ($this->articles as $article) {
            if ($except instanceof ArticleId && $article->getId()->equals($except)) {
                continue;
            }

            if ($article->getTitle()->toString() === $title->toString() || $article->getSlug()->equals($slug)) {
                return true;
            }
        }

        return false;
    }
}
