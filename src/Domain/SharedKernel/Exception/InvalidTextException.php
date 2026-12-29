<?php

declare(strict_types=1);

namespace App\Domain\SharedKernel\Exception;

final class InvalidTextException extends DomainException implements InvalidArgumentInterface
{
    public static function controlCharacter(): self
    {
        return new self('A text cannot contain control characters.');
    }

    public static function notUtf8(): self
    {
        return new self('A text must be encoded in UTF-8.');
    }
}
