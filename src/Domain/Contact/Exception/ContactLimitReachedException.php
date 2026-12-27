<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;

final class ContactLimitReachedException extends ContactDomainException implements ConflictInterface
{
    /**
     * Le membre qui agit, en demandant ou en acceptant, a déjà tous ses contacts.
     */
    public static function forContacts(int $limit): self
    {
        return new self('You cannot have more than %limit% contacts.', parameters: ['%limit%' => $limit]);
    }

    /**
     * Pour l'auteur, une demande ignorée est une demande sans réponse.
     */
    public static function forSentRequests(int $limit): self
    {
        return new self('You cannot have more than %limit% unanswered requests. Withdraw one to send another.', parameters: ['%limit%' => $limit]);
    }

    /**
     * À l'acceptation : c'est l'auteur de la demande qui a déjà tous ses contacts.
     */
    public static function forRequester(int $limit): self
    {
        return new self('This member already has %limit% contacts, the maximum.', parameters: ['%limit%' => $limit]);
    }
}
