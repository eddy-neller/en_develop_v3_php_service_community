<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use App\Domain\Forum\Model\Category;
use App\Domain\Forum\ValueObject\CategoryDescription;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\CategoryName;
use App\Domain\Forum\ValueObject\CategoryPosition;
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
            parentId: $parent instanceof CategoryEntity ? CategoryId::fromString($parent->getId()->toString()) : null,
            name: CategoryName::fromString($entity->getName()),
            slug: Slug::fromString($entity->getSlug()),
            description: null === $description ? null : CategoryDescription::fromString($description),
            position: CategoryPosition::fromInt($entity->getPosition()),
            topicCount: $entity->getTopicCount(),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant et `createdAt` ne sont écrits que sur la branche de création
     * (`src/Infrastructure/AGENTS.md`, « Champs immuables »). Compteurs et dernier message ne sont
     * jamais écrits ici : voir `CategoryEntity`. Le parent est posé par référence, sans lecture.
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

        $entity->setName($category->getName()->toString());
        $entity->setSlug($category->getSlug()->toString());
        $entity->setDescription($category->getDescription()?->toString());
        $entity->setPosition($category->getPosition()->toInt());
        $entity->setUpdatedAt($category->getUpdatedAt());

        return $entity;
    }
}
