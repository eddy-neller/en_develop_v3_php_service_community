<?php

declare(strict_types=1);

namespace App\Domain\News\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Un modérateur ne retouche que ses propres articles ; l'administrateur, tous.
 */
final class ArticleEditDeniedException extends NewsDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('Only the administrator or the moderator who wrote this article can change it.');
    }
}
