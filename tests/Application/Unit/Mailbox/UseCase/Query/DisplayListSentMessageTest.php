<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\UseCase\Query;

use App\Application\Mailbox\ReadModel\MailboxMember;
use App\Application\Mailbox\ReadModel\SentMessageItem;
use App\Application\Mailbox\UseCase\Query\DisplayListSentMessage\DisplayListSentMessageQuery;
use App\Application\Mailbox\UseCase\Query\DisplayListSentMessage\DisplayListSentMessageQueryHandler;
use App\Tests\Application\Unit\Mailbox\MailboxIds;
use App\Tests\Application\Unit\Mailbox\MailboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListSentMessageTest extends TestCase
{
    use MailboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpMailbox();
        $this->storeMessage(MailboxIds::ALICE, [MailboxIds::BOB, MailboxIds::DAVE], MailboxIds::MESSAGE);
        $this->storeMessage(MailboxIds::ALICE, [MailboxIds::CAROL], MailboxIds::OTHER_MESSAGE);
        $this->storeMessage(MailboxIds::BOB, [MailboxIds::ALICE], '770e8400-e29b-41d4-a716-446655440003');
    }

    public function testItListsTheSentMessagesWithTheirRecipientsInOneDirectoryCall(): void
    {
        $list = new DisplayListSentMessageQueryHandler($this->messages, $this->members)
            ->handle(new DisplayListSentMessageQuery(MailboxIds::ALICE, '2', '5'));

        $this->assertSame([MailboxIds::MESSAGE, MailboxIds::OTHER_MESSAGE], array_map(static fn (SentMessageItem $item): string => $item->id, $list->items));
        $this->assertSame(['bob', null], array_map(static fn (MailboxMember $member): ?string => $member->username, $list->items[0]->recipients));
        $this->assertSame(MailboxIds::DAVE, $list->items[0]->recipients[1]->userAccountId);
        $this->assertSame(2, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
        $this->assertSame(['sender' => MailboxIds::ALICE, 'page' => 2, 'itemsPerPage' => 5], $this->messages->lastListing);
        $this->assertSame([[MailboxIds::BOB, MailboxIds::DAVE, MailboxIds::CAROL]], $this->members->calls);
    }
}
