<?php

declare(strict_types=1);

namespace App\Application\Guestbook\ReadModel;

use App\Domain\Guestbook\Model\Signature;
use DateTimeImmutable;

final readonly class SignatureItem
{
    public function __construct(
        public string $id,
        public string $author,
        public string $message,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromSignature(Signature $signature): self
    {
        return new self(
            id: $signature->getId()->toString(),
            author: $signature->getAuthor()->toString(),
            message: $signature->getMessage()->toString(),
            createdAt: $signature->getCreatedAt(),
            updatedAt: $signature->getUpdatedAt(),
        );
    }
}
