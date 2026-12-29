<?php

declare(strict_types=1);

namespace App\Domain\News\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Le compte de l'auteur a été supprimé, mais son jeton vaut encore quelques minutes. Ses articles et
 * ses commentaires ont déjà perdu leur auteur : un texte écrit maintenant garderait pour toujours
 * l'identifiant du compte supprimé.
 */
final class DeletedAuthorException extends NewsDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('This account has been deleted.');
    }
}
