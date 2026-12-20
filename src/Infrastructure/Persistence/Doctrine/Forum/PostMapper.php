<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use App\Domain\Forum\Model\Post;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final readonly class PostMapper
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function toDomain(PostEntity $entity): Post
    {
        $authorId = $entity->getAuthorId();

        return Post::reconstitute(
            id: PostId::fromString($entity->getId()->toString()),
            topicId: TopicId::fromString($entity->getTopic()->getId()->toString()),
            authorId: $authorId instanceof UuidInterface ? AuthorId::fromString($authorId->toString()) : null,
            content: PostContent::fromString($entity->getContent()),
            initial: $entity->isInitial(),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant, sujet, rang initial et `createdAt` ne changent jamais : écrits sur la branche de
     * création seulement. Le sujet est posé par référence, sans lecture.
     */
    public function toDoctrine(Post $post, ?PostEntity $entity = null): PostEntity
    {
        if (!$entity instanceof PostEntity) {
            $entity = new PostEntity();
            $entity->setId(Uuid::fromString($post->getId()->toString()));
            $entity->setTopic($this->em->getReference(TopicEntity::class, Uuid::fromString($post->getTopicId()->toString())));
            $entity->setInitial($post->isInitial());
            $entity->setCreatedAt($post->getCreatedAt());
        }

        $authorId = $post->getAuthorId()?->toString();

        if ($entity->getAuthorId()?->toString() !== $authorId) {
            $entity->setAuthorId(null === $authorId ? null : Uuid::fromString($authorId));
        }

        $entity->setContent($post->getContent()->toString());
        $entity->setUpdatedAt($post->getUpdatedAt());

        return $entity;
    }
}
