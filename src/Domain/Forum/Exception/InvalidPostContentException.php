<?php

declare(strict_types=1);

namespace App\Domain\Forum\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidPostContentException extends ForumDomainException implements InvalidArgumentInterface
{
    public static function empty(): self
    {
        return new self('The content cannot be empty.');
    }

    public static function tooShort(int $min): self
    {
        return new self('The content must be at least %min% characters long.', parameters: ['%min%' => $min]);
    }

    public static function tooLong(int $max): self
    {
        return new self('The content must be at most %max% characters long.', parameters: ['%max%' => $max]);
    }
}
