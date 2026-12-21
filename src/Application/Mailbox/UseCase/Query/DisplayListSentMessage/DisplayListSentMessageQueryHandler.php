<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Query\DisplayListSentMessage;

use App\Application\Mailbox\Port\MailboxMemberDirectoryInterface;
use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Application\Mailbox\ReadModel\SentMessageItem;
use App\Application\Mailbox\ReadModel\SentMessageList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\ValueObject\MemberId;

/**
 * Les destinataires de toute la page sont lus en un seul appel à l'annuaire.
 */
final readonly class DisplayListSentMessageQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private MessageRepositoryInterface $messages,
        private MailboxMemberDirectoryInterface $members,
    ) {
    }

    public function handle(DisplayListSentMessageQuery $query): SentMessageList
    {
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);
        $result = $this->messages->listSentBy(MemberId::fromString($query->memberId), $pagination->page, $pagination->itemsPerPage);

        $recipientIds = [];

        foreach ($result['items'] as $message) {
            array_push($recipientIds, ...$message->getRecipientIds());
        }

        $members = $this->members->findByIds($recipientIds);

        return new SentMessageList(
            items: array_map(
                static fn (Message $message): SentMessageItem => SentMessageItem::fromMessage($message, $members),
                $result['items'],
            ),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
