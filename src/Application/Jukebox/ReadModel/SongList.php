<?php

declare(strict_types=1);

namespace App\Application\Jukebox\ReadModel;

final readonly class SongList
{
    /**
     * @param list<SongItem> $items
     */
    public function __construct(
        public array $items,
        public int $totalItems,
        public int $totalPages,
    ) {
    }
}
