<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidSiteUrlException extends PortfolioDomainException implements InvalidArgumentInterface
{
    public static function empty(): self
    {
        return new self('The url cannot be empty.');
    }

    public static function tooShort(int $min): self
    {
        return new self(sprintf('The url must be at least %d characters long.', $min));
    }

    public static function tooLong(int $max): self
    {
        return new self(sprintf('The url must be at most %d characters long.', $max));
    }

    public static function invalidFormat(): self
    {
        return new self('The url must be an absolute http or https URL with a domain name.');
    }
}
