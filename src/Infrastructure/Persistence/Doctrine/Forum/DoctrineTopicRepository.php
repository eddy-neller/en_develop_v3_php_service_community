<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use App\Infrastructure\Persistence\Doctrine\SearchFilter;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Compteurs et derniers messages : `ForumCounters`, qui dit pourquoi ils restent justes.
 */
final readonly class DoctrineTopicRepository implements TopicRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private TopicMapper $topicMapper,
        private PostMapper $postMapper,
        private ForumCounters $counters,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): TopicId
    {
        return TopicId::fromString($this->uuidGenerator->generate());
    }

    /**
     * Le sujet est neuf : personne d'autre ne le voit, il n'y a que sa catégorie à verrouiller.
     */
    public function open(Topic $topic, Post $initialPost): void
    {
        $this->em->getConnection()->transactional(function () use ($topic, $initialPost): void {
            $topicId = $topic->getId()->toString();
            $categoryId = $topic->getCategoryId()->toString();

            $this->counters->lockCategories($categoryId);
            $this->em->persist($this->topicMapper->toDoctrine($topic));
            $this->em->persist($this->postMapper->toDoctrine($initialPost));
            $this->flush();

            $this->counters->adjustTopic($topicId, 1);
            $this->counters->refreshTopicLastPost($topicId);
            $this->counters->adjustCategory($categoryId, 1, 1);
            $this->counters->refreshCategoryLastPost($categoryId);

            $authorId = $initialPost->getAuthorId();

            if ($authorId instanceof AuthorId) {
                $this->counters->adjustMember($authorId->toString(), 1);
            }

            $this->counters->reloadManaged(TopicEntity::class, $topicId);
            $this->counters->reloadManaged(CategoryEntity::class, $categoryId);
        });
    }

    /**
     * La catégorie d'avant est relue en base, ligne du sujet verrouillée : lue dans l'agrégat, elle
     * serait celle de sa lecture, et deux déplacements simultanés feraient dériver les compteurs.
     */
    public function save(Topic $topic): void
    {
        $this->em->getConnection()->transactional(function () use ($topic): void {
            $topicId = $topic->getId()->toString();
            $previousCategoryId = $this->counters->lockTopic($topicId);
            $entity = $this->em->find(TopicEntity::class, $topicId);

            if (null === $previousCategoryId || !$entity instanceof TopicEntity) {
                throw new TopicNotFoundException();
            }

            $categoryId = $topic->getCategoryId()->toString();

            if ($previousCategoryId === $categoryId) {
                $this->topicMapper->toDoctrine($topic, $entity);
                $this->em->flush();

                return;
            }

            $this->counters->lockCategories($previousCategoryId, $categoryId);
            $this->topicMapper->toDoctrine($topic, $entity);
            $this->flush();

            $postCount = $this->postCountOf($topicId);
            $this->counters->adjustCategory($previousCategoryId, -1, -$postCount);
            $this->counters->adjustCategory($categoryId, 1, $postCount);
            $this->counters->refreshCategoryLastPost($previousCategoryId);
            $this->counters->refreshCategoryLastPost($categoryId);
            $this->counters->reloadManaged(CategoryEntity::class, $previousCategoryId, $categoryId);
        });
    }

    /**
     * Les messages partent par la clé étrangère `ON DELETE CASCADE` ; leurs auteurs sont décomptés
     * avant, d'après les messages encore en base, par identifiant croissant : deux sujets supprimés
     * en même temps peuvent avoir des auteurs communs, et s'interbloqueraient sinon.
     */
    public function delete(Topic $topic): void
    {
        $this->em->getConnection()->transactional(function () use ($topic): void {
            $topicId = $topic->getId()->toString();
            $categoryId = $this->counters->lockTopic($topicId);
            $entity = $this->em->find(TopicEntity::class, $topicId);

            if (null === $categoryId || !$entity instanceof TopicEntity) {
                return;
            }

            $this->counters->lockCategories($categoryId);

            /** @var list<array{author_id: string, posts: int|string}> $authors */
            $authors = $this->em->getConnection()->fetchAllAssociative(
                'SELECT author_id, COUNT(*) AS posts FROM forum_post WHERE topic_id = :id AND author_id IS NOT NULL GROUP BY author_id ORDER BY author_id',
                ['id' => $topicId],
            );

            foreach ($authors as $author) {
                $this->counters->adjustMember($author['author_id'], -(int) $author['posts']);
            }

            $postCount = $this->postCountOf($topicId);
            $this->em->remove($entity);
            $this->em->flush();

            $this->counters->adjustCategory($categoryId, -1, -$postCount);
            $this->counters->refreshCategoryLastPost($categoryId);
            $this->counters->reloadManaged(CategoryEntity::class, $categoryId);
        });
    }

    public function findById(TopicId $id): ?Topic
    {
        $entity = $this->em->find(TopicEntity::class, $id->toString());

        return $entity instanceof TopicEntity ? $this->topicMapper->toDomain($entity) : null;
    }

    /**
     * `PESSIMISTIC_WRITE` : un `SELECT … FOR UPDATE`, qui n'a de sens que dans une transaction.
     */
    public function findByIdForUpdate(TopicId $id): ?Topic
    {
        $entity = $this->em->find(TopicEntity::class, $id->toString(), LockMode::PESSIMISTIC_WRITE);

        return $entity instanceof TopicEntity ? $this->topicMapper->toDomain($entity) : null;
    }

    public function findByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<TopicEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('t')
            ->from(TopicEntity::class, 't')
            ->where('t.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (TopicId $id): string => $id->toString(), $ids))
            ->getQuery()
            ->getResult();

        $byId = [];
        foreach ($entities as $entity) {
            $byId[$entity->getId()->toString()] = $entity;
        }

        $topics = [];
        foreach ($ids as $id) {
            if (isset($byId[$id->toString()])) {
                $topics[] = $this->topicMapper->toDomain($byId[$id->toString()]);
            }
        }

        return $topics;
    }

    public function list(?array $categoryIds, ?bool $pinned, ?bool $closed, ?string $search, int $page, int $itemsPerPage): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('t')
            ->from(TopicEntity::class, 't');

        if (null !== $categoryIds) {
            $qb->andWhere('IDENTITY(t.category) IN (:categories)')
                ->setParameter('categories', array_map(static fn (CategoryId $id): string => $id->toString(), $categoryIds));
        }

        if (null !== $pinned) {
            $qb->andWhere('t.pinned = :pinned')->setParameter('pinned', $pinned);
        }

        if (null !== $closed) {
            $qb->andWhere('t.closed = :closed')->setParameter('closed', $closed);
        }

        if (null !== $search) {
            SearchFilter::apply($qb, $search, SearchFilter::text('t.title'), SearchFilter::username('t.authorId'));
        }

        $totalItems = (int) (clone $qb)->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();

        /** @var list<TopicEntity> $entities */
        $entities = $qb
            // L'index (pinned, last_post_at) sert ce tri ; l'identifiant le rend total, sans quoi
            // deux sujets de la même seconde pourraient changer de page d'une lecture à l'autre.
            ->orderBy('t.pinned', 'DESC')
            ->addOrderBy('t.lastPostAt', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->setFirstResult(max(0, ($page - 1) * $itemsPerPage))
            ->setMaxResults($itemsPerPage)
            ->getQuery()
            ->getResult();

        return [
            'items' => array_map($this->topicMapper->toDomain(...), $entities),
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function findByAuthor(AuthorId $authorId): array
    {
        /** @var list<TopicEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('t')
            ->from(TopicEntity::class, 't')
            ->where('t.authorId = :author')
            ->setParameter('author', $authorId->toString())
            ->orderBy('t.id', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map($this->topicMapper->toDomain(...), $entities);
    }

    /**
     * Un `UPDATE … SET view_count = view_count + 1` : deux lectures simultanées en comptent bien
     * deux, là où un `save()` de l'agrégat lu effacerait les vues comptées entre-temps.
     */
    public function incrementViewCount(TopicId $id): bool
    {
        $updated = $this->em->getConnection()->executeStatement(
            'UPDATE forum_topic SET view_count = view_count + 1 WHERE id = :id',
            ['id' => $id->toString()],
        );

        return $updated > 0;
    }

    private function postCountOf(string $topicId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT post_count FROM forum_topic WHERE id = :id', ['id' => $topicId]);
    }

    /**
     * La catégorie a été supprimée depuis que le cas d'usage l'a lue : la clé étrangère refuse le
     * sujet, qui ne peut pas exister sans elle.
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
