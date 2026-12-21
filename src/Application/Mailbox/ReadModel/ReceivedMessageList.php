<?php

declare(strict_types=1);

namespace App\Application\Mailbox\ReadModel;

final readonly class ReceivedMessageList
{
    /**
     * @param list<ReceivedMessageItem> $items
     */
    public function __construct(
        public array $items,
        public int $totalItems,
        public int $totalPages,
    ) {
    }
}
