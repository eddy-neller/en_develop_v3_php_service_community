<?php

declare(strict_types=1);

namespace App\Domain\Forum\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;
use Throwable;

/**
 * L'ancienne API supprimait en cascade la catégorie, ses thèmes, leurs sujets et tous leurs
 * messages. Ici, on vide d'abord : sous-catégories et sujets se déplacent ou se suppriment avant.
 */
final class CategoryNotEmptyException extends ForumDomainException implements ConflictInterface
{
    public static function hasSubcategories(): self
    {
        return new self('A category with subcategories cannot be deleted. Move or delete them first.');
    }

    public static function hasTopics(): self
    {
        return new self('A category with topics cannot be deleted. Move or delete them first.');
    }

    /**
     * La clé étrangère a refusé la suppression : un sujet ou une sous-catégorie est arrivé entre la
     * lecture et le commit.
     */
    public static function stillUsed(Throwable $previous): self
    {
        return new self('This category is no longer empty. Move or delete its content first.', 0, $previous);
    }
}
