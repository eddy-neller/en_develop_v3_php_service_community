<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Model;

use App\Domain\Mailbox\Event\MessageDeliveredEvent;
use App\Domain\Mailbox\Event\ReceivedMessageDeletedEvent;
use App\Domain\Mailbox\Event\ReceivedMessageStateChangedEvent;
use App\Domain\Mailbox\Exception\MailboxFullException;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use DateTimeImmutable;

/**
 * Copie d'un message dans la boîte d'un destinataire : lui seul la voit, change son état et la
 * supprime. Le contenu reste dans le `Message`, partagé par toutes les copies.
 */
final class ReceivedMessage
{
    use DomainEventTrait;

    /**
     * Messages non lus qu'une boîte accepte encore : au-delà, plus rien n'y arrive. Borne de l'API
     * en_develop_v2.
     */
    public const int MAX_UNREAD = 80;

    /**
     * Messages qu'une boîte garde, tous états confondus, corbeille comprise : vider la corbeille
     * libère de la place. Borne de l'API en_develop_v2.
     */
    public const int MAX_STORED = 2000;

    private function __construct(
        private readonly ReceivedMessageId $id,
        private readonly MessageId $messageId,
        private readonly MemberId $recipientId,
        private ReceivedMessageState $state,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * Le cas d'usage a compté, sous verrou, ce que la boîte du destinataire contient déjà ; la règle
     * se décide ici.
     *
     * @param int    $unread        copies non lues du destinataire
     * @param int    $stored        toutes ses copies, corbeille comprise
     * @param string $recipientName le nom qu'affiche le refus, pour que l'auteur sache qui le bloque
     *
     * @throws MailboxFullException
     */
    public static function deliver(
        ReceivedMessageId $id,
        MessageId $messageId,
        MemberId $recipientId,
        int $unread,
        int $stored,
        string $recipientName,
        DateTimeImmutable $now,
    ): self {
        self::assertRoomForUnread($unread, $recipientName);
        self::assertRoomInMailbox($stored, $recipientName);

        $received = new self(
            id: $id,
            messageId: $messageId,
            recipientId: $recipientId,
            state: ReceivedMessageState::Unread,
            createdAt: $now,
            updatedAt: $now,
        );

        $received->recordEvent(new MessageDeliveredEvent($id, $now));

        return $received;
    }

    public static function reconstitute(
        ReceivedMessageId $id,
        MessageId $messageId,
        MemberId $recipientId,
        ReceivedMessageState $state,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        return new self(
            id: $id,
            messageId: $messageId,
            recipientId: $recipientId,
            state: $state,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * Un état déjà en place ne change rien, et n'émet rien : marquer lu un message lu n'est pas un fait.
     *
     * @throws MessageNotFoundException à qui n'en est pas le destinataire
     */
    public function changeState(MemberId $member, ReceivedMessageState $state, DateTimeImmutable $now): void
    {
        $this->assertReceivedBy($member);

        if ($state === $this->state) {
            return;
        }

        $this->state = $state;
        $this->touch($now);
        $this->recordEvent(new ReceivedMessageStateChangedEvent($this->id, $now));
    }

    /**
     * @throws MessageNotFoundException
     */
    public function assertReceivedBy(MemberId $member): void
    {
        if (!$this->recipientId->equals($member)) {
            throw new MessageNotFoundException();
        }
    }

    /**
     * Supprimée par son destinataire (`assertReceivedBy()`), ou avec son compte chez `service_identity`.
     */
    public function delete(DateTimeImmutable $now): void
    {
        $this->recordEvent(new ReceivedMessageDeletedEvent($this->id, $now));
    }

    public function getId(): ReceivedMessageId
    {
        return $this->id;
    }

    public function getMessageId(): MessageId
    {
        return $this->messageId;
    }

    public function getRecipientId(): MemberId
    {
        return $this->recipientId;
    }

    public function getState(): ReceivedMessageState
    {
        return $this->state;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function assertRoomForUnread(int $unread, string $recipientName): void
    {
        if ($unread >= self::MAX_UNREAD) {
            throw MailboxFullException::tooManyUnread($recipientName, self::MAX_UNREAD);
        }
    }

    private static function assertRoomInMailbox(int $stored, string $recipientName): void
    {
        if ($stored >= self::MAX_STORED) {
            throw MailboxFullException::full($recipientName, self::MAX_STORED);
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
