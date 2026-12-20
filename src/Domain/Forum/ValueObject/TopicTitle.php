<?php

declare(strict_types=1);

namespace App\Domain\Forum\ValueObject;

use App\Domain\Forum\Exception\InvalidTopicTitleException;

/**
 * Titre d'un sujet. Deux sujets peuvent porter le même : l'URL passe par l'identifiant.
 *
 * Bornes reprises de l'API en_develop_v2.
 */
final readonly class TopicTitle
{
    public const int MIN_LENGTH = 5;

    public const int MAX_LENGTH = 80;

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ('' === $normalized) {
            throw InvalidTopicTitleException::empty();
        }

        $length = mb_strlen($normalized);

        if ($length < self::MIN_LENGTH) {
            throw InvalidTopicTitleException::tooShort(self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            throw InvalidTopicTitleException::tooLong(self::MAX_LENGTH);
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
