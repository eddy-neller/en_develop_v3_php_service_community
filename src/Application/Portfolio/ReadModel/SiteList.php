<?php

declare(strict_types=1);

namespace App\Application\Portfolio\ReadModel;

final readonly class SiteList
{
    /**
     * @param list<SiteItem> $items
     */
    public function __construct(
        public array $items,
        public int $totalItems,
        public int $totalPages,
    ) {
    }
}
