<?php

declare(strict_types=1);

namespace App\Domain\Partner\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidPartnerOwnerException extends PartnerDomainException implements InvalidArgumentInterface
{
    public static function missing(): self
    {
        return new self('The owner of the partner is required.');
    }
}
