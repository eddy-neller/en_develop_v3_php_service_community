<?php

declare(strict_types=1);

namespace App\Application\Member\ReadModel;

final readonly class MemberList
{
    /**
     * @param list<MemberItem> $items
     */
    public function __construct(
        public array $items,
        public int $totalItems,
        public int $totalPages,
    ) {
    }
}
