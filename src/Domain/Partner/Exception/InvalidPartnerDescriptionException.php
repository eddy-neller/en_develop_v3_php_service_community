<?php

declare(strict_types=1);

namespace App\Domain\Partner\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidPartnerDescriptionException extends PartnerDomainException implements InvalidArgumentInterface
{
    public static function tooShort(string $locale, int $min): self
    {
        return new self(sprintf('The "%s" description must be at least %d characters long.', $locale, $min));
    }

    public static function tooLong(string $locale, int $max): self
    {
        return new self(sprintf('The "%s" description must be at most %d characters long.', $locale, $max));
    }
}
