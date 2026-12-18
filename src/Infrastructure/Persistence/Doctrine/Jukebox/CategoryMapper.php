<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Jukebox;

use App\Domain\Jukebox\Model\Category;
use App\Domain\Jukebox\ValueObject\CategoryDescription;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\CategoryTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\Uuid;

final readonly class CategoryMapper
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    /**
     * Le parent est lu par son identifiant seul : le proxy Doctrine le donne sans charger la ligne.
     */
    public function toDomain(CategoryEntity $entity): Category
    {
        $description = $entity->getDescription();
        $parent = $entity->getParent();

        return Category::reconstitute(
            id: CategoryId::fromString($entity->getId()->toString()),
            title: CategoryTitle::fromString($entity->getTitle()),
            slug: Slug::fromString($entity->getSlug()),
            description: null === $description ? null : CategoryDescription::fromString($description),
            parentId: $parent instanceof CategoryEntity ? CategoryId::fromString($parent->getId()->toString()) : null,
            songCount: $entity->getSongCount(),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant et `createdAt` ne sont écrits que sur la branche de création : réaffectés à chaque
     * `save()`, ils rendraient l'entité sale sans que rien n'ait changé (`src/Infrastructure/AGENTS.md`,
     * « Champs immuables »). Le nombre de morceaux n'est jamais écrit ici : voir `CategoryEntity`.
     *
     * Le parent est posé par référence (`getReference()`) : aucune lecture de la ligne parente.
     */
    public function toDoctrine(Category $category, ?CategoryEntity $entity = null): CategoryEntity
    {
        if (!$entity instanceof CategoryEntity) {
            $entity = new CategoryEntity();
            $entity->setId(Uuid::fromString($category->getId()->toString()));
            $entity->setCreatedAt($category->getCreatedAt());
        }

        $parentId = $category->getParentId();

        if (!$parentId instanceof CategoryId) {
            $entity->setParent(null);
        } elseif ($entity->getParent()?->getId()->toString() !== $parentId->toString()) {
            $entity->setParent($this->em->getReference(CategoryEntity::class, Uuid::fromString($parentId->toString())));
        }

        $entity->setTitle($category->getTitle()->toString());
        $entity->setSlug($category->getSlug()->toString());
        $entity->setDescription($category->getDescription()?->toString());
        $entity->setUpdatedAt($category->getUpdatedAt());

        return $entity;
    }
}
