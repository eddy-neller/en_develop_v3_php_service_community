<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\Double;

use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Tests\Application\Unit\Mailbox\MailboxIds;

/**
 * Lit les copies de son voisin pour savoir ce qu'est un message orphelin, comme le SQL de
 * `DoctrineMessageRepository`.
 */
final class InMemoryMessageRepository implements MessageRepositoryInterface
{
    /** @var array<string, Message> */
    public array $messages = [];

    /** @var array{sender: string, page: int, itemsPerPage: int}|null */
    public ?array $lastListing = null;

    public function __construct(
        private readonly InMemoryReceivedMessageRepository $copies,
    ) {
    }

    public function nextIdentity(): MessageId
    {
        return MessageId::fromString(MailboxIds::NEXT_MESSAGE);
    }

    public function findById(MessageId $id): ?Message
    {
        return $this->messages[$id->toString()] ?? null;
    }

    public function findByIds(array $ids): array
    {
        $found = [];

        foreach ($ids as $id) {
            if (isset($this->messages[$id->toString()])) {
                $found[$id->toString()] = $this->messages[$id->toString()];
            }
        }

        return $found;
    }

    public function listSentBy(MemberId $sender, int $page, int $itemsPerPage): array
    {
        $this->lastListing = ['sender' => $sender->toString(), 'page' => $page, 'itemsPerPage' => $itemsPerPage];

        $items = array_values(array_filter(
            $this->messages,
            static fn (Message $message): bool => $message->getSenderId()?->equals($sender) ?? false,
        ));

        return ['items' => $items, 'totalItems' => count($items), 'totalPages' => 1];
    }

    public function add(Message $message): void
    {
        $this->messages[$message->getId()->toString()] = $message;
    }

    public function forgetSender(MemberId $sender): void
    {
        foreach ($this->messages as $key => $message) {
            if (!($message->getSenderId()?->equals($sender) ?? false)) {
                continue;
            }

            if (!$this->hasCopy($message->getId())) {
                unset($this->messages[$key]);

                continue;
            }

            $this->messages[$key] = Message::reconstitute(
                id: $message->getId(),
                senderId: null,
                subject: $message->getSubject(),
                body: $message->getBody(),
                recipientIds: $message->getRecipientIds(),
                createdAt: $message->getCreatedAt(),
            );
        }
    }

    public function deleteIfOrphan(MessageId $id): void
    {
        $message = $this->messages[$id->toString()] ?? null;

        if ($message instanceof Message && !$message->getSenderId() instanceof MemberId && !$this->hasCopy($id)) {
            unset($this->messages[$id->toString()]);
        }
    }

    private function hasCopy(MessageId $id): bool
    {
        return [] !== array_filter(
            $this->copies->copies,
            static fn (ReceivedMessage $copy): bool => $copy->getMessageId()->equals($id),
        );
    }
}
