<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidSongTitleException extends JukeboxDomainException implements InvalidArgumentInterface
{
    public static function empty(): self
    {
        return new self('The song title cannot be empty.');
    }

    public static function tooShort(int $min): self
    {
        return new self(sprintf('The song title must be at least %d characters long.', $min));
    }

    public static function tooLong(int $max): self
    {
        return new self(sprintf('The song title must be at most %d characters long.', $max));
    }
}
