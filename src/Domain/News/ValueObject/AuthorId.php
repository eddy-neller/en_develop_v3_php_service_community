<?php

declare(strict_types=1);

namespace App\Domain\News\ValueObject;

use App\Domain\SharedKernel\ValueObject\Uuid;

/**
 * Compte de l'auteur d'un article ou d'un commentaire — le `sub` de son JWT, jamais une donnée
 * personnelle. `null` dans les agrégats une fois le compte supprimé.
 */
final readonly class AuthorId
{
    private function __construct(
        private Uuid $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        return new self(Uuid::fromString($value, 'AuthorId'));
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
