<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Query\DisplaySentMessage;

use App\Application\Mailbox\Port\MailboxMemberDirectoryInterface;
use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Application\Mailbox\ReadModel\SentMessageItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageId;

final readonly class DisplaySentMessageQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private MessageRepositoryInterface $messages,
        private MailboxMemberDirectoryInterface $members,
    ) {
    }

    public function handle(DisplaySentMessageQuery $query): SentMessageItem
    {
        $message = $this->messages->findById(MessageId::fromString($query->messageId)) ?? throw new MessageNotFoundException();
        $message->assertSentBy(MemberId::fromString($query->viewerId));

        return SentMessageItem::fromMessage($message, $this->members->findByIds($message->getRecipientIds()));
    }
}
