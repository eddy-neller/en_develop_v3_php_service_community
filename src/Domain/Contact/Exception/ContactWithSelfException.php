<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class ContactWithSelfException extends ContactDomainException implements InvalidArgumentInterface
{
    public static function create(): self
    {
        return new self('You cannot add yourself to your contacts.');
    }
}
