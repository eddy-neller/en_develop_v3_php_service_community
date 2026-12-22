<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidMessageRecipientsException extends MailboxDomainException implements InvalidArgumentInterface
{
    public static function none(): self
    {
        return new self('A message needs at least one recipient.');
    }

    public static function tooMany(int $max): self
    {
        return new self('A message cannot have more than %max% recipients.', parameters: ['%max%' => $max]);
    }

    public static function duplicate(): self
    {
        return new self('Each recipient can only be named once.');
    }

    public static function toSelf(): self
    {
        return new self('You cannot send a message to yourself.');
    }
}
