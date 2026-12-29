<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\UseCase\Query;

use App\Application\Mailbox\UseCase\Query\DisplayReceivedMessageCount\DisplayReceivedMessageCountQuery;
use App\Application\Mailbox\UseCase\Query\DisplayReceivedMessageCount\DisplayReceivedMessageCountQueryHandler;
use App\Domain\Mailbox\Exception\InvalidReceivedMessageStateException;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Tests\Application\Unit\Mailbox\MailboxIds;
use App\Tests\Application\Unit\Mailbox\MailboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayReceivedMessageCountTest extends TestCase
{
    use MailboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpMailbox();
        $this->fillMailbox(MailboxIds::BOB, 3, ReceivedMessageState::Unread);
        $this->fillMailbox(MailboxIds::BOB, 2, ReceivedMessageState::Archived);
    }

    public function testItCountsTheWholeMailboxOrSomeStates(): void
    {
        $handler = new DisplayReceivedMessageCountQueryHandler($this->copies);

        $this->assertSame(5, $handler->handle(new DisplayReceivedMessageCountQuery(MailboxIds::BOB))->count);
        $this->assertSame(3, $handler->handle(new DisplayReceivedMessageCountQuery(MailboxIds::BOB, ['unread']))->count);
        $this->assertSame(5, $handler->handle(new DisplayReceivedMessageCountQuery(MailboxIds::BOB, ['unread', 'archived']))->count);
        $this->assertSame(0, $handler->handle(new DisplayReceivedMessageCountQuery(MailboxIds::ALICE, ['unread']))->count);
    }

    public function testAnUnknownStateIsRefused(): void
    {
        $this->expectException(InvalidReceivedMessageStateException::class);

        new DisplayReceivedMessageCountQueryHandler($this->copies)->handle(new DisplayReceivedMessageCountQuery(MailboxIds::BOB, ['unread', 'spam']));
    }
}
