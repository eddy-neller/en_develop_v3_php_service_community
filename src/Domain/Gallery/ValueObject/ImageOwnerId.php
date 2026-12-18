<?php

declare(strict_types=1);

namespace App\Domain\Gallery\ValueObject;

use App\Domain\SharedKernel\ValueObject\Uuid;

/**
 * Compte du modérateur qui a déposé l'image — le `sub` de son JWT, jamais une donnée personnelle.
 */
final readonly class ImageOwnerId
{
    private function __construct(
        private Uuid $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        return new self(Uuid::fromString($value, 'ImageOwnerId'));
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
