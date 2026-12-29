<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Jukebox;

use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Exception\SongNotFoundException;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\SongId;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use App\Infrastructure\Persistence\Doctrine\SearchFilter;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Chaque écriture de morceau corrige, dans **sa** transaction, le compteur `song_count` de sa
 * catégorie, par un incrément SQL. La catégorie d'avant est toujours relue en base, ligne
 * verrouillée (`FOR UPDATE`) : deux déplacements simultanés du même morceau se suivent, et le
 * second part de la catégorie où le premier l'a laissée. Lue dans l'agrégat, elle serait celle de
 * sa lecture, et les compteurs dériveraient comme ceux de l'API en_develop_v2.
 *
 * Un déplacement corrige ses deux catégories par identifiant croissant : chaque `UPDATE` verrouille sa
 * ligne jusqu'au commit, et deux déplacements en sens inverse s'interbloqueraient sinon.
 */
final readonly class DoctrineSongRepository implements SongRepositoryInterface
{
    /**
     * Champ exposé par l'API → expression de tri. Un morceau n'a pas de slug : son titre se trie sans
     * casse ni accents par `SEARCHABLE()`, comme il se cherche.
     */
    private const array SORTABLE_FIELDS = [
        'title' => 'SEARCHABLE(s.title)',
        'nbListen' => 's.listenCount',
        'createdAt' => 's.createdAt',
        'category.title' => 'c.slug',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private SongMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): SongId
    {
        return SongId::fromString($this->uuidGenerator->generate());
    }

    public function list(
        ?CategoryId $category,
        bool $includeSubcategories,
        ?string $search,
        array $orderBy,
        int $page,
        int $itemsPerPage,
    ): array {
        $qb = $this->em->createQueryBuilder()
            ->from(SongEntity::class, 's')
            ->join('s.category', 'c');

        if ($category instanceof CategoryId) {
            $qb->andWhere('c.id IN (:categories)')
                ->setParameter('categories', $includeSubcategories ? $this->branchIds($category) : [$category->toString()]);
        }

        if (null !== $search) {
            SearchFilter::apply($qb, $search, SearchFilter::text('s.title'));
        }

        $totalItems = (int) (clone $qb)->select('COUNT(s.id)')->getQuery()->getSingleScalarResult();

        $qb->select('s', 'c');

        foreach ($orderBy as $field => $direction) {
            if (isset(self::SORTABLE_FIELDS[$field])) {
                $qb->addOrderBy(self::SORTABLE_FIELDS[$field], 'ASC' === strtoupper($direction) ? 'ASC' : 'DESC');
            }
        }

        // Départage des ex aequo : sans clé totale, un morceau pourrait apparaître sur deux pages.
        $qb->addOrderBy('s.id', 'ASC');
        $qb->setFirstResult(max(0, ($page - 1) * $itemsPerPage))->setMaxResults($itemsPerPage);

        /** @var list<SongEntity> $entities */
        $entities = $qb->getQuery()->getResult();

        return [
            'items' => array_map($this->mapper->toDomain(...), $entities),
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function findByCategory(CategoryId $category): array
    {
        /** @var list<SongEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('s', 'c')
            ->from(SongEntity::class, 's')
            ->join('s.category', 'c')
            ->where('c.id = :category')
            ->setParameter('category', $category->toString())
            ->orderBy('s.listenCount', 'DESC')
            // Départage des ex aequo, comme dans `list()` : l'ordre ne change pas d'une lecture à l'autre.
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map($this->mapper->toDomain(...), $entities);
    }

    public function add(Song $song): void
    {
        $this->em->getConnection()->transactional(function () use ($song): void {
            $this->em->persist($this->mapper->toDoctrine($song));
            $this->flush();
            $this->adjustSongCount($song->getCategoryId()->toString(), 1);
        });
    }

    public function save(Song $song): void
    {
        $this->em->getConnection()->transactional(function () use ($song): void {
            $previousCategoryId = $this->lockCategoryOf($song->getId());
            $entity = $this->em->find(SongEntity::class, $song->getId()->toString());

            if (null === $previousCategoryId || !$entity instanceof SongEntity) {
                throw new SongNotFoundException();
            }

            $this->mapper->toDoctrine($song, $entity);
            $this->flush();

            $categoryId = $song->getCategoryId()->toString();

            if ($previousCategoryId !== $categoryId) {
                $deltas = [$previousCategoryId => -1, $categoryId => 1];
                ksort($deltas, SORT_STRING);

                foreach ($deltas as $id => $delta) {
                    $this->adjustSongCount($id, $delta);
                }
            }
        });
    }

    public function delete(Song $song): void
    {
        $this->em->getConnection()->transactional(function () use ($song): void {
            $categoryId = $this->lockCategoryOf($song->getId());
            $entity = $this->em->find(SongEntity::class, $song->getId()->toString());

            if (null === $categoryId || !$entity instanceof SongEntity) {
                return;
            }

            $this->em->remove($entity);
            $this->em->flush();
            $this->adjustSongCount($categoryId, -1);
        });
    }

    public function findById(SongId $id): ?Song
    {
        $entity = $this->em->find(SongEntity::class, $id->toString());

        return $entity instanceof SongEntity ? $this->mapper->toDomain($entity) : null;
    }

    public function findByIdForUpdate(SongId $id): ?Song
    {
        $entity = $this->em->find(SongEntity::class, $id->toString(), LockMode::PESSIMISTIC_WRITE);

        return $entity instanceof SongEntity ? $this->mapper->toDomain($entity) : null;
    }

    /**
     * Un `UPDATE … SET listen_count = listen_count + 1` : deux écoutes simultanées en comptent bien
     * deux, là où un `save()` de l'agrégat lu effacerait les écoutes comptées entre-temps.
     */
    public function incrementListenCount(SongId $id): bool
    {
        $updated = $this->em->getConnection()->executeStatement(
            'UPDATE jukebox_song SET listen_count = listen_count + 1 WHERE id = :id',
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
            . ' SELECT id FROM jukebox_category WHERE id = :id'
            . ' UNION'
            . ' SELECT child.id FROM jukebox_category child JOIN branch ON child.parent_id = branch.id'
            . ') SELECT id FROM branch',
            ['id' => $category->toString()],
        );

        return $ids;
    }

    /**
     * La catégorie actuelle du morceau, lue en base, ligne verrouillée jusqu'au commit.
     */
    private function lockCategoryOf(SongId $id): ?string
    {
        $categoryId = $this->em->getConnection()->fetchOne(
            'SELECT category_id FROM jukebox_song WHERE id = :id FOR UPDATE',
            ['id' => $id->toString()],
        );

        return is_string($categoryId) ? $categoryId : null;
    }

    private function adjustSongCount(string $categoryId, int $delta): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE jukebox_category SET song_count = song_count + :delta WHERE id = :id',
            ['delta' => $delta, 'id' => $categoryId],
        );
    }

    /**
     * La catégorie a été supprimée depuis que le cas d'usage l'a lue : la clé étrangère refuse
     * le morceau, qui ne peut pas exister sans elle.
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
