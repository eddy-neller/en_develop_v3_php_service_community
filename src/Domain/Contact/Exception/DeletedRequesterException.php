<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Le compte de l'auteur a été supprimé, mais son jeton vaut encore quelques minutes. Ses demandes sont
 * déjà parties avec son compte : celle-ci resterait pour toujours, sans que son destinataire puisse la
 * retirer.
 */
final class DeletedRequesterException extends ContactDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('This account has been deleted.');
    }
}
