<?php

declare(strict_types=1);

namespace App\Domain\SharedKernel\Tree;

/**
 * Un nœud d'arbre réduit à ce que les parcours exigent : son identifiant et celui de son parent
 * (`null` pour une racine).
 */
final readonly class TreeNode
{
    public function __construct(
        public string $id,
        public ?string $parentId,
    ) {
    }
}
