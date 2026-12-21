<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\ValueObject;

use App\Domain\SharedKernel\ValueObject\Uuid;

/**
 * Identifiant d'un message envoyé : son contenu, partagé par toutes ses copies.
 */
final readonly class MessageId
{
    private function __construct(
        private Uuid $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        return new self(Uuid::fromString($value, 'MessageId'));
    }

    public function equals(self $other): bool
    {
        return $this->value->equals($other->value);
    }

    public function toString(): string
    {
        return $this->value->toString();
    }

    public function __toString(): string
    {
        return $this->value->toString();
    }
}
