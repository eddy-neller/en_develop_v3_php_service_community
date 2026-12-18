<?php

declare(strict_types=1);

namespace App\Application\Gallery\ReadModel;

final readonly class ImageList
{
    /**
     * @param list<ImageItem> $items
     */
    public function __construct(
        public array $items,
        public int $totalItems,
        public int $totalPages,
    ) {
    }
}
