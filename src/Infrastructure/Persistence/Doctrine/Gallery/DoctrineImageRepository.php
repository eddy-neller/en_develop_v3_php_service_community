<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Gallery;

use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Chaque écriture d'image corrige, dans **sa** transaction, le compteur `image_count` de sa
 * catégorie, par un incrément SQL. La catégorie d'avant est toujours relue en base, ligne
 * verrouillée (`FOR UPDATE`) : deux déplacements simultanés de la même image se suivent, et le
 * second part de la catégorie où le premier l'a laissée. Lue dans l'agrégat, elle serait celle de
 * sa lecture, et les compteurs dériveraient comme ceux de l'API en_develop_v2.
 *
 * Un déplacement corrige ses deux catégories par identifiant croissant : chaque `UPDATE` verrouille sa
 * ligne jusqu'au commit, et deux déplacements en sens inverse s'interbloqueraient sinon.
 */
final readonly class DoctrineImageRepository implements ImageRepositoryInterface
{
    /**
     * Champ exposé par l'API → expression de tri.
     */
    private const array SORTABLE_FIELDS = [
        'imageName' => 'i.imageName',
        'nbView' => 'i.viewCount',
        'createdAt' => 'i.createdAt',
        'category.title' => 'c.slug',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private ImageMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): ImageId
    {
        return ImageId::fromString($this->uuidGenerator->generate());
    }

    public function list(
        ?CategoryId $category,
        bool $includeSubcategories,
        array $orderBy,
        int $page,
        int $itemsPerPage,
    ): array {
        $qb = $this->em->createQueryBuilder()
            ->from(ImageEntity::class, 'i')
            ->join('i.category', 'c');

        if ($category instanceof CategoryId) {
            $qb->andWhere('c.id IN (:categories)')
                ->setParameter('categories', $includeSubcategories ? $this->branchIds($category) : [$category->toString()]);
        }

        $totalItems = (int) (clone $qb)->select('COUNT(i.id)')->getQuery()->getSingleScalarResult();

        $qb->select('i', 'c');

        foreach ($orderBy as $field => $direction) {
            if (isset(self::SORTABLE_FIELDS[$field])) {
                $qb->addOrderBy(self::SORTABLE_FIELDS[$field], 'ASC' === strtoupper($direction) ? 'ASC' : 'DESC');
            }
        }

        // Départage des ex aequo : sans clé totale, une image pourrait apparaître sur deux pages.
        $qb->addOrderBy('i.id', 'ASC');
        $qb->setFirstResult(max(0, ($page - 1) * $itemsPerPage))->setMaxResults($itemsPerPage);

        /** @var list<ImageEntity> $entities */
        $entities = $qb->getQuery()->getResult();

        return [
            'items' => array_map($this->mapper->toDomain(...), $entities),
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function add(Image $image): void
    {
        $this->em->getConnection()->transactional(function () use ($image): void {
            $this->em->persist($this->mapper->toDoctrine($image));
            $this->flush();
            $this->adjustImageCount($image->getCategoryId()->toString(), 1);
        });
    }

    public function save(Image $image): void
    {
        $this->em->getConnection()->transactional(function () use ($image): void {
            $previousCategoryId = $this->lockCategoryOf($image->getId());
            $entity = $this->em->find(ImageEntity::class, $image->getId()->toString());

            if (null === $previousCategoryId || !$entity instanceof ImageEntity) {
                throw new ImageNotFoundException();
            }

            $this->mapper->toDoctrine($image, $entity);
            $this->flush();

            $categoryId = $image->getCategoryId()->toString();

            if ($previousCategoryId !== $categoryId) {
                $deltas = [$previousCategoryId => -1, $categoryId => 1];
                ksort($deltas, SORT_STRING);

                foreach ($deltas as $id => $delta) {
                    $this->adjustImageCount($id, $delta);
                }
            }
        });
    }

    public function delete(Image $image): void
    {
        $this->em->getConnection()->transactional(function () use ($image): void {
            $categoryId = $this->lockCategoryOf($image->getId());
            $entity = $this->em->find(ImageEntity::class, $image->getId()->toString());

            if (null === $categoryId || !$entity instanceof ImageEntity) {
                return;
            }

            $this->em->remove($entity);
            $this->em->flush();
            $this->adjustImageCount($categoryId, -1);
        });
    }

    public function findById(ImageId $id): ?Image
    {
        $entity = $this->em->find(ImageEntity::class, $id->toString());

        return $entity instanceof ImageEntity ? $this->mapper->toDomain($entity) : null;
    }

    public function findByIdForUpdate(ImageId $id): ?Image
    {
        $entity = $this->em->find(ImageEntity::class, $id->toString(), LockMode::PESSIMISTIC_WRITE);

        return $entity instanceof ImageEntity ? $this->mapper->toDomain($entity) : null;
    }

    /**
     * Un `UPDATE … SET view_count = view_count + 1` : deux vues simultanées en comptent bien deux, là
     * où un `save()` de l'agrégat lu effacerait les vues comptées entre-temps.
     */
    public function incrementViewCount(ImageId $id): bool
    {
        $updated = $this->em->getConnection()->executeStatement(
            'UPDATE gallery_image SET view_count = view_count + 1 WHERE id = :id',
            ['id' => $id->toString()],
        );

        return $updated > 0;
    }

    /**
     * La catégorie et toute sa branche, en une requête récursive. `UNION`, et non `UNION ALL`,
     * élimine les lignes déjà vues : même sur une base corrompue qui contiendrait un cycle, la
     * récursion s'arrête.
     *
     * @return list<string>
     */
    private function branchIds(CategoryId $category): array
    {
        /** @var list<string> $ids */
        $ids = $this->em->getConnection()->fetchFirstColumn(
            'WITH RECURSIVE branch(id) AS ('
            . ' SELECT id FROM gallery_category WHERE id = :id'
            . ' UNION'
            . ' SELECT child.id FROM gallery_category child JOIN branch ON child.parent_id = branch.id'
            . ') SELECT id FROM branch',
            ['id' => $category->toString()],
        );

        return $ids;
    }

    /**
     * La catégorie actuelle de l'image, lue en base, ligne verrouillée jusqu'au commit.
     */
    private function lockCategoryOf(ImageId $id): ?string
    {
        $categoryId = $this->em->getConnection()->fetchOne(
            'SELECT category_id FROM gallery_image WHERE id = :id FOR UPDATE',
            ['id' => $id->toString()],
        );

        return is_string($categoryId) ? $categoryId : null;
    }

    private function adjustImageCount(string $categoryId, int $delta): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE gallery_category SET image_count = image_count + :delta WHERE id = :id',
            ['delta' => $delta, 'id' => $categoryId],
        );
    }

    /**
     * La catégorie a été supprimée depuis que le cas d'usage l'a lue : la clé étrangère refuse
     * l'image, qui ne peut pas exister sans elle.
     */
    private function flush(): void
    {
        try {
            $this->em->flush();
        } catch (ForeignKeyConstraintViolationException $exception) {
            throw new CategoryNotFoundException(previous: $exception);
        }
    }
}
