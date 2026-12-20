<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\Double;

use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\ReadModel\CategoryActivity;
use App\Application\Forum\ReadModel\LastPost;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * L'activité que la persistance tiendrait à jour, posée à la main par chaque test.
 */
final class InMemoryForumActivityReader implements ForumActivityReaderInterface
{
    /** @var array<string, CategoryActivity> */
    public array $categories = [];

    /** @var array<string, LastPost> */
    public array $topics = [];

    public function categories(): array
    {
        return $this->categories;
    }

    public function lastPostsOfTopics(array $topicIds): array
    {
        $ids = array_map(static fn (TopicId $id): string => $id->toString(), $topicIds);

        return array_intersect_key($this->topics, array_flip($ids));
    }
}
