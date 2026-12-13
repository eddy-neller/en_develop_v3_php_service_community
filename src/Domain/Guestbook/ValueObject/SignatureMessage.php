<?php

declare(strict_types=1);

namespace App\Domain\Guestbook\ValueObject;

use App\Domain\Guestbook\Exception\InvalidSignatureMessageException;

/**
 * Texte de la signature.
 *
 * Bornes reprises de l'API en_develop_v2.
 */
final readonly class SignatureMessage
{
    public const int MIN_LENGTH = 4;

    public const int MAX_LENGTH = 500;

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ('' === $normalized) {
            throw InvalidSignatureMessageException::empty();
        }

        $length = mb_strlen($normalized);

        if ($length < self::MIN_LENGTH) {
            throw InvalidSignatureMessageException::tooShort(self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            throw InvalidSignatureMessageException::tooLong(self::MAX_LENGTH);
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
