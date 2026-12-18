<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Gallery;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Image de la galerie. Sa catégorie est une clé étrangère `ON DELETE RESTRICT` : une catégorie qui
 * contient encore des images ne peut pas disparaître, et ses fichiers ne restent jamais orphelins
 * dans le bucket comme sous l'ancienne API.
 *
 * `view_count` n'est écrit qu'à la création : chaque vue est un incrément SQL
 * (`DoctrineImageRepository::incrementViewCount()`), qu'un `save()` lu avant ne doit pas écraser.
 */
#[ORM\Table(name: 'gallery_image')]
#[ORM\Index(name: 'GalleryImageCategoryIdx', columns: ['category_id'])]
#[ORM\Index(name: 'GalleryImageOwnerIdx', columns: ['owner_id'])]
#[ORM\Entity]
class ImageEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\ManyToOne(targetEntity: CategoryEntity::class)]
    #[ORM\JoinColumn(name: 'category_id', nullable: false, onDelete: 'RESTRICT')]
    private CategoryEntity $category;

    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?UuidInterface $ownerId = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $imageName;

    #[ORM\Column(type: Types::INTEGER)]
    private int $width;

    #[ORM\Column(type: Types::INTEGER)]
    private int $height;

    #[ORM\Column(type: Types::INTEGER)]
    private int $weight;

    #[ORM\Column(type: Types::INTEGER, updatable: false, options: ['default' => 0])]
    private int $viewCount = 0;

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

    /**
     * `null` tant qu'une image neuve n'a pas reçu sa catégorie.
     */
    public function findCategoryId(): ?string
    {
        return isset($this->category) ? $this->category->getId()->toString() : null;
    }

    public function setCategory(CategoryEntity $category): void
    {
        $this->category = $category;
    }

    public function getOwnerId(): ?UuidInterface
    {
        return $this->ownerId;
    }

    public function setOwnerId(?UuidInterface $ownerId): void
    {
        $this->ownerId = $ownerId;
    }

    public function getImageName(): string
    {
        return $this->imageName;
    }

    public function setImageName(string $imageName): void
    {
        $this->imageName = $imageName;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function setWidth(int $width): void
    {
        $this->width = $width;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    public function setHeight(int $height): void
    {
        $this->height = $height;
    }

    public function getWeight(): int
    {
        return $this->weight;
    }

    public function setWeight(int $weight): void
    {
        $this->weight = $weight;
    }

    public function getViewCount(): int
    {
        return $this->viewCount;
    }

    public function setViewCount(int $viewCount): void
    {
        $this->viewCount = $viewCount;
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
