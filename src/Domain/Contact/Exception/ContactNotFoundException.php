<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\EntityNotFoundInterface;
use Throwable;

/**
 * Aussi pour un membre étranger à la demande : il n'a pas à savoir qu'elle existe.
 */
final class ContactNotFoundException extends ContactDomainException implements EntityNotFoundInterface
{
    public function __construct(
        string $message = 'Contact not found.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
