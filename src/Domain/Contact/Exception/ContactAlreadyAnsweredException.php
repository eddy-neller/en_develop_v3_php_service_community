<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;

/**
 * Une demande acceptée ne change plus d'état ; une demande ignorée ne peut plus qu'être acceptée.
 */
final class ContactAlreadyAnsweredException extends ContactDomainException implements ConflictInterface
{
    public static function create(): self
    {
        return new self('This request has already been answered.');
    }
}
