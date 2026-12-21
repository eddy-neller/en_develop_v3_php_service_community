<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mailbox;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Message tel que son auteur l'a envoyé. Auteur et destinataires sont des comptes de
 * `service_identity`, sans clé étrangère : la table `member` n'est qu'une copie, qu'un membre pas
 * encore provisionné ne remplit pas. Les destinataires, figés à l'envoi, tiennent dans une colonne
 * JSON : on ne les cherche jamais, on les affiche.
 */
#[ORM\Table(name: 'mailbox_message')]
#[ORM\Index(name: 'MailboxMessageSenderIdx', columns: ['sender_id', 'created_at'])]
#[ORM\Entity]
class MessageEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?UuidInterface $senderId = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $subject;

    #[ORM\Column(type: Types::TEXT)]
    private string $body;

    /**
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $recipientIds = [];

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function getId(): UuidInterface
    {
        return $this->id;
    }

    public function setId(UuidInterface $id): void
    {
        $this->id = $id;
    }

    public function getSenderId(): ?UuidInterface
    {
        return $this->senderId;
    }

    public function setSenderId(?UuidInterface $senderId): void
    {
        $this->senderId = $senderId;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function setSubject(string $subject): void
    {
        $this->subject = $subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function setBody(string $body): void
    {
        $this->body = $body;
    }

    /**
     * @return list<string>
     */
    public function getRecipientIds(): array
    {
        return $this->recipientIds;
    }

    /**
     * @param list<string> $recipientIds
     */
    public function setRecipientIds(array $recipientIds): void
    {
        $this->recipientIds = $recipientIds;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(DateTimeImmutable $createdAt): void
    {
        $this->createdAt = $createdAt;
    }
}
