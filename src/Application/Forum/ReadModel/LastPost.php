<?php

declare(strict_types=1);

namespace App\Application\Forum\ReadModel;

use DateTimeImmutable;

/**
 * Le dernier message d'un sujet ou d'une catégorie : « par Paul, dans “Bienvenue”, il y a 5 min ».
 */
final readonly class LastPost
{
    /**
     * @param string|null      $authorId compte de l'auteur, `null` s'il a été supprimé
     * @param ForumAuthor|null $author   `null` si l'auteur a été supprimé ou n'est pas encore connu ici
     */
    public function __construct(
        public string $postId,
        public string $topicId,
        public string $topicTitle,
        public ?string $authorId,
        public DateTimeImmutable $createdAt,
        public ?ForumAuthor $author = null,
    ) {
    }

    /**
     * @param array<string, ForumAuthor> $authors les auteurs de la page, indexés par compte
     */
    public function withAuthor(array $authors): self
    {
        return new self(
            postId: $this->postId,
            topicId: $this->topicId,
            topicTitle: $this->topicTitle,
            authorId: $this->authorId,
            createdAt: $this->createdAt,
            author: null !== $this->authorId ? $authors[$this->authorId] ?? null : null,
        );
    }
}
