<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\News;

use App\Application\News\Port\CommentRepositoryInterface;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Exception\CommentNotFoundException;
use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentId;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Chaque commentaire ajouté ou supprimé corrige, dans **sa** transaction, le compteur
 * `comment_count` de son article, par un incrément SQL. L'API en_develop_v2 recalculait ce compteur
 * dans l'article chargé, et deux commentaires simultanés n'en comptaient qu'un : il fallait une
 * commande pour le recompter (`app:news:nb-comment`), qui n'a plus lieu d'être.
 */
final readonly class DoctrineCommentRepository implements CommentRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private CommentMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): CommentId
    {
        return CommentId::fromString($this->uuidGenerator->generate());
    }

    public function listByArticle(ArticleId $articleId, int $page, int $itemsPerPage): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('c')
            ->from(CommentEntity::class, 'c')
            ->where('IDENTITY(c.article) = :article')
            ->setParameter('article', $articleId->toString())
            ->orderBy('c.createdAt', 'ASC')
            // Départage des commentaires écrits dans la même seconde : sans clé totale, l'un
            // pourrait apparaître sur deux pages.
            ->addOrderBy('c.id', 'ASC')
            ->setFirstResult(max(0, ($page - 1) * $itemsPerPage))
            ->setMaxResults($itemsPerPage);

        $paginator = new Paginator($qb, false);
        $paginator->setUseOutputWalkers(false);

        $totalItems = count($paginator);

        $items = [];
        foreach ($paginator as $entity) {
            if ($entity instanceof CommentEntity) {
                $items[] = $this->mapper->toDomain($entity);
            }
        }

        return [
            'items' => $items,
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function add(Comment $comment): void
    {
        $this->em->getConnection()->transactional(function () use ($comment): void {
            $this->em->persist($this->mapper->toDoctrine($comment));

            try {
                $this->em->flush();
            } catch (ForeignKeyConstraintViolationException $exception) {
                // L'article a été supprimé depuis que le cas d'usage l'a lu.
                throw new ArticleNotFoundException(previous: $exception);
            }

            $this->adjustCommentCount($comment->getArticleId()->toString(), 1);
        });
    }

    public function save(Comment $comment): void
    {
        $entity = $this->em->find(CommentEntity::class, $comment->getId()->toString());

        if (null === $entity) {
            throw new CommentNotFoundException();
        }

        $this->mapper->toDoctrine($comment, $entity);
        $this->em->flush();
    }

    /**
     * La ligne est d'abord verrouillée (`FOR UPDATE`) : deux suppressions simultanées du même
     * commentaire se suivent, et la seconde, qui ne le trouve plus, ne décompte rien.
     */
    public function delete(Comment $comment): void
    {
        $this->em->getConnection()->transactional(function () use ($comment): void {
            $articleId = $this->em->getConnection()->fetchOne(
                'SELECT article_id FROM news_comment WHERE id = :id FOR UPDATE',
                ['id' => $comment->getId()->toString()],
            );
            $entity = $this->em->find(CommentEntity::class, $comment->getId()->toString());

            if (!is_string($articleId) || !$entity instanceof CommentEntity) {
                return;
            }

            $this->em->remove($entity);
            $this->em->flush();
            $this->adjustCommentCount($articleId, -1);
        });
    }

    public function findById(CommentId $id): ?Comment
    {
        $entity = $this->em->find(CommentEntity::class, $id->toString());

        return null === $entity ? null : $this->mapper->toDomain($entity);
    }

    public function findByAuthor(AuthorId $authorId): array
    {
        return array_map(
            $this->mapper->toDomain(...),
            $this->em->getRepository(CommentEntity::class)->findBy(['authorId' => $authorId->toString()], ['id' => 'ASC']),
        );
    }

    private function adjustCommentCount(string $articleId, int $delta): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE news_article SET comment_count = comment_count + :delta WHERE id = :id',
            ['delta' => $delta, 'id' => $articleId],
        );
    }
}
