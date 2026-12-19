<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\News;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Les traductions vivent dans la ligne, en JSONB (`{"en": "…", "fr": "…"}`) : plus de table
 * `news_article_translations` ni de Gedmo Translatable.
 *
 * Le slug, tiré du titre anglais, est unique en base : le contrôle du cas d'usage donne le 409, la
 * contrainte arrête deux créations simultanées qu'aucune lecture ne peut départager. Deux titres
 * anglais identiques ayant le même slug, elle les arrête aussi.
 *
 * `comment_count` n'est écrit qu'à la création : chaque commentaire ajouté ou retiré le corrige par
 * un incrément SQL (`DoctrineCommentRepository`), qu'un `save()` lu avant ne doit pas écraser.
 */
#[ORM\Table(name: 'news_article')]
#[ORM\UniqueConstraint(name: 'NewsArticleSlugUniq', columns: ['slug'])]
#[ORM\Index(name: 'NewsArticleAuthorIdx', columns: ['author_id'])]
#[ORM\Index(name: 'NewsArticlePublishedIdx', columns: ['published'])]
#[ORM\Index(name: 'NewsArticleCreatedAtIdx', columns: ['created_at'])]
#[ORM\Entity]
class ArticleEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    /**
     * Compte de l'auteur chez `service_identity`, sans clé étrangère : ce compte n'est pas dans
     * cette base. `null` une fois le compte supprimé.
     */
    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?UuidInterface $authorId = null;

    /** @var array<string, string> */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true])]
    private array $title = [];

    #[ORM\Column(type: Types::STRING, length: 128)]
    private string $slug;

    /** @var array<string, string> */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true])]
    private array $content = [];

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $published = false;

    #[ORM\Column(type: Types::INTEGER, updatable: false, options: ['default' => 0])]
    private int $commentCount = 0;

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

    public function getAuthorId(): ?UuidInterface
    {
        return $this->authorId;
    }

    public function setAuthorId(?UuidInterface $authorId): void
    {
        $this->authorId = $authorId;
    }

    /**
     * @return array<string, string>
     */
    public function getTitle(): array
    {
        return $this->title;
    }

    /**
     * @param array<string, string> $title
     */
    public function setTitle(array $title): void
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

    /**
     * @return array<string, string>
     */
    public function getContent(): array
    {
        return $this->content;
    }

    /**
     * @param array<string, string> $content
     */
    public function setContent(array $content): void
    {
        $this->content = $content;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function setPublished(bool $published): void
    {
        $this->published = $published;
    }

    public function getCommentCount(): int
    {
        return $this->commentCount;
    }

    public function setCommentCount(int $commentCount): void
    {
        $this->commentCount = $commentCount;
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
