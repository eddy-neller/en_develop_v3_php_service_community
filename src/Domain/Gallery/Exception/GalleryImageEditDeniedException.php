<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Un modérateur ne retouche que ses propres images ; l'administrateur, toutes.
 */
final class GalleryImageEditDeniedException extends GalleryDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('Only the administrator or the moderator who uploaded this image can change it.');
    }
}
