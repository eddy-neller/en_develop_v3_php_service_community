<?php

declare(strict_types=1);

namespace App\Domain\Forum\ValueObject;

use App\Domain\Forum\Exception\InvalidCategoryNameException;

/**
 * Nom d'une catégorie du forum. Unique parmi ses sœurs : il donne le slug.
 *
 * Bornes reprises de l'API en_develop_v2 (la colonne y faisait 64 caractères pour 100 permis).
 */
final readonly class CategoryName
{
    public const int MIN_LENGTH = 2;

    public const int MAX_LENGTH = 100;

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ('' === $normalized) {
            throw InvalidCategoryNameException::empty();
        }

        $length = mb_strlen($normalized);

        if ($length < self::MIN_LENGTH) {
            throw InvalidCategoryNameException::tooShort(self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            throw InvalidCategoryNameException::tooLong(self::MAX_LENGTH);
        }

        return new self($normalized);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
