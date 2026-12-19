<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\News;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Commentaire d'un article. Son article est une clé étrangère `ON DELETE CASCADE` : supprimer un
 * article supprime ses commentaires, comme dans l'API en_develop_v2.
 */
#[ORM\Table(name: 'news_comment')]
#[ORM\Index(name: 'NewsCommentArticleIdx', columns: ['article_id'])]
#[ORM\Index(name: 'NewsCommentAuthorIdx', columns: ['author_id'])]
#[ORM\Entity]
class CommentEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\ManyToOne(targetEntity: ArticleEntity::class)]
    #[ORM\JoinColumn(name: 'article_id', nullable: false, onDelete: 'CASCADE')]
    private ArticleEntity $article;

    /**
     * Compte de l'auteur chez `service_identity`, sans clé étrangère. `null` une fois le compte
     * supprimé : le commentaire reste, anonyme.
     */
    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?UuidInterface $authorId = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $content;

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

    public function getArticle(): ArticleEntity
    {
        return $this->article;
    }

    public function setArticle(ArticleEntity $article): void
    {
        $this->article = $article;
    }

    public function getAuthorId(): ?UuidInterface
    {
        return $this->authorId;
    }

    public function setAuthorId(?UuidInterface $authorId): void
    {
        $this->authorId = $authorId;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): void
    {
        $this->content = $content;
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
