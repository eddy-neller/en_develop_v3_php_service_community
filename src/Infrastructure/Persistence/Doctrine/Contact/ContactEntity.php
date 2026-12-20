<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Contact;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Demande de contact entre deux membres, désignés par leur compte chez `service_identity`, sans clé
 * étrangère : la table `member` n'est qu'une copie, qu'un membre pas encore provisionné ne remplit
 * pas.
 *
 * Une seule demande par paire de membres, dans un sens ou dans l'autre : l'index unique
 * `ContactPairUniq`, sur `LEAST`/`GREATEST` des deux comptes, n'est déclaré que dans la migration,
 * Doctrine ne sachant pas décrire un index sur expression.
 */
#[ORM\Table(name: 'contact')]
#[ORM\Index(name: 'ContactRequesterIdx', columns: ['requester_id', 'created_at'])]
#[ORM\Index(name: 'ContactRecipientIdx', columns: ['recipient_id', 'created_at'])]
#[ORM\Entity]
class ContactEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $requesterId;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $recipientId;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $status;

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

    public function getRequesterId(): UuidInterface
    {
        return $this->requesterId;
    }

    public function setRequesterId(UuidInterface $requesterId): void
    {
        $this->requesterId = $requesterId;
    }

    public function getRecipientId(): UuidInterface
    {
        return $this->recipientId;
    }

    public function setRecipientId(UuidInterface $recipientId): void
    {
        $this->recipientId = $recipientId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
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
