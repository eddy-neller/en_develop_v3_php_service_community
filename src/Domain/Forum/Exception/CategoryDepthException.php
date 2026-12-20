<?php

declare(strict_types=1);

namespace App\Domain\Forum\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

/**
 * Le forum a deux niveaux, comme Discourse : des catégories racines, et sous chacune des
 * sous-catégories facultatives. Rien plus bas.
 */
final class CategoryDepthException extends ForumDomainException implements InvalidArgumentInterface
{
    public static function parentIsSubcategory(): self
    {
        return new self('A subcategory cannot hold subcategories: choose a root category as parent.');
    }

    public static function hasSubcategories(): self
    {
        return new self('A category with subcategories cannot become a subcategory itself.');
    }

    public static function parentIsItself(): self
    {
        return new self('A category cannot be its own parent.');
    }
}
