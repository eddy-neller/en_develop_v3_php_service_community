<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Event;

use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Une copie d'un message arrive dans la boîte d'un destinataire — ce qu'un futur service Notification lui signalerait.
 */
final readonly class MessageDeliveredEvent implements MailboxDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private ReceivedMessageId $receivedMessageId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getReceivedMessageId(): ReceivedMessageId
    {
        return $this->receivedMessageId;
    }

    public function aggregateId(): string
    {
        return $this->receivedMessageId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.mailbox.message_delivered';
    }
}
