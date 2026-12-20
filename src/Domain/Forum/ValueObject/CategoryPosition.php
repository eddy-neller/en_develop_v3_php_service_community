<?php

declare(strict_types=1);

namespace App\Domain\Forum\ValueObject;

use App\Domain\Forum\Exception\InvalidCategoryPositionException;

/**
 * Rang d'une catégorie parmi ses sœurs, à partir de 1. Les rangs d'une même fratrie se suivent sans
 * trou : la persistance décale les voisines quand une catégorie arrive, part ou change de rang.
 */
final readonly class CategoryPosition
{
    public const int FIRST = 1;

    private function __construct(
        private int $value,
    ) {
    }

    public static function fromInt(int $value): self
    {
        if ($value < self::FIRST) {
            throw InvalidCategoryPositionException::tooLow(self::FIRST);
        }

        return new self($value);
    }

    public static function first(): self
    {
        return new self(self::FIRST);
    }

    /**
     * Le rang demandé, ramené dans la fratrie : au-delà de la dernière place, la catégorie prend la
     * dernière.
     */
    public function atMost(int $last): self
    {
        return new self(max(self::FIRST, min($this->value, $last)));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function toInt(): int
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return (string) $this->value;
    }
}
