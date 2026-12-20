<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use App\Application\Forum\Port\PostRepositoryInterface;
use App\Domain\Forum\Exception\PostNotFoundException;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Compteurs et derniers messages : `ForumCounters`, qui dit pourquoi ils restent justes.
 */
final readonly class DoctrinePostRepository implements PostRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private PostMapper $mapper,
        private ForumCounters $counters,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): PostId
    {
        return PostId::fromString($this->uuidGenerator->generate());
    }

    public function add(Post $reply): void
    {
        $this->em->getConnection()->transactional(function () use ($reply): void {
            $topicId = $reply->getTopicId()->toString();
            $categoryId = $this->counters->lockTopic($topicId);

            if (null === $categoryId) {
                throw new TopicNotFoundException();
            }

            $this->counters->lockCategories($categoryId);
            $this->em->persist($this->mapper->toDoctrine($reply));
            $this->em->flush();

            $this->adjust($topicId, $categoryId, $reply->getAuthorId(), 1);
        });
    }

    public function save(Post $post): void
    {
        $entity = $this->em->find(PostEntity::class, $post->getId()->toString());

        if (!$entity instanceof PostEntity) {
            throw new PostNotFoundException();
        }

        $this->mapper->toDoctrine($post, $entity);
        $this->em->flush();
    }

    /**
     * Le sujet verrouillé, le message est relu : deux suppressions simultanées du même message se
     * suivent, et la seconde, qui ne le trouve plus, ne décompte rien.
     */
    public function delete(Post $post): void
    {
        $this->em->getConnection()->transactional(function () use ($post): void {
            $topicId = $post->getTopicId()->toString();
            $categoryId = $this->counters->lockTopic($topicId);
            $stillThere = $this->em->getConnection()->fetchOne('SELECT 1 FROM forum_post WHERE id = :id', ['id' => $post->getId()->toString()]);
            $entity = $this->em->find(PostEntity::class, $post->getId()->toString());

            if (null === $categoryId || false === $stillThere || !$entity instanceof PostEntity) {
                return;
            }

            $this->counters->lockCategories($categoryId);
            $authorId = $entity->getAuthorId()?->toString();
            $this->em->remove($entity);
            $this->em->flush();

            $this->adjust($topicId, $categoryId, null === $authorId ? null : AuthorId::fromString($authorId), -1);
        });
    }

    public function findById(PostId $id): ?Post
    {
        $entity = $this->em->find(PostEntity::class, $id->toString());

        return $entity instanceof PostEntity ? $this->mapper->toDomain($entity) : null;
    }

    public function listByTopic(TopicId $topicId, int $page, int $itemsPerPage): array
    {
        $totalItems = (int) $this->em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM forum_post WHERE topic_id = :topic',
            ['topic' => $topicId->toString()],
        );

        /** @var list<PostEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('p')
            ->from(PostEntity::class, 'p')
            ->where('IDENTITY(p.topic) = :topic')
            ->setParameter('topic', $topicId->toString())
            ->orderBy('p.createdAt', 'ASC')
            // Départage des messages écrits dans la même seconde : le message initial d'abord, puis
            // une clé totale, sans laquelle un message pourrait apparaître sur deux pages.
            ->addOrderBy('p.initial', 'DESC')
            ->addOrderBy('p.id', 'ASC')
            ->setFirstResult(max(0, ($page - 1) * $itemsPerPage))
            ->setMaxResults($itemsPerPage)
            ->getQuery()
            ->getResult();

        return [
            'items' => array_map($this->mapper->toDomain(...), $entities),
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function findByAuthor(AuthorId $authorId): array
    {
        /** @var list<PostEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('p')
            ->from(PostEntity::class, 'p')
            ->where('p.authorId = :author')
            ->setParameter('author', $authorId->toString())
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map($this->mapper->toDomain(...), $entities);
    }

    public function forgetAuthorStats(AuthorId $authorId): void
    {
        $this->em->getConnection()->executeStatement(
            'DELETE FROM forum_member_stats WHERE user_account_id = :id',
            ['id' => $authorId->toString()],
        );
    }

    private function adjust(string $topicId, string $categoryId, ?AuthorId $authorId, int $delta): void
    {
        $this->counters->adjustTopic($topicId, $delta);
        $this->counters->refreshTopicLastPost($topicId);
        $this->counters->adjustCategory($categoryId, 0, $delta);
        $this->counters->refreshCategoryLastPost($categoryId);

        if ($authorId instanceof AuthorId) {
            $this->counters->adjustMember($authorId->toString(), $delta);
        }

        $this->counters->reloadManaged(TopicEntity::class, $topicId);
        $this->counters->reloadManaged(CategoryEntity::class, $categoryId);
    }
}
