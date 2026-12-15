<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\ValueObject;

use App\Domain\Portfolio\Exception\InvalidSiteDateException;
use DateTimeImmutable;

/**
 * Date de mise en ligne du site : un jour, pas un instant. Sans heure, une même date envoyée deux
 * fois ne passe pas pour une correction, et le tri ne dépend d'aucun fuseau.
 */
final readonly class SiteDate
{
    public const string FORMAT = 'Y-m-d';

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);
        $date = DateTimeImmutable::createFromFormat('!' . self::FORMAT, $normalized);

        // Le second contrôle refuse ce que PHP corrige en silence : « 2011-02-30 » deviendrait le
        // 2 mars.
        if (false === $date || $date->format(self::FORMAT) !== $normalized) {
            throw InvalidSiteDateException::invalidFormat($value);
        }

        return new self($normalized);
    }

    public static function fromDateTime(DateTimeImmutable $date): self
    {
        return new self($date->format(self::FORMAT));
    }

    /**
     * Minuit du jour. La valeur, validée à la construction, est toujours un `Y-m-d` que le
     * constructeur lit comme `createFromFormat('!Y-m-d')`, sans le `false` qu'il faudrait garder.
     */
    public function toDateTime(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->value);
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
