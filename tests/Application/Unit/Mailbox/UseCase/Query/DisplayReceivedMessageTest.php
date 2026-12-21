<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\UseCase\Query;

use App\Application\Mailbox\ReadModel\ReceivedMessageItem;
use App\Application\Mailbox\UseCase\Query\DisplayReceivedMessage\DisplayReceivedMessageQuery;
use App\Application\Mailbox\UseCase\Query\DisplayReceivedMessage\DisplayReceivedMessageQueryHandler;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Tests\Application\Unit\Mailbox\MailboxIds;
use App\Tests\Application\Unit\Mailbox\MailboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayReceivedMessageTest extends TestCase
{
    use MailboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpMailbox();
        $this->storeMessage();
        $this->storeCopy();
    }

    public function testTheRecipientReadsTheirCopyWithoutMarkingItRead(): void
    {
        $item = $this->display(MailboxIds::BOB);

        $this->assertSame(MailboxIds::COPY, $item->id);
        $this->assertSame('unread', $item->state);
        $this->assertSame('Saturday', $item->subject);
        $this->assertSame('alice', $item->sender?->username);
        $this->assertSame(ReceivedMessageState::Unread, $this->copies->copies[MailboxIds::COPY]->getState());
    }

    public function testASenderUnknownToTheDirectoryShowsTheirAccountOnly(): void
    {
        $this->storeMessage(MailboxIds::DAVE);

        $item = $this->display(MailboxIds::BOB);

        $this->assertSame(MailboxIds::DAVE, $item->sender?->userAccountId);
        $this->assertNull($item->sender->username);
    }

    public function testACopyWhoseSenderIsGoneShowsNoSender(): void
    {
        $this->storeMessage(null);

        $this->assertNull($this->display(MailboxIds::BOB)->sender);
        $this->assertSame([], $this->members->calls);
    }

    public function testAnotherMemberDoesNotFindTheCopy(): void
    {
        $this->expectException(MessageNotFoundException::class);

        $this->display(MailboxIds::ALICE);
    }

    public function testAnUnknownCopyIsNotFound(): void
    {
        $this->expectException(MessageNotFoundException::class);

        $this->handler()->handle(new DisplayReceivedMessageQuery(MailboxIds::OTHER_COPY, MailboxIds::BOB));
    }

    public function testAMissingMessageIsNotFound(): void
    {
        unset($this->messages->messages[MailboxIds::MESSAGE]);

        $this->expectException(MessageNotFoundException::class);

        $this->display(MailboxIds::BOB);
    }

    private function display(string $viewer): ReceivedMessageItem
    {
        return $this->handler()->handle(new DisplayReceivedMessageQuery(MailboxIds::COPY, $viewer));
    }

    private function handler(): DisplayReceivedMessageQueryHandler
    {
        return new DisplayReceivedMessageQueryHandler($this->copies, $this->messages, $this->members);
    }
}
