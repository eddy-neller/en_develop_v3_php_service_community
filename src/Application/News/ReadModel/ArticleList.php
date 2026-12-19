<?php

declare(strict_types=1);

namespace App\Application\News\ReadModel;

final readonly class ArticleList
{
    /**
     * @param list<ArticleItem> $items
     */
    public function __construct(
        public array $items,
        public int $totalItems,
        public int $totalPages,
    ) {
    }
}
