<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;

/**
 * La boîte d'un destinataire n'accepte plus rien : le message ne part chez personne.
 */
final class MailboxFullException extends MailboxDomainException implements ConflictInterface
{
    public static function tooManyUnread(string $recipient, int $limit): self
    {
        return new self(sprintf('"%s" already has %d unread messages.', $recipient, $limit));
    }

    public static function full(string $recipient, int $limit): self
    {
        return new self(sprintf('The mailbox of "%s" is full (%d messages).', $recipient, $limit));
    }
}
