<?php

declare(strict_types=1);

namespace App\Domain\Forum\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Un membre ne corrige que ce qu'il a écrit ; un modérateur, tout. Ce dont l'auteur a disparu
 * n'est plus qu'aux modérateurs.
 */
final class ForumEditDeniedException extends ForumDomainException implements ForbiddenInterface
{
    public static function topic(): self
    {
        return new self('Only a moderator or the author of this topic can change it.');
    }

    public static function post(): self
    {
        return new self('Only a moderator or the author of this post can change it.');
    }
}
