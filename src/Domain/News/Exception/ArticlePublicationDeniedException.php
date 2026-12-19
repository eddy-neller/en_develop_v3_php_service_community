<?php

declare(strict_types=1);

namespace App\Domain\News\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Un modérateur écrit et corrige ses articles, mais seul l'administrateur les publie ou les retire.
 */
final class ArticlePublicationDeniedException extends NewsDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('Only the administrator can publish or unpublish an article.');
    }
}
