<?php

declare(strict_types=1);

namespace App\Domain\Member\ValueObject;

use App\Domain\SharedKernel\ValueObject\Uuid;

/**
 * Identifiant du compte chez `service_identity` — le `sub` du JWT.
 *
 * C'est aussi l'identité du membre : un membre n'existe que pour un compte, et un compte n'a qu'un
 * membre. La clé primaire porte donc l'unicité, sans index à part.
 */
final readonly class UserAccountId
{
    private function __construct(
        private Uuid $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        return new self(Uuid::fromString($value, 'UserAccountId'));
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
