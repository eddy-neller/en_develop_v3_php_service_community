<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidCategoryDescriptionException extends JukeboxDomainException implements InvalidArgumentInterface
{
    public static function tooShort(int $min): self
    {
        return new self(sprintf('The description must be at least %d characters long.', $min));
    }

    public static function tooLong(int $max): self
    {
        return new self(sprintf('The description must be at most %d characters long.', $max));
    }
}
