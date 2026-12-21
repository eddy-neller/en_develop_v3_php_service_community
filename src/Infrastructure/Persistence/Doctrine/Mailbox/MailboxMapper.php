<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mailbox;

use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageBody;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\Mailbox\ValueObject\MessageSubject;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final readonly class MailboxMapper
{
    public function messageToDomain(MessageEntity $entity): Message
    {
        $senderId = $entity->getSenderId();

        return Message::reconstitute(
            id: MessageId::fromString($entity->getId()->toString()),
            senderId: $senderId instanceof UuidInterface ? MemberId::fromString($senderId->toString()) : null,
            subject: MessageSubject::fromString($entity->getSubject()),
            body: MessageBody::fromString($entity->getBody()),
            recipientIds: array_map(MemberId::fromString(...), $entity->getRecipientIds()),
            createdAt: $entity->getCreatedAt(),
        );
    }

    /**
     * Un message ne change plus après l'envoi : seul `forgetSender()`, en SQL, efface son auteur.
     */
    public function messageToDoctrine(Message $message): MessageEntity
    {
        $entity = new MessageEntity();
        $entity->setId(Uuid::fromString($message->getId()->toString()));

        $senderId = $message->getSenderId();
        $entity->setSenderId($senderId instanceof MemberId ? Uuid::fromString($senderId->toString()) : null);
        $entity->setSubject($message->getSubject()->toString());
        $entity->setBody($message->getBody()->toString());
        $entity->setRecipientIds(array_map(static fn (MemberId $id): string => $id->toString(), $message->getRecipientIds()));
        $entity->setCreatedAt($message->getCreatedAt());

        return $entity;
    }

    public function receivedToDomain(ReceivedMessageEntity $entity): ReceivedMessage
    {
        return ReceivedMessage::reconstitute(
            id: ReceivedMessageId::fromString($entity->getId()->toString()),
            messageId: MessageId::fromString($entity->getMessage()->getId()->toString()),
            recipientId: MemberId::fromString($entity->getRecipientId()->toString()),
            state: ReceivedMessageState::from($entity->getState()),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant, message, destinataire et `createdAt` ne sont écrits qu'à la livraison : une copie
     * ne change que d'état.
     */
    public function receivedToDoctrine(ReceivedMessage $received, MessageEntity $message, ?ReceivedMessageEntity $entity = null): ReceivedMessageEntity
    {
        if (!$entity instanceof ReceivedMessageEntity) {
            $entity = new ReceivedMessageEntity();
            $entity->setId(Uuid::fromString($received->getId()->toString()));
            $entity->setMessage($message);
            $entity->setRecipientId(Uuid::fromString($received->getRecipientId()->toString()));
            $entity->setCreatedAt($received->getCreatedAt());
        }

        $entity->setState($received->getState()->value);
        $entity->setUpdatedAt($received->getUpdatedAt());

        return $entity;
    }
}
