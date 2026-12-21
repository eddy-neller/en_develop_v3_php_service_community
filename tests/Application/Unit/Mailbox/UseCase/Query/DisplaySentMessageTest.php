<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\UseCase\Query;

use App\Application\Mailbox\ReadModel\SentMessageItem;
use App\Application\Mailbox\UseCase\Query\DisplaySentMessage\DisplaySentMessageQuery;
use App\Application\Mailbox\UseCase\Query\DisplaySentMessage\DisplaySentMessageQueryHandler;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Tests\Application\Unit\Mailbox\MailboxIds;
use App\Tests\Application\Unit\Mailbox\MailboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplaySentMessageTest extends TestCase
{
    use MailboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpMailbox();
        $this->storeMessage(MailboxIds::ALICE, [MailboxIds::BOB]);
    }

    public function testItsSenderReadsIt(): void
    {
        $item = $this->display(MailboxIds::MESSAGE, MailboxIds::ALICE);

        $this->assertSame(MailboxIds::MESSAGE, $item->id);
        $this->assertSame('bob', $item->recipients[0]->username);
    }

    public function testARecipientDoesNotFindItAmongTheSentMessages(): void
    {
        $this->expectException(MessageNotFoundException::class);

        $this->display(MailboxIds::MESSAGE, MailboxIds::BOB);
    }

    public function testAnUnknownMessageIsNotFound(): void
    {
        $this->expectException(MessageNotFoundException::class);

        $this->display(MailboxIds::OTHER_MESSAGE, MailboxIds::ALICE);
    }

    private function display(string $messageId, string $viewer): SentMessageItem
    {
        return new DisplaySentMessageQueryHandler($this->messages, $this->members)->handle(new DisplaySentMessageQuery($messageId, $viewer));
    }
}
