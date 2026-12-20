<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

/**
 * Le destinataire d'une demande doit être un membre connu ici : arrivé par le bus, et dont le compte
 * n'a pas été supprimé.
 */
final class UnknownContactMemberException extends ContactDomainException implements InvalidArgumentInterface
{
    public static function create(): self
    {
        return new self('No member matches this account.');
    }
}
