<?php

declare(strict_types=1);

namespace App\Application\Gallery\ReadModel;

use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Model\Category;
use App\Domain\SharedKernel\Tree\Tree;
use App\Domain\SharedKernel\Tree\TreeNode;

/**
 * Toutes les catégories et leur arbre, chargés ensemble (`CategoryRepositoryInterface::findAll()`) :
 * de quoi décrire chacune sans requête de plus. Une galerie compte quelques dizaines de catégories,
 * la charger entière coûte moins qu'une requête récursive par fiche.
 */
final readonly class CategoryCatalog
{
    /**
     * @param array<string, Category> $categories par identifiant, dans l'ordre de l'intitulé
     */
    private function __construct(
        private array $categories,
        private Tree $tree,
    ) {
    }

    /**
     * @param list<Category> $categories
     */
    public static function of(array $categories): self
    {
        $byId = [];
        $nodes = [];

        foreach ($categories as $category) {
            $id = $category->getId()->toString();
            $byId[$id] = $category;
            $nodes[] = new TreeNode($id, $category->getParentId()?->toString());
        }

        return new self($byId, Tree::fromNodes($nodes));
    }

    public function tree(): Tree
    {
        return $this->tree;
    }

    public function has(string $id): bool
    {
        return isset($this->categories[$id]);
    }

    /**
     * @throws CategoryNotFoundException
     */
    public function item(string $id): CategoryItem
    {
        $category = $this->categories[$id] ?? throw new CategoryNotFoundException();
        $totalImageCount = $category->getImageCount();

        foreach ($this->tree->descendantsOf($id) as $descendantId) {
            $totalImageCount += $this->categories[$descendantId]->getImageCount();
        }

        return new CategoryItem(
            id: $id,
            title: $category->getTitle()->toString(),
            slug: $category->getSlug()->toString(),
            description: $category->getDescription()?->toString(),
            parentId: $category->getParentId()?->toString(),
            level: $this->tree->depthOf($id),
            imageCount: $category->getImageCount(),
            totalImageCount: $totalImageCount,
            ancestors: array_map($this->ref(...), array_reverse($this->tree->ancestorsOf($id))),
            children: array_map($this->ref(...), $this->tree->childrenOf($id)),
            createdAt: $category->getCreatedAt(),
            updatedAt: $category->getUpdatedAt(),
        );
    }

    /**
     * @return list<CategoryItem> dans l'ordre de l'intitulé
     */
    public function items(): array
    {
        return array_map($this->item(...), array_keys($this->categories));
    }

    private function ref(string $id): CategoryRef
    {
        $category = $this->categories[$id];

        return new CategoryRef($id, $category->getTitle()->toString(), $category->getSlug()->toString());
    }
}
