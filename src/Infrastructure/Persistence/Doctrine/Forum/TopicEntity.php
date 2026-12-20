<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Sujet du forum.
 *
 * - **`category_id` en `ON DELETE RESTRICT`** : une catégorie qui contient encore un sujet ne
 *   disparaît pas.
 * - **`initial_post_id`** : simple identifiant, sans clé étrangère. Le sujet et son message initial
 *   se désignent l'un l'autre ; une clé dans chaque sens obligerait à insérer l'un avant que l'autre
 *   existe.
 * - **`post_count`, `view_count`, `last_post_id`, `last_post_at` ne sont jamais écrits par l'ORM** :
 *   `DoctrinePostRepository` et `DoctrineTopicRepository` les tiennent en SQL. `last_post_at`
 *   recopie la date du dernier message pour que la liste se trie sur un index
 *   (`ForumTopicActivityIdx` : épinglés d'abord, puis activité la plus récente), sans jointure.
 */
#[ORM\Table(name: 'forum_topic')]
#[ORM\Index(name: 'ForumTopicCategoryIdx', columns: ['category_id'])]
#[ORM\Index(name: 'ForumTopicAuthorIdx', columns: ['author_id'])]
#[ORM\Index(name: 'ForumTopicActivityIdx', columns: ['pinned', 'last_post_at'])]
#[ORM\Entity]
class TopicEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\ManyToOne(targetEntity: CategoryEntity::class)]
    #[ORM\JoinColumn(name: 'category_id', nullable: false, onDelete: 'RESTRICT')]
    private CategoryEntity $category;

    /**
     * Compte de l'auteur chez `service_identity`, sans clé étrangère. `null` une fois le compte
     * supprimé : le sujet reste, anonyme.
     */
    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?UuidInterface $authorId = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $title;

    #[ORM\Column(type: Types::STRING, length: 128)]
    private string $slug;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $initialPostId;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $pinned = false;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $closed = false;

    #[ORM\Column(type: Types::INTEGER, insertable: false, updatable: false, options: ['default' => 0])]
    private int $postCount = 0;

    #[ORM\Column(type: Types::INTEGER, insertable: false, updatable: false, options: ['default' => 0])]
    private int $viewCount = 0;

    #[ORM\Column(type: 'uuid', nullable: true, insertable: false, updatable: false)]
    // @phpstan-ignore property.unusedType (Doctrine hydrates it from the column the repository writes in SQL)
    private ?UuidInterface $lastPostId = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true, insertable: false, updatable: false)]
    // @phpstan-ignore property.unusedType (Doctrine hydrates it from the column the repository writes in SQL)
    private ?DateTimeImmutable $lastPostAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    public function getId(): UuidInterface
    {
        return $this->id;
    }

    public function setId(UuidInterface $id): void
    {
        $this->id = $id;
    }

    public function getCategory(): CategoryEntity
    {
        return $this->category;
    }

    public function setCategory(CategoryEntity $category): void
    {
        $this->category = $category;
    }

    public function getAuthorId(): ?UuidInterface
    {
        return $this->authorId;
    }

    public function setAuthorId(?UuidInterface $authorId): void
    {
        $this->authorId = $authorId;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): void
    {
        $this->slug = $slug;
    }

    public function getInitialPostId(): UuidInterface
    {
        return $this->initialPostId;
    }

    public function setInitialPostId(UuidInterface $initialPostId): void
    {
        $this->initialPostId = $initialPostId;
    }

    public function isPinned(): bool
    {
        return $this->pinned;
    }

    public function setPinned(bool $pinned): void
    {
        $this->pinned = $pinned;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function setClosed(bool $closed): void
    {
        $this->closed = $closed;
    }

    public function getPostCount(): int
    {
        return $this->postCount;
    }

    public function getViewCount(): int
    {
        return $this->viewCount;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(DateTimeImmutable $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(DateTimeImmutable $updatedAt): void
    {
        $this->updatedAt = $updatedAt;
    }

    public function getLastPostId(): ?UuidInterface
    {
        return $this->lastPostId;
    }

    public function getLastPostAt(): ?DateTimeImmutable
    {
        return $this->lastPostAt;
    }
}
