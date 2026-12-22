<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidSiteDateException extends PortfolioDomainException implements InvalidArgumentInterface
{
    public static function invalidFormat(string $value): self
    {
        return new self('The date "%value%" is not a valid YYYY-MM-DD date.', parameters: ['%value%' => $value]);
    }
}
