<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Message du forum. Son sujet est une clé étrangère `ON DELETE CASCADE` : supprimer un sujet
 * supprime ses messages, comme dans l'API en_develop_v2.
 *
 * `ForumPostTopicCreatedIdx` sert les deux lectures chaudes : la page des messages d'un sujet, du
 * plus ancien au plus récent, et la recherche de son dernier message.
 */
#[ORM\Table(name: 'forum_post')]
#[ORM\Index(name: 'ForumPostTopicCreatedIdx', columns: ['topic_id', 'created_at'])]
#[ORM\Index(name: 'ForumPostAuthorIdx', columns: ['author_id'])]
#[ORM\Entity]
class PostEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\ManyToOne(targetEntity: TopicEntity::class)]
    #[ORM\JoinColumn(name: 'topic_id', nullable: false, onDelete: 'CASCADE')]
    private TopicEntity $topic;

    /**
     * Compte de l'auteur chez `service_identity`, sans clé étrangère. `null` une fois le compte
     * supprimé : le message reste, anonyme.
     */
    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?UuidInterface $authorId = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $content;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $initial = false;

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

    public function getTopic(): TopicEntity
    {
        return $this->topic;
    }

    public function setTopic(TopicEntity $topic): void
    {
        $this->topic = $topic;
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

    public function isInitial(): bool
    {
        return $this->initial;
    }

    public function setInitial(bool $initial): void
    {
        $this->initial = $initial;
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
