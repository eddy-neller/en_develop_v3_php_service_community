<?php

declare(strict_types=1);

namespace App\Domain\News\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Un membre n'ouvre, ne corrige et ne supprime que ses propres commentaires ; un modérateur, tous.
 * Un commentaire dont l'auteur a disparu n'est plus qu'aux modérateurs.
 */
final class CommentEditDeniedException extends NewsDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('Only a moderator or the author of this comment can change it.');
    }
}
