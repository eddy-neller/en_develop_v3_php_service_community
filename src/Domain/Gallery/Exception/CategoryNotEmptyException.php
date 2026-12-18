<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;

/**
 * Supprimer une catégorie non vide emporterait sa branche ou ses images : l'ancienne API le faisait
 * sans prévenir. Il faut d'abord déplacer ou supprimer son contenu.
 */
final class CategoryNotEmptyException extends GalleryDomainException implements ConflictInterface
{
    public static function hasSubcategories(): self
    {
        return new self('A category with subcategories cannot be deleted. Move or delete them first.');
    }

    public static function hasImages(): self
    {
        return new self('A category with images cannot be deleted. Move or delete them first.');
    }
}
