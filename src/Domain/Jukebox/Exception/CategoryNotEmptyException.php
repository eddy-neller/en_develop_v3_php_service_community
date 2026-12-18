<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;
use Throwable;

/**
 * Supprimer une catégorie non vide emporterait sa branche ou ses morceaux : l'ancienne API le
 * faisait sans prévenir. Il faut d'abord déplacer ou supprimer son contenu.
 */
final class CategoryNotEmptyException extends JukeboxDomainException implements ConflictInterface
{
    public static function hasSubcategories(): self
    {
        return new self('A category with subcategories cannot be deleted. Move or delete them first.');
    }

    public static function hasSongs(): self
    {
        return new self('A category with songs cannot be deleted. Move or delete them first.');
    }

    /**
     * La clé étrangère a refusé la suppression : un morceau ou une sous-catégorie est arrivé entre
     * la lecture de l'arbre et le commit.
     */
    public static function stillUsed(Throwable $previous): self
    {
        return new self('This category is no longer empty. Move or delete its content first.', 0, $previous);
    }
}
