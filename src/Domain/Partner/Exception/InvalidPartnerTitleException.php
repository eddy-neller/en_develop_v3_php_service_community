<?php

declare(strict_types=1);

namespace App\Domain\Partner\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidPartnerTitleException extends PartnerDomainException implements InvalidArgumentInterface
{
    public static function empty(): self
    {
        return new self('The title cannot be empty.');
    }

    public static function tooShort(int $min): self
    {
        return new self('The title must be at least %min% characters long.', parameters: ['%min%' => $min]);
    }

    public static function tooLong(int $max): self
    {
        return new self('The title must be at most %max% characters long.', parameters: ['%max%' => $max]);
    }
}
