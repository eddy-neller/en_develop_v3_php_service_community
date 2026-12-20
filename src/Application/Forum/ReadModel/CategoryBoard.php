<?php

declare(strict_types=1);

namespace App\Application\Forum\ReadModel;

use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Model\Category;
use App\Domain\Forum\ValueObject\AuthorId;

/**
 * Le forum tel que l'affiche sa page d'accueil : les racines par rang, chacune avec ses
 * sous-catégories, et l'activité de chacune.
 *
 * Les compteurs stockés sont ceux de la catégorie seule ; les totaux d'une racine s'additionnent
 * ici, au moment de la lecture. Stocker les totaux obligerait chaque message d'une sous-catégorie à
 * écrire deux lignes, et chaque déplacement de sous-catégorie à transférer ses totaux.
 */
final readonly class CategoryBoard
{
    /**
     * @param array<string, Category>         $categories par identifiant, par rang
     * @param array<string, list<string>>     $children   identifiants des sous-catégories de chaque racine, par rang
     * @param array<string, CategoryActivity> $activity   par catégorie
     * @param array<string, ForumAuthor>      $authors    auteurs des derniers messages, par compte
     */
    private function __construct(
        private array $categories,
        private array $children,
        private array $activity,
        private array $authors,
    ) {
    }

    /**
     * @param list<Category>                  $categories toutes les catégories, par rang
     * @param array<string, CategoryActivity> $activity   par catégorie ; une catégorie absente n'a aucune activité
     * @param array<string, ForumAuthor>      $authors    auteurs des derniers messages, par compte
     */
    public static function of(array $categories, array $activity = [], array $authors = []): self
    {
        $byId = [];
        $children = [];

        foreach ($categories as $category) {
            $id = $category->getId()->toString();
            $byId[$id] = $category;
            $children[$id] ??= [];

            $parentId = $category->getParentId()?->toString();

            if (null !== $parentId) {
                $children[$parentId][] = $id;
            }
        }

        return new self($byId, $children, $activity, $authors);
    }

    /**
     * Les auteurs des derniers messages, à demander à l'annuaire.
     *
     * @param array<string, CategoryActivity> $activity
     *
     * @return list<AuthorId>
     */
    public static function authorIdsOf(array $activity): array
    {
        return ForumAuthorIds::of(array_map(static fn (CategoryActivity $one): ?LastPost => $one->lastPost, array_values($activity)));
    }

    public function has(string $id): bool
    {
        return isset($this->categories[$id]);
    }

    /**
     * @throws CategoryNotFoundException
     */
    public function category(string $id): Category
    {
        return $this->categories[$id] ?? throw new CategoryNotFoundException();
    }

    /**
     * @return list<string> les sous-catégories, par rang
     */
    public function childrenOf(string $id): array
    {
        return $this->children[$id] ?? [];
    }

    /**
     * @return list<Category> les catégories qui partagent ce parent (`null` : les racines), par rang
     */
    public function siblingsUnder(?string $parentId): array
    {
        if (null !== $parentId) {
            return array_map(fn (string $id): Category => $this->categories[$id], $this->childrenOf($parentId));
        }

        return array_values(array_filter($this->categories, static fn (Category $category): bool => $category->isRoot()));
    }

    /**
     * @return list<CategoryItem>
     */
    public function roots(): array
    {
        return array_map(
            fn (Category $root): CategoryItem => $this->item($root->getId()->toString()),
            $this->siblingsUnder(null),
        );
    }

    /**
     * @throws CategoryNotFoundException
     */
    public function item(string $id): CategoryItem
    {
        $category = $this->category($id);
        $children = array_map($this->item(...), $this->childrenOf($id));
        $activity = $this->activity[$id] ?? new CategoryActivity(0, null);

        $totalTopicCount = $category->getTopicCount();
        $totalPostCount = $activity->postCount;
        $lastPost = $activity->lastPost?->withAuthor($this->authors);

        foreach ($children as $child) {
            $totalTopicCount += $child->topicCount;
            $totalPostCount += $child->postCount;
            $lastPost = $this->mostRecent($lastPost, $child->lastPost);
        }

        return new CategoryItem(
            id: $id,
            parentId: $category->getParentId()?->toString(),
            name: $category->getName()->toString(),
            slug: $category->getSlug()->toString(),
            description: $category->getDescription()?->toString(),
            position: $category->getPosition()->toInt(),
            topicCount: $category->getTopicCount(),
            postCount: $activity->postCount,
            totalTopicCount: $totalTopicCount,
            totalPostCount: $totalPostCount,
            lastPost: $lastPost,
            children: $children,
            createdAt: $category->getCreatedAt(),
            updatedAt: $category->getUpdatedAt(),
        );
    }

    /**
     * La même règle que la base : la date, puis l'identifiant pour départager la même seconde.
     */
    private function mostRecent(?LastPost $current, ?LastPost $candidate): ?LastPost
    {
        if (!$candidate instanceof LastPost) {
            return $current;
        }

        if (!$current instanceof LastPost) {
            return $candidate;
        }

        if ($candidate->createdAt != $current->createdAt) {
            return $candidate->createdAt > $current->createdAt ? $candidate : $current;
        }

        // Un UUID en minuscules se compare comme PostgreSQL compare ses octets.
        return strcmp($candidate->postId, $current->postId) > 0 ? $candidate : $current;
    }
}
