<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidJukeboxSongException extends JukeboxDomainException implements InvalidArgumentInterface
{
    public static function missing(): self
    {
        return new self('Please upload an audio file.');
    }

    public static function tooLarge(int $maxSize): self
    {
        return new self('The audio file must be at most %maxSize% bytes.', parameters: ['%maxSize%' => $maxSize]);
    }

    public static function notMp3(): self
    {
        return new self('Please upload a valid audio file (MP3).');
    }

    public static function unreadable(): self
    {
        return new self('The audio file cannot be read.');
    }
}
