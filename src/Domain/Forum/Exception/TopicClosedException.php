<?php

declare(strict_types=1);

namespace App\Domain\Forum\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;

/**
 * Un sujet fermé ne reçoit plus aucune réponse, pas même d'un modérateur, tant qu'il n'est pas
 * rouvert. L'API en_develop_v2 stockait le drapeau sans jamais le vérifier.
 */
final class TopicClosedException extends ForumDomainException implements ConflictInterface
{
    public static function create(): self
    {
        return new self('This topic is closed: it accepts no reply until it is reopened.');
    }
}
