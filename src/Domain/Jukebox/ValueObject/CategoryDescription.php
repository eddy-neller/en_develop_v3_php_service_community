<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\ValueObject;

use App\Domain\Jukebox\Exception\InvalidCategoryDescriptionException;

/**
 * Présentation d'une catégorie, facultative. Une seule langue, comme dans l'API en_develop_v2.
 *
 * Bornes reprises de l'ancienne API.
 */
final readonly class CategoryDescription
{
    public const int MIN_LENGTH = 2;

    public const int MAX_LENGTH = 1000;

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);
        $length = mb_strlen($normalized);

        if ($length < self::MIN_LENGTH) {
            throw InvalidCategoryDescriptionException::tooShort(self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            throw InvalidCategoryDescriptionException::tooLong(self::MAX_LENGTH);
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
