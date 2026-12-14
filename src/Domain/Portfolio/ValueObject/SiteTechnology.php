<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\ValueObject;

use App\Domain\Portfolio\Exception\InvalidSiteTechnologyException;

/**
 * Technologies employées, en texte libre (« PHP, SQL, Javascript »). Non traduites.
 *
 * Bornes reprises de l'API en_develop_v2.
 */
final readonly class SiteTechnology
{
    public const int MIN_LENGTH = 2;

    public const int MAX_LENGTH = 200;

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ('' === $normalized) {
            throw InvalidSiteTechnologyException::empty();
        }

        $length = mb_strlen($normalized);

        if ($length < self::MIN_LENGTH) {
            throw InvalidSiteTechnologyException::tooShort(self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            throw InvalidSiteTechnologyException::tooLong(self::MAX_LENGTH);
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
