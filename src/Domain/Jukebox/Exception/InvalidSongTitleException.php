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
        return new self('The song title must be at least %min% characters long.', parameters: ['%min%' => $min]);
    }

    public static function tooLong(int $max): self
    {
        return new self('The song title must be at most %max% characters long.', parameters: ['%max%' => $max]);
    }

    public static function noneInFile(): self
    {
        return new self('The file gives no usable title: please enter one.');
    }
}
