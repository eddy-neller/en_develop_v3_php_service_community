<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Portfolio;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Les traductions vivent dans la ligne, en JSONB (`{"en": "…", "fr": "…"}`) : plus de table
 * `site_translations` ni de Gedmo Translatable. Les dates sont celles du Domain, recopiées par
 * `SiteMapper`.
 *
 * Titre et slug sont uniques en base aussi : le contrôle du cas d'usage donne le 409, la contrainte
 * arrête deux créations simultanées qu'aucune lecture ne peut départager.
 */
#[ORM\Table(name: 'portfolio_site')]
#[ORM\UniqueConstraint(name: 'PortfolioSiteTitleUniq', columns: ['title'])]
#[ORM\UniqueConstraint(name: 'PortfolioSiteSlugUniq', columns: ['slug'])]
#[ORM\Index(name: 'PortfolioSiteDateIdx', columns: ['date'])]
#[ORM\Index(name: 'PortfolioSitePublishedIdx', columns: ['published'])]
#[ORM\Entity]
class SiteEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\Column(type: Types::STRING, length: 100)]
    private string $title;

    #[ORM\Column(type: Types::STRING, length: 128)]
    private string $slug;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $url;

    /** Nullable en PHP seulement, le temps de la création : la colonne ne l'est pas. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?DateTimeImmutable $date = null;

    /** @var array<string, string> */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true])]
    private array $role = [];

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $technology;

    /** @var array<string, string> */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true])]
    private array $description = [];

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $clickCount = 0;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $published = false;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $imageName = null;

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

    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(string $url): void
    {
        $this->url = $url;
    }

    public function getDate(): ?DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(DateTimeImmutable $date): void
    {
        $this->date = $date;
    }

    /**
     * @return array<string, string>
     */
    public function getRole(): array
    {
        return $this->role;
    }

    /**
     * @param array<string, string> $role
     */
    public function setRole(array $role): void
    {
        $this->role = $role;
    }

    public function getTechnology(): string
    {
        return $this->technology;
    }

    public function setTechnology(string $technology): void
    {
        $this->technology = $technology;
    }

    /**
     * @return array<string, string>
     */
    public function getDescription(): array
    {
        return $this->description;
    }

    /**
     * @param array<string, string> $description
     */
    public function setDescription(array $description): void
    {
        $this->description = $description;
    }

    public function getClickCount(): int
    {
        return $this->clickCount;
    }

    public function setClickCount(int $clickCount): void
    {
        $this->clickCount = $clickCount;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function setPublished(bool $published): void
    {
        $this->published = $published;
    }

    public function getImageName(): ?string
    {
        return $this->imageName;
    }

    public function setImageName(?string $imageName): void
    {
        $this->imageName = $imageName;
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
