<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Gallery;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Catégorie de la galerie : une ligne ne connaît que son parent (liste d'adjacence). Ni chemin, ni
 * niveau, ni bornes de nested set : déplacer une branche ne réécrit qu'une colonne, et l'arbre se
 * reconstruit en mémoire (`Tree`) ou en SQL (`WITH RECURSIVE`, `DoctrineImageRepository`).
 *
 * - **`parent_id` en `ON DELETE RESTRICT`** : la base refuse de supprimer une catégorie qui a encore
 *   des sous-catégories, même si l'application se trompait. L'ancienne API supprimait la branche.
 * - **`image_count` n'est jamais écrit par l'ORM** (`insertable: false, updatable: false`) : seul
 *   `DoctrineImageRepository` le modifie, par incréments SQL. Une sauvegarde de la catégorie ne peut
 *   donc pas l'écraser avec une valeur lue avant un dépôt. La migration y ajoute un
 *   `CHECK (image_count >= 0)`, que Doctrine ne sait pas décrire.
 * - Intitulé et slug uniques en base aussi : la contrainte arrête deux créations simultanées.
 */
#[ORM\Table(name: 'gallery_category')]
#[ORM\UniqueConstraint(name: 'GalleryCategoryTitleUniq', columns: ['title'])]
#[ORM\UniqueConstraint(name: 'GalleryCategorySlugUniq', columns: ['slug'])]
#[ORM\Index(name: 'GalleryCategoryParentIdx', columns: ['parent_id'])]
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
    private string $title;

    #[ORM\Column(type: Types::STRING, length: 128)]
    private string $slug;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: Types::INTEGER, insertable: false, updatable: false, options: ['default' => 0])]
    private int $imageCount = 0;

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

    public function getParent(): ?self
    {
        return $this->parent;
    }

    public function setParent(?self $parent): void
    {
        $this->parent = $parent;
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getImageCount(): int
    {
        return $this->imageCount;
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
}
