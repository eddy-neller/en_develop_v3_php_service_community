<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Catégorie du forum : une racine (`parent_id` nul) ou une sous-catégorie d'une racine.
 *
 * - **`parent_id` en `ON DELETE RESTRICT`** : la base refuse de supprimer une catégorie qui a encore
 *   des sous-catégories, même si l'application se trompait.
 * - **`position`** : rang dans la fratrie, de 1 sans trou, tenu par `DoctrineCategoryRepository`
 *   sous le verrou consultatif de la disposition. Pas de contrainte d'unicité : un décalage de
 *   fratrie passe transitoirement par deux catégories au même rang.
 * - **Nom et slug uniques parmi les sœurs**, racines comprises : deux index uniques
 *   `NULLS NOT DISTINCT` (PostgreSQL 15+), créés par la migration seule, car Doctrine ne sait pas
 *   les décrire. Sans `NULLS NOT DISTINCT`, deux racines pourraient porter le même nom, `NULL`
 *   n'étant égal à rien.
 * - **`topic_count`, `post_count`, `last_post_id` ne sont jamais écrits par l'ORM**
 *   (`insertable: false, updatable: false`) : seuls `DoctrineTopicRepository` et
 *   `DoctrinePostRepository` les modifient, en SQL. Ils ne comptent que les sujets rangés
 *   directement ici : le total d'une racine s'additionne à la lecture. `last_post_id` pointe vers
 *   `forum_post` (`ON DELETE SET NULL`), clé étrangère déclarée par la migration seule : la
 *   cartographier en relation ferait écrire la colonne par l'ORM.
 */
#[ORM\Table(name: 'forum_category')]
#[ORM\Index(name: 'ForumCategoryParentIdx', columns: ['parent_id'])]
#[ORM\Entity]
class CategoryEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'parent_id', nullable: true, onDelete: 'RESTRICT')]
    private ?CategoryEntity $parent = null;

    #[ORM\Column(type: Types::STRING, length: 100)]
    private string $name;

    #[ORM\Column(type: Types::STRING, length: 128)]
    private string $slug;

    #[ORM\Column(type: Types::STRING, length: 200, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Column(type: Types::INTEGER, insertable: false, updatable: false, options: ['default' => 0])]
    private int $topicCount = 0;

    #[ORM\Column(type: Types::INTEGER, insertable: false, updatable: false, options: ['default' => 0])]
    private int $postCount = 0;

    #[ORM\Column(type: 'uuid', nullable: true, insertable: false, updatable: false)]
    // @phpstan-ignore property.unusedType (Doctrine hydrates it from the column the repository writes in SQL)
    private ?UuidInterface $lastPostId = null;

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

    public function getParent(): ?CategoryEntity
    {
        return $this->parent;
    }

    public function setParent(?CategoryEntity $parent): void
    {
        $this->parent = $parent;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): void
    {
        $this->slug = $slug;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function getTopicCount(): int
    {
        return $this->topicCount;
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

    public function getPostCount(): int
    {
        return $this->postCount;
    }

    public function getLastPostId(): ?UuidInterface
    {
        return $this->lastPostId;
    }
}
