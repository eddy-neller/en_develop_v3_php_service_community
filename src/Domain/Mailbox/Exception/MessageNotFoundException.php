<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Exception;

use App\Domain\SharedKernel\Exception\EntityNotFoundInterface;
use Throwable;

/**
 * Aussi pour un membre qui n'en est ni l'auteur ni le destinataire : il n'a pas à savoir qu'il existe.
 */
final class MessageNotFoundException extends MailboxDomainException implements EntityNotFoundInterface
{
    public function __construct(
        string $message = 'Message not found.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
