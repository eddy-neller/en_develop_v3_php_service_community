<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Domain\Forum\Exception\CategoryNameAlreadyUsedException;
use App\Domain\Forum\Exception\CategoryNotEmptyException;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Model\Category;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\CategoryName;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les rangs d'une fratrie se renumérotent en PHP, sur les entités chargées, puis s'écrivent en un
 * seul `flush()` : une fratrie compte quelques catégories, et l'ORM garde ainsi des entités à jour,
 * là où un `UPDATE … position + 1` en SQL les laisserait périmées dans l'unité de travail.
 * Renuméroter toute la fratrie, plutôt que décaler un intervalle, referme aussi un trou qu'une
 * écriture d'avant aurait pu laisser.
 */
final readonly class DoctrineCategoryRepository implements CategoryRepositoryInterface
{
    /**
     * Nom du verrou consultatif de la disposition, haché par PostgreSQL.
     */
    public const string LAYOUT_LOCK = 'forum_category_layout';

    public function __construct(
        private EntityManagerInterface $em,
        private CategoryMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): CategoryId
    {
        return CategoryId::fromString($this->uuidGenerator->generate());
    }

    /**
     * Un verrou consultatif de transaction (`pg_advisory_xact_lock`, fonction native de
     * PostgreSQL) : un verrou nommé, sans lien avec une ligne, que PostgreSQL relâche seul au commit
     * ou au rollback. Les lectures et les messages n'attendent pas, seules les écritures de la
     * disposition se suivent.
     */
    public function lockLayout(): void
    {
        $this->em->getConnection()->executeQuery('SELECT pg_advisory_xact_lock(hashtext(:lock))', ['lock' => self::LAYOUT_LOCK]);
    }

    public function findAll(): array
    {
        return array_map($this->mapper->toDomain(...), $this->allEntities());
    }

    public function findById(CategoryId $id): ?Category
    {
        $entity = $this->em->find(CategoryEntity::class, $id->toString());

        return $entity instanceof CategoryEntity ? $this->mapper->toDomain($entity) : null;
    }

    public function add(Category $category): void
    {
        $entity = $this->mapper->toDoctrine($category);

        $this->renumber($this->siblingsOf($entity->getParent()?->getId()->toString(), null), $entity);
        $this->em->persist($entity);
        $this->flush();
    }

    public function save(Category $category): void
    {
        $entity = $this->em->find(CategoryEntity::class, $category->getId()->toString());

        if (!$entity instanceof CategoryEntity) {
            throw new CategoryNotFoundException();
        }

        $previousParentId = $entity->getParent()?->getId()->toString();
        $previousPosition = $entity->getPosition();

        $this->mapper->toDoctrine($category, $entity);
        $parentId = $entity->getParent()?->getId()->toString();

        if ($previousParentId !== $parentId) {
            $this->renumber($this->siblingsOf($previousParentId, $entity));
        }

        if ($previousParentId !== $parentId || $previousPosition !== $entity->getPosition()) {
            $this->renumber($this->siblingsOf($parentId, $entity), $entity);
        }

        $this->flush();
    }

    /**
     * La clé étrangère `RESTRICT` répond ici si un sujet ou une sous-catégorie est arrivé entre la
     * lecture et le commit : le même 409 que le contrôle de l'agrégat, plutôt qu'un 500.
     */
    public function delete(Category $category): void
    {
        $entity = $this->em->find(CategoryEntity::class, $category->getId()->toString());

        if (!$entity instanceof CategoryEntity) {
            return;
        }

        $this->em->remove($entity);
        $this->renumber($this->siblingsOf($entity->getParent()?->getId()->toString(), $entity));

        try {
            $this->em->flush();
        } catch (ForeignKeyConstraintViolationException $exception) {
            throw CategoryNotEmptyException::stillUsed($exception);
        }
    }

    public function isNameOrSlugTaken(?CategoryId $parentId, CategoryName $name, Slug $slug, ?CategoryId $except = null): bool
    {
        $qb = $this->em->createQueryBuilder()
            ->select('1')
            ->from(CategoryEntity::class, 'c')
            ->where('c.name = :name OR c.slug = :slug')
            ->setParameter('name', $name->toString())
            ->setParameter('slug', $slug->toString())
            ->setMaxResults(1);

        if ($parentId instanceof CategoryId) {
            $qb->andWhere('IDENTITY(c.parent) = :parent')->setParameter('parent', $parentId->toString());
        } else {
            $qb->andWhere('c.parent IS NULL');
        }

        if ($except instanceof CategoryId) {
            $qb->andWhere('c.id != :except')->setParameter('except', $except->toString());
        }

        return [] !== $qb->getQuery()->getScalarResult();
    }

    /**
     * @return list<CategoryEntity>
     */
    private function allEntities(): array
    {
        /** @var list<CategoryEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('c')
            ->from(CategoryEntity::class, 'c')
            ->orderBy('c.position', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $entities;
    }

    /**
     * Les sœurs sous ce parent (`null` : les racines), par rang, sans `$except`.
     *
     * @return list<CategoryEntity>
     */
    private function siblingsOf(?string $parentId, ?CategoryEntity $except): array
    {
        return array_values(array_filter(
            $this->allEntities(),
            static fn (CategoryEntity $sibling): bool => $sibling !== $except
                && $sibling->getParent()?->getId()->toString() === $parentId,
        ));
    }

    /**
     * Rangs 1, 2, 3… dans l'ordre actuel ; `$placed` est inséré au rang qu'il porte, ramené dans
     * la fratrie.
     *
     * @param list<CategoryEntity> $siblings
     */
    private function renumber(array $siblings, ?CategoryEntity $placed = null): void
    {
        if ($placed instanceof CategoryEntity) {
            $index = max(0, min($placed->getPosition() - 1, count($siblings)));
            array_splice($siblings, $index, 0, [$placed]);
        }

        foreach ($siblings as $rank => $sibling) {
            if ($sibling->getPosition() !== $rank + 1) {
                $sibling->setPosition($rank + 1);
            }
        }
    }

    /**
     * La contrainte unique ne se déclenche que si deux écritures ont passé le contrôle du cas
     * d'usage en même temps : elle répond alors le même 409 que lui, plutôt qu'un 500.
     */
    private function flush(): void
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new CategoryNameAlreadyUsedException(previous: $exception);
        }
    }
}
