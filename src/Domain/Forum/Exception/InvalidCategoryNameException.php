<?php

declare(strict_types=1);

namespace App\Domain\Forum\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidCategoryNameException extends ForumDomainException implements InvalidArgumentInterface
{
    public static function empty(): self
    {
        return new self('The name cannot be empty.');
    }

    public static function tooShort(int $min): self
    {
        return new self(sprintf('The name must be at least %d characters long.', $min));
    }

    public static function tooLong(int $max): self
    {
        return new self(sprintf('The name must be at most %d characters long.', $max));
    }
}
