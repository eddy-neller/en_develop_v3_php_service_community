<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\Double;

use App\Application\Forum\Port\PostRepositoryInterface;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * Messages en mémoire, pour les cas d'usage. Les compteurs et l'ordre de la liste appartiennent à
 * la persistance, testée contre PostgreSQL.
 */
final class InMemoryPostRepository implements PostRepositoryInterface
{
    /** @var array<string, Post> */
    public array $posts = [];

    /** @var array<string, mixed>|null */
    public ?array $lastListArguments = null;

    /** @var list<string> */
    public array $forgottenStats = [];

    public string $nextId = '330e8400-e29b-41d4-a716-446655440999';

    public function nextIdentity(): PostId
    {
        return PostId::fromString($this->nextId);
    }

    public function add(Post $reply): void
    {
        $this->posts[$reply->getId()->toString()] = $reply;
    }

    public function save(Post $post): void
    {
        $this->posts[$post->getId()->toString()] = $post;
    }

    public function delete(Post $post): void
    {
        unset($this->posts[$post->getId()->toString()]);
    }

    public function findById(PostId $id): ?Post
    {
        return $this->posts[$id->toString()] ?? null;
    }

    public function listByTopic(TopicId $topicId, int $page, int $itemsPerPage): array
    {
        $this->lastListArguments = ['topicId' => $topicId->toString(), 'page' => $page, 'itemsPerPage' => $itemsPerPage];

        $items = array_values(array_filter($this->posts, static fn (Post $post): bool => $post->getTopicId()->equals($topicId)));

        return ['items' => $items, 'totalItems' => count($items), 'totalPages' => 1];
    }

    public function findByAuthor(AuthorId $authorId): array
    {
        return array_values(array_filter(
            $this->posts,
            static fn (Post $post): bool => $post->getAuthorId()?->equals($authorId) ?? false,
        ));
    }

    public function forgetAuthorStats(AuthorId $authorId): void
    {
        $this->forgottenStats[] = $authorId->toString();
    }
}
