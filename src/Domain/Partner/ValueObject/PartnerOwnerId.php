<?php

declare(strict_types=1);

namespace App\Domain\Partner\ValueObject;

use App\Domain\SharedKernel\ValueObject\Uuid;

/**
 * Compte du membre qui a proposé le partenaire — le `sub` de son JWT, jamais une donnée personnelle.
 */
final readonly class PartnerOwnerId
{
    private function __construct(
        private Uuid $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        return new self(Uuid::fromString($value, 'PartnerOwnerId'));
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
