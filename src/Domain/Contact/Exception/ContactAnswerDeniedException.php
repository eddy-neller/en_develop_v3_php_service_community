<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * L'auteur d'une demande ne peut pas y répondre à la place de son destinataire.
 */
final class ContactAnswerDeniedException extends ContactDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('Only the member who received this request can answer it.');
    }
}
