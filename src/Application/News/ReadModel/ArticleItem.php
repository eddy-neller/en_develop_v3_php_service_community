<?php

declare(strict_types=1);

namespace App\Application\News\ReadModel;

use App\Domain\News\Model\Article;
use DateTimeImmutable;

/**
 * L'article avec **toutes** ses traductions : le choix de la langue revient à la Presentation, qui
 * connaît la requête. La query ne dépend ainsi d'aucune langue, et une même entrée de cache les
 * sert toutes. Même raison pour l'image : le read model porte son **nom**, la Presentation en
 * construit l'URL publique.
 *
 * L'auteur est lu dans le module Member au moment de la query (`NewsAuthorDirectoryInterface`) :
 * un auteur renommé purge donc aussi le cache des actualités (`DomainEventCacheTags`).
 */
final readonly class ArticleItem
{
    /**
     * @param string|null           $authorId compte de l'auteur, `null` s'il a été supprimé
     * @param NewsAuthor|null       $author   `null` si l'auteur a été supprimé ou n'est pas encore connu ici
     * @param array<string, string> $title
     * @param array<string, string> $content
     */
    public function __construct(
        public string $id,
        public ?string $authorId,
        public ?NewsAuthor $author,
        public array $title,
        public string $slug,
        public array $content,
        public bool $published,
        public int $commentCount,
        public ?string $imageName,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * @param array<string, NewsAuthor> $authors les auteurs de la page, indexés par compte
     */
    public static function fromArticle(Article $article, array $authors): self
    {
        $authorId = $article->getAuthorId()?->toString();

        return new self(
            id: $article->getId()->toString(),
            authorId: $authorId,
            author: null !== $authorId ? $authors[$authorId] ?? null : null,
            title: $article->getTitle()->toArray(),
            slug: $article->getSlug()->toString(),
            content: $article->getContent()->toArray(),
            published: $article->isPublished(),
            commentCount: $article->getCommentCount(),
            imageName: $article->getImageName(),
            createdAt: $article->getCreatedAt(),
            updatedAt: $article->getUpdatedAt(),
        );
    }
}
