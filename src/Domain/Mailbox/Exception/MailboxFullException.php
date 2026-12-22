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
        return new self('"%recipient%" already has %limit% unread messages.', parameters: ['%recipient%' => $recipient, '%limit%' => $limit]);
    }

    public static function full(string $recipient, int $limit): self
    {
        return new self('The mailbox of "%recipient%" is full (%limit% messages).', parameters: ['%recipient%' => $recipient, '%limit%' => $limit]);
    }
}
