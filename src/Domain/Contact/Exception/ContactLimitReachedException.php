<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;

final class ContactLimitReachedException extends ContactDomainException implements ConflictInterface
{
    public static function forLimit(int $limit): self
    {
        return new self('You cannot have more than %limit% contacts and pending requests.', parameters: ['%limit%' => $limit]);
    }
}
