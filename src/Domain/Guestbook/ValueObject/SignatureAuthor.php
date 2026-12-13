<?php

declare(strict_types=1);

namespace App\Domain\Guestbook\ValueObject;

use App\Domain\Guestbook\Exception\InvalidSignatureAuthorException;

/**
 * Nom libre de l'auteur, tel qu'il l'a saisi : le livre d'or n'exige aucun compte, ce n'est donc ni
 * un pseudo ni un identifiant d'utilisateur.
 *
 * Bornes reprises de l'API en_develop_v2.
 */
final readonly class SignatureAuthor
{
    public const int MIN_LENGTH = 2;

    public const int MAX_LENGTH = 40;

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ('' === $normalized) {
            throw InvalidSignatureAuthorException::empty();
        }

        $length = mb_strlen($normalized);

        if ($length < self::MIN_LENGTH) {
            throw InvalidSignatureAuthorException::tooShort(self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            throw InvalidSignatureAuthorException::tooLong(self::MAX_LENGTH);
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
