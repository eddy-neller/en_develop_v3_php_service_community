<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidSiteDescriptionException extends PortfolioDomainException implements InvalidArgumentInterface
{
    public static function tooShort(string $locale, int $min): self
    {
        return new self('The "%locale%" description must be at least %min% characters long.', parameters: ['%locale%' => $locale, '%min%' => $min]);
    }

    public static function tooLong(string $locale, int $max): self
    {
        return new self('The "%locale%" description must be at most %max% characters long.', parameters: ['%locale%' => $locale, '%max%' => $max]);
    }
}
