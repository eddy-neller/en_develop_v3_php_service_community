<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Query\DisplayReceivedMessage;

use App\Application\Mailbox\Port\MailboxMemberDirectoryInterface;
use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Application\Mailbox\ReadModel\ReceivedMessageItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;

final readonly class DisplayReceivedMessageQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ReceivedMessageRepositoryInterface $copies,
        private MessageRepositoryInterface $messages,
        private MailboxMemberDirectoryInterface $members,
    ) {
    }

    public function handle(DisplayReceivedMessageQuery $query): ReceivedMessageItem
    {
        $copy = $this->copies->findById(ReceivedMessageId::fromString($query->receivedMessageId)) ?? throw new MessageNotFoundException();
        $copy->assertReceivedBy(MemberId::fromString($query->viewerId));

        $message = $this->messages->findById($copy->getMessageId()) ?? throw new MessageNotFoundException();
        $senderId = $message->getSenderId();

        return ReceivedMessageItem::fromCopy($copy, $message, $senderId instanceof MemberId ? $this->members->findByIds([$senderId]) : []);
    }
}
