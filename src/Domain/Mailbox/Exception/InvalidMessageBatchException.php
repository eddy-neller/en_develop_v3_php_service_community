<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidMessageBatchException extends MailboxDomainException implements InvalidArgumentInterface
{
    public static function empty(): self
    {
        return new self('Select at least one message.');
    }

    public static function tooLarge(int $max): self
    {
        return new self('You cannot select more than %max% messages at once.', parameters: ['%max%' => $max]);
    }

    public static function duplicate(): self
    {
        return new self('Each message can only be selected once.');
    }
}
