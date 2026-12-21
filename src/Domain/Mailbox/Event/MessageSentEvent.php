<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Event;

use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Un membre envoie un message ; une copie part dans la boîte de chaque destinataire (`MessageDeliveredEvent`).
 */
final readonly class MessageSentEvent implements MailboxDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private MessageId $messageId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getMessageId(): MessageId
    {
        return $this->messageId;
    }

    public function aggregateId(): string
    {
        return $this->messageId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.mailbox.message_sent';
    }
}
