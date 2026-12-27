<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\Double;

use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * Sujets en mémoire, pour les cas d'usage. Le message initial d'un sujet ouvert va dans le double
 * des messages ; compteurs et tri appartiennent à la persistance, testée contre PostgreSQL.
 */
final class InMemoryTopicRepository implements TopicRepositoryInterface
{
    /** @var array<string, Topic> */
    public array $topics = [];

    /** @var list<string> */
    public array $lockedForUpdate = [];

    /** @var list<string> */
    public array $viewed = [];

    /** @var array<string, mixed>|null */
    public ?array $lastListArguments = null;

    public bool $viewTarget = true;

    public string $nextId = '220e8400-e29b-41d4-a716-446655440999';

    public function __construct(
        private readonly InMemoryPostRepository $posts,
    ) {
    }

    public function nextIdentity(): TopicId
    {
        return TopicId::fromString($this->nextId);
    }

    public function open(Topic $topic, Post $initialPost): void
    {
        $this->topics[$topic->getId()->toString()] = $topic;
        $this->posts->add($initialPost);
    }

    public function save(Topic $topic): void
    {
        $this->topics[$topic->getId()->toString()] = $topic;
    }

    public function delete(Topic $topic): void
    {
        unset($this->topics[$topic->getId()->toString()]);
    }

    public function findById(TopicId $id): ?Topic
    {
        return $this->topics[$id->toString()] ?? null;
    }

    public function findByIdForUpdate(TopicId $id): ?Topic
    {
        $this->lockedForUpdate[] = $id->toString();

        return $this->findById($id);
    }

    public function findByIdsForUpdate(array $ids): array
    {
        $topics = [];

        foreach ($ids as $id) {
            if (isset($this->topics[$id->toString()])) {
                $topics[$id->toString()] = $this->topics[$id->toString()];
            }
        }

        ksort($topics);

        return $topics;
    }

    public function list(?array $categoryIds, ?bool $pinned, ?bool $closed, ?string $search, int $page, int $itemsPerPage): array
    {
        $categories = null !== $categoryIds ? array_map(static fn (CategoryId $id): string => $id->toString(), $categoryIds) : null;
        $this->lastListArguments = ['categoryIds' => $categories, 'pinned' => $pinned, 'closed' => $closed, 'search' => $search, 'page' => $page, 'itemsPerPage' => $itemsPerPage];

        $items = array_values(array_filter(
            $this->topics,
            static fn (Topic $topic): bool => (null === $categories || in_array($topic->getCategoryId()->toString(), $categories, true))
                && (null === $pinned || $topic->isPinned() === $pinned)
                && (null === $closed || $topic->isClosed() === $closed),
        ));

        return ['items' => $items, 'totalItems' => count($items), 'totalPages' => 1];
    }

    public function findByAuthorForUpdate(AuthorId $authorId): array
    {
        $topics = array_filter(
            $this->topics,
            static fn (Topic $topic): bool => $topic->getAuthorId()?->equals($authorId) ?? false,
        );
        ksort($topics);
        $this->lockedForUpdate = [...$this->lockedForUpdate, ...array_keys($topics)];

        return array_values($topics);
    }

    /**
     * `viewTarget` à faux : le sujet a disparu entre la lecture et l'écriture.
     */
    public function incrementViewCount(TopicId $id): bool
    {
        $this->viewed[] = $id->toString();

        return $this->viewTarget;
    }
}
