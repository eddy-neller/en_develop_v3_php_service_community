<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Model;

use App\Domain\Mailbox\Event\MessageSentEvent;
use App\Domain\Mailbox\Exception\InvalidMessageRecipientsException;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageBody;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\Mailbox\ValueObject\MessageSubject;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use DateTimeImmutable;

/**
 * Message tel que son auteur l'a envoyé : sujet, corps et destinataires, figés à l'envoi. Chaque
 * destinataire en reçoit une copie (`ReceivedMessage`), dont il fait ce qu'il veut sans toucher à
 * celle des autres ni à ce que l'auteur retrouve dans ses envois.
 *
 * L'auteur devient inconnu (`null`) quand son compte est supprimé chez `service_identity` : les copies
 * reçues restent lisibles, comme une lettre dont on a perdu l'expéditeur.
 */
final class Message
{
    use DomainEventTrait;

    /**
     * Destinataires d'un même message, au plus : la borne de l'API en_develop_v2.
     */
    public const int MAX_RECIPIENTS = 8;

    /**
     * @param list<MemberId> $recipientIds
     */
    private function __construct(
        private readonly MessageId $id,
        private readonly ?MemberId $senderId,
        private readonly MessageSubject $subject,
        private readonly MessageBody $body,
        private readonly array $recipientIds,
        private readonly DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param list<MemberId> $recipientIds
     *
     * @throws InvalidMessageRecipientsException
     */
    public static function send(
        MessageId $id,
        MemberId $senderId,
        array $recipientIds,
        MessageSubject $subject,
        MessageBody $body,
        DateTimeImmutable $now,
    ): self {
        self::assertRecipients($senderId, $recipientIds);

        $message = new self(
            id: $id,
            senderId: $senderId,
            subject: $subject,
            body: $body,
            recipientIds: $recipientIds,
            createdAt: $now,
        );

        $message->recordEvent(new MessageSentEvent($id, $now));

        return $message;
    }

    /**
     * @param list<MemberId> $recipientIds
     */
    public static function reconstitute(
        MessageId $id,
        ?MemberId $senderId,
        MessageSubject $subject,
        MessageBody $body,
        array $recipientIds,
        DateTimeImmutable $createdAt,
    ): self {
        return new self(
            id: $id,
            senderId: $senderId,
            subject: $subject,
            body: $body,
            recipientIds: $recipientIds,
            createdAt: $createdAt,
        );
    }

    /**
     * Ce que l'auteur retrouve dans ses envois n'existe que pour lui : un destinataire lit sa copie.
     *
     * @throws MessageNotFoundException
     */
    public function assertSentBy(MemberId $member): void
    {
        if (!$this->senderId instanceof MemberId || !$this->senderId->equals($member)) {
            throw new MessageNotFoundException();
        }
    }

    public function getId(): MessageId
    {
        return $this->id;
    }

    public function getSenderId(): ?MemberId
    {
        return $this->senderId;
    }

    public function getSubject(): MessageSubject
    {
        return $this->subject;
    }

    public function getBody(): MessageBody
    {
        return $this->body;
    }

    /**
     * @return list<MemberId>
     */
    public function getRecipientIds(): array
    {
        return $this->recipientIds;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @param list<MemberId> $recipientIds
     *
     * @throws InvalidMessageRecipientsException
     */
    private static function assertRecipients(MemberId $senderId, array $recipientIds): void
    {
        if ([] === $recipientIds) {
            throw InvalidMessageRecipientsException::none();
        }

        if (count($recipientIds) > self::MAX_RECIPIENTS) {
            throw InvalidMessageRecipientsException::tooMany(self::MAX_RECIPIENTS);
        }

        $seen = [];

        foreach ($recipientIds as $recipientId) {
            if ($recipientId->equals($senderId)) {
                throw InvalidMessageRecipientsException::toSelf();
            }

            if (isset($seen[$recipientId->toString()])) {
                throw InvalidMessageRecipientsException::duplicate();
            }

            $seen[$recipientId->toString()] = true;
        }
    }
}
