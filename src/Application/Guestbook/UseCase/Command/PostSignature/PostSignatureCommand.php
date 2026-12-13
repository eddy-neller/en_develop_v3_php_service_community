<?php

declare(strict_types=1);

namespace App\Application\Guestbook\UseCase\Command\PostSignature;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class PostSignatureCommand implements CommandInterface
{
    public function __construct(
        public string $author,
        public string $message,
    ) {
    }
}
