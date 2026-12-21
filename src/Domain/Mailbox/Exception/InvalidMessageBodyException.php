<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidMessageBodyException extends MailboxDomainException implements InvalidArgumentInterface
{
    public static function empty(): self
    {
        return new self('The message cannot be empty.');
    }

    public static function tooShort(int $min): self
    {
        return new self(sprintf('The message must be at least %d characters long.', $min));
    }

    public static function tooLong(int $max): self
    {
        return new self(sprintf('The message must be at most %d characters long.', $max));
    }
}
