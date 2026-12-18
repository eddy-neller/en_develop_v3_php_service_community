<?php

declare(strict_types=1);

namespace App\Application\Gallery\Port;

use App\Application\Shared\Port\FileInterface;
use App\Domain\Gallery\Exception\InvalidGalleryImageException;

interface GalleryImageValidatorInterface
{
    /**
     * Contrôle le fichier et rend ses dimensions, lues dans son contenu : la galerie les affiche.
     *
     * @return array{width: int<1, max>, height: int<1, max>}
     *
     * @throws InvalidGalleryImageException
     */
    public function validate(FileInterface $file): array;
}
