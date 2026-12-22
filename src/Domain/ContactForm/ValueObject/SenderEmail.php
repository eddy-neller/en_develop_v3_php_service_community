<?php

declare(strict_types=1);

namespace App\Domain\ContactForm\ValueObject;

use App\Domain\ContactForm\Exception\InvalidSenderEmailException;

/**
 * Adresse à laquelle répondre à l'expéditeur. Donnée personnelle : elle ne sort jamais dans un log.
 *
 * Bornes reprises de l'ancien formulaire de service_identity (`SendMailInput`).
 */
final readonly class SenderEmail
{
    public const int MAX_LENGTH = 100;

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ('' === $normalized) {
            throw InvalidSenderEmailException::empty();
        }

        if (mb_strlen($normalized) > self::MAX_LENGTH) {
            throw InvalidSenderEmailException::tooLong(self::MAX_LENGTH);
        }

        if (false === filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            throw InvalidSenderEmailException::malformed();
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
