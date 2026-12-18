<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Un modérateur ne retouche que ses propres morceaux ; l'administrateur, tous.
 */
final class JukeboxSongEditDeniedException extends JukeboxDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('Only the administrator or the moderator who uploaded this song can change it.');
    }
}
