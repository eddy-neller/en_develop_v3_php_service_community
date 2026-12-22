<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Query\DisplayListReceivedMessage;

use App\Application\Mailbox\Port\MailboxMemberDirectoryInterface;
use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Application\Mailbox\ReadModel\ReceivedMessageItem;
use App\Application\Mailbox\ReadModel\ReceivedMessageList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\Mailbox\Exception\InvalidReceivedMessageStateException;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;

/**
 * Trois lectures par page, quelle qu'en soit la taille : les copies, leurs messages, leurs auteurs.
 */
final readonly class DisplayListReceivedMessageQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ReceivedMessageRepositoryInterface $copies,
        private MessageRepositoryInterface $messages,
        private MailboxMemberDirectoryInterface $members,
    ) {
    }

    public function handle(DisplayListReceivedMessageQuery $query): ReceivedMessageList
    {
        $memberId = MemberId::fromString($query->memberId);
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);
        $states = array_map(
            static fn (string $state): ReceivedMessageState => ReceivedMessageState::tryFrom($state) ?? throw InvalidReceivedMessageStateException::forValue($state),
            $query->states,
        );

        $result = $this->copies->listIn($memberId, $states, $pagination->page, $pagination->itemsPerPage);

        $messages = $this->messages->findByIds(array_map(
            static fn (ReceivedMessage $copy) => $copy->getMessageId(),
            $result['items'],
        ));

        $senderIds = [];

        foreach ($messages as $message) {
            $senderId = $message->getSenderId();

            if ($senderId instanceof MemberId) {
                $senderIds[] = $senderId;
            }
        }

        $members = $this->members->findByIds($senderIds);

        return new ReceivedMessageList(
            items: array_map(
                static fn (ReceivedMessage $copy): ReceivedMessageItem => ReceivedMessageItem::fromCopy(
                    $copy,
                    $messages[$copy->getMessageId()->toString()] ?? throw new MessageNotFoundException(),
                    $members,
                ),
                $result['items'],
            ),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
