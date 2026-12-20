<?php

declare(strict_types=1);

namespace App\Application\Contact\ReadModel;

final readonly class ContactList
{
    /**
     * @param list<ContactItem> $items
     */
    public function __construct(
        public array $items,
        public int $totalItems,
        public int $totalPages,
    ) {
    }
}
