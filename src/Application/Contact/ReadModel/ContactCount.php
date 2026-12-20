<?php

declare(strict_types=1);

namespace App\Application\Contact\ReadModel;

final readonly class ContactCount
{
    public function __construct(
        public int $count,
    ) {
    }
}
