<?php

declare(strict_types=1);

namespace App\Application\Forum\ReadModel;

use App\Domain\Forum\Model\Topic;
use DateTimeImmutable;

/**
 * Le sujet, son auteur et son dernier message ; son message initial dans la seule vue d'un sujet.
 */
final readonly class TopicItem
{
    /**
     * @param string|null      $authorId    compte de l'auteur, `null` s'il a été supprimé
     * @param ForumAuthor|null $author      `null` si l'auteur a été supprimé ou n'est pas encore connu ici
     * @param int<0, max>      $postCount   message initial compris (stocké)
     * @param int<0, max>      $viewCount   vues anonymes (stocké)
     * @param PostItem|null    $initialPost `null` dans une liste
     */
    public function __construct(
        public string $id,
        public string $categoryId,
        public ?string $authorId,
        public ?ForumAuthor $author,
        public string $title,
        public string $slug,
        public bool $pinned,
        public bool $closed,
        public int $postCount,
        public int $viewCount,
        public ?LastPost $lastPost,
        public ?PostItem $initialPost,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * @param array<string, ForumAuthor> $authors   les auteurs de la page, indexés par compte
     * @param array<string, LastPost>    $lastPosts les derniers messages de la page, indexés par sujet
     */
    public static function fromTopic(Topic $topic, array $authors, array $lastPosts, ?PostItem $initialPost = null): self
    {
        $id = $topic->getId()->toString();
        $authorId = $topic->getAuthorId()?->toString();

        return new self(
            id: $id,
            categoryId: $topic->getCategoryId()->toString(),
            authorId: $authorId,
            author: null !== $authorId ? $authors[$authorId] ?? null : null,
            title: $topic->getTitle()->toString(),
            slug: $topic->getSlug()->toString(),
            pinned: $topic->isPinned(),
            closed: $topic->isClosed(),
            postCount: $topic->getPostCount(),
            viewCount: $topic->getViewCount(),
            lastPost: isset($lastPosts[$id]) ? $lastPosts[$id]->withAuthor($authors) : null,
            initialPost: $initialPost,
            createdAt: $topic->getCreatedAt(),
            updatedAt: $topic->getUpdatedAt(),
        );
    }
}
