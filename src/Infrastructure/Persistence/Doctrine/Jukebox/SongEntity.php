<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Jukebox;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Morceau du jukebox. Sa catégorie est une clé étrangère `ON DELETE RESTRICT` : une catégorie qui
 * contient encore des morceaux ne peut pas disparaître, et leurs fichiers ne restent jamais orphelins
 * dans le bucket. L'ancienne API supprimait les morceaux en cascade, sans leurs fichiers.
 *
 * `listen_count` n'est écrit qu'à la création : chaque écoute est un incrément SQL
 * (`DoctrineSongRepository::incrementListenCount()`), qu'un `save()` lu avant ne doit pas écraser.
 */
#[ORM\Table(name: 'jukebox_song')]
#[ORM\Index(name: 'JukeboxSongCategoryIdx', columns: ['category_id'])]
#[ORM\Index(name: 'JukeboxSongOwnerIdx', columns: ['owner_id'])]
#[ORM\Entity]
class SongEntity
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
    private string $title;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $fileName;

    #[ORM\Column(type: Types::INTEGER)]
    private int $msDuration;

    #[ORM\Column(type: Types::INTEGER)]
    private int $weight;

    #[ORM\Column(type: Types::INTEGER, updatable: false, options: ['default' => 0])]
    private int $listenCount = 0;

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
     * `null` tant qu'un morceau neuf n'a pas reçu sa catégorie.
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

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    public function setFileName(string $fileName): void
    {
        $this->fileName = $fileName;
    }

    public function getMsDuration(): int
    {
        return $this->msDuration;
    }

    public function setMsDuration(int $msDuration): void
    {
        $this->msDuration = $msDuration;
    }

    public function getWeight(): int
    {
        return $this->weight;
    }

    public function setWeight(int $weight): void
    {
        $this->weight = $weight;
    }

    public function getListenCount(): int
    {
        return $this->listenCount;
    }

    public function setListenCount(int $listenCount): void
    {
        $this->listenCount = $listenCount;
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
