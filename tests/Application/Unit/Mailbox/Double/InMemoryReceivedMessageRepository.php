<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\Double;

use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Tests\Application\Unit\Mailbox\MailboxIds;

final class InMemoryReceivedMessageRepository implements ReceivedMessageRepositoryInterface
{
    /** @var array<string, ReceivedMessage> */
    public array $copies = [];

    /** @var list<list<string>> */
    public array $lockedMailboxes = [];

    /** @var list<string> */
    public array $readForUpdate = [];

    /** @var array{recipient: string, state: ?ReceivedMessageState, page: int, itemsPerPage: int}|null */
    public ?array $lastListing = null;

    private int $drawn = 0;

    public function nextIdentity(): ReceivedMessageId
    {
        return ReceivedMessageId::fromString(MailboxIds::NEXT_COPIES[$this->drawn++]);
    }

    public function lockMailboxes(array $recipients): void
    {
        $this->lockedMailboxes[] = array_map(static fn (MemberId $id): string => $id->toString(), $recipients);
    }

    public function countIn(MemberId $recipient, ?ReceivedMessageState $state = null): int
    {
        return count(array_filter(
            $this->copies,
            static fn (ReceivedMessage $copy): bool => $copy->getRecipientId()->equals($recipient)
                && (!$state instanceof ReceivedMessageState || $state === $copy->getState()),
        ));
    }

    public function findById(ReceivedMessageId $id): ?ReceivedMessage
    {
        return $this->copies[$id->toString()] ?? null;
    }

    public function findByIdForUpdate(ReceivedMessageId $id): ?ReceivedMessage
    {
        $this->readForUpdate[] = $id->toString();

        return $this->findById($id);
    }

    public function findByIdsForUpdate(array $ids): array
    {
        $found = [];

        foreach ($ids as $id) {
            $this->readForUpdate[] = $id->toString();

            if (isset($this->copies[$id->toString()])) {
                $found[$id->toString()] = $this->copies[$id->toString()];
            }
        }

        return $found;
    }

    public function listIn(MemberId $recipient, ?ReceivedMessageState $state, int $page, int $itemsPerPage): array
    {
        $this->lastListing = ['recipient' => $recipient->toString(), 'state' => $state, 'page' => $page, 'itemsPerPage' => $itemsPerPage];

        $items = array_values(array_filter(
            $this->copies,
            static fn (ReceivedMessage $copy): bool => $copy->getRecipientId()->equals($recipient)
                && (!$state instanceof ReceivedMessageState || $state === $copy->getState()),
        ));

        return ['items' => $items, 'totalItems' => count($items), 'totalPages' => 1];
    }

    public function findAllIn(MemberId $recipient): array
    {
        return array_values(array_filter(
            $this->copies,
            static fn (ReceivedMessage $copy): bool => $copy->getRecipientId()->equals($recipient),
        ));
    }

    public function add(ReceivedMessage $received): void
    {
        $this->copies[$received->getId()->toString()] = $received;
    }

    public function save(ReceivedMessage $received): void
    {
        $this->copies[$received->getId()->toString()] = $received;
    }

    public function delete(ReceivedMessage $received): void
    {
        unset($this->copies[$received->getId()->toString()]);
    }
}
