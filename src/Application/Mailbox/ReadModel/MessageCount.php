<?php

declare(strict_types=1);

namespace App\Application\Mailbox\ReadModel;

final readonly class MessageCount
{
    public function __construct(
        public int $count,
    ) {
    }
}
