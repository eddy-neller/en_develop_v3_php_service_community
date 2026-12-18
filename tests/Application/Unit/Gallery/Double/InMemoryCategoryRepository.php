<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\Double;

use App\Application\Gallery\Port\CategoryRepositoryInterface;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Model\Category;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\CategoryTitle;
use App\Domain\SharedKernel\ValueObject\Slug;

/**
 * Catégories en mémoire, pour les cas d'usage : l'arbre se lit et s'écrit comme en base, sans base.
 * Les verrous de l'arbre sont comptés, pour vérifier qu'ils sont pris avant la lecture.
 */
final class InMemoryCategoryRepository implements CategoryRepositoryInterface
{
    /** @var array<string, Category> */
    public array $categories = [];

    /** @var list<string> trace des appels, dans l'ordre : `lockTree`, `findAll`… */
    public array $calls = [];

    public string $nextId = '550e8400-e29b-41d4-a716-446655440999';

    public function nextIdentity(): CategoryId
    {
        return CategoryId::fromString($this->nextId);
    }

    public function lockTree(): void
    {
        $this->calls[] = 'lockTree';
    }

    public function findAll(): array
    {
        $this->calls[] = 'findAll';
        $categories = array_values($this->categories);
        usort($categories, static fn (Category $left, Category $right): int => $left->getTitle()->toString() <=> $right->getTitle()->toString());

        return $categories;
    }

    public function findById(CategoryId $id): ?Category
    {
        $this->calls[] = 'findById';

        return $this->categories[$id->toString()] ?? null;
    }

    public function add(Category $category): void
    {
        $this->categories[$category->getId()->toString()] = $category;
    }

    public function save(Category $category): void
    {
        $this->categories[$category->getId()->toString()] ?? throw new CategoryNotFoundException();
        $this->categories[$category->getId()->toString()] = $category;
    }

    public function delete(Category $category): void
    {
        unset($this->categories[$category->getId()->toString()]);
    }

    public function isTitleOrSlugTaken(CategoryTitle $title, Slug $slug, ?CategoryId $except = null): bool
    {
        foreach ($this->categories as $category) {
            if ($except instanceof CategoryId && $category->getId()->equals($except)) {
                continue;
            }

            if ($category->getTitle()->toString() === $title->toString() || $category->getSlug()->toString() === $slug->toString()) {
                return true;
            }
        }

        return false;
    }
}
