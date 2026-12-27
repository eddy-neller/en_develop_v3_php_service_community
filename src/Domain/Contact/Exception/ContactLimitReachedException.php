<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;

final class ContactLimitReachedException extends ContactDomainException implements ConflictInterface
{
    public static function forLimit(int $limit): self
    {
        return new self('You cannot have more than %limit% contacts and pending requests.', parameters: ['%limit%' => $limit]);
    }

    /**
     * À l'acceptation : le destinataire, qui répond, a déjà tous ses contacts.
     */
    public static function forRecipient(int $limit): self
    {
        return new self('You cannot have more than %limit% contacts.', parameters: ['%limit%' => $limit]);
    }

    /**
     * À l'acceptation : c'est l'auteur de la demande qui a déjà tous ses contacts.
     */
    public static function forRequester(int $limit): self
    {
        return new self('This member already has %limit% contacts, the maximum.', parameters: ['%limit%' => $limit]);
    }
}
