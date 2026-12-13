<?php

declare(strict_types=1);

namespace App\Application\Guestbook\ReadModel;

final readonly class SignatureList
{
    /**
     * @param list<SignatureItem> $items
     */
    public function __construct(
        public array $items,
        public int $totalItems,
        public int $totalPages,
    ) {
    }
}
