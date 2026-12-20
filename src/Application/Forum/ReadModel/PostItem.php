<?php

declare(strict_types=1);

namespace App\Application\Forum\ReadModel;

use App\Domain\Forum\Model\Post;
use DateTimeImmutable;

/**
 * Le message et son auteur, lu dans le module Member au moment de la query
 * (`ForumAuthorDirectoryInterface`).
 */
final readonly class PostItem
{
    /**
     * @param string|null      $authorId compte de l'auteur, `null` s'il a été supprimé
     * @param ForumAuthor|null $author   `null` si l'auteur a été supprimé ou n'est pas encore connu ici
     * @param bool             $initial  vrai pour le message qui ouvre le sujet
     */
    public function __construct(
        public string $id,
        public string $topicId,
        public ?string $authorId,
        public ?ForumAuthor $author,
        public string $content,
        public bool $initial,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * @param array<string, ForumAuthor> $authors les auteurs de la page, indexés par compte
     */
    public static function fromPost(Post $post, array $authors): self
    {
        $authorId = $post->getAuthorId()?->toString();

        return new self(
            id: $post->getId()->toString(),
            topicId: $post->getTopicId()->toString(),
            authorId: $authorId,
            author: null !== $authorId ? $authors[$authorId] ?? null : null,
            content: $post->getContent()->toString(),
            initial: $post->isInitial(),
            createdAt: $post->getCreatedAt(),
            updatedAt: $post->getUpdatedAt(),
        );
    }
}
