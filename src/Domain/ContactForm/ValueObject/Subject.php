<?php

declare(strict_types=1);

namespace App\Domain\ContactForm\ValueObject;

use App\Domain\ContactForm\Exception\InvalidSubjectException;

/**
 * Objet du message, tel que l'expéditeur l'a saisi.
 *
 * Bornes reprises de l'ancien formulaire de service_identity (`SendMailInput`).
 */
final readonly class Subject
{
    public const int MIN_LENGTH = 5;

    public const int MAX_LENGTH = 100;

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ('' === $normalized) {
            throw InvalidSubjectException::empty();
        }

        $length = mb_strlen($normalized);

        if ($length < self::MIN_LENGTH) {
            throw InvalidSubjectException::tooShort(self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            throw InvalidSubjectException::tooLong(self::MAX_LENGTH);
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
