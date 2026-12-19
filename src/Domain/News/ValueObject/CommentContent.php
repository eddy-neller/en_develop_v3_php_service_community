<?php

declare(strict_types=1);

namespace App\Domain\News\ValueObject;

use App\Domain\News\Exception\InvalidCommentContentException;

/**
 * Texte d'un commentaire, dans la langue de son auteur : il n'est pas traduit.
 *
 * Bornes reprises de l'API en_develop_v2.
 */
final readonly class CommentContent
{
    public const int MIN_LENGTH = 5;

    public const int MAX_LENGTH = 1000;

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ('' === $normalized) {
            throw InvalidCommentContentException::empty();
        }

        $length = mb_strlen($normalized);

        if ($length < self::MIN_LENGTH) {
            throw InvalidCommentContentException::tooShort(self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            throw InvalidCommentContentException::tooLong(self::MAX_LENGTH);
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
