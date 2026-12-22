<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

/**
 * Un destinataire qui n'est pas un membre connu ici : jamais inscrit, pas encore arrivé par le bus,
 * ou supprimé. 422, et pas 404 : c'est le corps de la requête qui est faux, pas l'URL.
 */
final class UnknownMailboxMemberException extends MailboxDomainException implements InvalidArgumentInterface
{
    public static function forAccount(string $userAccountId): self
    {
        return new self('No member matches the account "%userAccountId%".', parameters: ['%userAccountId%' => $userAccountId]);
    }
}
