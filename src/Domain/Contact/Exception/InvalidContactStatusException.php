<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidContactStatusException extends ContactDomainException implements InvalidArgumentInterface
{
    public static function forValue(string $value): self
    {
        return new self(sprintf('"%s" is not a contact state: use "asked", "accepted" or "ignored".', $value));
    }
}
