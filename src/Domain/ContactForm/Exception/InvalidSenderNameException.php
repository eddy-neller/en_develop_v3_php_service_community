<?php

declare(strict_types=1);

namespace App\Domain\ContactForm\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidSenderNameException extends ContactFormDomainException implements InvalidArgumentInterface
{
    public static function empty(): self
    {
        return new self('The name cannot be empty.');
    }

    public static function severalLines(): self
    {
        return new self('The name must fit on one line.');
    }

    public static function tooShort(int $min): self
    {
        return new self('The name must be at least %min% characters long.', parameters: ['%min%' => $min]);
    }

    public static function tooLong(int $max): self
    {
        return new self('The name must be at most %max% characters long.', parameters: ['%max%' => $max]);
    }
}
