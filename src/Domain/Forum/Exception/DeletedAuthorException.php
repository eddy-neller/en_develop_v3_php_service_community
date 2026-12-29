<?php

declare(strict_types=1);

namespace App\Domain\Forum\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Le compte de l'auteur a été supprimé, mais son jeton vaut encore quelques minutes. Ses sujets et
 * ses messages ont déjà perdu leur auteur : un texte écrit maintenant garderait pour toujours
 * l'identifiant du compte supprimé.
 */
final class DeletedAuthorException extends ForumDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('This account has been deleted.');
    }
}
