<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\UseCase\Query;

use App\Application\Mailbox\ReadModel\ReceivedMessageItem;
use App\Application\Mailbox\UseCase\Query\DisplayListReceivedMessage\DisplayListReceivedMessageQuery;
use App\Application\Mailbox\UseCase\Query\DisplayListReceivedMessage\DisplayListReceivedMessageQueryHandler;
use App\Domain\Mailbox\Exception\InvalidReceivedMessageStateException;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Tests\Application\Unit\Mailbox\MailboxIds;
use App\Tests\Application\Unit\Mailbox\MailboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListReceivedMessageTest extends TestCase
{
    use MailboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpMailbox();
        $this->storeMessage(MailboxIds::ALICE, [MailboxIds::BOB], MailboxIds::MESSAGE);
        $this->storeMessage(null, [MailboxIds::BOB], MailboxIds::OTHER_MESSAGE);
        $this->storeCopy(MailboxIds::BOB, ReceivedMessageState::Unread, MailboxIds::COPY, MailboxIds::MESSAGE);
        $this->storeCopy(MailboxIds::BOB, ReceivedMessageState::Read, MailboxIds::OTHER_COPY, MailboxIds::OTHER_MESSAGE);
    }

    public function testItListsTheMailboxWithItsSendersInOneDirectoryCall(): void
    {
        $list = $this->handler()->handle(new DisplayListReceivedMessageQuery(MailboxIds::BOB, [], '2', '5'));

        $this->assertSame([MailboxIds::COPY, MailboxIds::OTHER_COPY], array_map(static fn (ReceivedMessageItem $item): string => $item->id, $list->items));
        $this->assertSame('alice', $list->items[0]->sender?->username);
        $this->assertSame('See you on Saturday?', $list->items[0]->body);
        $this->assertNull($list->items[1]->sender, "L'auteur du second message est parti.");
        $this->assertSame(2, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
        $this->assertSame(['recipient' => MailboxIds::BOB, 'states' => [], 'page' => 2, 'itemsPerPage' => 5], $this->copies->lastListing);
        $this->assertSame([[MailboxIds::ALICE]], $this->members->calls);
    }

    public function testItFiltersByState(): void
    {
        $list = $this->handler()->handle(new DisplayListReceivedMessageQuery(MailboxIds::BOB, ['read']));

        $this->assertSame([MailboxIds::OTHER_COPY], array_map(static fn (ReceivedMessageItem $item): string => $item->id, $list->items));
        $this->assertSame([ReceivedMessageState::Read], $this->copies->lastListing['states'] ?? null);
    }

    public function testItFiltersOnSeveralStates(): void
    {
        $list = $this->handler()->handle(new DisplayListReceivedMessageQuery(MailboxIds::BOB, ['unread', 'read']));

        $this->assertSame([MailboxIds::COPY, MailboxIds::OTHER_COPY], array_map(static fn (ReceivedMessageItem $item): string => $item->id, $list->items));
        $this->assertSame([ReceivedMessageState::Unread, ReceivedMessageState::Read], $this->copies->lastListing['states'] ?? null);
    }

    public function testAnUnknownStateIsRefused(): void
    {
        $this->expectException(InvalidReceivedMessageStateException::class);

        $this->handler()->handle(new DisplayListReceivedMessageQuery(MailboxIds::BOB, ['read', 'spam']));
    }

    public function testACopyWhoseMessageIsMissingIsNotFound(): void
    {
        unset($this->messages->messages[MailboxIds::OTHER_MESSAGE]);

        $this->expectException(MessageNotFoundException::class);

        $this->handler()->handle(new DisplayListReceivedMessageQuery(MailboxIds::BOB));
    }

    private function handler(): DisplayListReceivedMessageQueryHandler
    {
        return new DisplayListReceivedMessageQueryHandler($this->copies, $this->messages, $this->members);
    }
}
