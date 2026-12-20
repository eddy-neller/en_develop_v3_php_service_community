<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;

/**
 * On ne répond qu'une fois : une demande acceptée ou ignorée ne change plus d'état.
 */
final class ContactAlreadyAnsweredException extends ContactDomainException implements ConflictInterface
{
    public static function create(): self
    {
        return new self('This request has already been answered.');
    }
}
