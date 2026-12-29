<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Le compte de l'auteur a été supprimé, mais son jeton vaut encore quelques minutes. Ses messages ont
 * déjà perdu leur auteur : celui-ci garderait le sien pour toujours.
 */
final class DeletedSenderException extends MailboxDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('This account has been deleted.');
    }
}
