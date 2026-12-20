<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final readonly class TopicMapper
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function toDomain(TopicEntity $entity): Topic
    {
        $authorId = $entity->getAuthorId();

        return Topic::reconstitute(
            id: TopicId::fromString($entity->getId()->toString()),
            categoryId: CategoryId::fromString($entity->getCategory()->getId()->toString()),
            authorId: $authorId instanceof UuidInterface ? AuthorId::fromString($authorId->toString()) : null,
            title: TopicTitle::fromString($entity->getTitle()),
            slug: Slug::fromString($entity->getSlug()),
            initialPostId: PostId::fromString($entity->getInitialPostId()->toString()),
            pinned: $entity->isPinned(),
            closed: $entity->isClosed(),
            postCount: $entity->getPostCount(),
            viewCount: $entity->getViewCount(),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant, message initial et `createdAt` ne sont écrits que sur la branche de création ;
     * l'auteur n'est réécrit que s'il a changé (effacé). Compteurs et dernier message ne sont jamais
     * écrits ici : voir `TopicEntity`.
     */
    public function toDoctrine(Topic $topic, ?TopicEntity $entity = null): TopicEntity
    {
        if (!$entity instanceof TopicEntity) {
            $entity = new TopicEntity();
            $entity->setId(Uuid::fromString($topic->getId()->toString()));
            $entity->setInitialPostId(Uuid::fromString($topic->getInitialPostId()->toString()));
            $entity->setCreatedAt($topic->getCreatedAt());
            $entity->setCategory($this->categoryReference($topic));
        } elseif ($entity->getCategory()->getId()->toString() !== $topic->getCategoryId()->toString()) {
            $entity->setCategory($this->categoryReference($topic));
        }

        $authorId = $topic->getAuthorId()?->toString();

        if ($entity->getAuthorId()?->toString() !== $authorId) {
            $entity->setAuthorId(null === $authorId ? null : Uuid::fromString($authorId));
        }

        $entity->setTitle($topic->getTitle()->toString());
        $entity->setSlug($topic->getSlug()->toString());
        $entity->setPinned($topic->isPinned());
        $entity->setClosed($topic->isClosed());
        $entity->setUpdatedAt($topic->getUpdatedAt());

        return $entity;
    }

    /**
     * La catégorie est posée par référence : aucune lecture de sa ligne.
     */
    private function categoryReference(Topic $topic): CategoryEntity
    {
        return $this->em->getReference(CategoryEntity::class, Uuid::fromString($topic->getCategoryId()->toString()));
    }
}
