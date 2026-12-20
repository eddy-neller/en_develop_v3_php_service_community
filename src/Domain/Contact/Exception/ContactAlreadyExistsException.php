<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;

/**
 * Deux membres n'ont qu'une demande entre eux, dans un sens ou dans l'autre. Les trois messages sont
 * ceux de l'API en_develop_v2 : déjà en contact, demande déjà envoyée, demande déjà reçue.
 */
final class ContactAlreadyExistsException extends ContactDomainException implements ConflictInterface
{
    public static function alreadyContacts(): self
    {
        return new self('This member is already one of your contacts.');
    }

    public static function alreadyRequested(): self
    {
        return new self('You have already sent a request to this member.');
    }

    public static function requestPending(): self
    {
        return new self('This member has already sent you a request.');
    }
}
