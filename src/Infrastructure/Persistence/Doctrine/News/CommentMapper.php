<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\News;

use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentContent;
use App\Domain\News\ValueObject\CommentId;
use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\Uuid;

final readonly class CommentMapper
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function toDomain(CommentEntity $entity): Comment
    {
        $authorId = $entity->getAuthorId()?->toString();

        return Comment::reconstitute(
            id: CommentId::fromString($entity->getId()->toString()),
            articleId: ArticleId::fromString($entity->getArticle()->getId()->toString()),
            authorId: null !== $authorId ? AuthorId::fromString($authorId) : null,
            content: CommentContent::fromString($entity->getContent()),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant, article et `createdAt` ne sont écrits qu'à la création : un commentaire ne change
     * jamais d'article. L'article est posé par référence, sans lire sa ligne.
     */
    public function toDoctrine(Comment $comment, ?CommentEntity $entity = null): CommentEntity
    {
        if (!$entity instanceof CommentEntity) {
            $entity = new CommentEntity();
            $entity->setId(Uuid::fromString($comment->getId()->toString()));
            $entity->setArticle($this->em->getReference(ArticleEntity::class, Uuid::fromString($comment->getArticleId()->toString())));
            $entity->setCreatedAt($comment->getCreatedAt());
        }

        $authorId = $comment->getAuthorId()?->toString();

        if ($entity->getAuthorId()?->toString() !== $authorId) {
            $entity->setAuthorId(null !== $authorId ? Uuid::fromString($authorId) : null);
        }

        $entity->setContent($comment->getContent()->toString());
        $entity->setUpdatedAt($comment->getUpdatedAt());

        return $entity;
    }
}
