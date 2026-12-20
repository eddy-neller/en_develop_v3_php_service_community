<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Une demande en attente ou ignorée n'est retirée que par son auteur ; un contact accepté se rompt
 * des deux côtés.
 */
final class ContactRemovalDeniedException extends ContactDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('Only its author can withdraw a request that has not been accepted.');
    }
}
