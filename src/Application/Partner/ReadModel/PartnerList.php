<?php

declare(strict_types=1);

namespace App\Application\Partner\ReadModel;

final readonly class PartnerList
{
    /**
     * @param list<PartnerItem> $items
     */
    public function __construct(
        public array $items,
        public int $totalItems,
        public int $totalPages,
    ) {
    }
}
