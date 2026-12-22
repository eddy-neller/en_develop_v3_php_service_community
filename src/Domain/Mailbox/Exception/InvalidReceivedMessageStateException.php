<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidReceivedMessageStateException extends MailboxDomainException implements InvalidArgumentInterface
{
    public static function forValue(string $value): self
    {
        return new self('"%value%" is not a message state: use "unread", "read", "archived" or "deleted".', parameters: ['%value%' => $value]);
    }
}
