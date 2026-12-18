<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;
use Throwable;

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

    /**
     * La clé étrangère a refusé la suppression : une image ou une sous-catégorie est arrivée entre
     * la lecture de l'arbre et le commit.
     */
    public static function stillUsed(Throwable $previous): self
    {
        return new self('This category is no longer empty. Move or delete its content first.', 0, $previous);
    }
}
