<?php

declare(strict_types=1);

namespace App\Domain\ContactForm\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidSenderEmailException extends ContactFormDomainException implements InvalidArgumentInterface
{
    public static function empty(): self
    {
        return new self('The email cannot be empty.');
    }

    public static function malformed(): self
    {
        return new self('The email is not valid.');
    }

    public static function tooLong(int $max): self
    {
        return new self('The email must be at most %max% characters long.', parameters: ['%max%' => $max]);
    }
}
