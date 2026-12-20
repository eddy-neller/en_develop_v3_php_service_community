<?php

declare(strict_types=1);

namespace App\Domain\Forum\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;

/**
 * Le message initial porte le sujet : sans lui, les réponses ne répondraient à rien. Il part avec
 * le sujet, que seul un modérateur supprime.
 */
final class InitialPostDeletionException extends ForumDomainException implements ConflictInterface
{
    public static function create(): self
    {
        return new self('The initial post of a topic cannot be deleted on its own: delete the topic instead.');
    }
}
