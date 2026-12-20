<?php

declare(strict_types=1);

namespace App\Application\Forum\ReadModel;

final readonly class PostList
{
    /**
     * @param list<PostItem> $items
     */
    public function __construct(
        public array $items,
        public int $totalItems,
        public int $totalPages,
    ) {
    }
}
