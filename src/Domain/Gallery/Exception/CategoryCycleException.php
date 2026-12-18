<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

/**
 * Placer une catégorie sous elle-même ou sous l'une de ses descendantes la détacherait de toute
 * racine, avec sa branche entière.
 */
final class CategoryCycleException extends GalleryDomainException implements InvalidArgumentInterface
{
    public static function create(): self
    {
        return new self('A category cannot be moved under itself or one of its subcategories.');
    }
}
