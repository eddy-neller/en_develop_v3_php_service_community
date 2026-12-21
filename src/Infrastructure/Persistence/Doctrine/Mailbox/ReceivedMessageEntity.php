<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mailbox;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Copie d'un message dans la boîte d'un destinataire, une seule par destinataire et par message
 * (`MailboxReceivedMessageUniq`). Un message ne se supprime pas tant qu'une copie le lit : la clé
 * étrangère est en `RESTRICT`.
 */
#[ORM\Table(name: 'mailbox_received_message')]
#[ORM\Index(name: 'MailboxReceivedRecipientIdx', columns: ['recipient_id', 'created_at'])]
#[ORM\Index(name: 'MailboxReceivedRecipientStateIdx', columns: ['recipient_id', 'state'])]
#[ORM\UniqueConstraint(name: 'MailboxReceivedMessageUniq', columns: ['message_id', 'recipient_id'])]
#[ORM\Entity]
class ReceivedMessageEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\ManyToOne(targetEntity: MessageEntity::class)]
    #[ORM\JoinColumn(name: 'message_id', nullable: false, onDelete: 'RESTRICT')]
    private MessageEntity $message;

    #[ORM\Column(type: 'uuid')]
    private UuidInterface $recipientId;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $state;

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

    public function getMessage(): MessageEntity
    {
        return $this->message;
    }

    public function setMessage(MessageEntity $message): void
    {
        $this->message = $message;
    }

    public function getRecipientId(): UuidInterface
    {
        return $this->recipientId;
    }

    public function setRecipientId(UuidInterface $recipientId): void
    {
        $this->recipientId = $recipientId;
    }

    public function getState(): string
    {
        return $this->state;
    }

    public function setState(string $state): void
    {
        $this->state = $state;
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
