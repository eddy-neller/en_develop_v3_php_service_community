<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Jukebox;

use App\Application\Jukebox\Port\CategoryRepositoryInterface;
use App\Domain\Jukebox\Exception\CategoryNotEmptyException;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Exception\CategoryTitleAlreadyUsedException;
use App\Domain\Jukebox\Model\Category;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\CategoryTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineCategoryRepository implements CategoryRepositoryInterface
{
    /**
     * Nom du verrou consultatif de l'arbre, haché par PostgreSQL : le même pour toutes les écritures
     * qui en dépendent, et pour elles seules.
     */
    public const string TREE_LOCK = 'jukebox_category_tree';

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
     * Un verrou consultatif de transaction plutôt qu'un `LOCK TABLE` : les lectures, les votes et les
     * dépôts de morceaux n'attendent pas, seules les écritures de l'arbre se suivent. PostgreSQL le
     * relâche seul au commit ou au rollback.
     */
    public function lockTree(): void
    {
        $this->em->getConnection()->executeQuery('SELECT pg_advisory_xact_lock(hashtext(:lock))', ['lock' => self::TREE_LOCK]);
    }

    /**
     * Les parents sont dans le même résultat : leurs proxys sont déjà chargés, aucune requête de plus.
     * Triées par slug, et non par titre : la base range « Éclair » et « zebra » après « Zoo ».
     */
    public function findAll(): array
    {
        /** @var list<CategoryEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('c')
            ->from(CategoryEntity::class, 'c')
            ->orderBy('c.slug', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map($this->mapper->toDomain(...), $entities);
    }

    public function findById(CategoryId $id): ?Category
    {
        $entity = $this->em->find(CategoryEntity::class, $id->toString());

        return $entity instanceof CategoryEntity ? $this->mapper->toDomain($entity) : null;
    }

    public function add(Category $category): void
    {
        $this->em->persist($this->mapper->toDoctrine($category));
        $this->flush();
    }

    public function save(Category $category): void
    {
        $entity = $this->em->find(CategoryEntity::class, $category->getId()->toString());

        if (!$entity instanceof CategoryEntity) {
            throw new CategoryNotFoundException();
        }

        $this->mapper->toDoctrine($category, $entity);
        $this->flush();
    }

    /**
     * La clé étrangère `RESTRICT` répond ici si un morceau ou une sous-catégorie est arrivé entre la
     * lecture et le commit : le même 409 que le contrôle de l'agrégat, plutôt qu'un 500.
     */
    public function delete(Category $category): void
    {
        $entity = $this->em->find(CategoryEntity::class, $category->getId()->toString());

        if (!$entity instanceof CategoryEntity) {
            return;
        }

        $this->em->remove($entity);

        try {
            $this->em->flush();
        } catch (ForeignKeyConstraintViolationException $exception) {
            throw CategoryNotEmptyException::stillUsed($exception);
        }
    }

    public function isTitleOrSlugTaken(CategoryTitle $title, Slug $slug, ?CategoryId $except = null): bool
    {
        $qb = $this->em->createQueryBuilder()
            ->select('1')
            ->from(CategoryEntity::class, 'c')
            ->where('c.title = :title OR c.slug = :slug')
            ->setParameter('title', $title->toString())
            ->setParameter('slug', $slug->toString())
            ->setMaxResults(1);

        if ($except instanceof CategoryId) {
            $qb->andWhere('c.id != :except')->setParameter('except', $except->toString());
        }

        return [] !== $qb->getQuery()->getScalarResult();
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
            throw new CategoryTitleAlreadyUsedException(previous: $exception);
        }
    }
}
