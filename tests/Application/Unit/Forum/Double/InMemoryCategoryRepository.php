<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\Double;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Domain\Forum\Model\Category;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\CategoryName;
use App\Domain\SharedKernel\ValueObject\Slug;

/**
 * Catégories en mémoire, pour les cas d'usage. La renumérotation des rangs appartient à la
 * persistance, testée contre PostgreSQL : ici, chaque catégorie garde le rang qu'on lui donne.
 */
final class InMemoryCategoryRepository implements CategoryRepositoryInterface
{
    /** @var array<string, Category> */
    public array $categories = [];

    public int $layoutLocks = 0;

    public string $nextId = '110e8400-e29b-41d4-a716-446655440999';

    public function nextIdentity(): CategoryId
    {
        return CategoryId::fromString($this->nextId);
    }

    public function lockLayout(): void
    {
        ++$this->layoutLocks;
    }

    public function findAll(): array
    {
        $categories = array_values($this->categories);
        usort($categories, static fn (Category $a, Category $b): int => $a->getPosition()->toInt() <=> $b->getPosition()->toInt());

        return $categories;
    }

    public function findById(CategoryId $id): ?Category
    {
        return $this->categories[$id->toString()] ?? null;
    }

    public function add(Category $category): void
    {
        $this->categories[$category->getId()->toString()] = $category;
    }

    public function save(Category $category): void
    {
        $this->categories[$category->getId()->toString()] = $category;
    }

    public function delete(Category $category): void
    {
        unset($this->categories[$category->getId()->toString()]);
    }

    public function isNameOrSlugTaken(?CategoryId $parentId, CategoryName $name, Slug $slug, ?CategoryId $except = null): bool
    {
        foreach ($this->categories as $category) {
            $sameParent = $parentId instanceof CategoryId
                ? $category->getParentId()?->equals($parentId) ?? false
                : $category->isRoot();

            $isExcepted = $except instanceof CategoryId && $category->getId()->equals($except);
            $clashes = $category->getName()->equals($name) || $category->getSlug()->equals($slug);

            if ($sameParent && !$isExcepted && $clashes) {
                return true;
            }
        }

        return false;
    }
}
