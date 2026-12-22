<?php

declare(strict_types=1);

namespace App\Domain\Forum\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidCategoryPositionException extends ForumDomainException implements InvalidArgumentInterface
{
    public static function tooLow(int $min): self
    {
        return new self('The position must be at least %min%.', parameters: ['%min%' => $min]);
    }
}
