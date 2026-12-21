<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\ValueObject;

use App\Domain\SharedKernel\ValueObject\Uuid;

/**
 * Compte d'un membre de la messagerie — le `sub` de son JWT, jamais une donnée personnelle.
 */
final readonly class MemberId
{
    private function __construct(
        private Uuid $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        return new self(Uuid::fromString($value, 'MemberId'));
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
